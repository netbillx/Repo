# Repo

Aplicación PHP para buscar texto en SQL Server y consultar/eliminar registros de facturas.

## Compatibilidad

El código PHP está escrito para **PHP 5.6.30**. Esa versión de PHP está fuera de soporte y ya no recibe actualizaciones de seguridad; úsala solo si no puedes actualizar el entorno y limita el acceso a la aplicación. La recomendación es migrar a una versión de PHP aún mantenida.

## Requisitos para AppServ en Windows

- PHP 5.6.30 de 32 bits, Thread Safe, compilado con VC11 (según el entorno indicado).
- La extensión `sqlsrv` correspondiente exactamente a esa versión de PHP, arquitectura x86, Thread Safe y VC11, habilitada en el `php.ini` que carga Apache. El controlador SQLSRV/PDO_SQLSRV debe coincidir con la versión de PHP; estos scripts usan `sqlsrv`.
- `openssl` habilitada para generar tokens CSRF seguros y `mbstring` para contar caracteres correctamente en `buscar_texto.php`.
- Acceso de red a SQL Server y credenciales con permisos mínimos necesarios.

Después de configurar `php.ini`, reinicia Apache y comprueba desde `phpinfo()` que aparezcan `sqlsrv`, `openssl` y `mbstring`. No basta con que una extensión aparezca en la salida de `php -m` de la consola: Apache debe cargarla también.

## Configuración de conexión

Define estas variables en el entorno del proceso de Apache; no guardes contraseñas en los archivos PHP:

- `DB_SERVER`: host/instancia de SQL Server.
- `DB_NAME`: base de datos.
- `DB_USER`: usuario de SQL Server.
- `DB_PASSWORD`: contraseña.

La aplicación las lee en `conexion.php` y abre la conexión usando la extensión `sqlsrv`.

## Archivos

- `buscar_texto.php`: busca una cadena en las columnas de texto de las tablas de usuario. La búsqueda puede generar consultas en muchas tablas; restringe su acceso y úsala con cuidado en bases grandes.
- `eliminar_factura.php`: busca por número de control y permite eliminar solo registros seleccionados de `dbo.notascobro` y `dbo.recibos`. Verifica primero en un entorno de pruebas y conserva respaldos.
- `buscar_texto_todas_tablas.sql`: consulta SQL Server independiente de PHP.
