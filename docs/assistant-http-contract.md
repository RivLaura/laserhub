# Comunidad Láser — Contrato HTTP del asistente de IA

SCRUM-194 · Para la integración del frontend (Alejandro, SCRUM-171 y SCRUM-197). Detalle del funcionamiento interno en [docs/ai/rag.md](ai/rag.md).

## Operaciones y sesión

| Método | Ruta | Nombre Laravel | Respuesta exitosa |
|---|---|---|---|
| POST | `/assistant/ask` | `assistant.ask` | `200` con la respuesta del asistente |

La ruta usa los middleware `web`, `auth`, `verified` y `throttle:assistant` (ver [Límite de consultas](#límite-de-consultas)). La sesión web se transmite con la cookie del navegador: desde el mismo origen, usar `fetch` con `credentials: 'same-origin'`.

Al ser un `POST` del grupo `web`, exige el token CSRF:
- enviar el header `X-XSRF-TOKEN` con el valor de la cookie `XSRF-TOKEN` (lo hace Axios solo), o `X-CSRF-TOKEN` con el token del `<meta name="csrf-token">`;
- enviar `Accept: application/json` y `Content-Type: application/json` para recibir errores JSON;
- sin token válido, la respuesta es `419`.

| Perfil | `POST /assistant/ask` |
|---|---|
| Visitante | `401` |
| Autenticado sin verificar el correo | `403` |
| Autenticado y verificado (cualquier rol) | `200`, o `429` si superó el límite de consultas |

## Pedido

```http
POST /assistant/ask
Accept: application/json
Content-Type: application/json
X-XSRF-TOKEN: …

{"question": "¿Qué parámetros uso para grabar madera de pino con un láser de diodo?"}
```

| Campo | Tipo y restricciones |
|---|---|
| `question` | Cadena obligatoria, de hasta 1000 caracteres después de recortar espacios (configurable con `AI_MAX_QUESTION_LENGTH`). Vacía o solo espacios da `422`. |

**Sin historial:** cada consulta es independiente y el asistente no recuerda las anteriores. Los campos extra (por ejemplo `history`) se ignoran.

## Respuesta

Siempre `200` con este objeto, incluso si la IA falla: el estado va en `status` y `degraded`, no en el código HTTP. Las claves vienen siempre, en este orden.

| Campo | Tipo | Cuándo es `null` / vacío |
|---|---|---|
| `question` | cadena | Nunca: la consulta tal como llegó. |
| `status` | cadena | Nunca. Ver [Valores de status](#valores-de-status). |
| `origin` | cadena | Nunca. Ver [Valores de origin](#valores-de-origin). |
| `backed_by_community` | booleano | `true` solo con `community` y `partial`. |
| `notice` | cadena | Nunca: el estado de la evidencia (o del asistente). |
| `answer` | cadena o `null` | `null` salvo con `origin` `community_context` o `ai_orientation`. |
| `orientation_label` | cadena o `null` | `null` si y solo si `answer` es `null`. |
| `disclaimer` | cadena | Nunca: advertencia permanente, en todas las respuestas. |
| `unverified_warning` | cadena o `null` | `null` salvo que se haya descartado el texto de la IA por valores no verificados. |
| `sources` | arreglo | `[]` sin experiencias que mostrar. |
| `sources[].ref` | cadena | `"E1"`, `"E2"`…: corresponde a la cita `[E1]` del `answer`. |
| `sources[].experience_id`, `sources[].revision_id` | enteros | Nunca. |
| `sources[].title`, `sources[].material` | cadenas | Nunca. |
| `sources[].work_type`, `sources[].technology`, `sources[].machine` | cadena o `null` | `null` si la experiencia no lo indica. |
| `sources[].parameters` | arreglo de cadenas | `[]` sin parámetros. |
| `sources[].relevance`, `sources[].relevance_reason` | cadenas | Nunca (`exacta`, `parcial`…). |
| `sources[].cited` | booleano | `false` si el `answer` no la cita o no hay `answer`. |
| `sources[].url` | cadena | Nunca: ruta relativa al detalle JSON (`GET /experiences/{id}`, con sesión). |
| `sources_label` | cadena o `null` | `null` si `sources` es `[]`. |
| `provider` | cadena o `null` | `null` si el modelo no respondió. Informativo: no mostrarlo como respaldo. |
| `degraded` | booleano | `true` si el modelo no estuvo disponible o hubo una falla inesperada. |
| `timestamp` | cadena ISO 8601 | Nunca. |
| `response_time_ms` | entero | Nunca: tiempo total del servidor, en milisegundos. |

Las fuentes no traen datos del autor.

### Valores de status

| `status` | Significado |
|---|---|
| `community` | Hay experiencias aprobadas que respaldan la consulta. |
| `partial` | Hay experiencias relacionadas, pero no coinciden del todo (otro material, tecnología o trabajo). |
| `insufficient` | La consulta es del tema, pero no hay experiencias que la respalden. |
| `out_of_scope` | La consulta no es de grabado o corte láser. |
| `unavailable` | Falla inesperada del asistente. `degraded: true`, sin `answer` ni fuentes. |

Si el modelo de IA está caído pero hay evidencia, **no** es `unavailable`: viene `community` o `partial` con `origin: sources_only` y `degraded: true`.

### Valores de origin

`community_context` (el modelo redactó con las experiencias), `sources_only` (solo las experiencias: modelo caído o texto descartado), `ai_orientation` (orientación general sin evidencia, apagada por defecto) y `none` (sin `answer` ni fuentes). Detalle en [rag.md, Origen de la respuesta](ai/rag.md#origen-de-la-respuesta).

## Ejemplos

Datos ficticios, recortados a los campos que cambian entre casos.

**Respaldada por la comunidad.**

```json
{
  "question": "¿Qué parámetros uso para grabar pino con un diodo?",
  "status": "community",
  "origin": "community_context",
  "backed_by_community": true,
  "notice": "Respuesta respaldada por experiencias aprobadas de Comunidad Láser.",
  "answer": "La comunidad grabó pino de 3 mm con un diodo [E1]: Potencia 60 % y Velocidad 2000 mm/min.",
  "orientation_label": "Redactado por IA a partir de las experiencias aprobadas citadas. Verificá los valores en cada experiencia.",
  "disclaimer": "Respuesta orientativa: los resultados pueden variar según la máquina, el material y las condiciones de trabajo. …",
  "unverified_warning": null,
  "sources": [
    {"ref": "E1", "experience_id": 12, "revision_id": 30, "title": "Grabado en pino 3 mm", "material": "Madera (Pino, 3 mm)", "work_type": "Grabado", "technology": "Diodo", "machine": "xTool D1 10W", "parameters": ["Parámetros: Potencia: 60 %; Velocidad: 2000 mm/min"], "relevance": "exacta", "relevance_reason": "mismo material, misma tecnología, mismo tipo de trabajo", "cited": true, "url": "/experiences/12"}
  ],
  "sources_label": "Experiencias de la comunidad usadas como respaldo",
  "provider": "gemini",
  "degraded": false,
  "timestamp": "2026-11-26T10:00:00+00:00",
  "response_time_ms": 2350
}
```

**Sin evidencia, con orientación general** (solo si está habilitada).

```json
{
  "status": "insufficient",
  "origin": "ai_orientation",
  "backed_by_community": false,
  "notice": "La base de conocimiento no tiene experiencias aprobadas sobre corcho, por lo que no puedo proporcionar una configuración comprobada.",
  "answer": "Para el corcho conviene considerar el espesor y la densidad… Hacé una matriz de pruebas en material de descarte.",
  "orientation_label": "Orientación general generada por IA, sin experiencias de Comunidad Láser que la respalden. …",
  "unverified_warning": null,
  "sources": [],
  "sources_label": null,
  "provider": "gemini",
  "degraded": false
}
```

**Solo experiencias.** Con el modelo caído viene `degraded: true` y el aviso `community_without_ai`. Si se descartó el texto por valores no verificados, viene `degraded: false`, el `notice` normal y `unverified_warning`.

```json
{
  "status": "community",
  "origin": "sources_only",
  "notice": "El asistente de IA no está disponible, pero estas experiencias aprobadas coinciden con tu consulta.",
  "answer": null,
  "orientation_label": null,
  "unverified_warning": null,
  "sources": [{"ref": "E1", "experience_id": 12, "cited": false, "url": "/experiences/12"}],
  "sources_label": "Experiencias aprobadas encontradas",
  "provider": null,
  "degraded": true
}
```

**Falla inesperada.**

```json
{
  "status": "unavailable",
  "origin": "none",
  "backed_by_community": false,
  "notice": "El asistente de IA no está disponible en este momento. El resto de la plataforma sigue funcionando.",
  "answer": null,
  "orientation_label": null,
  "disclaimer": "Respuesta orientativa: …",
  "unverified_warning": null,
  "sources": [],
  "sources_label": null,
  "provider": null,
  "degraded": true
}
```

## Presentación

Orden: `notice` → `orientation_label` → `answer` → `unverified_warning` → `sources_label` → `sources` → `disclaimer`.

En resumen (reglas completas en la [nota para el frontend de rag.md](ai/rag.md#tratamiento-diferenciado)):
- `notice` y `disclaimer` se muestran **siempre**. El `disclaimer` va en un lugar fijo y visible, nunca en un tooltip.
- Usar los rótulos del backend; si uno viene `null`, no mostrar nada en su lugar.
- `ai_orientation` se ve distinto de una respuesta respaldada y nunca muestra fuentes.
- `unverified_warning`, si viene, como aviso visible antes de las fuentes.
- Las fuentes con `cited: false`, aparte ("También consultadas").

**Tiempo de respuesta.** Puede tardar varios segundos, y más con Ollama o cuando hay una corrección por valores no verificados. Mostrar un estado de "pensando" y deshabilitar el envío hasta recibir la respuesta.

## Límite de consultas

SCRUM-200. Cada usuario tiene dos topes que se aplican a la vez, para cuidar la cuota de Gemini y evitar abusos:

| Tope | Por defecto | Variable de entorno |
|---|---|---|
| Por minuto | 10 consultas | `AI_RATE_LIMIT_PER_MINUTE` |
| Por día | 200 consultas | `AI_RATE_LIMIT_PER_DAY` |

- El límite es **por usuario**: lo que consulta uno no afecta a otro.
- Cuenta **todo pedido** que pasa `auth` y `verified`, también los inválidos (`422`): el límite se aplica antes de validar la consulta. Un visitante recibe `401` y un usuario sin verificar `403`, sin consumir el límite.
- Al pasarse, la respuesta es `429`, no se consulta al modelo y el cuerpo es:

```json
{
  "message": "Hiciste demasiadas consultas seguidas. Esperá un momento y volvé a intentar.",
  "retry_after": 42
}
```

| Campo | Tipo |
|---|---|
| `message` | Cadena para mostrar al usuario. |
| `retry_after` | Entero: segundos que faltan para poder volver a consultar. Con el tope diario puede ser de horas. |

El header `Retry-After` trae el mismo valor en segundos (además vienen `X-RateLimit-Limit` y `X-RateLimit-Remaining`).

**Qué hacer en el frontend:** mostrar `message` y deshabilitar el envío hasta que pasen `retry_after` segundos (por ejemplo, con una cuenta regresiva). No reintentar automáticamente antes.

## Errores

| Estado | Cuándo ocurre |
|---|---|
| `401` | Sin sesión, con `Accept: application/json`. |
| `403` | Usuario autenticado que no verificó su correo. |
| `405` | Método distinto de `POST` (por ejemplo `GET`). |
| `419` | Falta el token CSRF o venció la sesión. |
| `422` | `question` falta, no es una cadena, está vacía o supera el máximo. |
| `429` | El usuario superó el límite de consultas por minuto o por día. Cuerpo `{message, retry_after}` y header `Retry-After`; ver [Límite de consultas](#límite-de-consultas). |

La IA nunca produce un `500`: sus fallas vienen como `200` con `status` `unavailable` o `degraded: true`. Los errores JSON incluyen `message`; en `422`, `errors` agrupa los mensajes por campo (el texto depende del idioma).

```json
{
  "message": "The question field is required.",
  "errors": {
    "question": ["The question field is required."]
  }
}
```
