# SCRUM-246-E3 · Pruebas de concurrencia MySQL

La ejecución de la instancia temporal y de `migrate:fresh` requiere autorización explícita. Usar una imagen local `mysql:8.4` con almacenamiento efímero y publicación sólo en loopback. El runner PHP debe tener `pdo_mysql`, `pcntl` y GD. Puede compartir el namespace de red del MySQL temporal y conectar a `127.0.0.1:3306`. Usar una copia del código con almacenamiento y cachés de Laravel independientes, correo simulado e IA deshabilitada.

Crear `scrum246_e3_testing` y un usuario sintético con permisos sobre esa base, lectura de `performance_schema` y privilegio `PROCESS` en la instancia temporal. Antes de migrar, verificar el ID y los montajes del contenedor, el puerto, el UUID del servidor, la versión 8.4, la base y el aislamiento `REPEATABLE READ`. Pasar al runner `SCRUM243_ISOLATED_MYSQL=1` y `SCRUM_MYSQL_SERVER_UUID` con el UUID obtenido dentro del contenedor controlado. Configurar explícitamente `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, el puerto y las credenciales sintéticas. Mantener `DB_URL` y `DB_SOCKET` vacíos. El arnés vuelve a comprobar la identidad y el aislamiento antes de cada `migrate:fresh`.

Ejecutar secuencialmente desde el runner:

```sh
vendor/bin/pest tests/Support/ExperienceRevisionMySqlConcurrencyTest.php --filter '^.*E3 ' --fail-on-skipped
vendor/bin/pest tests/Support/ExperienceRevisionMySqlConcurrencyTest.php --filter '^(?!.*E3 )' --fail-on-skipped
```

Las líneas `E3` identifican las sesiones de las carreras, los bloqueos de InnoDB y la conexión nueva de verificación. Conservar las salidas y detener la instancia temporal al terminar. Usar un directorio protegido para el entorno y las evidencias. Los archivos de credenciales quedan fuera del repositorio.
