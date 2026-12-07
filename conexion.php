<?php
/*
 * Conexion SQL Server compatible con PHP 5.6.
 * Requiere la extension SQLSRV para PHP 5.6, x86, Thread Safe, VC11.
 * Configure las variables DB_SERVER, DB_NAME, DB_USER y DB_PASSWORD
 * en el entorno de Apache. No guarde credenciales en este archivo.
 */

$serverName = getenv('DB_SERVER');
$database = getenv('DB_NAME');
$username = getenv('DB_USER');
$password = getenv('DB_PASSWORD');

if ($serverName === false || $serverName === '' ||
    $database === false || $database === '' ||
    $username === false || $username === '' ||
    $password === false || $password === '') {
    error_log('Faltan variables de entorno DB_SERVER, DB_NAME, DB_USER o DB_PASSWORD.');
    die('No se pudo conectar a la base de datos. Revise la configuracion del servidor.');
}

$connectionOptions = array(
    'Database' => $database,
    'UID' => $username,
    'PWD' => $password,
    'CharacterSet' => 'UTF-8'
);

$conn = sqlsrv_connect($serverName, $connectionOptions);

if ($conn === false) {
    error_log(print_r(sqlsrv_errors(), true));
    die('No se pudo conectar a la base de datos. Revise el log del servidor.');
}
?>
