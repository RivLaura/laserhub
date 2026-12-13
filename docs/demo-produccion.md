# Experiencias de demostración en producción

El comando `demo:cargar-experiencias` publica en el sitio las 13 experiencias de demostración que están aprobadas. Sirve para que el sitio y el asistente tengan contenido desde el primer día. Las fichas indican que son casos ficticios del TIF y que las imágenes son simulaciones.

## Qué carga

- Las 13 experiencias aprobadas del conjunto de demostración, con sus fotos, parámetros y la aprobación del moderador. Quedan afuera los borradores, pendientes, rechazadas, modificadas y borradas.
- Las 4 máquinas y los 3 programas que usan esas fichas (xTool, OMTech, Raycus, equipo UV didáctico; LightBurn, LaserGRBL, EzCad2). Si ya existen, se conservan.
- Las cuentas de Lucía Benítez y Martín Aguirre como autoras, con el correo verificado y una contraseña aleatoria de 64 caracteres que nadie conoce. Sus correos terminan en `.test`, así que no reciben mensajes y no se puede entrar con ellas.
- El moderador que figura en las aprobaciones es el administrador cuyo correo se indica al ejecutar el comando.

Es idempotente: si una ficha ya existe, no se repite.

## Cómo ejecutarlo

Requisitos: haber corrido las migraciones y `php artisan db:seed --force` (crea roles y catálogos), y tener un administrador con el correo verificado.

1. En el `.env` del servidor poné `DEMO_CONTENT_ENABLED=true` y ejecutá `php artisan config:clear`.
2. Ejecutá `php artisan demo:cargar-experiencias 'correo-del-administrador@dominio.com'`.
3. Volvé `DEMO_CONTENT_ENABLED` a `false` (o borrá la línea) y ejecutá `php artisan config:cache`.
4. Si usás recuperación por vectores, generá los embeddings con `php artisan ai:embeddings:generate`. La carga no los genera, para no depender del proveedor de IA durante el alta.

Las imágenes salen de `database/seeders/images`, que viaja con el repositorio.
