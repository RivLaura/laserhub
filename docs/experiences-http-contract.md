# Comunidad Láser — Contrato HTTP de experiencias

**Tarea:** SCRUM-211 — Implementar rutas y controladores de experiencias
**Destino:** `docs/experiences-http-contract.md`
**Dirigido a:** Integración del frontend (Alejandro)
**Verificación:** 23/11/2026 — suite general: 409 pruebas, 1474 aserciones.

## 1. Convenciones generales

- Las rutas están registradas en `routes/web.php` y devuelven JSON en los controladores de experiencias.
- Salvo la consulta protegida de imágenes, las operaciones del módulo requieren sesión iniciada, correo verificado y permisos específicos. El usuario solo administra sus propias experiencias.
- Para obtener errores JSON, enviar `Accept: application/json`.
- En operaciones POST, PUT, PATCH y DELETE incluir el token CSRF de Laravel (por ejemplo, `X-CSRF-TOKEN` o la cabecera configurada para la sesión). Si se utiliza `fetch` desde el mismo origen, incluir `credentials: 'same-origin'`.
- Para JSON enviar `Content-Type: application/json`; para archivos, enviar `FormData` y dejar que el navegador configure `multipart/form-data` con su límite (*boundary*).
- Las rutas que contienen `{experience}`, `{revision}` o `{photo}` requieren identificadores numéricos. No usar IDs de recursos de otros usuarios o revisiones.
- Estados de experiencia: `pending`, `approved`, `rejected`. `pending` no significa necesariamente «enviada»: verificar `revision.submitted_at`. Las revisiones sin envío conservan `submitted_at: null`.
- La respuesta a una validación fallida suele ser `422` con el objeto `errors` de Laravel; `401` indica falta de autenticación; `403`, falta de permiso o revisión inmutable; `404`, recurso inexistente o que no pertenece a la relación autorizada.

## 2. Índice de endpoints

| Método | Ruta | Nombre de ruta Laravel | Éxito |
|---|---|---|---|
| GET | `/experience-catalogs` | `experiences.catalogs.index` | 200 |
| GET | `/my-experiences` | `experiences.own.index` | 200 |
| POST | `/my-experiences` | `experiences.own.store` | 201 |
| GET | `/my-experiences/{experience}` | `experiences.own.show` | 200 |
| DELETE | `/my-experiences/{experience}` | `experiences.own.destroy` | 204 |
| PATCH | `/my-experiences/{experience}/revisions/{revision}` | `experiences.own.revisions.update` | 200 |
| PUT | `/my-experiences/{experience}/revisions/{revision}/technical-information` | `experiences.own.revisions.technical.update` | 200 |
| PUT | `/my-experiences/{experience}/revisions/{revision}/technical-parameters` | `experiences.own.revisions.parameters.update` | 200 |
| PUT | `/my-experiences/{experience}/revisions/{revision}/hatch-configurations` | `experiences.own.revisions.hatch.update` | 200 |
| POST | `/my-experiences/{experience}/revisions/{revision}/corrections` | `experiences.own.revisions.corrections.store` | 201 |
| POST | `/my-experiences/{experience}/revisions/{revision}/submissions` | `experiences.own.revisions.submissions.store` | 200 |
| POST | `/my-experiences/{experience}/revisions/{revision}/versions` | `experiences.own.revisions.versions.store` | 201 o 200 |
| POST | `/my-experiences/{experience}/revisions/{revision}/photos` | `experiences.own.revisions.photos.store` | 201 |
| PATCH | `/my-experiences/{experience}/revisions/{revision}/photos/{photo}` | `experiences.own.revisions.photos.update` | 200 |
| DELETE | `/my-experiences/{experience}/revisions/{revision}/photos/{photo}` | `experiences.own.revisions.photos.destroy` | 204 |
| GET | `/experience-photos/{photo}` | `experience-photos.show` | 200, si la política permite acceder |
| POST | `/my-experiences/{experience}/revisions/{revision}/photos/{photo}/replace` | `experiences.own.revisions.photos.replace` | 200 |

**Total: 17 rutas únicas.** La consulta GET de fotografías pertenece al controlador de acceso privado ya existente; su autorización depende de la visibilidad de la revisión.

## 3. Catálogos y listado

### GET `/experience-catalogs`

Devuelve catálogos activos, ordenados, para completar el formulario. Claves principales: `materials`, `work_types`, `laser_technologies`, `machines`, `software`. Las máquinas incluyen la referencia a su tecnología láser asociada. Usar siempre los IDs devueltos en la selección de materiales, tipos de trabajo, máquinas, tecnologías y software.

### GET `/my-experiences`

La habilidad `viewOwnList` de `ExperiencePolicy` exige correo verificado y el permiso efectivo `experiences.update-own`, incluso para administradores. Con una solicitud JSON, `verified` devuelve `403` si el correo no está verificado. Si el correo está verificado y falta el permiso, `ListOwnExperiences` devuelve `403` con el mensaje localizado `experiences.own_list_forbidden` antes de validar los filtros.

Para la integración visual de **SCRUM-244**, usar esta habilidad para mostrar el acceso desde Blade:

```blade
@can('viewOwnList', \App\Models\Experience::class)
    {{-- Acceso a Mis experiencias --}}
@endcan
```

Desde Livewire se puede invocar `Gate::authorize('viewOwnList', Experience::class)`. La futura ruta visual puede usar `->can('viewOwnList', Experience::class)` junto con los middleware `auth` y `verified`. Mantener la autorización dentro de las Actions y conservar los controles por recurso en detalle, edición, eliminación y envío.

Respuesta paginada de Laravel. Filtros de consulta opcionales:

| Parámetro | Valores |
|---|---|
| `status` | `pending`, `approved`, `rejected` |
| `search` | búsqueda por título de la revisión vigente, máximo 100 caracteres |
| `sort_by` | `created_at`, `updated_at`, `id`; predeterminado `created_at` |
| `sort_direction` | `asc` o `desc`; predeterminado `desc` |
| `per_page` | entero entre 1 y 100; predeterminado 15 |
| `page` | página de paginación |

Cada elemento de `data` contiene `id`, `status`, `created_at`, `updated_at`, `latest_revision` (`id`, `version_number`, `title`, `submitted_at`), `can_edit` y `can_start_new_revision`.

El listado propio añade dos campos por fila y conserva las claves anteriores, los filtros, el ordenamiento y la paginación:

- `can_create_correction` (`boolean`). Es verdadero cuando la autorización `correctRejected` permite al propietario verificado gestionar la experiencia activa y la revisión vigente tiene una decisión de rechazo. Una corrección vigente sin moderación hace que la bandera sea falsa.
- `latest_rejection` (`object|null`). Resume la moderación rechazada de la revisión de mayor número de versión que recibió un rechazo. En caso de registros históricos múltiples para esa revisión, prevalece la fecha de moderación más reciente y luego el ID del registro más alto. El resumen sigue disponible al preparar, reenviar o aprobar una revisión posterior y apunta siempre a la revisión rechazada. Es `null` cuando no hubo rechazos.

Estos campos se devuelven únicamente al propietario verificado con permiso de gestión en el listado propio. El resumen devuelve `revision_id` y `version_number` como enteros, `decision` como la cadena `"rejected"`, `reason` y `observation` como cadenas o `null` y `reviewed_at` como fecha ISO 8601 en JSON.

En una experiencia que ya tiene una corrección sin moderar, los campos añadidos pueden ser:

```json
{
  "can_create_correction": false,
  "latest_rejection": {
    "revision_id": 123,
    "version_number": 1,
    "decision": "rejected",
    "reason": "Falta detalle técnico",
    "observation": null,
    "reviewed_at": "2026-12-05T14:30:00.000000Z"
  }
}
```

Ejemplo: `GET /my-experiences?status=pending&search=MDF&per_page=10&page=1`.

### GET `/my-experiences/{experience}`

Admite `?revision_id=123` para ver una revisión histórica propia. Si se omite, devuelve la revisión vigente.

La respuesta contiene:

- `experience`: ID, estado, fechas de creación y actualización.
- `revision`: título, descripción, resultado, información técnica, catálogos relacionados, `technical_parameters`, `hatch_configurations` (con `parameters`), `photos` (con URL autorizada), `moderations` y `submitted_at`.
- `revision_history`: versiones e IDs disponibles.
- `is_latest_revision`, `can_edit`, `can_start_new_revision`, `can_create_correction`.

**Frontend:** usar `can_edit` para habilitar controles de edición, `can_create_correction` para mostrar el inicio de correcciones y `can_start_new_revision` para mostrar nuevas versiones de aprobadas. No inferir editabilidad únicamente a partir de `status`.

## 4. Crear y actualizar experiencias

### POST `/my-experiences`

Crea la experiencia en `pending` con revisión número 1, aún sin enviar.

Campos requeridos: `title` (texto, máximo 255), `description`, `result`, `material_id`, `work_type_id` y una tecnología láser válida o máquina seleccionada. El servidor exige `laser_technology_id` si no se incluye `machine_id`.

Campos opcionales: `material_color`, `material_variant`, `material_thickness`, `material_thickness_unit`, `laser_technology_id`, `machine_id`, `software_id`, `observations`, `design_characteristics`. Si se indica espesor, informar también su unidad. Los catálogos nuevos seleccionados deben estar activos; la máquina y la tecnología, si se indican juntas, deben ser compatibles.

Ejemplo de JSON:

```json
{
  "title": "Grabado sobre MDF",
  "description": "Preparación del diseño y procedimiento utilizado.",
  "result": "Grabado definido y uniforme.",
  "material_id": 1,
  "work_type_id": 2,
  "laser_technology_id": 1,
  "material_thickness": 3,
  "material_thickness_unit": "mm"
}
```

El ejemplo supone IDs existentes y activos. Respuesta `201` con `experience.id`, `experience.status`, `revision.id`, `revision.version_number` y cabecera `Location` al detalle.

### PATCH `/my-experiences/{experience}/revisions/{revision}`

Actualización **parcial descriptiva** de la revisión vigente editable. Campos: `title`, `description`, `result`, `observations`, `design_characteristics`. Los tres primeros requieren texto no vacío si se envían; los otros dos pueden ser `null`. La respuesta contiene `experience` y `revision` actualizada. No usar aquí los campos técnicos ni IDs ajenos.

### PUT `/my-experiences/{experience}/revisions/{revision}/technical-information`

Reemplaza el conjunto de información técnica. Enviar los campos obligatorios `material_id`, `work_type_id` y `machine_id` o `laser_technology_id`, junto con los opcionales que se desee conservar:

`material_color`, `material_variant`, `material_thickness`, `material_thickness_unit`, `machine_id`, `laser_technology_id`, `software_id`, `observations`, `design_characteristics`.

**Importante:** esta operación es un reemplazo completo: algunos campos opcionales omitidos se guardan como `null`. El frontend debe incluir los valores existentes que quiera preservar. Respuesta `200` con `experience` y `revision` técnica actualizada.

### Guardado conjunto desde Livewire (SCRUM-245)

La edición descriptiva y técnica de SCRUM-245 usa `App\Actions\Experiences\UpdateExperienceRevisionContent` directamente. El contrato de los endpoints PATCH y PUT descritos arriba sigue aplicando a sus consumidores HTTP.

```php
public function execute(
    User $user,
    int $experienceId,
    int $revisionId,
    array $data
): ExperienceRevision
```

| Campos del payload plano | Reglas |
|---|---|
| `title`, `description`, `result` | Obligatorios, de tipo string y con contenido. El título admite hasta 255 caracteres. |
| `material_id`, `work_type_id` | Obligatorios. Deben referirse a catálogos activos, incluso si el ID coincide con el histórico. |
| `machine_id`, `laser_technology_id` | Se requiere una tecnología cuando los valores efectivos no incluyen máquina. Si se seleccionan ambas, deben ser compatibles. Para pasar de máquina a tecnología directa, enviar `machine_id: null` junto a la nueva tecnología. Para seleccionar una máquina, se puede omitir la tecnología o enviarla como `null`. |
| `material_thickness_unit` | Se requiere cuando el espesor efectivo tiene valor. |
| `material_color`, `material_variant`, `material_thickness`, `software_id`, `observations`, `design_characteristics` | Opcionales y nullable. Los límites y reglas técnicas son los del contrato de experiencias. |

Omitir un campo opcional conserva su valor vigente. Enviar `null` lo elimina si el conjunto sigue siendo válido. Los grupos históricos omitidos pueden conservar catálogos opcionales inactivos, equipo ausente o espesor sin unidad cuando aplica la excepción de herencia. Una selección explícita de catálogo inactivo devuelve un error por campo. Si el material o el tipo de trabajo histórico está inactivo, se debe seleccionar uno activo para completar el guardado conjunto.

`observations` y `design_characteristics` se envían como claves únicas y se guardan junto con el resto del contenido. La Action usa exclusivamente los atributos permitidos y toma los identificadores exactos de sus argumentos. El resultado es la revisión persistida.

La Action devuelve los errores descriptivos y técnicos en una sola `ValidationException`, indexados por nombre de campo. `AuthorizationException` cubre falta de permiso o una revisión propia que ya no es editable. `ModelNotFoundException` cubre una experiencia inexistente, eliminada o ajena, y una revisión que no pertenece a la experiencia solicitada. Una excepción de persistencia revierte la operación.

Ejemplo para un guardado con tecnología directa. Proteger ambos identificadores con `#[Locked]` y obtener `$user` de la sesión. Enviar `null` para limpiar un selector opcional y representar el espesor en el formato decimal admitido por el backend. Las actualizaciones de Livewire entregan los valores del componente sin la normalización de los endpoints HTTP.

```php
#[Locked]
public int $experienceId;

#[Locked]
public int $revisionId;

// Dentro del método Livewire, con la Action inyectada como $saveContent.
$revision = $saveContent->execute($user, $this->experienceId, $this->revisionId, [
    'title' => $this->title,
    'description' => $this->description,
    'result' => $this->result,
    'material_id' => $this->materialId,
    'work_type_id' => $this->workTypeId,
    'machine_id' => null,
    'laser_technology_id' => $this->laserTechnologyId,
    'observations' => $this->observations,
]);
```

Para una experiencia aprobada, resolver la revisión propia exacta y pasar solo los cambios a `ResubmitApprovedExperience::execute($user, $approvedRevision, $changes)`. Comparar el ID devuelto con el de la revisión original. El mismo ID indica que sigue aprobada. Un ID nuevo identifica la versión editable, sin envío, y la experiencia queda temporalmente fuera de la comunidad. El historial conserva las fotos y decisiones anteriores.

Para SCRUM-217, generar primero la revisión de corrección con `CreateRejectedExperienceCorrection` y usar su ID en la misma Action de guardado conjunto. Cargar las fotografías de la revisión nueva y enviarla a moderación son pasos separados, tanto al versionar como al corregir. Parámetros dinámicos y Hatch mantienen sus operaciones propias.

### PUT `/my-experiences/{experience}/revisions/{revision}/technical-parameters`

Sustituye todos los parámetros técnicos variables de esa revisión. El cuerpo debe incluir `parameters`, un arreglo ordenado; `[]` elimina todos los parámetros de la revisión editable.

```json
{
  "parameters": [
    {"name": "Potencia", "value": 75, "unit": "%", "value_type": "number", "display_order": 1},
    {"name": "Velocidad", "value": 300, "unit": "mm/s", "value_type": "number", "display_order": 2},
    {"name": "Aire asistido", "value": true, "value_type": "boolean", "display_order": 3}
  ]
}
```

Cada objeto requiere `name`, `value` y `value_type`. Tipos admitidos: `number`, `boolean`, `text`, `string`. Opcionales: `unit`, `observation`, `display_order`. Los valores se normalizan a texto al persistir (`true` → `"1"`, `false` → `"0"`). Los errores de un elemento usan claves del tipo `parameters.0.value`. Respuesta `200` con `experience_id`, `revision_id`, `parameters` normalizados y ordenados.

### PUT `/my-experiences/{experience}/revisions/{revision}/hatch-configurations`

Sustituye todas las configuraciones Hatch de la revisión. `configurations: []` elimina las existentes. Se permiten hasta 50 configuraciones y hasta 100 parámetros por configuración.

```json
{
  "configurations": [
    {
      "name": "Hatch principal",
      "display_order": 1,
      "observation": "Aplicar al relleno principal.",
      "parameters": [
        {"name": "Espaciado", "value": 0.05, "unit": "mm", "value_type": "number", "display_order": 1},
        {"name": "Ángulo", "value": 45, "unit": "°", "value_type": "number", "display_order": 2}
      ]
    }
  ]
}
```

Una configuración admite `name`, `observation`, `display_order` y `parameters`; los parámetros Hatch admiten `name`, `value`, `value_type`, `unit` y `display_order`, **pero no observaciones individuales**. Respuesta `200` con `configurations` y sus `parameters` ya ordenados.

## 5. Revisiones, correcciones y moderación

### POST `/my-experiences/{experience}/revisions/{revision}/corrections`

Solo aplica a experiencias `rejected` cuya **revisión vigente** tiene una decisión real de moderación `rejected`. Crea una nueva revisión sin envío, preservando la anterior y su moderación. Copia datos descriptivos, información técnica, parámetros y Hatch; **no copia fotografías**. Respuesta `201` con `experience`, `revision` nueva y `Location` al detalle con `revision_id`.

No usar sobre un borrador de corrección que todavía no fue moderado.

### POST `/my-experiences/{experience}/revisions/{revision}/versions`

Solo aplica a una experiencia `approved` y a su revisión vigente. Recibe cambios descriptivos/técnicos; por ejemplo `{"title":"Grabado actualizado"}`. Si existen cambios relevantes, crea una nueva revisión editable, cambia la experiencia a `pending`, conserva el historial y devuelve `201` con `created: true` y `Location`. Si no hay cambios relevantes, devuelve `200` con `created: false` y la revisión original. Las fotografías anteriores no se copian a la nueva revisión.

### POST `/my-experiences/{experience}/revisions/{revision}/submissions`

Envía la revisión vigente editable a moderación. **No requiere un cuerpo JSON con campos nuevos.** Para una experiencia `pending`, realiza el primer envío; para una `rejected` con corrección preparada, efectúa el reenvío. Comprueba título, descripción, resultado, material, tipo de trabajo y **al menos una foto válida cuyo archivo exista físicamente**. Registra `submitted_at` y devuelve `200` con `experience` y `revision`; al reenviar una rechazada, la experiencia pasa a `pending`.

No se puede enviar una revisión histórica, ya enviada, moderada o perteneciente a una experiencia `approved`. Una revisión enviada deja de ser editable.

#### Versionado desde Livewire

El formulario compartido confirma los cambios sobre la revisión aprobada vigente antes de invocar `ResubmitApprovedExperience`. La edición de borradores siempre envía los cinco campos obligatorios; el versionado envía solo los cambios, incluyendo limpiezas explícitas permitidas, y llama a la Action incluso con un payload vacío. Los valores históricos intactos se conservan por omisión.

El mismo ID devuelto conserva la aprobación. Un ID diferente abre exactamente la revisión creada en la ruta visual de edición con `?revision=ID`. Sin selector se consulta la vigente; un selector explícito de una revisión histórica conserva la vista de solo lectura. El selector HTTP `revision_id` conserva su contrato.

La operación conserva el historial y copia parámetros y Hatch. La revisión nueva se inicia sin fotos y requiere una fotografía válida propia para el envío independiente. El versionado escalar requiere un cambio descriptivo o técnico escalar relevante. El detalle propio de una aprobada vigente ofrece formularios independientes para escalares, parámetros, Hatch y fotografías. Cada confirmación aplica una sola sección u operación, y avisa si hay otros cambios preparados que se descartarían al navegar después de crear la revisión.

`VersionApprovedExperienceParameters::execute(User $author, int $experienceId, int $sourceRevisionId, array $parameters): ExperienceVersionResult` y `VersionApprovedExperienceHatch::execute(User $author, int $experienceId, int $sourceRevisionId, array $configurations): ExperienceVersionResult` reciben el reemplazo completo de una colección. El resultado contiene `created` y `revision`. Una propuesta validada y equivalente devuelve `created = false` con la fuente exacta. Un cambio efectivo devuelve `created = true` con la nueva revisión. Si el origen dejó de ser la aprobada vigente, la operación se rechaza.

La comparación conserva tipos, valores, observaciones, unidades, duplicados, orden visible y estructura Hatch. Una renumeración que conserva la secuencia, los IDs regenerados y las representaciones decimales equivalentes no generan versiones. La colección omitida por la operación se copia íntegra. El destino queda `pending`, con `submitted_at` nulo y sin fotos ni moderaciones heredadas. La fuente conserva su historial y archivos. Las rutas y cargas HTTP existentes conservan sus contratos.

#### Versionado fotográfico interno

`VersionApprovedExperiencePhotos::execute(User $author, int $experienceId, int $sourceRevisionId, PhotoChange $change): ExperienceVersionResult` confirma una sola acción sobre la aprobada vigente. `PhotoChange` distingue alta (un lote de archivos con metadatos opcionales), reemplazo, baja, orden y texto alternativo. Ante equivalencia devuelve la fuente con `created = false`. Un cambio efectivo devuelve el destino exacto con `created = true`, estado general `pending` y `submitted_at` nulo. El consumidor aplica su normalización habitual de texto alternativo antes de llamar a la Action.

El destino tiene archivos e IDs propios. La comparación del reemplazo usa SHA-256, texto alternativo efectivo y orden visible. C3-R01 comprueba la estructura de PNG, JPEG y WebP sobre datos comprimidos. Esta comprobación no garantiza la decodificación integral de un flujo de píxeles corrupto. Si una foto retenida no puede leerse o validarse, la operación se rechaza. Una baja o un reemplazo puede excluir esa foto sin tocar la fuente. Al eliminar la última foto, el requisito de evidencia se comprueba en el envío posterior.

La operación se invoca normalmente como transacción principal. Si participa en una transacción exterior de la misma conexión Laravel, los archivos nuevos se compensan si esa transacción revierte. Una falla posterior al commit no borra los archivos confirmados. El disco y la base de datos son sistemas distintos. Las fallas de limpieza se reportan y una interrupción del proceso puede dejar archivos nuevos sin registros.

### DELETE `/my-experiences/{experience}`

Elimina lógicamente una experiencia propia (`SoftDeletes`). No borra su historial de revisiones. Devuelve `204 No Content`. Una experiencia eliminada deja de aparecer en las consultas propias y no permite operaciones posteriores mediante estas rutas.

La consulta interna `GetOwnExperienceDetail` expone `can_delete` para Livewire. La bandera proviene de la habilidad `delete` de la Policy y se excluye del JSON del detalle propio. La interfaz la usa para mostrar la acción al consultar la versión vigente.

Al confirmar, Livewire obtiene el actor de la sesión, resuelve la experiencia desde la relación de experiencias del usuario con un `experienceId` protegido por `#[Locked]` e invoca directamente `DeleteExperience`, que vuelve a autorizar la operación. El borrado lógico conserva las revisiones, moderaciones y fotografías, incluidos sus archivos. La experiencia deja de aparecer en las consultas publicables, aunque todavía exista una fila de embeddings en el índice.

## 6. Fotografías privadas

### POST `/my-experiences/{experience}/revisions/{revision}/photos`

Entrada **`multipart/form-data`**, no JSON:

| Campo | Regla |
|---|---|
| `photo` | Archivo obligatorio JPEG/JPG, PNG o WebP, máximo 5120 KB (5 MB) |
| `alt_text` | Texto opcional, máximo 255 caracteres, admite `null` |
| `display_order` | Entero opcional entre 0 y 4294967295, admite `null` |

Respuesta `201`:

```json
{
  "experience_id": 12,
  "revision_id": 24,
  "photo": {
    "id": 8,
    "file_name": "resultado.jpg",
    "mime_type": "image/jpeg",
    "file_size": 10324,
    "alt_text": "Resultado del grabado",
    "display_order": 1,
    "url": "https://servidor.example/experience-photos/8"
  }
}
```

Los IDs y la URL del ejemplo son ilustrativos. La respuesta incluye `Location` con la URL protegida. No se expone el campo `path` ni se sirve el archivo desde el disco público.

### GET `/experience-photos/{photo}`

Devuelve la imagen **solo cuando la política permite ver su revisión**. La respuesta usa el `Content-Type` de la imagen, `Cache-Control: private, no-store, max-age=0` y `X-Content-Type-Options: nosniff`. Una foto privada de otro usuario no debe utilizarse en vistas no autorizadas. El detalle de la experiencia ya incluye la URL en `revision.photos[*].url`.

### PATCH `/my-experiences/{experience}/revisions/{revision}/photos/{photo}`

Actualización parcial únicamente de `alt_text` y `display_order`:

```json
{"alt_text":"Grabado sobre MDF de 3 mm","display_order":2}
```

Debe incluir al menos uno de esos campos reconocidos. Admite `null` para limpiarlos. No modifica el archivo, su tipo, nombre, tamaño, ruta ni relación con la revisión. Respuesta `200` con `experience_id`, `revision_id` y `photo` actualizada, incluida su URL.

### DELETE `/my-experiences/{experience}/revisions/{revision}/photos/{photo}`

Elimina una fotografía de una revisión **editable**; devuelve `204 No Content`. La eliminación del archivo físico se programa después de confirmar la transacción de base de datos. No puede borrar fotografías de otra revisión, versiones históricas o revisiones ya enviadas.

Si la revisión queda sin fotografías, el endpoint de envío a moderación la rechazará hasta que se incorpore otra válida.


### POST `/my-experiences/{experience}/revisions/{revision}/photos/{photo}/replace`

Reemplaza el archivo de una fotografía existente, siempre que
pertenezca a la última revisión editable de una experiencia propia.

**Nombre de ruta:** `experiences.own.revisions.photos.replace`

**Autorización:** requiere sesión iniciada, correo verificado,
propiedad de la experiencia y permisos de edición sobre la revisión.

**Formato:** `multipart/form-data`.

| Campo | Regla |
|---|---|
| `photo` | Archivo obligatorio JPEG/JPG, PNG o WebP, máximo 5120 KB (5 MB) |
| `alt_text` | Texto opcional, máximo 255 caracteres |
| `display_order` | Entero opcional entre 0 y 4294967295 |

Si se omiten `alt_text` y `display_order`, se conservan sus valores
anteriores. En el reemplazo, enviar `null` para estos campos también
conserva el valor existente; para limpiar metadatos se utiliza el
endpoint PATCH correspondiente.

**Respuesta exitosa: 200 OK.**

```json
{
  "experience_id": 12,
  "revision_id": 24,
  "photo": {
    "id": 8,
    "file_name": "resultado-actualizado.png",
    "mime_type": "image/png",
    "file_size": 15432,
    "alt_text": "Fotografía actualizada",
    "display_order": 1,
    "url": "https://servidor.example/experience-photos/8"
  }
}
```

Los identificadores, tamaños y URL del ejemplo son ilustrativos.

**Comportamiento:**

- Conserva el mismo registro e identificador de fotografía.
- Almacena el archivo nuevo en el disco privado configurado.
- Actualiza los metadatos correspondientes.
- Elimina el archivo anterior después de confirmar la transacción,
  siempre que no continúe referenciado por otra fotografía.
- Preserva las fotografías de revisiones históricas y moderadas.
- No expone la ruta física del archivo.

**Errores principales:**

- `401`: usuario no autenticado.
- `403`: correo no verificado o revisión no editable.
- `404`: experiencia, revisión o fotografía inexistente o ajena.
- `422`: archivo faltante, inválido, demasiado grande o
  metadatos inválidos.

**Integración frontend:**

Enviar una petición POST con FormData y token CSRF.
No establecer manualmente la cabecera Content-Type.

## 7. Integración básica con JavaScript

Ejemplo para una vista Blade que incluya la etiqueta meta CSRF habitual:

```js
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

async function requestJson(url, method = 'GET', body = undefined) {
  const response = await fetch(url, {
    method,
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
      ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
    },
    ...(body !== undefined ? { body: JSON.stringify(body) } : {}),
  });

  if (response.status === 204) return null;
  const payload = await response.json();
  if (!response.ok) throw payload;
  return payload;
}

// Guardar parámetros variables:
await requestJson(
  `/my-experiences/${experienceId}/revisions/${revisionId}/technical-parameters`,
  'PUT',
  { parameters: [{ name: 'Potencia', value: 60, value_type: 'number' }] },
);
```

Para subir una fotografía:

```js
const form = new FormData();
form.append('photo', fileInput.files[0]);
form.append('alt_text', 'Resultado del trabajo');

const response = await fetch(
  `/my-experiences/${experienceId}/revisions/${revisionId}/photos`,
  {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
    },
    body: form,
  },
);

const payload = await response.json();
if (!response.ok) throw payload;
const imageUrl = payload.photo.url;
```

**No definir manualmente `Content-Type` en la carga multipart**: el navegador agregará el `boundary` correcto.

## 8. Flujo recomendado para el frontend

1. Consultar `GET /experience-catalogs` y construir las opciones del formulario.
2. Crear la experiencia con `POST /my-experiences`.
3. Guardar los bloques del formulario: `PATCH` descriptivo, `PUT` técnico, `PUT` de parámetros y `PUT` de Hatch. En los PUT enviar el conjunto completo del bloque correspondiente.
4. Cargar una o más fotos con POST multipart.
5. Consultar el detalle para mostrar fotos, historial y banderas `can_edit`, `can_start_new_revision`, `can_create_correction`.
6. Enviar la revisión con POST `submissions` cuando esté completa.
7. Si moderación rechaza la revisión, crear una corrección con POST `corrections`; editar la nueva versión, subir fotografías nuevas y reenviar con POST `submissions`.
8. Si la experiencia está aprobada y necesita cambios, generar una versión con POST `versions`, editarla y luego enviarla a moderación.

## 9. Seguridad y errores que debe manejar la interfaz

- **401:** redirigir o mostrar inicio de sesión.
- **403:** no ofrecer edición sobre revisiones históricas, enviadas o no autorizadas.
- **404:** recurso no encontrado o fuera del ámbito del propietario; no exponer detalles de recursos ajenos.
- **422:** mostrar mensajes de `errors` junto a los campos correspondientes, incluidas claves anidadas como `parameters.0.value` o `configurations.0.parameters.0.value`.
- **419:** posible error de token CSRF/sesión en rutas web; manejar de manera coherente con la autenticación de Laravel.
- **204:** no intentar interpretar un cuerpo JSON; la respuesta está vacía.

## 10. Estado de verificación y alcance

- La implementación local superó 409 pruebas y 1474 aserciones en la suite general de la rama SCRUM-211.
- El formato de las respuestas descritas corresponde a las rutas y controladores implementados para esa tarea.
- El contrato no incluye endpoints públicos de descubrimiento de experiencias, acciones de moderador ni APIs de chatbot; son funcionalidades separadas.
- Este archivo debe revisarse junto con `route:list` y las pruebas HTTP si cambian los controladores antes de integrar el frontend.
