# Comunidad Láser — Contrato HTTP de consulta comunitaria

SCRUM-214 · Borrador para revisión de Alejandro e integración del frontend.

## Operaciones y sesión

| Método | Ruta | Nombre Laravel | Respuesta exitosa |
|---|---|---|---|
| GET | `/experiences` | `experiences.index` | `200` con el listado paginado |
| GET | `/experiences/filter-options` | `experiences.filter-options.index` | `200` con catálogos activos |
| GET | `/experiences/{experience}` | `experiences.show` | `200` con el detalle técnico |
| GET | `/experience-photos/{photo}` | `experience-photos.show` | `200` con el archivo, mediante la ruta protegida existente |

Laravel registra también `HEAD` para las rutas `GET` de la tabla. Las tres operaciones comunitarias usan los middleware `web` y `auth`. La sesión web se transmite mediante la cookie del navegador. Desde el mismo origen se puede usar `fetch` con `credentials: 'same-origin'`. Enviar `Accept: application/json` para recibir errores JSON. Una visita HTML sin sesión a una ruta protegida redirige al inicio de sesión.

| Perfil | Listado y opciones | Detalle comunitario | Descarga directa |
|---|---|---|---|
| Visitante | `401` | `401` para una ruta válida | `401` |
| Lector autenticado, verificado o no | `200` | `200` para experiencias publicables, `404` en los demás casos | Fotografía autorizada de la revisión vigente aprobada |
| Propietario verificado con `experiences.update-own` | `200` | Misma visibilidad comunitaria que un lector | Puede consultar también fotografías privadas de sus propias revisiones |
| Administrador verificado con `experiences.moderate` | `200` | Misma visibilidad comunitaria que un lector | Puede consultar también fotografías privadas para moderación |

El listado y las opciones autorizan con `ExperiencePolicy::viewAny`, que actualmente permite a todo usuario autenticado. Una denegación de la política devuelve `403` antes de validar los filtros. La descarga aplica `ExperienceRevisionPolicy::view`; el acceso privilegiado requiere verificación y el permiso correspondiente. Las fotografías de experiencias eliminadas lógicamente devuelven `404` incluso para perfiles privilegiados.

## Listado de experiencias

Ejemplo de solicitud con búsqueda y ambos filtros.

```http
GET /experiences?search=grabado%20fino&material_id=3&work_type_id=7&per_page=15&page=1
Accept: application/json
```

| Parámetro de consulta | Tipo y restricciones | Si se omite |
|---|---|---|
| `search` | Cadena de hasta 100 caracteres después de recortar espacios. Una cadena vacía o compuesta solo por espacios equivale a omitirla. | Sin búsqueda |
| `material_id` | Entero positivo. Si se envía, debe tener valor. | Sin filtro de material |
| `work_type_id` | Entero positivo. Si se envía, debe tener valor. | Sin filtro de tipo de trabajo |
| `page` | Entero entre 1 y 10000 inclusive. | `1` |
| `per_page` | Entero entre 1 y 100 inclusive. | `15` |

Los filtros se combinan con AND sobre la revisión vigente. La búsqueda encuentra coincidencias parciales del título y trata `%`, `_` y `!` como caracteres literales. La comparación de mayúsculas y acentos depende del motor y de la colación de la base. Un ID válido sin coincidencias produce un listado vacío. Se pueden recuperar experiencias publicables que referencian catálogos inactivos si se conoce el ID. Los parámetros sin regla se ignoran y se omiten de los enlaces.

El orden es `experiences.created_at DESC, experiences.id DESC`. Ejemplo JSON con datos ficticios y un origen ilustrativo.

```json
{
  "data": [
    {
      "id": 42,
      "status": "approved",
      "created_at": "2026-11-24T10:00:00.000000Z",
      "latest_revision": {
        "id": 108,
        "version_number": 2,
        "title": "Grabado fino en MDF",
        "material": {"id": 3, "name": "MDF"},
        "work_type": {"id": 7, "name": "Grabado"}
      }
    }
  ],
  "current_page": 1,
  "per_page": 15,
  "total": 1,
  "last_page": 1,
  "first_page_url": "https://comunidad.example/experiences?search=grabado%20fino&material_id=3&work_type_id=7&per_page=15&page=1",
  "last_page_url": "https://comunidad.example/experiences?search=grabado%20fino&material_id=3&work_type_id=7&per_page=15&page=1",
  "prev_page_url": null,
  "next_page_url": null
}
```

- `data` es un arreglo. Cada fila contiene un `id` entero, `status` con valor `approved`, `created_at` como cadena ISO 8601 en UTC o `null` y un objeto `latest_revision`. En la revisión, `id` y `version_number` son enteros y `title` es una cadena. `material` y `work_type` son objetos `{id: entero, name: cadena}` o `null`.
- `current_page`, `per_page`, `total` y `last_page` son enteros. `total` es el conteo de la selección y `last_page` es el número de páginas calculado a partir de ese conteo, con mínimo 1. Si la página solicitada está dentro de 1–10000 pero fuera del resultado, se conserva en `current_page` y `data` es `[]`. Si no hay coincidencias, `total` vale 0 y `last_page` vale 1.
- Los enlaces conservan los parámetros validados y el servidor actualiza `page` en cada URL. `first_page_url` apunta a la página 1. `last_page_url` apunta a la última página accesible, `min(last_page, 10000)`. `prev_page_url` es `null` en la página 1. `next_page_url` es `null` cuando no hay una página siguiente o se alcanza la página 10000. Para habilitar la navegación, usar los enlaces devueltos. `last_page` puede ser superior a 10000.

## Detalle técnico

```http
GET /experiences/42
Accept: application/json
```

`{experience}` se escribe con dígitos decimales, empieza por 1–9 y debe caber en un entero de PHP. El detalle ignora la cadena de consulta, incluido `revision_id`.

```json
{
  "experience": {"id": 42, "status": "approved"},
  "revision": {
    "id": 108,
    "version_number": 2,
    "title": "Grabado fino en MDF",
    "description": "Prueba de grabado sobre placa",
    "result": "Detalle legible en toda la superficie",
    "observations": null,
    "design_characteristics": null,
    "material_color": "Natural",
    "material_variant": null,
    "material_thickness": "3.000",
    "material_thickness_unit": "mm",
    "material": {"id": 3, "name": "MDF", "active": true},
    "work_type": {"id": 7, "name": "Grabado", "active": true},
    "laser_technology": {"id": 2, "name": "CO₂", "active": true},
    "machine": null,
    "software": null,
    "technical_parameters": [
      {"id": 12, "name": "Velocidad", "value": "120", "unit": "mm/s", "value_type": "number", "observation": null, "display_order": 1}
    ],
    "hatch_configurations": [
      {
        "id": 9,
        "name": "Relleno",
        "observation": null,
        "display_order": 1,
        "parameters": [
          {"id": 17, "name": "Ángulo", "value": "45", "unit": "°", "value_type": "number", "display_order": 1}
        ]
      }
    ],
    "photos": [
      {
        "id": 71,
        "file_name": "muestra.jpg",
        "mime_type": "image/jpeg",
        "file_size": 2048,
        "alt_text": "Resultado del grabado",
        "display_order": 1,
        "url": "https://comunidad.example/experience-photos/71"
      }
    ]
  }
}
```

| Campo | Tipo y estructura |
|---|---|
| `experience` | Objeto con `id` entero y `status` igual a `approved`. |
| `revision` | Objeto con `id` y `version_number` enteros, y `title`, `description` y `result` como cadenas. |
| `observations`, `design_characteristics`, `material_color`, `material_variant`, `material_thickness_unit` | Cadena o `null`. |
| `material_thickness` | Cadena decimal con tres decimales o `null`. |
| `material`, `work_type`, `laser_technology` | Objeto con `id` entero, `name` cadena y `active` booleano, o `null`. Si hay una máquina asociada, se usa su tecnología láser. En caso contrario, se usa la de la revisión. |
| `machine` | Objeto con `id` y `laser_technology_id` enteros, `name` cadena, `brand` y `nominal_power` como cadenas o `null`, y `active` booleano, o bien `null`. |
| `software` | Objeto con `id` entero, `name` cadena, `version` como cadena o `null`, y `active` booleano, o bien `null`. |
| `technical_parameters[]` | `id` entero, `name`, `value` y `value_type` cadenas, `unit` y `observation` cadenas o `null`, y `display_order` entero o `null`. |
| `hatch_configurations[]` | `id` entero, `name` cadena, `observation` cadena o `null`, `display_order` entero o `null` y `parameters` como arreglo. |
| `hatch_configurations[].parameters[]` | `id` entero, `name`, `value` y `value_type` cadenas, `unit` cadena o `null` y `display_order` entero o `null`. |
| `photos[]` | `id` entero, `file_name`, `mime_type` y `url` cadenas, `file_size` entero en bytes, `alt_text` cadena o `null` y `display_order` entero o `null`. |

Cada arreglo técnico usa el orden `display_order ASC, id ASC` y vale `[]` si carece de elementos. El listado y el detalle omiten el historial, los registros de moderación y los datos privados del autor.

## Opciones de filtros

```http
GET /experiences/filter-options
Accept: application/json
```

```json
{
  "materials": [{"id": 3, "name": "MDF"}],
  "work_types": [{"id": 7, "name": "Grabado"}]
}
```

`materials` y `work_types` son arreglos independientes de `{id: entero, name: cadena}`. Cada catálogo contiene solo opciones activas, ordenadas por `name ASC, id ASC`. Un catálogo sin opciones devuelve `[]`. Este es el endpoint para los filtros comunitarios y está disponible antes de verificar el correo.

## Fotografías protegidas

Usar `revision.photos[].url` con la misma sesión, por ejemplo como `src` de una imagen del mismo origen. El detalle incluye solo las fotografías de la revisión devuelta. El JSON expone metadatos y la URL protegida, y omite el contenido binario, el disco, la ruta de almacenamiento y cualquier URL directa al disco.

La descarga reautoriza cada solicitud. El controlador comprueba la experiencia asociada, el prefijo de directorio de la revisión, el tipo MIME permitido y la existencia del archivo en el disco privado. Los tipos configurados son `image/jpeg`, `image/png` e `image/webp`. Envía contenido en línea con su `Content-Type`, `X-Content-Type-Options: nosniff` y `Cache-Control` privado con `no-store` y `max-age=0`. Si una fotografía publicada pasa a una revisión histórica, la URL anterior devuelve `403` para lectores comunes.

## Errores, visibilidad y concurrencia

| Estado | Cuándo ocurre |
|---|---|
| `401` | Falta una sesión autenticada en una ruta protegida válida, con `Accept: application/json`. |
| `403` | El listado o las opciones reciben una denegación de la política, o la política de revisión deniega la descarga. |
| `404` | El ID del detalle es inválido, la experiencia no existe o dejó de ser publicable. En la descarga, también aplica si falta el registro de la foto, la experiencia asociada o el archivo, o si el directorio de la foto o su MIME quedan fuera de lo permitido. |
| `422` | Algún parámetro reconocido del listado incumple su regla, por ejemplo `page=10001` o `material_id[]=3`. |

Los errores JSON incluyen `message`. Para `422`, `errors` agrupa arreglos de mensajes por campo. El texto puede cambiar según el idioma. Ejemplo representativo para `GET /experiences?per_page=0`.

```json
{
  "message": "The per page field must be between 1 and 100.",
  "errors": {
    "per_page": ["The per page field must be between 1 and 100."]
  }
}
```

- Una experiencia es publicable si está en estado `approved`, sigue sin eliminarse y su revisión de mayor `version_number` tiene una moderación con decisión `approved`. Una aprobación histórica jamás habilita la revisión vigente pendiente o rechazada. El listado excluye las experiencias no publicables y el detalle devuelve `404` incluso para propietario y moderador.
- La selección y la precarga se realizan en consultas separadas. Si una fila queda sin revisión visible en la precarga, el listado la omite sin rellenar la página. `data` puede tener menos elementos que `per_page`, y `total` y `last_page` pueden conservar el conteo inicial. El detalle devuelve `404` si la revisión deja de estar disponible durante esa comprobación.
- Los metadatos y enlaces describen la consulta que los generó. El listado usa paginación por desplazamiento y cada solicitud vuelve a consultar el estado disponible. Si hay cambios entre solicitudes, las filas pueden moverse entre páginas. La comprobación de publicación del detalle ocurre antes de cargar las colecciones técnicas. Una descarga posterior vuelve a comprobar el acceso y puede cambiar de resultado aunque la URL haya llegado en una respuesta `200`.
