
# Comunidad Láser — Contrato HTTP de moderación

**Tarea:** SCRUM-212 — Implementar rutas y controladores de moderación

**Destinatarios:** Equipo frontend y responsables de integración

**Fecha de verificación:** 23/11/2026

**Resultado local:** 446 pruebas aprobadas, 1689 aserciones.

## 1. Descripción general

El módulo de moderación permite que un administrador consulte las
revisiones pendientes, examine su información y registre una decisión
de aprobación o rechazo.

Las rutas están definidas en `routes/web.php` y devuelven JSON.

Todas las operaciones requieren:

- Sesión autenticada.
- Correo electrónico verificado.
- Rol `administrador`.
- Permisos efectivos `admin.access` y `experiences.moderate`.

Las operaciones reutilizan las Actions y Policies del backend.

## 2. Endpoints disponibles

| Método | Ruta | Nombre Laravel |
|---|---|---|
| GET | `/moderation/revisions` | `moderation.revisions.index` |
| GET | `/moderation/experiences/{experience}/revisions/{revision}` | `moderation.revisions.show` |
| POST | `/moderation/experiences/{experience}/revisions/{revision}/approve` | `moderation.revisions.approve` |
| POST | `/moderation/experiences/{experience}/revisions/{revision}/reject` | `moderation.revisions.reject` |

Los identificadores `{experience}` y `{revision}` son numéricos.

## 3. Bandeja de moderación

### GET `/moderation/revisions`

Obtiene las revisiones que están pendientes de moderación.

Parámetros opcionales:

| Parámetro | Descripción |
|---|---|
| `per_page` | Entero entre 1 y 100. Predeterminado: 15 |
| `page` | Página solicitada |

La respuesta utiliza la paginación estándar de Laravel.

Cada elemento de `data` contiene:

- `experience_id`: identificador de la experiencia.
- `revision_id`: identificador de la revisión.
- `version_number`: número de versión.
- `title`: título.
- `submitted_at`: fecha de envío.
- `author`: identificador y nombre del autor.
- `material`: nombre del material.
- `work_type`: nombre del tipo de trabajo.
- `photo_count`: cantidad de registros fotográficos.

Ejemplo ilustrativo:

```json
{
  "current_page": 1,
  "data": [
    {
      "experience_id": 12,
      "revision_id": 24,
      "version_number": 1,
      "title": "Grabado sobre MDF",
      "submitted_at": "2026-11-23T12:00:00.000000Z",
      "author": {
        "id": 5,
        "name": "Usuario de ejemplo"
      },
      "material": "MDF",
      "work_type": "Grabado",
      "photo_count": 2
    }
  ],
  "per_page": 15,
  "total": 1
}
```

La respuesta real incluye las demás propiedades de paginación
estándar de Laravel.

Condiciones aplicadas a la bandeja:

- Experiencia con estado `pending`.
- Experiencia no eliminada lógicamente.
- Revisión enviada (`submitted_at` distinto de `null`).
- Revisión vigente.
- Sin decisión previa de moderación.
- Título, descripción y resultado no vacíos.
- Al menos una fotografía con metadatos válidos.

Las fotografías no se devuelven como archivos en este listado.

**Orden:** fecha de envío ascendente y, después, ID ascendente.

## 4. Detalle de una revisión

### GET `/moderation/experiences/{experience}/revisions/{revision}`

Devuelve la información necesaria para que un administrador
inspeccione una revisión pendiente.

La revisión debe pertenecer a la experiencia indicada y cumplir
las condiciones de estado, envío, vigencia y validez exigidas
por la Action de consulta.

La respuesta contiene dos objetos principales.

### `experience`

- `id`
- `status`
- `author.id`
- `author.name`

### `revision`

Incluye:

- Identificador, número de versión y fecha de envío.
- Título, descripción y resultado.
- Observaciones y características del diseño.
- Identificadores y características del material.
- Tipo de trabajo.
- Tecnología láser, máquina y software.
- Parámetros técnicos variables.
- Configuraciones Hatch y sus parámetros.
- Fotografías y sus URL protegidas.

Ejemplo reducido:

```json
{
  "experience": {
    "id": 12,
    "status": "pending",
    "author": {
      "id": 5,
      "name": "Usuario de ejemplo"
    }
  },
  "revision": {
    "id": 24,
    "version_number": 1,
    "title": "Grabado sobre MDF",
    "description": "Procedimiento utilizado.",
    "result": "Grabado uniforme.",
    "material_id": 1,
    "material": {
      "id": 1,
      "name": "MDF"
    },
    "technical_parameters": [
      {
        "id": 10,
        "name": "Potencia",
        "value": "60",
        "unit": "%",
        "value_type": "number",
        "observation": null,
        "display_order": 1
      }
    ],
    "hatch_configurations": [
      {
        "id": 7,
        "name": "Hatch principal",
        "observation": null,
        "display_order": 1,
        "parameters": [
          {
            "id": 9,
            "name": "Velocidad",
            "value": "100",
            "unit": "mm/s",
            "value_type": "number",
            "display_order": 1
          }
        ]
      }
    ],
    "photos": [
      {
        "id": 8,
        "file_name": "resultado.jpg",
        "mime_type": "image/jpeg",
        "file_size": 12500,
        "alt_text": "Resultado del grabado",
        "display_order": 1,
        "url": "https://servidor.example/experience-photos/8"
      }
    ]
  }
}
```

Los identificadores, fechas y URL del ejemplo son ilustrativos.
Se omitieron campos opcionales para simplificar el ejemplo.

**Fotografías:** no se expone el campo físico `path`.

La URL se obtiene de `revision.photos[*].url` y requiere
autorización mediante `GET /experience-photos/{photo}`.

Una revisión que ya no está pendiente de moderación no puede
consultarse mediante este endpoint.

### Consulta directa desde Livewire (SCRUM-240)

`App\Actions\Moderations\GetModerationRevisionDetail` expone:

```php
public function execute(User $moderator, int $experienceId, int $revisionId): array
```

`$moderator` es el usuario autenticado de la sesión (`App\Models\User`).
`$experienceId` y `$revisionId` identifican exactamente la experiencia y su
revisión. El resultado PHP contiene `experience` y `revision`, con las mismas
claves que el JSON del detalle:

- `experience` incluye `id`, `status` y `author` con `id` y `name`.
- `revision` incluye `id`, `version_number`, `title`, `description`, `result`,
  `observations`, `design_characteristics`, `material_id`, `material_color`,
  `material_variant`, `material_thickness`, `material_thickness_unit`,
  `work_type_id`, `laser_technology_id`, `machine_id`, `software_id` y
  `submitted_at`.
- `material`, `work_type` y `laser_technology` son objetos con `id` y `name`,
  o `null`. `machine` agrega `brand`, `nominal_power` y `laser_technology_id`.
  `software` agrega `version`. Tanto `machine` como `software` admiten `null`.
- `technical_parameters`, `hatch_configurations` y `photos` mantienen las claves
  del ejemplo. Estas listas y los `parameters` de cada Hatch se ordenan por
  `display_order` y luego por `id`, ambos ascendentes. Una lista vacía se
  representa como `[]`.

Los identificadores, números de versión, tamaños en bytes y órdenes son
enteros. Las referencias opcionales a tecnología, máquina y software, los
órdenes opcionales y los textos opcionales conservan `null`. El espesor se
entrega como cadena decimal de tres posiciones o `null`, y el valor de cada
parámetro es textual. `submitted_at` es un objeto de fecha en PHP que se
serializa como cadena ISO 8601 en UTC en HTTP. Si hay `machine_id`, el objeto
`laser_technology` se obtiene de la máquina. El escalar
`revision.laser_technology_id` conserva el valor almacenado en la revisión.

La Action aplica `ExperiencePolicy::viewModerationQueue` antes de buscar los
identificadores. Un usuario sin verificar, sin rol `administrador` o sin
cualquiera de los dos permisos efectivos recibe `AuthorizationException`
(403 en HTTP). La autenticación y la respuesta a invitados corresponden al
middleware HTTP o al punto de entrada de Livewire.

La experiencia debe existir, estar en `pending` y contar como visible bajo
borrado lógico. La revisión debe pertenecer a esa experiencia, estar enviada,
carecer de moderaciones previas y satisfacer los filtros SQL `TRIM` de título,
descripción y resultado. Se exige al menos una foto con MIME admitido y tamaño
positivo dentro del máximo configurado. Si la revisión satisface el filtro,
se proyectan todas sus fotos. La consulta trabaja con metadatos.

Una búsqueda fallida de la experiencia o de la revisión con esos filtros
produce `ModelNotFoundException`. Una revisión encontrada cuyo número de
versión ya no es el máximo produce `HttpException` 404. Ambos mecanismos
devuelven 404 en HTTP.

Para consumir el detalle en el servidor desde Livewire:

1. Proteger ambas propiedades de identificador con
   `#[Locked]` (`Livewire\Attributes\Locked`) e inicializarlas en el servidor.
2. Obtener el usuario autenticado de la sesión e invocar
   `$action->execute($moderator, $this->experienceId, $this->revisionId)`
   con la Action resuelta por el contenedor. La llamada es directa.
3. Mostrar las imágenes con `revision.photos[*].url`. Cada URL conserva su
   autorización y el archivo puede dejar de estar disponible tras la consulta.
4. Usar las operaciones autorizadas de aprobación o rechazo para tomar una
   decisión. Esas operaciones vuelven a validar la elegibilidad con sus reglas
   definitivas.

## 5. Aprobación de una revisión

### POST `/moderation/experiences/{experience}/revisions/{revision}/approve`

Aprueba la revisión vigente enviada a moderación.

Cuerpo JSON opcional:

```json
{
  "observation": "Experiencia correctamente documentada."
}
```

Validación:

- `observation`: texto opcional, admite `null`, máximo 2000 caracteres.

Condiciones principales:

- El administrador debe estar autorizado.
- La experiencia debe estar pendiente y no eliminada.
- La revisión debe ser la vigente.
- Debe haber sido enviada.
- No debe tener una decisión anterior.
- Debe conservar sus datos descriptivos obligatorios.
- Debe existir al menos una fotografía válida y disponible.

La Action `ApproveExperienceRevision` registra la decisión
y actualiza el estado de la experiencia a `approved`.

**Respuesta exitosa: 200 OK.**

```json
{
  "experience": {
    "id": 12,
    "status": "approved"
  },
  "revision": {
    "id": 24,
    "version_number": 1
  },
  "moderation": {
    "id": 3,
    "moderator_id": 2,
    "decision": "approved",
    "reason": null,
    "observation": "Experiencia correctamente documentada.",
    "reviewed_at": "2026-11-23T13:00:00.000000Z"
  }
}
```

Una aprobación exitosa conserva el historial de revisiones.

## 6. Rechazo de una revisión

### POST `/moderation/experiences/{experience}/revisions/{revision}/reject`

Rechaza la revisión vigente enviada a moderación.

Cuerpo JSON:

```json
{
  "reason": "Los parámetros técnicos requieren correcciones.",
  "observation": "Revisar la potencia utilizada."
}
```

Validaciones:

- `reason`: texto obligatorio, máximo 2000 caracteres.
- `reason` no puede contener solamente espacios.
- `observation`: texto opcional, admite `null`, máximo 2000 caracteres.

La Action `RejectExperienceRevision` registra la decisión
y cambia el estado de la experiencia a `rejected`.

**Respuesta exitosa: 200 OK.**

```json
{
  "experience": {
    "id": 12,
    "status": "rejected"
  },
  "revision": {
    "id": 24,
    "version_number": 1
  },
  "moderation": {
    "id": 4,
    "moderator_id": 2,
    "decision": "rejected",
    "reason": "Los parámetros técnicos requieren correcciones.",
    "observation": "Revisar la potencia utilizada.",
    "reviewed_at": "2026-11-23T13:05:00.000000Z"
  }
}
```

El historial se conserva para que el autor pueda consultar
la decisión e iniciar el flujo de corrección correspondiente.

## 7. Códigos de respuesta HTTP

| Código | Significado |
|---|---|
| 200 | Consulta o decisión exitosa |
| 401 | Usuario no autenticado |
| 403 | Usuario sin permisos o correo no verificado |
| 404 | Experiencia o revisión inexistente, ajena a la relación o no disponible para el detalle |
| 422 | Datos inválidos o transición de moderación no permitida |
| 419 | Posible error de sesión o token CSRF |

Los errores de validación utilizan el objeto `errors` de Laravel.

Ejemplo:

```json
{
  "message": "The reason field is required.",
  "errors": {
    "reason": [
      "The reason field is required."
    ]
  }
}
```

El idioma exacto de los mensajes depende de la configuración
de traducciones de Laravel.

## 8. Recomendaciones de integración frontend

La interfaz del moderador debería seguir este flujo:

1. Consultar `GET /moderation/revisions`.
2. Mostrar las experiencias pendientes mediante tarjetas o tabla.
3. Al seleccionar una experiencia, consultar el detalle HTTP.
4. Presentar descripción, información técnica, Hatch y fotografías.
5. Permitir aprobar con observación opcional.
6. Permitir rechazar con motivo obligatorio.
7. Después de una decisión exitosa, actualizar la bandeja.

No mostrar botones de decisión a usuarios no autorizados.

No inferir que una experiencia está lista para moderarse
únicamente por `status: pending`: debe haberse enviado.

Después de una decisión exitosa, la revisión deja de estar
disponible en la bandeja de pendientes.

### Requisitos para peticiones desde Blade o JavaScript

- Usar `Accept: application/json`.
- Usar `Content-Type: application/json` al enviar JSON.
- Mantener la sesión con `credentials: 'same-origin'`.
- Incluir el token CSRF de Laravel en las solicitudes POST.
- Manejar errores 401, 403, 404, 419 y 422.
- Evitar ejecutar dos veces una misma decisión.

Ejemplo simplificado:

```javascript
async function approveRevision(experienceId, revisionId, observation) {
  const csrfToken = document.querySelector(
    'meta[name="csrf-token"]'
  )?.content;

  const response = await fetch(
    `/moderation/experiences/${experienceId}/revisions/${revisionId}/approve`,
    {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': csrfToken ?? '',
      },
      body: JSON.stringify({ observation }),
    }
  );

  const data = await response.json();

  if (!response.ok) {
    throw data;
  }

  return data;
}
```

## 9. Seguridad y trazabilidad

El módulo utiliza las Policies de experiencias y las Actions
de moderación existentes.

Las decisiones:

- Se vinculan con una revisión específica.
- Registran el administrador responsable.
- Conservan fecha, decisión, motivo y observación.
- No sobrescriben decisiones anteriores.
- No modifican el historial de versiones.
- Impiden moderar revisiones históricas o no enviadas.
- Respetan las experiencias eliminadas lógicamente.

Las fotografías se consultan a través de rutas protegidas,
sin exponer sus rutas físicas.

## 10. Verificación y alcance

La implementación local de SCRUM-212 superó:

- 446 pruebas automatizadas.
- 1689 aserciones.
- Laravel Pint sin incidencias.
- PHPStan sin errores.
- `git diff --check` sin errores.

Estas verificaciones corresponden a la rama local de trabajo,
antes de la revisión del Pull Request.

El alcance incluye la bandeja administrativa, el detalle técnico
y las decisiones de aprobación y rechazo.

No incluye las interfaces visuales ni funcionalidades del chatbot.

Para las operaciones que realiza el autor sobre sus experiencias,
consultar `docs/experiences-http-contract.md`.
