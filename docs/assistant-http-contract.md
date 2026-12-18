# Comunidad Láser — Contrato HTTP del asistente de IA

SCRUM-194 · Para la integración del frontend (Alejandro, SCRUM-171 y SCRUM-197). Detalle del funcionamiento interno en [docs/ai/rag.md](ai/rag.md).

## Operaciones y sesión

| Método | Ruta | Nombre Laravel | Respuesta exitosa |
|---|---|---|---|
| POST | `/assistant/ask` | `assistant.ask` | `200` con la respuesta del asistente |
| GET | `/assistant/health` | `assistant.health` | `200` (`ok` o `degraded`) o `503` (`unavailable`) con el estado del asistente |

Las dos rutas usan los middleware `web`, `auth` y `verified`. `assistant.ask` usa además `throttle:assistant` (ver [Límite de consultas](#límite-de-consultas)) y `assistant.health`, `throttle:30,1` (ver [Disponibilidad del asistente](#disponibilidad-del-asistente)). La sesión web se transmite con la cookie del navegador: desde el mismo origen, usar `fetch` con `credentials: 'same-origin'`.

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
| `reset` | Booleano opcional. `true` empieza una conversación nueva (asistente conversacional). |

**Conversación (laboratorio):** con `AI_CONVERSATION_ENABLED=true`, el servidor guarda en la sesión de cada usuario una ficha del trabajo (material, láser, forma de la pieza…), compartida con el widget. El cliente no la envía ni la recibe, y el historial nunca se reenvía al proveedor: los campos extra (por ejemplo `history`) se siguen ignorando. Con la conversación apagada, cada consulta es independiente. Ver [asistente conversacional](ai/asistente-conversacional.md).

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
| `clarification` | objeto o `null` | `null` salvo con `status` `clarification`: `{questions: [{slot, text, options}], round}`. |
| `interpretation` | objeto o `null` | `null` fuera de una conversación: `{summary, unknown, notes}` con lo que entendió el asistente, los datos sin confirmar y las advertencias. |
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
| `clarification` | Faltan datos del trabajo: el asistente pregunta antes de buscar. Sin `answer` ni fuentes, con `clarification`. |
| `general` | Pregunta de láser que no pide parámetros, respondida con conocimiento general (`origin: ai_knowledge`), sin fuentes ni cifras de configuración. |

Si el modelo de IA está caído pero hay evidencia, **no** es `unavailable`: viene `community` o `partial` con `origin: sources_only` y `degraded: true`.

### Valores de origin

`community_context` (el modelo redactó con las experiencias), `ai_knowledge` (respuesta general sobre láser, sin experiencias), `community_summary` (modo suggestion: Laravel armó la sugerencia con los valores registrados porque el modelo no respondió o su texto no se pudo verificar), `sources_only` (solo las experiencias: modelo caído o texto descartado), `ai_orientation` (orientación general sin evidencia, apagada por defecto) y `none` (sin `answer` ni fuentes). Detalle en [rag.md, Origen de la respuesta](ai/rag.md#origen-de-la-respuesta).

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

## Disponibilidad del asistente

SCRUM-201. Permite saber, antes de consultar, si la IA está disponible: por ejemplo, para mostrar un aviso al abrir el chat.

```http
GET /assistant/health
Accept: application/json
```

| Campo | Tipo |
|---|---|
| `status` | Cadena: `ok`, `degraded` o `unavailable`. |
| `notice` | Cadena para mostrar al usuario, según `status`. |
| `sources_available` | Booleano, siempre `true`: la búsqueda de experiencias no depende de la IA. |
| `providers` | Arreglo con un objeto por proveedor de la cadena: el principal y, si hay, el alternativo. |
| `providers[].name` | Cadena: `gemini` u `ollama`. |
| `providers[].role` | Cadena: `primary` o `fallback`. |
| `providers[].configured` | Booleano: tiene la configuración necesaria (por ejemplo, la clave de Gemini). |
| `providers[].reachable` | Booleano: respondió a la verificación. |
| `providers[].cooling_down` | Booleano: está en pausa tras una falla reciente ([contingencia](ai/contingencia.md#pausa-de-proveedores-caídos)). |
| `providers[].simulated` | Booleano: caída simulada para demostraciones (`AI_SIMULATE_UNAVAILABLE`, nunca en producción). |
| `providers[].indexed_experiences` | Entero: experiencias indexadas con el modelo de embeddings de ese proveedor ([embeddings](ai/embeddings.md)). `0` si no está configurado o todavía no se generó el índice. |
| `providers[].detail` | Cadena o `null`: texto de diagnóstico. Nunca trae URL, clave ni mensajes internos. |
| `checked_at` | Cadena ISO 8601: cuándo se verificó. |

| `status` | Cuándo | HTTP |
|---|---|---|
| `ok` | El principal responde y no está en pausa. | `200` |
| `degraded` | Solo responde el alternativo, o el principal responde pero está en pausa. | `200` |
| `unavailable` | No responde ningún proveedor, o no hay ninguno configurado. | `503` |

Con `unavailable`, `POST /assistant/ask` **sigue funcionando**: devuelve las experiencias que coinciden sin redacción de la IA (`origin: sources_only`, `degraded: true`).

Ejemplos con datos ficticios:

```json
{
  "status": "ok",
  "notice": "El asistente de IA está disponible.",
  "sources_available": true,
  "providers": [
    {"name": "gemini", "role": "primary", "configured": true, "reachable": true, "cooling_down": false, "simulated": false, "indexed_experiences": 10, "detail": "API disponible."},
    {"name": "ollama", "role": "fallback", "configured": true, "reachable": true, "cooling_down": false, "simulated": false, "indexed_experiences": 10, "detail": "Modelos disponibles."}
  ],
  "checked_at": "2026-11-27T10:00:00+00:00"
}
```

```json
{
  "status": "degraded",
  "notice": "El asistente de IA funciona con el proveedor de respaldo: las respuestas pueden tardar más de lo habitual.",
  "sources_available": true,
  "providers": [
    {"name": "gemini", "role": "primary", "configured": true, "reachable": false, "cooling_down": false, "simulated": true, "indexed_experiences": 10, "detail": "Caída simulada (AI_SIMULATE_UNAVAILABLE)."},
    {"name": "ollama", "role": "fallback", "configured": true, "reachable": true, "cooling_down": false, "simulated": false, "indexed_experiences": 10, "detail": "Modelos disponibles."}
  ],
  "checked_at": "2026-11-27T10:00:00+00:00"
}
```

```json
{
  "status": "unavailable",
  "notice": "El asistente de IA no está disponible en este momento. Igual podés consultar: te mostramos las experiencias aprobadas que coinciden, sin redacción de la IA.",
  "sources_available": true,
  "providers": [
    {"name": "gemini", "role": "primary", "configured": true, "reachable": false, "cooling_down": true, "simulated": false, "indexed_experiences": 10, "detail": "Sin conexión con la API."}
  ],
  "checked_at": "2026-11-27T10:00:00+00:00"
}
```

- **Caché:** el resultado se guarda 30 segundos (`AI_HEALTH_CACHE_SECONDS`; con `0` no se cachea), así que puede reflejar el estado de hasta ese tiempo atrás (`checked_at`). Un proveedor simulado o sin configurar no se consulta.
- **Límite:** tiene su propio límite de 30 pedidos por minuto por usuario y **no consume** el [límite de consultas](#límite-de-consultas) del asistente. Al pasarlo, responde `429` con el formato estándar de Laravel.

**Qué hacer en el frontend:** consultarlo al abrir el chat. Con `degraded` o `unavailable`, mostrar el `notice` como aviso, **sin bloquear** la consulta: el asistente igual devuelve experiencias. No hace falta consultarlo antes de cada pregunta.

## Bienvenida y sugerencias

SCRUM-195. Por ahora **no hay ruta HTTP**: el widget (`resources/views/components/⚡assistant.blade.php`) llama directo a `ChatbotService::welcome()` y `suggestions()`. Si después se expone, estos son los campos:

| Campo | Tipo | Origen | Qué es |
|---|---|---|---|
| `welcome` | cadena | `config('ai.assistant.welcome')` | Primer mensaje del asistente: qué hace, que prioriza las experiencias aprobadas y que responde una consulta por vez. |
| `suggestions` | lista de cadenas | `config('ai.assistant.suggestions')` | Preguntas sugeridas (hoy 4), sin entradas vacías. La lista puede venir vacía. |

- La bienvenida se muestra siempre como primer mensaje; las sugerencias, solo mientras no haya consultas (vuelven al limpiar el chat).
- Tocar una sugerencia equivale a escribirla: pasa por la misma validación y consume el mismo [límite de consultas](#límite-de-consultas).
- Cada sugerencia tiene respaldo de la comunidad (`status: community`) en los datos de prueba (`AiExperienceSeeder`) y en la demo local (`SampleDataSeeder`); `tests/Feature/Ai/AssistantWidgetTest.php` lo comprueba.

## Errores

| Estado | Cuándo ocurre |
|---|---|
| `401` | Sin sesión, con `Accept: application/json`. |
| `403` | Usuario autenticado que no verificó su correo. |
| `405` | Método no admitido (por ejemplo `GET /assistant/ask`). |
| `419` | Falta el token CSRF o venció la sesión. |
| `422` | `question` falta, no es una cadena, está vacía o supera el máximo. |
| `429` | El usuario superó el límite de consultas por minuto o por día. Cuerpo `{message, retry_after}` y header `Retry-After`; ver [Límite de consultas](#límite-de-consultas). En `GET /assistant/health`, más de 30 pedidos por minuto. |
| `503` | Solo en `GET /assistant/health`: ningún proveedor de IA disponible (`status: unavailable`). El cuerpo es el mismo de un `200`. |

La IA nunca produce un `500`: sus fallas vienen como `200` con `status` `unavailable` o `degraded: true`. Los errores JSON incluyen `message`; en `422`, `errors` agrupa los mensajes por campo (el texto depende del idioma).

```json
{
  "message": "The question field is required.",
  "errors": {
    "question": ["The question field is required."]
  }
}
```
