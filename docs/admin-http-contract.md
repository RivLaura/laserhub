# Consultas administrativas del MVP

Las rutas de SCRUM-148 usan la sesión web de Laravel. En solicitudes HTTP, enviar
`Accept: application/json` para recibir errores JSON. Las fechas se devuelven en ISO 8601 UTC.

| Método y ruta | Nombre | Permiso específico |
| --- | --- | --- |
| `GET /admin/users` | `admin.users.index` | `users.view` |
| `GET /admin/experiences` | `admin.experiences.index` | `experiences.moderate` |
| `GET /admin/experiences/{experience}/current-revision` | `admin.experiences.current-revision.show` | `experiences.moderate` |

Las tres consultas exigen sesión autenticada, correo verificado, rol
`administrador`, permiso `admin.access` y el permiso específico indicado.

## Paginación y errores

Ambos listados aceptan `page` de 1 a 10000 y `per_page` de 1 a 100, con valores
predeterminados de 1 y 15. El orden predeterminado es `created_at DESC, id DESC`.
Si la columna elegida admite empates, se desempata por `id DESC`.

Los enlaces conservan los filtros validados. `last_page` representa el total
real de páginas y `last_page_url` apunta como máximo a la página 10000. La
última página accesible tiene `next_page_url: null`. Una página válida sin
resultados devuelve `200` con `data: []` y los metadatos de paginación.

| Código | Comportamiento |
| --- | --- |
| `401` | Visitante en solicitud JSON. En la navegación web Laravel redirige al login. |
| `403` | Cuenta sin verificar o sin los permisos exigidos. En navegación web, una cuenta sin verificar recibe la redirección al aviso de verificación. |
| `404` | En el detalle, el ID es inválido, la experiencia está eliminada o no existe, o no tiene revisión vigente. La autorización se comprueba primero. |
| `422` | Parámetros de listado inválidos en solicitudes JSON. Laravel incluye `message` y el objeto `errors` indexado por campo. |

## Listado de usuarios

| Parámetro | Valores |
| --- | --- |
| `search` | Fragmento literal de nombre o apellido de hasta 100 caracteres. Vacío equivale a omitir el filtro. |
| `verified` | `0` sin verificar, `1` verificado. Omitir para incluir ambas condiciones. |
| `sort_by` | `created_at`, `name`, `last_name`, `id`. |
| `sort_direction` | `asc` o `desc`. |

```json
{
  "data": [
    {"id": 12, "name": "Ana", "last_name": "Paz", "email": "ana@example.test", "roles": ["administrador", "usuario"], "is_verified": true, "created_at": "2026-11-20T12:00:00.000000Z"}
  ],
  "current_page": 1,
  "per_page": 15,
  "total": 1,
  "last_page": 1,
  "first_page_url": "https://example.test/admin/users?verified=1&page=1",
  "last_page_url": "https://example.test/admin/users?verified=1&page=1",
  "prev_page_url": null,
  "next_page_url": null
}
```

La proyección se limita a los siete campos del ejemplo. `email` es el correo de
la cuenta y `roles` es una lista ordenada por nombre de todos sus roles asignados.
Si la cuenta no tiene roles, se devuelve `roles: []`. La respuesta excluye
permisos internos y datos de autenticación. El `total` corresponde al listado
filtrado. Los indicadores globales pertenecen exclusivamente a la página Livewire.

## Listado de experiencias

| Parámetro | Valores |
| --- | --- |
| `status` | `pending`, `approved`, `rejected`. Omitir para incluir los tres estados. |
| `submitted` | `0` para una revisión vigente existente con fecha de envío nula, `1` con fecha. |
| `search` | Fragmento literal del título de la revisión vigente de hasta 100 caracteres. Vacío equivale a omitir el filtro. |
| `sort_by` | `created_at`, `updated_at`, `id`. |
| `sort_direction` | `asc` o `desc`. |

Las bajas lógicas quedan fuera de la consulta. El listado general puede incluir
filas con `latest_revision: null`. Cada fila tiene esta forma, dentro del
mismo objeto paginado que devuelve el listado de usuarios.

```json
{
  "id": 21,
  "status": "rejected",
  "author": {"id": 12, "name": "Ana", "last_name": "Paz"},
  "created_at": "2026-11-21T12:00:00.000000Z",
  "updated_at": "2026-11-24T12:00:00.000000Z",
  "latest_revision": {
    "id": 45,
    "version_number": 2,
    "title": "Grabado corregido",
    "submitted_at": null,
    "moderation": null
  }
}
```

`status` pertenece a la experiencia. `submitted_at` y `moderation` pertenecen
a la revisión con mayor `version_number`. Una corrección nueva y sin enviar
puede coexistir con un estado general `rejected`, como en el ejemplo.

## Revisión vigente

El detalle recibe exclusivamente el ID de la experiencia. Devuelve el resumen
de la experiencia y la misma proyección de revisión que usa el listado, sin
paginación. Si hay una decisión para esa versión, incluye `decision` y
`reviewed_at`.

```json
{
  "experience": {
    "id": 21,
    "status": "approved",
    "author": {"id": 12, "name": "Ana", "last_name": "Paz"}
  },
  "latest_revision": {
    "id": 45,
    "version_number": 2,
    "title": "Grabado corregido",
    "submitted_at": "2026-11-25T11:00:00.000000Z",
    "moderation": {"decision": "approved", "reviewed_at": "2026-11-26T12:00:00.000000Z"}
  }
}
```

## Integración con Livewire y moderación

Los componentes de SCRUM-144 a SCRUM-147 pueden consumir las rutas nombradas
o inyectar `ListAdminUsers`, `ListAdminExperiences` y
`GetAdminExperienceCurrentRevision` en el servidor. Pasar como actor al
usuario autenticado de la solicitud actual. Las Actions vuelven a autorizarlo,
validan los filtros de los listados y devuelven datos proyectados. Si un
componente usa paginación propia, pasar su página actual explícitamente
en el filtro `page` y volver a la primera página al cambiar filtros.

Para elegir casos elegibles y registrar decisiones, el frontend usa
el [contrato de moderación existente](moderation-http-contract.md), con los
IDs de experiencia y revisión seleccionados allí. El indicador de envío del
listado administrativo puede incluir revisiones que quedan fuera de la
bandeja por reglas de elegibilidad.

### Historial administrativo desde Livewire (SCRUM-241)

Al abrir el detalle, invocar en el servidor
`App\Actions\Experiences\GetAdminExperienceModerationHistory` mediante
`execute(User $actor, int $experienceId): array`. El actor es el usuario
autenticado de la sesión actual y el identificador corresponde a la experiencia.
Si `experienceId` se guarda en una propiedad pública del componente, protegerla
con `#[Locked]`. Volver a autorizar cada solicitud que acceda al historial
mediante la Action y cargar el resultado bajo demanda, sin llamadas HTTP
internas.

La Action aplica `viewAdminList` antes de buscar el identificador. Requiere
correo verificado, rol `administrador` y permisos efectivos `admin.access` y
`experiences.moderate`. Arroja `AuthorizationException` si el actor carece de
acceso, incluso para IDs inexistentes. Para un actor autorizado, una
experiencia inexistente o eliminada lógicamente produce `ModelNotFoundException`.

El siguiente ejemplo ficticio muestra la forma completa del arreglo PHP.

```json
{
  "experience": {"id": 42, "status": "pending"},
  "latest_revision": {"id": 103, "version_number": 3, "submitted_at": null},
  "decisions": [
    {
      "id": 502,
      "revision_id": 102,
      "version_number": 2,
      "decision": "approved",
      "reviewed_at": "2026-11-25T14:00:00.000000Z",
      "moderator": {"id": 8, "name": "Elena", "last_name": "Vega"},
      "reason": null,
      "observation": null
    },
    {
      "id": 501,
      "revision_id": 101,
      "version_number": 1,
      "decision": "rejected",
      "reviewed_at": "2026-11-22T10:00:00.000000Z",
      "moderator": {"id": 7, "name": "Bruno", "last_name": "Luna"},
      "reason": "Falta indicar la potencia utilizada.",
      "observation": "Documentar también la velocidad de corte."
    }
  ]
}
```

`experience.status` es el estado general vigente. `latest_revision` identifica
la revisión con mayor `version_number` y vale `null` si no hay revisiones. Las
fechas se devuelven como cadenas ISO 8601 UTC. `submitted_at` vale `null` cuando
la revisión todavía no fue enviada.

`decisions` contiene solo decisiones persistidas, sin paginación, ordenadas por
`reviewed_at DESC, moderations.id DESC`. Si no hay decisiones, devuelve `[]`.
Cada `id` identifica la moderación y cada `revision_id` identifica la versión
evaluada. Una revisión vigente sin decisión no genera una entrada. Las
decisiones previas continúan disponibles y `decision` conserva el valor de
cada intervención. `reason` y `observation` pueden ser `null`. `observation`
pertenece a la moderación y `observations` es un campo del contenido de la revisión.

`moderator.id` es el identificador persistido del responsable. El nombre y
el apellido se leen de su cuenta actual. El esquema carece de una copia
histórica inmutable del nombre. Los cambios de rol, permisos o verificación
de esa cuenta no eliminan sus decisiones del historial.

## Categorías y asociaciones (SCRUM-223)

Estas rutas usan la sesión web con `auth` y `verified`. Todas requieren el rol
`administrador` y los permisos `admin.access` y `categories.manage`. El servidor
autoriza antes de consultar la categoría o validar los parámetros. Para el
detalle y las opciones se aplican `viewAny` y `view`. El alta aplica `updateAny`
y `update`. Usar `Accept: application/json` para las respuestas JSON y enviar
el token CSRF de la sesión en el `POST`.

| Método y URI | Nombre de ruta | Resultado |
| --- | --- | --- |
| `GET /admin/categories` | `admin.categories.index` | Página de categorías activas e inactivas |
| `GET /admin/categories/{category}` | `admin.categories.show` | Categoría y asociaciones compatibles |
| `GET /admin/categories/{category}/association-options` | `admin.categories.association-options.index` | Página de candidatos compatibles |
| `POST /admin/categories/{category}/associations` | `admin.categories.associations.store` | Categoría y asociaciones después del alta |

### Listado

El orden es `name ASC, id ASC`. Cada fila contiene `id`, `name`, `type`,
`description` y `active`. El listado no carga asociaciones.

| Parámetro | Valores |
| --- | --- |
| `search` | Fragmento literal del nombre, hasta 100 caracteres. Vacío equivale a omitirlo. Se pueden buscar caracteres como `%` y `_` literalmente. |
| `type` | `material` o `work_type`. |
| `active` | `0` para inactivas, `1` para activas. Omitir para ambos estados. |
| `page`, `per_page` | 1–10000 y 1–100, respectivamente. Por defecto 1 y 15. |

Los listados de categorías y de candidatos usan los metadatos y límites de
paginación de las demás consultas administrativas. Sus enlaces preservan los
parámetros validados. Una página válida sin coincidencias devuelve `200` con
`data: []`.

Ejemplo de `GET /admin/categories?type=material`:

```json
{
  "data": [{"id": 12, "name": "Maderas", "type": "material", "description": null, "active": true}],
  "current_page": 1,
  "per_page": 15,
  "total": 1,
  "last_page": 1,
  "first_page_url": "https://example.test/admin/categories?type=material&page=1",
  "last_page_url": "https://example.test/admin/categories?type=material&page=1",
  "prev_page_url": null,
  "next_page_url": null
}
```

### Detalle y candidatos

`GET /admin/categories/12` incluye vínculos compatibles a registros activos e
inactivos, en orden `name ASC, id ASC`. La categoría puede estar inactiva. Si
no tiene vínculos compatibles, `associations` es una lista vacía.

```json
{
  "category": {"id": 12, "name": "Maderas", "type": "material", "description": null, "active": true},
  "associations": [{"id": 4, "name": "MDF", "active": false}]
}
```

`GET /admin/categories/12/association-options` acepta `page` y `per_page`
con los mismos límites. Consulta el catálogo del tipo de categoría. Incluye
sólo registros activos aún sin vínculo, con orden `name ASC, id ASC`. Una
categoría inactiva devuelve una página vacía con `200`.

```json
{
  "data": [{"id": 9, "name": "Contrachapado", "active": true}],
  "current_page": 1,
  "per_page": 15,
  "total": 1,
  "last_page": 1,
  "first_page_url": "https://example.test/admin/categories/12/association-options?page=1",
  "last_page_url": "https://example.test/admin/categories/12/association-options?page=1",
  "prev_page_url": null,
  "next_page_url": null
}
```

### Alta de asociaciones

Enviar `Content-Type: application/json` y exactamente uno de `material_ids`
para categorías `material` o `work_type_ids` para categorías `work_type`. La
lista admite de 1 a 100 enteros JSON positivos y distintos. El campo debe
corresponder al tipo almacenado aunque los dos catálogos compartan un ID.
En cada solicitud el servidor comprueba que la categoría siga activa y que
todos los candidatos existan, sigan activos y estén disponibles. Reactivar
una categoría permite agregar vínculos nuevamente.

Ejemplo de `POST /admin/categories/12/associations`:

```json
{"material_ids":[9]}
```

El éxito devuelve `200` con el detalle actualizado:

```json
{
  "category": {"id": 12, "name": "Maderas", "type": "material", "description": null, "active": true},
  "associations": [
    {"id": 9, "name": "Contrachapado", "active": true},
    {"id": 4, "name": "MDF", "active": false}
  ]
}
```

La escritura es aditiva y atómica: los vínculos previos se conservan y un
elemento inválido rechaza todo el lote. Una asociación ya existente produce
`422`, incluso en un reintento. Desactivar la categoría conserva sus vínculos.
Desactivar un elemento de catálogo lo excluye de nuevos candidatos y conserva
su visibilidad en el detalle cuando ya estaba vinculado. Estas operaciones no
alteran experiencias, revisiones, fotos ni moderaciones históricas. Los
contratos existentes de creación, edición y cambio de estado de categorías
se mantienen.

| Código | Comportamiento |
| --- | --- |
| `200` | Lectura o alta exitosa. Las colecciones sin filas usan `[]`. |
| `401` | Visitante con solicitud JSON. En navegación web se redirige al login. |
| `403` | Actor autenticado sin verificación, rol o permisos. En navegación web se redirige al aviso si falta verificar el correo. |
| `404` | ID de categoría inválido o inexistente tras la autorización de clase. |
| `422` | Filtros, paginación o lote inválidos. Incluye `message` y `errors` por campo. |

Ejemplo con un vínculo preexistente:

```json
{
  "message": "El elemento ya está asociado a esta categoría.",
  "errors": {"material_ids.0": ["El elemento ya está asociado a esta categoría."]}
}
```
