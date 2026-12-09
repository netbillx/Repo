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

function formatoMoneda($valor)
{
    if (!is_numeric($valor)) {
        $valor = 0;
    }
    return number_format((float)$valor, 2, '.', ',');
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

$sectoresSeleccionados = array();
if (isset($_GET['sector']) && is_array($_GET['sector'])) {
    foreach ($_GET['sector'] as $sectorSeleccionado) {
        $sectorSeleccionado = trim((string)$sectorSeleccionado);
        if ($sectorSeleccionado !== '' && mb_strlen($sectorSeleccionado, 'UTF-8') <= 100) {
            $sectoresSeleccionados[$sectorSeleccionado] = $sectorSeleccionado;
        }
    }
}

if ($estadoFiltro !== '' && $estadoFiltro !== 'Activo' && $estadoFiltro !== 'Inactivo') {
    $estadoFiltro = '';
}

$error = null;
$clientes = array();
$sectores = array();
$totalDeuda = 0;

if ($valorBusqueda !== '' && mb_strlen($valorBusqueda, 'UTF-8') > 100) {
    $error = 'La búsqueda no puede superar 100 caracteres.';
} elseif (!function_exists('sqlsrv_query')) {
    error_log('La extensión SQLSRV no está disponible.');
    $error = 'La extensión SQLSRV no está disponible en el servidor.';
} else {
    require_once __DIR__ . '/conexion.php';

    $consultaSectores = sqlsrv_query(
        $conn,
        "SELECT DISTINCT LTRIM(RTRIM(txtsector)) AS sector
         FROM dbo.clientes
         WHERE txtsector IS NOT NULL AND LTRIM(RTRIM(txtsector)) <> ''
         ORDER BY LTRIM(RTRIM(txtsector)) ASC"
    );

    if ($consultaSectores !== false) {
        while ($filaSector = sqlsrv_fetch_array($consultaSectores, SQLSRV_FETCH_ASSOC)) {
            $sectores[] = $filaSector['sector'];
        }
        sqlsrv_free_stmt($consultaSectores);
    }

    $sql = "
        SELECT
            c.Num_Cliente,
            LTRIM(RTRIM(c.razonsocial)) AS razonsocial,
            LTRIM(RTRIM(c.txtsector)) AS txtsector,
            LTRIM(RTRIM(c.txtciudad)) AS txtciudad,
            c.Estado_Cliente,
            c.Estado_Cliente_Internet,
            ISNULL(d.Deuda, 0) AS Deuda
        FROM dbo.clientes AS c
        OUTER APPLY (
            SELECT ROUND(SUM(n.notsaldo), 2) AS Deuda
            FROM dbo.notasmensuales AS n
            WHERE n.Num_Cliente = c.Num_Cliente
              AND ISNULL(n.notsaldo, 0) > 0.01
              AND (n.notanulada IS NULL OR n.notanulada = 0)
        ) AS d
        WHERE 1 = 1
    ";

    $parametros = array();

    if ($valorBusqueda !== '') {
        $sql .= "
            AND (
                CAST(c.Num_Cliente AS NVARCHAR(100)) LIKE ?
                OR c.razonsocial LIKE ?
                OR c.txtsector LIKE ?
                OR c.txtciudad LIKE ?
            )
        ";
        $termino = '%' . $valorBusqueda . '%';
        $parametros[] = array($termino, SQLSRV_PARAM_IN, SQLSRV_PHPTYPE_STRING('UTF-8'), SQLSRV_SQLTYPE_NVARCHAR('max'));
        $parametros[] = array($termino, SQLSRV_PARAM_IN, SQLSRV_PHPTYPE_STRING('UTF-8'), SQLSRV_SQLTYPE_NVARCHAR('max'));
        $parametros[] = array($termino, SQLSRV_PARAM_IN, SQLSRV_PHPTYPE_STRING('UTF-8'), SQLSRV_SQLTYPE_NVARCHAR('max'));
        $parametros[] = array($termino, SQLSRV_PARAM_IN, SQLSRV_PHPTYPE_STRING('UTF-8'), SQLSRV_SQLTYPE_NVARCHAR('max'));
    }

    if ($estadoFiltro !== '') {
        $sql .= ' AND c.Estado_Cliente = ?';
        $parametros[] = array($estadoFiltro, SQLSRV_PARAM_IN, SQLSRV_PHPTYPE_STRING('UTF-8'), SQLSRV_SQLTYPE_NVARCHAR('max'));
    }

    if (count($sectoresSeleccionados) > 0) {
        $marcadores = array();
        foreach ($sectoresSeleccionados as $sectorSeleccionado) {
            $marcadores[] = '?';
            $parametros[] = array($sectorSeleccionado, SQLSRV_PARAM_IN, SQLSRV_PHPTYPE_STRING('UTF-8'), SQLSRV_SQLTYPE_NVARCHAR('max'));
        }
        $sql .= ' AND LTRIM(RTRIM(c.txtsector)) IN (' . implode(', ', $marcadores) . ')';
    }

    $sql .= "
        ORDER BY
            CASE WHEN ISNUMERIC(LTRIM(RTRIM(CAST(c.Num_Cliente AS NVARCHAR(100))))) = 1 THEN 0 ELSE 1 END ASC,
            CASE WHEN ISNUMERIC(LTRIM(RTRIM(CAST(c.Num_Cliente AS NVARCHAR(100))))) = 1
                 THEN CONVERT(BIGINT, LTRIM(RTRIM(CAST(c.Num_Cliente AS NVARCHAR(100))))) ELSE 0 END ASC,
            c.Num_Cliente ASC
    ";

    $consulta = sqlsrv_query($conn, $sql, $parametros);
    if ($consulta === false) {
        $errores = sqlsrv_errors();
        error_log('Error SQL al consultar clientes y deudas: ' . print_r($errores, true));
        $error = 'Ocurrió un error al consultar los clientes.';
    } else {
        while ($fila = sqlsrv_fetch_array($consulta, SQLSRV_FETCH_ASSOC)) {
            $clientes[] = $fila;
            $totalDeuda += isset($fila['Deuda']) ? (float)$fila['Deuda'] : 0;
        }
        sqlsrv_free_stmt($consulta);
        $totalDeuda = round($totalDeuda, 2);
    }
}

if (isset($_GET['exportar']) && $_GET['exportar'] === 'excel' && !$error) {
    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="clientes.xls"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');

    echo "\xEF\xBB\xBF";
    echo '<!doctype html><html><head><meta charset="UTF-8"></head><body>';
    echo '<table border="1"><thead><tr>';
    echo '<th>Número</th><th>Razón social</th><th>Sector</th><th>Ciudad</th><th>Estado</th><th>Estado Internet</th><th>Deuda</th>';
    echo '</tr></thead><tbody>';

    foreach ($clientes as $cliente) {
        echo '<tr>';
        echo '<td>' . escapar($cliente['Num_Cliente']) . '</td>';
        echo '<td>' . escapar($cliente['razonsocial']) . '</td>';
        echo '<td>' . escapar($cliente['txtsector']) . '</td>';
        echo '<td>' . escapar($cliente['txtciudad']) . '</td>';
        echo '<td>' . escapar($cliente['Estado_Cliente']) . '</td>';
        echo '<td>' . escapar($cliente['Estado_Cliente_Internet']) . '</td>';
        echo '<td>' . escapar(formatoMoneda(isset($cliente['Deuda']) ? $cliente['Deuda'] : 0)) . '</td>';
        echo '</tr>';
    }

    echo '</tbody><tfoot><tr><th colspan="6">Total deuda según filtros</th><th>' . escapar(formatoMoneda($totalDeuda)) . '</th></tr></tfoot></table></body></html>';
    exit;
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Listado de clientes</title>
    <style>
        .filtros-sectores {
            display: grid;
            grid-template-columns: repeat(4, minmax(180px, 1fr));
            gap: 6px 12px;
            max-height: 220px;
            overflow-y: auto;
            border: 1px solid #ccc;
            padding: 10px;
        }
        .filtros-sectores label {
            white-space: normal;
        }
        .seleccionar-todos {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
        }
        @media (max-width: 900px) {
            .filtros-sectores { grid-template-columns: repeat(2, minmax(160px, 1fr)); }
        }
        @media (max-width: 500px) {
            .filtros-sectores { grid-template-columns: 1fr; }
        }
    </style>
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

        <fieldset>
            <legend>Sector:</legend>
            <label class="seleccionar-todos">
                <input type="checkbox" id="seleccionar-todos">
                Seleccionar todas las zonas
            </label>
            <div class="filtros-sectores">
                <?php foreach ($sectores as $sector): ?>
                    <label>
                        <input type="checkbox" class="sector-checkbox" name="sector[]" value="<?= escapar($sector) ?>"
                               <?= isset($sectoresSeleccionados[$sector]) ? ' checked' : '' ?>>
                        <?= escapar($sector) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <button type="submit">Filtrar</button>
        <button type="submit" name="exportar" value="excel">Exportar a Excel (.xls)</button>
        <a href="clientes.php">Limpiar</a>
    </form>

    <p>Clientes encontrados: <?= count($clientes) ?></p>
    <p><strong>Total deuda según filtros: <?= escapar(formatoMoneda($totalDeuda)) ?></strong></p>

    <table border="1" cellpadding="6" cellspacing="0">
        <thead>
            <tr>
                <th>Número</th>
                <th>Razón social</th>
                <th>Sector</th>
                <th>Ciudad</th>
                <th>Estado</th>
                <th>Estado Internet</th>
                <th>Deuda</th>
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
                    <td><?= escapar(formatoMoneda(isset($cliente['Deuda']) ? $cliente['Deuda'] : 0)) ?></td>
                </tr>
            <?php endforeach; ?>

            <?php if (count($clientes) === 0): ?>
                <tr>
                    <td colspan="7"><?= $error ? 'Sin resultados disponibles.' : 'No se encontraron clientes.' ?></td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <script>
        (function () {
            var seleccionarTodos = document.getElementById('seleccionar-todos');
            var sectores = document.querySelectorAll('.sector-checkbox');

            function actualizarSeleccionTodos() {
                var marcados = 0;
                for (var i = 0; i < sectores.length; i++) {
                    if (sectores[i].checked) {
                        marcados++;
                    }
                }
                seleccionarTodos.checked = (marcados === sectores.length && sectores.length > 0);
                seleccionarTodos.indeterminate = (marcados > 0 && marcados < sectores.length);
            }

            seleccionarTodos.addEventListener('change', function () {
                for (var i = 0; i < sectores.length; i++) {
                    sectores[i].checked = seleccionarTodos.checked;
                }
                seleccionarTodos.indeterminate = false;
            });

            for (var i = 0; i < sectores.length; i++) {
                sectores[i].addEventListener('change', actualizarSeleccionTodos);
            }

            actualizarSeleccionTodos();
        }());
    </script>
</body>
</html>
