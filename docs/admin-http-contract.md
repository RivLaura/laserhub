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
    {"id": 12, "name": "Ana", "last_name": "Paz", "is_verified": true, "created_at": "2026-11-20T12:00:00.000000Z"}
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

La proyección se limita a los cinco campos del ejemplo.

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
