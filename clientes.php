<?php
/* Compatible con PHP 5.6.30. */
$zonaHoraria = getenv('APP_TIMEZONE');
if ($zonaHoraria === false || $zonaHoraria === '') {
    $zonaHoraria = 'America/Bogota';
}
date_default_timezone_set($zonaHoraria);

session_start();

function crearTokenCsrf()
{
    $fuerte = false;
    $bytes = openssl_random_pseudo_bytes(32, $fuerte);
    if ($bytes === false || !$fuerte) {
        throw new RuntimeException('No se pudo generar un token seguro.');
    }
    return bin2hex($bytes);
}

function escapar($valor)
{
    if ($valor instanceof DateTimeInterface) {
        $valor = $valor->format('Y-m-d H:i:s');
    } elseif (is_object($valor) && !method_exists($valor, '__toString')) {
        $valor = '[valor no imprimible]';
    }
    return htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if (!isset($_SESSION['csrf'])) {
    try {
        $_SESSION['csrf'] = crearTokenCsrf();
    } catch (Exception $e) {
        error_log($e->getMessage());
        die('No se pudo iniciar el formulario de forma segura.');
    }
}

$valorBusqueda = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
$estadoFiltro = isset($_GET['estado']) ? trim((string)$_GET['estado']) : '';

if ($estadoFiltro !== '' && $estadoFiltro !== 'Activo' && $estadoFiltro !== 'Inactivo') {
    $estadoFiltro = '';
}

$error = null;
$clientes = array();

if ($valorBusqueda !== '' && function_exists('mb_strlen') && mb_strlen($valorBusqueda, 'UTF-8') > 100) {
    $error = 'La búsqueda no puede superar 100 caracteres.';
} elseif ($valorBusqueda !== '' && !function_exists('mb_strlen')) {
    $error = 'La extensión mbstring de PHP debe estar habilitada.';
} else {
    require_once __DIR__ . '/conexion.php';

    $sql = "
        SELECT
            Num_Cliente,
            LTRIM(RTRIM(razonsocial)) AS razonsocial,
            LTRIM(RTRIM(txtsector)) AS txtsector,
            LTRIM(RTRIM(txtciudad)) AS txtciudad,
            Estado_Cliente,
            Estado_Cliente_Internet
        FROM dbo.clientes
        WHERE 1 = 1
    ";

    $parametros = array();

    if ($valorBusqueda !== '') {
        $sql .= "
            AND (
                CAST(Num_Cliente AS NVARCHAR(100)) LIKE ?
                OR razonsocial LIKE ?
                OR txtsector LIKE ?
                OR txtciudad LIKE ?
            )
        ";
        $termino = '%' . $valorBusqueda . '%';
        $parametros[] = $termino;
        $parametros[] = $termino;
        $parametros[] = $termino;
        $parametros[] = $termino;
    }

    if ($estadoFiltro !== '') {
        $sql .= ' AND Estado_Cliente = ?';
        $parametros[] = $estadoFiltro;
    }

    $sql .= "
        ORDER BY
            CASE WHEN TRY_CONVERT(BIGINT, LTRIM(RTRIM(CAST(Num_Cliente AS NVARCHAR(100))))) IS NULL THEN 1 ELSE 0 END ASC,
            TRY_CONVERT(BIGINT, LTRIM(RTRIM(CAST(Num_Cliente AS NVARCHAR(100))))) ASC,
            Num_Cliente ASC
    ";

    $consulta = sqlsrv_query($conn, $sql, $parametros);
    if ($consulta === false) {
        error_log(print_r(sqlsrv_errors(), true));
        $error = 'Ocurrió un error al consultar los clientes.';
    } else {
        while ($fila = sqlsrv_fetch_array($consulta, SQLSRV_FETCH_ASSOC)) {
            $clientes[] = $fila;
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Listado de clientes</title>
</head>
<body>
    <h1>Listado de clientes</h1>

    <?php if ($error): ?>
        <p role="alert"><?= escapar($error) ?></p>
    <?php endif; ?>

    <form method="get">
        <label for="q">Buscar:</label>
        <input id="q" name="q" type="search" maxlength="100"
               value="<?= escapar($valorBusqueda) ?>"
               placeholder="Número, razón social, sector o ciudad">

        <label for="estado">Estado:</label>
        <select id="estado" name="estado">
            <option value=""<?= $estadoFiltro === '' ? ' selected' : '' ?>>Todos</option>
            <option value="Activo"<?= $estadoFiltro === 'Activo' ? ' selected' : '' ?>>Activos</option>
            <option value="Inactivo"<?= $estadoFiltro === 'Inactivo' ? ' selected' : '' ?>>Inactivos</option>
        </select>

        <button type="submit">Filtrar</button>
        <a href="clientes.php">Limpiar</a>
    </form>

    <p>Clientes encontrados: <?= count($clientes) ?></p>

    <table border="1" cellpadding="6" cellspacing="0">
        <thead>
            <tr>
                <th>Número</th>
                <th>Razón social</th>
                <th>Sector</th>
                <th>Ciudad</th>
                <th>Estado</th>
                <th>Estado Internet</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($clientes as $cliente): ?>
                <tr>
                    <td><?= escapar($cliente['Num_Cliente']) ?></td>
                    <td><?= escapar($cliente['razonsocial']) ?></td>
                    <td><?= escapar($cliente['txtsector']) ?></td>
                    <td><?= escapar($cliente['txtciudad']) ?></td>
                    <td><?= escapar($cliente['Estado_Cliente']) ?></td>
                    <td><?= escapar($cliente['Estado_Cliente_Internet']) ?></td>
                </tr>
            <?php endforeach; ?>

            <?php if (count($clientes) === 0): ?>
                <tr>
                    <td colspan="6"><?= $error ? 'Sin resultados disponibles.' : 'No se encontraron clientes.' ?></td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</body>
</html>
