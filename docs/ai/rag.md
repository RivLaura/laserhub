# Estrategia RAG (SCRUM-160)

`App\Services\Ai\RagService::query($question)` responde una consulta usando como fuente interna **solo experiencias aprobadas y pertinentes**.

- El modelo nunca accede a la base: recibe únicamente el CONTEXTO que arma Laravel.
- `AiManager` sanitiza todo lo que sale (SCRUM-173), elige Gemini u Ollama y aplica la contingencia. El RAG no depende del proveedor.

## Flujo

1. Laravel descarta consultas vacías, normaliza los saltos de línea y sanitiza la consulta. Una omisión completa termina en `insufficient`; `TopicGuard` comprueba el tema con la pregunta original.
2. Compara los criterios reconocidos de la consulta original y la sanitizada. Si se pierden criterios o se detectan patrones de control, informa insuficiencia antes de contactar a un proveedor.
3. Recupera candidatas publicables y las evalúa con `EvidenceStatus::assess()`. La recuperación estructurada sigue disponible si no hay vectores vigentes o falla la búsqueda híbrida.
4. Selecciona campos completos sanitizados dentro del presupuesto. Excluye campos inutilizables y bloques sin contenido sustantivo, asigna referencias consecutivas a los bloques aceptados y reevalúa con sus campos efectivos.
5. Laravel construye el aviso a partir de esa cobertura. Si no queda evidencia, puede ofrecer orientación independiente cuando está habilitada.
6. Envía las instrucciones controladas en el sistema y, en un mensaje de usuario, el bloque `CONTEXTO`, seguido de `CONSULTA`. Los campos recuperados y la consulta son datos no confiables. Solo la configuración controlada define las instrucciones parciales.
7. Verifica las atribuciones del proveedor y renderiza el texto en Laravel. Ante una respuesta inválida, admite una corrección en ese mismo proveedor cuando está habilitada. Si falla, descarta la redacción y conserva las fuentes efectivas. Laravel agrega avisos, rótulos y la advertencia permanente.

La sanitización usa heurísticas de minimización. El filtro de instrucciones reconoce ciertos intentos de aparentar roles, separadores o citas y descarta contenido incompatible. Estos controles tienen cobertura limitada frente a formulaciones inéditas. La verificación determinista de procedencia y el rechazo de prosa comunitaria libre siguen siendo obligatorios aunque un texto supere el filtro.

## Contrato de respuesta

```
question, status (community|partial|insufficient|out_of_scope|unavailable), origin, backed_by_community, notice, answer,
orientation_label (?string), disclaimer (string, siempre presente), unverified_warning (?string),
sources: [{ref, experience_id, revision_id, title, material, work_type, technology, machine,
           parameters[], relevance, relevance_reason, cited, url}],
sources_label (?string), provider, degraded, timestamp (ISO-8601)
```

`backed_by_community` es `true` solo en `community` y `partial`. Las fuentes no traen datos del autor. `origin`, `cited` y `url` se explican en [Origen de la respuesta](#origen-de-la-respuesta); `orientation_label` y `sources_label`, en [Tratamiento diferenciado](#tratamiento-diferenciado); `disclaimer`, en [Advertencia permanente](#advertencia-permanente); `unverified_warning`, en [Validación de valores técnicos](#validación-de-valores-técnicos).

**Endpoint (SCRUM-194).** El frontend lo consume con `POST /assistant/ask` (`AssistantController` → `ChatbotService::ask()`), solo para usuarios verificados. `ChatbotService` nunca lanza: agrega `response_time_ms` al final y, ante una falla inesperada, responde con `status: unavailable` (`RagService::unavailable()`: aviso `ai_unavailable`, `degraded: true`, sin `answer` ni fuentes). La caída de un proveedor no es `unavailable`: sigue siendo `sources_only` con `degraded: true`. Contrato HTTP completo: [docs/assistant-http-contract.md](../assistant-http-contract.md). Cada usuario tiene un límite de consultas por minuto y por día (SCRUM-200, `throttle:assistant`, `429`): ver [Límite de consultas](../assistant-http-contract.md#límite-de-consultas).

**Ejemplos** (datos demo, respuesta real de Gemini):

| Consulta | status | notice | answer | sources |
|---|---|---|---|---|
| ¿Qué parámetros uso para grabar madera de pino con un láser de diodo? | `community` | Respuesta respaldada por experiencias aprobadas de Comunidad Láser. | "Para grabar madera de pino (3 mm) con un láser de diodo en la máquina xTool D1 10W, … Potencia: 60 %; Velocidad: 2000 mm/min; … [E1]." | E1 pino (revision_id 1) |
| Quiero grabar madera | `partial` | Respaldo parcial: preguntaste por madera en general y las experiencias son de madera (pino, 3 mm)… | "La comunidad registró madera (pino, 3 mm) y esos valores valen para ese material… [E1]." | E1 pino |
| ¿Cómo grabo corcho? | `insufficient` | La base de conocimiento no tiene experiencias aprobadas sobre corcho… | `null` | — |
| ¿Cuál es la capital de Francia? | `out_of_scope` | Solo puedo ayudarte con grabado y corte láser… | `null` | — |
| (proveedor caído) pino con diodo | `community`, `degraded: true` | El asistente de IA no está disponible, pero estas experiencias aprobadas coinciden con tu consulta. | `null` | E1 pino |

## Origen de la respuesta

SCRUM-168 (RF20). Cada respuesta indica de forma verificable de dónde sale.

| `origin` | Cuándo | `answer` | `sources` |
|---|---|---|---|
| `community_context` | `community` o `partial`, y hay una atribución sustantiva válida | texto renderizado por Laravel a partir de atribuciones verificadas | E1…En |
| `sources_only` | `community` o `partial`, pero ningún proveedor respondió (`degraded: true`), o su respuesta se descartó por atribuciones no verificadas (`degraded: false`, con `unverified_warning`) | `null` | E1…En |
| `ai_orientation` | `insufficient`, con la orientación habilitada y un proveedor admitido que respondió ([orientacion.md](orientacion.md)) | orientación general del modelo, sin contexto | `[]` |
| `none` | `insufficient` (orientación apagada, fallida, vacía o descartada por validación, esta última con `unverified_warning`) y `out_of_scope` | `null` | `[]` |

Las constantes están en `RagService` (`ORIGIN_COMMUNITY_CONTEXT`, `ORIGIN_SOURCES_ONLY`, `ORIGIN_AI_ORIENTATION` y `ORIGIN_NONE`).
- SCRUM-169 usa `origin` para los rótulos (ver [Tratamiento diferenciado](#tratamiento-diferenciado)).
- La orientación general (SCRUM-198) está apagada por defecto: ver [orientacion.md](orientacion.md).

Campos de cada fuente:
- **`ref`:** el identificador `E1`, `E2`… del bloque del contexto. El orden de `sources` es el de los bloques, así que la cita `[En]` del `answer` corresponde a la fuente con esa `ref`.
- **`cited`:** `true` solo para referencias utilizadas por atribuciones aceptadas. Laravel genera la cita pública. Si se descarta la respuesta, todas las fuentes quedan con `cited: false`.
- **`relevance`** y **`relevance_reason`:** la pertinencia que asignó el evaluador (`exacta`, `parcial`…) y por qué (SCRUM-164).
- **`url`:** ruta relativa al detalle de la experiencia, `route('experiences.show', …, false)`, por ejemplo `/experiences/12`. Se arma relativa para no depender de `APP_URL`.

```json
{
  "status": "community",
  "origin": "community_context",
  "answer": "Resultado: Superficie uniforme [E1]",
  "degraded": false,
  "sources": [
    { "ref": "E1", "experience_id": 1, "revision_id": 1, "relevance": "exacta", "cited": true, "url": "/experiences/1" },
    { "ref": "E2", "experience_id": 7, "revision_id": 9, "relevance": "parcial", "cited": false, "url": "/experiences/7" }
  ]
}
```

> **Para el frontend (Alejandro, SCRUM-171 y SCRUM-197):**
> - `url` no es una página: es un endpoint **JSON** (`GET /experiences/{id}`, de `CommunityExperienceController::show`) que **requiere sesión iniciada**. Sin sesión, una petición con `Accept: application/json` recibe 401; una navegación común redirige al login. Devuelve `experience` y `revision` (la revisión vigente aprobada).
> - Una fuente con `cited: false` **se consultó** (estaba en el contexto del modelo), pero ninguna atribución aceptada la citó en `answer`. Conviene mostrarla aparte de las citadas, por ejemplo como "también consultadas".

## Tratamiento diferenciado

SCRUM-169 (RF20 y RNF09). Cada tipo de respuesta se presenta con rótulos que pone Laravel, nunca el modelo.
- `App\Services\Ai\ResponseLabels::for($origin, $status)` elige los rótulos.
- Los textos están en `config('ai.messages.labels.*')`.
- **Invariante:** `orientation_label` no es `null` si y solo si `answer` no es `null`.

| Tipo | `origin` | `status` | `notice` | `orientation_label` | `answer` | `sources_label` | `sources` |
|---|---|---|---|---|---|---|---|
| Respaldada por la comunidad | `community_context` | `community` | `messages.community` | "Redactado por IA a partir de las experiencias aprobadas citadas. Verificá los valores en cada experiencia." | texto renderizado por Laravel a partir de atribuciones verificadas | "Experiencias de la comunidad usadas como respaldo" | E1…En |
| Respaldo parcial | `community_context` | `partial` | `messages.partial_{motivo}` | "Redactado por IA con respaldo parcial: las experiencias citadas no coinciden del todo con tu consulta. Tomá sus valores solo como referencia." | texto renderizado por Laravel a partir de atribuciones verificadas | "Experiencias de la comunidad usadas como respaldo" | E1…En |
| Solo experiencias (modelo no disponible) | `sources_only` | `community` o `partial` | `messages.community_without_ai` | `null` | `null` | "Experiencias aprobadas encontradas" | E1…En |
| Respuesta descartada por atribuciones no verificadas | `sources_only` | `community` o `partial` | el mismo de una respuesta válida | `null` | `null` (`unverified_warning`: `messages.answer_discarded`) | "Experiencias aprobadas encontradas" | E1…En, todas `cited: false` |
| Orientación general (sin respaldo) | `ai_orientation` | `insufficient` | `messages.no_experiences` o `messages.insufficient` | "Orientación general generada por IA, sin experiencias de Comunidad Láser que la respalden. No es una configuración comprobada: usala solo como punto de partida para tus pruebas." | texto del modelo | `null` | `[]` |
| Sin respaldo | `none` | `insufficient` | `messages.no_experiences` o `messages.insufficient` | `null` | `null` | `null` | `[]` |
| Fuera de tema | `none` | `out_of_scope` | `messages.out_of_scope` o `messages.out_of_scope_related` | `null` | `null` | `null` | `[]` |

Con cualquier otro `origin`, los dos rótulos quedan en `null`. Con `ai_orientation` el orden es `notice` → `orientation_label` → `answer` → `disclaimer`, sin fuentes.

> **Para el frontend (Alejandro, SCRUM-171):**
> - **Orden de presentación:** `notice` → `orientation_label` → `answer` → `unverified_warning` → `sources_label` → `sources` → `disclaimer`. Así la falta de evidencia siempre se informa antes que cualquier texto del modelo (RNF09).
> - Mostrá `notice` **siempre**: es el estado de la evidencia y está en todas las respuestas.
> - Mostrá `disclaimer` **siempre**, también en las respuestas fuera de tema y sin respaldo, en un lugar fijo y visible al pie de la respuesta. No lo escondas en un tooltip, un ícono ni un desplegable.
> - Si `unverified_warning` no es `null`, mostralo como un **aviso visible** (por ejemplo, con estilo de advertencia), **antes de las fuentes**. Significa que se descartó el texto de la IA; las fuentes con sus parámetros reales siguen siendo válidas.
> - **No inventes rótulos en el frontend:** usá los del backend y, si uno viene en `null`, no muestres nada en su lugar.
> - Una respuesta con `origin: "ai_orientation"` tiene que **verse distinta** de una respaldada (otro estilo, por ejemplo otro color de fondo o borde) y **nunca muestra fuentes**: no es una configuración de la comunidad. El `notice` de falta de evidencia va siempre antes.
> - Dentro de `sources`, separá las que tienen `cited: false` bajo un subtítulo como "También consultadas".

## Advertencia permanente

SCRUM-170 (RNF09: "Ninguna respuesta generada mediante IA deberá presentarse como una configuración técnicamente certificada ni como garantía de un resultado determinado de grabado").

Todas las respuestas traen `disclaimer`, sin importar `status` ni `origin` (también `insufficient`, `out_of_scope` y la consulta vacía):

> Respuesta orientativa: los resultados pueden variar según la máquina, el material y las condiciones de trabajo. No es una configuración certificada ni garantiza un resultado. Probá siempre primero en material de descarte.

- Va siempre porque cualquier configuración de grabado depende de la máquina, el material y las condiciones, aunque esté respaldada por la comunidad.
- Lo pone **Laravel**, no el modelo: no está en el system prompt, no se envía al proveedor y el modelo no lo repite dentro de `answer`.
- Es configurable en `config('ai.messages.disclaimer')`. Si ese texto falta o queda vacío, se usa `RagService::FALLBACK_DISCLAIMER` ("Respuesta orientativa: no garantiza resultados."), así que nunca queda vacío.

## Validación de valores técnicos

`TechnicalValueValidator::verifyCommunity()` exige una lista JSON de hasta 32 atribuciones y un máximo de 16.384 bytes. El contrato es interno y el HTTP conserva el campo `answer` como texto. Cada hecho comunitario indica origen, referencia, clave visible, posición de parámetro o `null`, tipo, valor como cadena y unidad o `null`. Una cita de la consulta usa una entrada distinta. Por ejemplo:

```json
[
  ["community", "E1", "result", null, "text", "Superficie uniforme", null],
  ["community", "E1", "parameter_group:1", 1, "number", "2.5", "uX"],
  ["user", "Muestra A"]
]
```

El validador resuelve cada referencia a la revisión y a sus campos seleccionados. Comprueba el grupo, el parámetro, el valor completo, la unidad exacta y el tipo. Las citas del usuario se verifican contra la consulta sanitizada y se rotulan como datos de la consulta. Una respuesta comunitaria requiere al menos un hecho sustantivo. La coincidencia literal acredita procedencia de un registro y tiene un alcance distinto de la evaluación semántica o de calidad de la respuesta.

La corrección conserva las instrucciones y mensajes iniciales y agrega un pedido fijo. La respuesta rechazada y sus valores quedan fuera de la nueva solicitud. Si la corrección falla o se rechaza, Laravel devuelve `sources_only`, `answer: null`, `degraded: false` y `unverified_warning`. Si todos los proveedores fallan en la generación inicial, conserva las fuentes con `degraded: true`. Los registros contienen metadatos de la operación y su resultado.

La verificación comunitaria se aplica siempre. `ai.validation.enabled` controla comprobaciones adicionales de magnitudes en orientación. Los controles de privacidad y separación de orígenes siguen vigentes. La orientación es general, sin citas ni respaldo comunitario.

## Recuperación vectorial y calibración (SCRUM-203)

La recuperación híbrida es opcional y está apagada por defecto. Los vectores históricos con identidad incompatible quedan fuera de búsqueda, aunque sigan almacenados. `indexed_experiences` indica filas almacenadas. La regeneración real requiere autorización independiente. El 54/56 de SCRUM-203 es un antecedente. En la ejecución conjunta del módulo IA del 06/12/2026, el banco determinista de SCRUM-229 obtuvo 56/56 y OBS-20 y OBS-21 quedaron validadas dinámicamente. La evaluación semántica con proveedores reales queda pendiente. [Embeddings](embeddings.md) · [Calibración](calibracion.md)

## Qué no hace todavía

| Falta | Tarea |
|---|---|
| Historial conversacional: el MVP responde una consulta por vez | Fuera del MVP (RFC05) |
