<?php
declare(strict_types=1);

session_start();

if (!isset($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$valorBusqueda = trim((string)($_POST['busqueda'] ?? $_GET['q'] ?? ''));
$error = null;
$resultados = [];

function escapar(string $valor): string
{
    return htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if ($valorBusqueda !== '') {
    if (mb_strlen($valorBusqueda) > 100) {
        $error = 'El texto de búsqueda no puede superar 100 caracteres.';
    } else {
        try {
            $servidor = getenv('DB_SERVER');
            $baseDatos = getenv('DB_NAME');
            $usuario = getenv('DB_USER');
            $contrasena = getenv('DB_PASSWORD');

            if (!$servidor || !$baseDatos || !$usuario || $contrasena === false) {
                throw new RuntimeException('Faltan variables de entorno para la conexión.');
            }

            $pdo = new PDO(
                "sqlsrv:Server={$servidor};Database={$baseDatos}",
                $usuario,
                $contrasena,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );

            $sqlColumnas = "
                SELECT s.name AS schema_name,
                       t.name AS table_name,
                       c.name AS column_name
                FROM sys.columns AS c
                JOIN sys.tables AS t ON c.object_id = t.object_id
                JOIN sys.schemas AS s ON t.schema_id = s.schema_id
                WHERE c.system_type_id IN (167, 175, 231, 239)
                ORDER BY s.name, t.name, c.column_id
            ";

            $columnas = $pdo->query($sqlColumnas)->fetchAll(PDO::FETCH_ASSOC);

            foreach ($columnas as $columna) {
                $tabla = '[' . str_replace(']', ']]', $columna['schema_name']) . '].[ '
                    . str_replace(']', ']]', $columna['table_name']) . ']';
                $tabla = str_replace('[ ', '[', $tabla);
                $tabla = str_replace(' ]', ']', $tabla);

                $nombreColumna = '[' . str_replace(']', ']]', $columna['column_name']) . ']';

                $sql = "SELECT TOP (100) * FROM {$tabla}
                        WHERE CAST({$nombreColumna} AS NVARCHAR(MAX)) LIKE :busqueda";

                try {
                    $consulta = $pdo->prepare($sql);
                    $consulta->execute([':busqueda' => '%' . $valorBusqueda . '%']);
                    $filas = $consulta->fetchAll(PDO::FETCH_ASSOC);

                    if ($filas) {
                        $resultados[] = [
                            'tabla' => $columna['schema_name'] . '.' . $columna['table_name'],
                            'columna' => $columna['column_name'],
                            'filas' => $filas,
                        ];
                    }
                } catch (Throwable $e) {
                    // Continúa con las demás tablas si una consulta falla.
                    error_log($e->__toString());
                }
            }
        } catch (Throwable $e) {
            error_log($e->__toString());
            $error = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Ocurrió un error al realizar la búsqueda.';
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Buscar texto en la base de datos</title>
</head>
<body>
    <h1>Buscar texto en tablas SQL Server</h1>

    <?php if ($error): ?>
        <p role="alert"><?= escapar($error) ?></p>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="csrf" value="<?= escapar($_SESSION['csrf']) ?>">
        <label for="busqueda">Texto a buscar:</label>
        <input id="busqueda" name="busqueda" maxlength="100"
               value="<?= escapar($valorBusqueda) ?>" required>
        <button type="submit">Buscar</button>
    </form>

    <?php if ($valorBusqueda !== '' && !$error): ?>
        <?php if (!$resultados): ?>
            <p>No se encontraron coincidencias.</p>
        <?php else: ?>
            <?php foreach ($resultados as $resultado): ?>
                <h2><?= escapar($resultado['tabla']) ?> — <?= escapar($resultado['columna']) ?></h2>
                <table border="1" cellpadding="6">
                    <thead>
                        <tr>
                            <?php foreach (array_keys($resultado['filas'][0]) as $nombreColumna): ?>
                                <th><?= escapar((string)$nombreColumna) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($resultado['filas'] as $fila): ?>
                            <tr>
                                <?php foreach ($fila as $valor): ?>
                                    <td><?= escapar((string)$valor) ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endforeach; ?>
        <?php endif; ?>
    <?php endif; ?>
</body>
</html>
