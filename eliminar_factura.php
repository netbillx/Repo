<?php
declare(strict_types=1);

session_start();

if (!isset($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$tablas = [
    'notascobro' => ['tabla' => 'notascobro', 'clave' => 'notnro'],
    'recibos' => ['tabla' => 'recibos', 'clave' => 'Numero_Recibo'],
];

$error = null;
$mensaje = null;
$resultados = [];
$busqueda = trim((string)($_POST['busqueda'] ?? $_GET['q'] ?? ''));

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

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar'])) {
        if (!isset($_POST['csrf']) || !hash_equals($_SESSION['csrf'], (string)$_POST['csrf'])) {
            throw new RuntimeException('La sesión del formulario no es válida. Recarga la página.');
        }

        if ($busqueda === '' || !preg_match('/^\d{1,40}$/', $busqueda)) {
            throw new RuntimeException('Escribe un número de control válido antes de eliminar.');
        }

        $pdo->beginTransaction();
        $eliminados = [];

        foreach ($tablas as $nombre => $config) {
            $seleccionados = $_POST[$nombre] ?? [];

            if (!is_array($seleccionados) || count($seleccionados) === 0) {
                $eliminados[$nombre] = 0;
                continue;
            }

            $idsSolicitados = [];
            foreach ($seleccionados as $id) {
                $id = (string)$id;
                if (preg_match('/^\d{1,18}$/', $id)) {
                    $idsSolicitados[$id] = $id;
                }
            }

            if (!$idsSolicitados) {
                $eliminados[$nombre] = 0;
                continue;
            }

            $sqlVerificar = sprintf(
                'SELECT TOP (100) [%s]
                 FROM [dbo].[%s]
                 WHERE CAST([nrocontrolimp] AS NVARCHAR(255)) LIKE :needle
                 ORDER BY [%s]',
                $config['clave'],
                $config['tabla'],
                $config['clave']
            );

            $verificar = $pdo->prepare($sqlVerificar);
            $verificar->execute([':needle' => '%' . $busqueda . '%']);
            $idsVisibles = array_map('strval', $verificar->fetchAll(PDO::FETCH_COLUMN));

            $idsAEliminar = array_values(array_intersect(
                array_keys($idsSolicitados),
                $idsVisibles
            ));

            if (!$idsAEliminar) {
                $eliminados[$nombre] = 0;
                continue;
            }

            $marcadores = [];
            $parametros = [':needle' => '%' . $busqueda . '%'];

            foreach ($idsAEliminar as $i => $id) {
                $marcador = ':id' . $i;
                $marcadores[] = $marcador;
                $parametros[$marcador] = $id;
            }

            $sqlEliminar = sprintf(
                'DELETE FROM [dbo].[%s]
                 WHERE [%s] IN (%s)
                   AND CAST([nrocontrolimp] AS NVARCHAR(255)) LIKE :needle',
                $config['tabla'],
                $config['clave'],
                implode(', ', $marcadores)
            );

            $eliminar = $pdo->prepare($sqlEliminar);
            $eliminar->execute($parametros);
            $eliminados[$nombre] = $eliminar->rowCount();
        }

        $pdo->commit();
        $mensaje = sprintf(
            'Eliminación completada: %d registro(s) de notascobro y %d de recibos.',
            $eliminados['notascobro'] ?? 0,
            $eliminados['recibos'] ?? 0
        );
    }

    if ($busqueda !== '') {
        if (!preg_match('/^\d{1,40}$/', $busqueda)) {
            throw new RuntimeException('La búsqueda debe contener solo dígitos.');
        }

        foreach ($tablas as $nombre => $config) {
            $sql = sprintf(
                'SELECT TOP (100) [%s] AS [id],
                        CAST([nrocontrolimp] AS NVARCHAR(255)) AS [control]
                 FROM [dbo].[%s]
                 WHERE CAST([nrocontrolimp] AS NVARCHAR(255)) LIKE :needle
                 ORDER BY [%s]',
                $config['clave'],
                $config['tabla'],
                $config['clave']
            );

            $consulta = $pdo->prepare($sql);
            $consulta->execute([':needle' => '%' . $busqueda . '%']);
            $resultados[$nombre] = $consulta->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->__toString());
    $error = $e instanceof RuntimeException
        ? $e->getMessage()
        : 'Ocurrió un error. Revisa el log del servidor o la conexión a la base de datos.';
}

function escapar(string $valor): string
{
    return htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Buscar factura anulada</title>
</head>
<body>
    <h1>Buscar factura anulada</h1>

    <?php if ($error): ?>
        <p role="alert"><?= escapar($error) ?></p>
    <?php endif; ?>

    <?php if ($mensaje): ?>
        <p><?= escapar($mensaje) ?></p>
    <?php endif; ?>

    <form method="get">
        <label for="q">Número de control:</label>
        <input id="q" name="q" inputmode="numeric"
               value="<?= escapar($busqueda) ?>" required>
        <button type="submit">Buscar</button>
    </form>

    <?php if ($busqueda !== '' && $resultados): ?>
        <form method="post" onsubmit="return confirm('¿Confirmas eliminar únicamente los registros seleccionados?');">
            <input type="hidden" name="csrf" value="<?= escapar($_SESSION['csrf']) ?>">
            <input type="hidden" name="busqueda" value="<?= escapar($busqueda) ?>">

            <?php foreach (['notascobro' => 'Notas de cobro', 'recibos' => 'Recibos'] as $nombre => $titulo): ?>
                <h2><?= escapar($titulo) ?></h2>

                <?php if (empty($resultados[$nombre])): ?>
                    <p>No se encontraron coincidencias.</p>
                <?php else: ?>
                    <table border="1" cellpadding="6">
                        <thead>
                            <tr>
                                <th>Seleccionar</th>
                                <th>ID</th>
                                <th>Número de control</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($resultados[$nombre] as $fila): ?>
                                <tr>
                                    <td>
                                        <input type="checkbox"
                                               name="<?= escapar($nombre) ?>[]"
                                               value="<?= escapar((string)$fila['id']) ?>">
                                    </td>
                                    <td><?= escapar((string)$fila['id']) ?></td>
                                    <td><?= escapar((string)$fila['control']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            <?php endforeach; ?>

            <p><button type="submit" name="eliminar" value="1">Eliminar seleccionados</button></p>
        </form>
    <?php endif; ?>
</body>
</html>

