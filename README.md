# Comunidad Láser

Plataforma colaborativa para compartir experiencias de grabado láser y consultar conocimiento técnico validado, con asistencia de Inteligencia Artificial.

## Tecnologías principales

- Laravel 13
- Livewire
- Blade
- Flux UI
- Tailwind CSS
- MySQL
- Spatie Laravel Permission
- Pest
- Docker
- Laravel Sail

## Estrategia de ramas

El proyecto utiliza la siguiente estrategia de trabajo:

- `main`: contiene únicamente versiones estables del proyecto.
- `develop`: rama de integración donde se incorporan las tareas terminadas.
- Las ramas de trabajo se crean a partir de `develop`.
- Cada rama utiliza, preferentemente, el nombre generado por Jira para mantener la trazabilidad entre código y tareas.

No se realizan desarrollos directamente sobre `main`.

## Flujo de trabajo

Antes de comenzar una nueva tarea:

```bash
git checkout develop
git pull origin develop
```

Luego se crea o descarga la rama correspondiente a la tarea de Jira.

Cada integrante trabaja únicamente en su rama.

Cuando la tarea está terminada:

1. Se realizan las validaciones correspondientes.
2. Se sube la rama al repositorio remoto.
3. Se crea un Pull Request hacia `develop`.
4. Los cambios se revisan antes de realizar el merge.
5. La rama `develop` se utiliza para integrar y probar el trabajo del equipo.

Cuando el proyecto se encuentra estable y listo para una entrega, se realiza un Pull Request desde `develop` hacia `main`.

## Convención de commits

Los mensajes de commit deben incluir la clave de la tarea de Jira.

Formato:

```text
SCRUM-XX: descripción breve del cambio
```

Ejemplos:

```text
SCRUM-12: definir entidades del modelo conceptual
SCRUM-18: preparar estructura inicial del proyecto
SCRUM-45: implementar registro de usuarios
```

## Versionado y releases

El proyecto usa [Versionado Semántico](https://semver.org/lang/es/) (`MAJOR.MINOR.PATCH`) y registra los cambios en [CHANGELOG.md](CHANGELOG.md).

Para publicar una versión nueva:

1. Mientras se trabaja, cada PR hacia `develop` agrega una línea en la sección `[Sin publicar]` del changelog.
2. Al cerrar la versión, renombrar `[Sin publicar]` a `[X.Y.Z] - AAAA-MM-DD` (y abrir una sección `[Sin publicar]` vacía).
3. Abrir un Pull Request desde `develop` hacia `main` y fusionarlo con **merge commit** (no squash), para conservar el historial.
4. Etiquetar el commit de `main` y subir la etiqueta:

```bash
git checkout main
git pull origin main
git tag -a vX.Y.Z -m "vX.Y.Z"
git push origin vX.Y.Z
```

El workflow `release.yml` crea automáticamente la release de GitHub con las notas de esa versión tomadas del changelog.

---

# Entorno de desarrollo con Docker

El proyecto Comunidad Láser utiliza Docker mediante Laravel Sail para mantener un entorno de desarrollo uniforme y reproducible entre los integrantes del equipo.

La configuración actual utiliza:

- PHP 8.4
- MySQL 8.4
- Laravel Sail
- Docker

Laravel Sail puede utilizarse tanto en Linux como en Windows.

En Windows se ejecutará mediante WSL 2, mientras que en Linux Mint podrá utilizarse directamente desde el sistema operativo.

## Requisitos previos

Los requisitos dependen del sistema operativo utilizado por cada integrante.

### Windows

En Windows se deberá contar con:

- Git
- WSL 2
- Ubuntu 24.04 LTS dentro de WSL
- Docker Desktop
- Integración de Docker Desktop con Ubuntu 24.04 habilitada

Para verificar WSL:

```powershell
wsl -l -v
```

La distribución deberá aparecer utilizando WSL versión 2.

Ejemplo:

```text
NAME            STATE      VERSION
Ubuntu-24.04    Running    2
```

Para verificar Docker desde Windows:

```powershell
docker --version
docker compose version
```

También deberá comprobarse que Docker se encuentre disponible dentro de Ubuntu:

```powershell
wsl -d Ubuntu-24.04 -- docker --version
```

Si Docker no se encuentra disponible dentro de Ubuntu, deberá habilitarse la integración desde Docker Desktop:

```text
Docker Desktop
→ Settings
→ Resources
→ WSL Integration
→ Ubuntu-24.04
```

Una vez habilitada la integración, aplicar los cambios y reiniciar Docker Desktop.

### Linux Mint

En Linux Mint no es necesario instalar WSL ni una distribución Ubuntu adicional.

Docker deberá encontrarse instalado y funcionando directamente en Linux.

Verificar Docker:

```bash
docker --version
```

Verificar Docker Compose:

```bash
docker compose version
```

También se recomienda comprobar que Docker pueda ejecutar contenedores correctamente:

```bash
docker run hello-world
```

Laravel Sail podrá ejecutarse directamente desde la terminal de Linux Mint.

> Nota: Linux Mint es una distribución derivada de Ubuntu. La instalación de Docker deberá realizarse teniendo en cuenta la versión de Linux Mint y la versión de Ubuntu sobre la cual está basada.

## Diferencia entre Windows y Linux

La diferencia principal se encuentra en la preparación del entorno.

En Windows:

```text
Windows
└── WSL 2
    └── Ubuntu 24.04
        └── Docker Desktop
            └── Laravel Sail
```

En Linux Mint:

```text
Linux Mint
└── Docker
    └── Laravel Sail
```

Una vez que Docker se encuentre funcionando, los comandos de Laravel Sail utilizados dentro del proyecto serán prácticamente los mismos para todos los integrantes.

---

# Preparación inicial del proyecto

## 1. Clonar el repositorio

Clonar el proyecto:

```bash
git clone https://github.com/RivLaura/comunidad-laser.git
```

Ingresar al directorio:

```bash
cd comunidad-laser
```

Como el desarrollo del equipo se integra en `develop`, cambiar a dicha rama:

```bash
git checkout develop
```

Actualizarla:

```bash
git pull origin develop
```

## 2. Crear el archivo de entorno

Crear `.env` utilizando `.env.example`:

```bash
cp .env.example .env
```

El archivo `.env` contiene la configuración local de cada integrante y no debe incorporarse al repositorio.

La configuración compartida se mantiene en `.env.example`.

## 3. Instalar las dependencias PHP

Para evitar depender de una versión de PHP o Composer instalada localmente, la instalación inicial de dependencias se realiza utilizando Docker.

Desde la raíz del proyecto ejecutar:

```bash
docker run --rm \
    -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" \
    -w /var/www/html \
    laravelsail/php84-composer:latest \
    composer install --ignore-platform-reqs
```

Este comando utiliza una imagen de Laravel Sail con PHP 8.4 y Composer.

Al finalizar se generará el directorio:

```text
vendor/
```

y quedará disponible Laravel Sail mediante:

```bash
./vendor/bin/sail
```

A partir de este momento se recomienda ejecutar PHP, Composer, Artisan y NPM mediante Laravel Sail.

---

# Iniciar el entorno Docker

Desde la raíz del proyecto ejecutar:

```bash
./vendor/bin/sail up -d
```

La primera ejecución puede demorar debido a que Docker deberá descargar o construir las imágenes necesarias.

Para comprobar el estado de los servicios:

```bash
./vendor/bin/sail ps
```

Los servicios principales deberán aparecer activos.

MySQL deberá alcanzar el estado:

```text
healthy
```

El asistente de IA puede usar Ollama como servicio opcional de Docker. Con la configuración por defecto no se levanta. Para activarlo, con o sin GPU NVIDIA, seguir la guía [Ollama en Docker](docs/ai/ollama-docker.md).
Para levantar, configurar y probar el asistente de IA completo, ver [docs/ai/README.md](docs/ai/README.md).

---

# Generar la clave de Laravel

Con los contenedores iniciados ejecutar:

```bash
./vendor/bin/sail artisan key:generate
```

Esto generará automáticamente el valor de:

```env
APP_KEY=
```

dentro del archivo `.env` local.

---

# Configuración de MySQL

La configuración utilizada por Laravel dentro del entorno Docker es:

```env
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=comunidad-laser
DB_USERNAME=sail
DB_PASSWORD=password
```

Laravel se comunica con el contenedor MySQL utilizando:

```text
mysql:3306
```

Para evitar conflictos con instalaciones locales de MySQL, el servicio Docker se publica hacia el sistema anfitrión mediante:

```env
FORWARD_DB_PORT=3307
```

Por lo tanto:

```text
Laravel → mysql:3306

Sistema anfitrión → localhost:3307
```

Es importante no cambiar:

```env
DB_PORT=3306
```

porque ese es el puerto utilizado internamente entre los contenedores.

Si el puerto `3307` también estuviera ocupado en una computadora particular, podrá modificarse únicamente `FORWARD_DB_PORT` en su archivo `.env`.

Por ejemplo:

```env
FORWARD_DB_PORT=3308
```

---

# Ejecutar las migraciones

Con los contenedores iniciados:

```bash
./vendor/bin/sail artisan migrate
```

Para verificar el estado de las migraciones:

```bash
./vendor/bin/sail artisan migrate:status
```

Las migraciones deberán aparecer con estado:

```text
Ran
```

---

# Inicialización de roles, permisos y catálogos funcionales

En una instalación nueva, ejecutá las migraciones y luego inicializá la aplicación:

```bash
./vendor/bin/sail artisan migrate
./vendor/bin/sail artisan db:seed
```

`DatabaseSeeder` ejecuta `RolePermissionSeeder` y `FunctionalCatalogSeeder`, en ese orden. El primero inicializa los roles `administrador` y `usuario` y sincroniza sus permisos. El segundo carga 13 materiales base, cuatro tipos de trabajo y cuatro tecnologías láser. La [provisión de cuentas administradoras (SCRUM-220)](docs/provision-administradores.md) se realiza por separado.

En una instalación existente, aplicá las migraciones normales y completá los catálogos faltantes con:

```bash
./vendor/bin/sail artisan db:seed --class=FunctionalCatalogSeeder
```

La carga funcional puede repetirse en cualquier entorno autorizado por el operador. Crea los valores faltantes activos y conserva los identificadores, atributos, estados, marcas de tiempo y asociaciones existentes. Las categorías se gestionan mediante las operaciones administrativas. Si corresponde actualizar los permisos, ejecutá `RolePermissionSeeder` por separado.

### Datos de demostración del TIF

En una base local dedicada a la demostración, con las migraciones aplicadas, ejecutá:

```bash
./vendor/bin/sail artisan db:seed --class=SampleDataSeeder --no-interaction
```

La carga inicializa los roles cuando faltan, reutiliza el catálogo funcional y prepara cuatro cuentas, cinco categorías y diecinueve experiencias. Los correos usan el dominio reservado `comunidad-laser.test`. Las imágenes son recreaciones generadas para el TIF y los valores técnicos son ficticios. Consultá la [procedencia de las imágenes](database/seeders/images/CREDITOS.md).

En tu `.env` privado podés establecer `DEMO_ADMIN_PASSWORD` para Valeria y `DEMO_USER_PASSWORD` para Lucía, Martín y Camila. Los valores configurados se guardan con hashing y nunca se imprimen. Si una variable se deja vacía, se genera una contraseña aleatoria para cada cuenta nueva de ese grupo y se muestra una sola vez. Después de editar el `.env`, ejecutá `./vendor/bin/sail artisan config:clear` si había configuración en caché. Estas variables se aplican al crear las cuentas. Para cambiar contraseñas de cuentas ya cargadas se requiere una actualización explícita.

Ejecutá la carga de forma serializada. Una repetición reconoce el conjunto por los títulos de la primera revisión y sus autores. Conserva los registros y las contraseñas. Una base con experiencias ajenas, una carga parcial o perfiles demo incompatibles se rechaza. La carga no genera embeddings. El asistente y la comunidad consultan las mismas trece experiencias publicables mediante el filtro vigente.

`AiExperienceSeeder` y `AiCatalogSeeder` se ejecutan exclusivamente en `testing` y se reservan para los [fixtures de IA](docs/ai/datos-de-prueba.md). Usá una base de testing aislada para esos fixtures.

---

# Dependencias del frontend

Instalar las dependencias JavaScript:

```bash
./vendor/bin/sail npm install
```

Para iniciar Vite durante el desarrollo:

```bash
./vendor/bin/sail npm run dev
```

Este proceso debe mantenerse ejecutándose mientras se trabaja con los recursos frontend.

Puede utilizarse una terminal adicional para ejecutar otros comandos de Laravel Sail.

---

# Acceso a la aplicación

Con los contenedores iniciados, la aplicación estará disponible en:

```text
http://localhost
```

El nombre configurado para la aplicación es:

```env
APP_NAME="Comunidad Laser"
```

Al contener espacios, el valor debe mantenerse entre comillas.

---

# Comandos habituales

## Iniciar los contenedores

```bash
./vendor/bin/sail up -d
```

## Consultar el estado

```bash
./vendor/bin/sail ps
```

## Detener los contenedores

```bash
./vendor/bin/sail down
```

## Ejecutar comandos Artisan

```bash
./vendor/bin/sail artisan <comando>
```

Ejemplo:

```bash
./vendor/bin/sail artisan migrate
```

## Ejecutar Composer

```bash
./vendor/bin/sail composer <comando>
```

Ejemplo:

```bash
./vendor/bin/sail composer install
```

## Ejecutar NPM

```bash
./vendor/bin/sail npm <comando>
```

Ejemplo:

```bash
./vendor/bin/sail npm run dev
```

## Abrir Laravel Tinker

```bash
./vendor/bin/sail artisan tinker
```

---

# Solución de problemas frecuentes

## Docker no está disponible dentro de Ubuntu en Windows

Comprobar:

```powershell
wsl -d Ubuntu-24.04 -- docker --version
```

Si Docker no responde, revisar:

```text
Docker Desktop
→ Settings
→ Resources
→ WSL Integration
```

y habilitar `Ubuntu-24.04`.

## El puerto 3306 ya está ocupado

No cambiar:

```env
DB_PORT=3306
```

Utilizar otro puerto del sistema anfitrión mediante:

```env
FORWARD_DB_PORT=3307
```

Luego reiniciar los contenedores:

```bash
./vendor/bin/sail down
./vendor/bin/sail up -d
```

## Se modificaron variables de configuración

Si se realiza algún cambio relevante en `.env`, limpiar la configuración de Laravel:

```bash
./vendor/bin/sail artisan config:clear
```

También puede limpiarse la caché:

```bash
./vendor/bin/sail artisan cache:clear
```

## Verificar los logs de Laravel

```bash
./vendor/bin/sail logs laravel.test
```

También pueden consultarse los logs propios de Laravel:

```bash
tail -n 100 storage/logs/laravel.log
```

---

# Consideraciones importantes

- No versionar el archivo `.env`.
- No guardar credenciales privadas en el repositorio.
- Los valores compartidos del entorno deben mantenerse en `.env.example`.
- La configuración de Docker se encuentra en `compose.yaml`.
- En Windows se utiliza Docker Desktop integrado con WSL 2.
- En Linux Mint no es necesario utilizar WSL.
- PHP 8.4 se ejecuta dentro del entorno Docker.
- MySQL 8.4 se ejecuta dentro del entorno Docker.
- Laravel utiliza MySQL internamente mediante `mysql:3306`.
- El puerto `FORWARD_DB_PORT` corresponde únicamente al acceso desde el sistema anfitrión.
- Los comandos del proyecto deberán ejecutarse preferentemente mediante Laravel Sail.
- Una vez configurado Docker, todos los integrantes trabajan sobre las mismas versiones principales del entorno.

## Correo transaccional con Brevo SMTP

El registro y el reenvío usan las notificaciones de Laravel y los enlaces firmados de Fortify. Brevo transporta el mensaje. El entorno local usa `log` por defecto y Pest usa `array` o dobles de prueba. El transporte `log` puede guardar el cuerpo del correo y su enlace firmado. Mantené esos logs privados.

### Configuración

1. En Brevo, habilitá el correo transaccional. Creá un remitente autorizado y, si disponés de dominio propio, autenticá el dominio con los registros DNS que indique Brevo.
2. En **SMTP & API**, obtené el login SMTP y generá una clave SMTP. Usá esa clave en `MAIL_PASSWORD`.
3. Cargá las variables en el entorno privado del despliegue o de la prueba. Conservá las credenciales fuera del repositorio, CI y los registros compartidos. Quitá cualquier `MAIL_URL` preexistente para que Laravel tome los parámetros individuales.

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=smtp-relay.brevo.com
MAIL_PORT=587
MAIL_USERNAME="<login SMTP de Brevo>"
MAIL_PASSWORD="<clave SMTP de Brevo>"
MAIL_FROM_ADDRESS="<dirección del remitente autorizado>"
MAIL_FROM_NAME="Comunidad Láser"
```

Configurá `APP_URL` con el origen HTTPS accesible desde el navegador de prueba y actualizá la caché de configuración según el procedimiento del entorno. [Guía oficial de Brevo SMTP](https://help.brevo.com/hc/en-us/articles/7924908994450-Send-transactional-emails-using-Brevo-SMTP).

### Verificación manual autorizada

1. Registrá una cuenta nueva con una casilla de pruebas bajo tu control. Confirmá que la cuenta queda pendiente de verificación y que el mensaje llega desde el remitente autorizado. Revisá spam y el estado del mensaje en Brevo si falta en la bandeja de entrada.
2. Pedí un reenvío desde el aviso y otro desde el perfil. Ambos consumen el mismo cupo de seis solicitudes por minuto por cuenta. El enlace se puede abrir aunque se haya agotado el cupo de reenvíos.
3. Con sesión iniciada en la cuenta de prueba, abrí desde la casilla el mensaje legítimo. Confirmá que se registra la verificación y que las operaciones permitidas dependen del rol. Abrí el mismo enlace otra vez y comprobá que se conserva la verificación original.
4. Registrá fecha y hora, entorno, remitente autorizado, casilla enmascarada, resultado de recepción y resultado de verificación. Si compartís capturas, ocultá credenciales, direcciones completas de destinatarios y enlaces firmados completos. Una entrega registrada por Brevo requiere corroboración en la casilla.

### Resultados de validación de SCRUM-218

- **Prueba manual informada por la persona usuaria.** En el entorno local con Laravel Sail y MySQL, se registró una cuenta de prueba y se recibió el correo de verificación enviado por Brevo mediante `smtp-relay.brevo.com` en el puerto `587`. Al abrir el enlace recibido, la cuenta quedó verificada y se comprobó el acceso posterior.
- **Pruebas automatizadas ejecutadas por Codex.** Después de integrar `develop`, Pest en Laravel Sail registró 78 pruebas aprobadas y 255 aserciones. La ejecución usó SQLite en memoria y el mailer `array`, con fallos SMTP simulados y sin envíos reales.

## Idioma de la aplicación

En cada entorno existente, actualizá las variables de configuración de Laravel
a `APP_LOCALE=es` y `APP_FALLBACK_LOCALE=es`. En desarrollo local, los valores
se guardan en el `.env` privado. En producción, configurá las variables mediante
el mecanismo de despliegue del entorno.

Si hay una caché de configuración, ejecutá `php artisan config:clear` para que
Laravel vuelva a leer las variables. Si el despliegue usa configuración
cacheada, regenerala con `php artisan config:cache` después de actualizar las
variables. Con Sail, ejecutá esos comandos mediante `./vendor/bin/sail artisan`.
