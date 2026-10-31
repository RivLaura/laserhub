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

## Instalación básica

Clonar el repositorio:

```bash
git clone https://github.com/RivLaura/comunidad-laser.git
cd comunidad-laser
```

Instalar dependencias:

```bash
composer install
npm install
```

Crear el archivo de entorno:

```bash
cp .env.example .env
```

Generar la clave de Laravel:

```bash
php artisan key:generate
```

Configurar MySQL en el archivo `.env`.

Ejecutar las migraciones y datos iniciales:

```bash
php artisan migrate
php artisan db:seed
```

Iniciar el entorno de desarrollo:

```bash
composer run dev
```