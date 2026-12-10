# Módulo de IA: punto de entrada (SCRUM-204)

> **La evaluación experimental sigue suspendida.** Estas guías describen el funcionamiento y la configuración existentes. Las guías históricas no autorizan las actividades suspendidas. Consultá el [estado vigente](estado-implementacion.md) para retomar el trabajo y revisar el diferimiento experimental a SCRUM-257.

Las respuestas comunitarias del asistente de Comunidad Láser se respaldan únicamente en experiencias aprobadas (RAG). Ante evidencia insuficiente, la orientación general opcional se identifica con otro origen (`ai_orientation`). Laravel determina el respaldo disponible y valida la redacción del proveedor antes de entregarla.

Esta guía alcanza para levantar y probar el asistente. El detalle de cada parte está en las guías enlazadas; acá solo hay resúmenes.

## 1. Arquitectura

Flujo de `POST /assistant/ask`, tal como está en el código (`AssistantController` → `ChatbotService::ask()` → `RagService::query()`):

```text
consulta (usuario verificado, throttle:assistant)
  │
  ▼
TopicGuard ── fuera de tema / relacionado ──► out_of_scope (sin modelo, sin base)
  │ en tema
  ▼
HybridRetriever
  ├─ StructuredRetriever: material, tecnología, trabajo y palabras clave, solo publicables
  └─ + EmbeddingService::search() si AI_VECTOR_RETRIEVAL=true (apagada por defecto)
  │
  ▼
EvidenceEvaluator ─► EvidenceStatus: community | partial | insufficient
  │                         │
  │                         └─ insufficient ─► aviso, sin fuentes, origin none
  │                                            (u orientación si AI_ORIENTATION_ENABLED=true)
  ▼ community / partial
contexto [E1]…[En] (RevisionTechnicalText, con tope RAG_MAX_CONTEXT_TOKENS)
  │
  ▼
AiManager::chat(): PrivacySanitizer → principal → alternativo
  │                (un proveedor que falló queda en pausa AI_PROVIDER_COOLDOWN s y se intenta al final)
  ├─ ningún proveedor responde ─► sources_only, degraded: true (fuentes sin redacción)
  ▼
TechnicalValueValidator ── atribuciones inválidas ────────► UNA corrección al mismo proveedor
  │                                                         └─ si sigue mal: se descarta el texto
  ▼
respuesta JSON: notice, answer, rótulos, fuentes, disclaimer, provider, degraded
(los textos que ve el usuario los pone Laravel desde config('ai.messages'))
```

### Clases

| Clase | Responsabilidad | Guía |
|---|---|---|
| `Http\Controllers\AssistantController` | `POST /assistant/ask`: valida el largo y delega en `ChatbotService` | [contrato](../assistant-http-contract.md) |
| `Http\Controllers\AssistantHealthController` | `GET /assistant/health` | [contrato](../assistant-http-contract.md#disponibilidad-del-asistente) |
| `Services\Ai\ChatbotService` | Fachada del endpoint: nunca lanza, agrega `response_time_ms`, registra sin la consulta y arma la salud | [rag.md](rag.md) |
| `Services\Ai\RagService` | Orquesta el flujo completo y arma la respuesta | [rag.md](rag.md) |
| `Services\Ai\TopicGuard` | Decide si la consulta es del dominio, sin modelo ni base | [fuera-de-tema.md](fuera-de-tema.md) |
| `Services\Ai\Retrieval\StructuredRetriever` | Detecta material, tecnología y trabajo, y puntúa las publicables | [recuperacion.md](recuperacion.md) |
| `Services\Ai\Retrieval\HybridRetriever` | Suma los resultados vectoriales a los estructurados (opcional) | [recuperacion.md](recuperacion.md#búsqueda-híbrida-scrum-203) |
| `Services\Ai\EvidenceEvaluator` | Separa los resultados en evidencia y relacionados, con su relevancia | [criterio-de-relevancia.md](criterio-de-relevancia.md) |
| `Services\Ai\EvidenceStatus` | Clasifica en community, partial o insufficient | [criterio-de-relevancia.md](criterio-de-relevancia.md) |
| `Services\Ai\EvidenceNotice` | Arma el aviso según la clasificación | [criterio-de-relevancia.md](criterio-de-relevancia.md) |
| `Services\Ai\ResponseLabels` | Rótulos de cada tipo de respuesta | [rag.md](rag.md) |
| `Services\Ai\TechnicalValueValidator` | Verifica atribuciones por revisión y campo. Valida la orientación por separado | [rag.md](rag.md#validación-de-valores-técnicos) |
| `Services\Ai\PrivacySanitizer` | Enmascara datos personales antes de salir hacia un proveedor | [rag.md](rag.md) |
| `Services\Ai\AiManager` | Cadena de proveedores: principal, alternativo, pausa, simulación de caída y sanitización | [contingencia.md](contingencia.md) |
| `Services\Ai\Contracts\AiProvider` | Contrato de un proveedor (chat, embeddings, salud) | [contingencia.md](contingencia.md) |
| `Services\Ai\Providers\OllamaProvider` | Ollama local (`llama3.2`, `nomic-embed-text`) | [ollama-docker.md](ollama-docker.md) |
| `Services\Ai\Providers\GeminiProvider` | Gemini API (Interactions y `embedContent`) | [credenciales-gemini.md](credenciales-gemini.md) |
| `Services\Ai\Exceptions\AiProviderException` | Falla clasificada (conexión, timeout, auth, límite, http…) y si es reintentable | [contingencia.md](contingencia.md) |
| `Services\Ai\EmbeddingService` | Índice de embeddings por proveedor y modelo, y búsqueda por similitud | [embeddings.md](embeddings.md) |
| `Services\Ai\Knowledge\PublishableExperiences` | Única definición de "experiencia publicable" | [recuperacion.md](recuperacion.md) |
| `Services\Ai\Knowledge\RevisionTechnicalText` | Único texto de una experiencia que sale hacia el modelo | [contexto-tecnico.md](contexto-tecnico.md) |
| `Services\Ai\Calibration\CalibrationBank` | Carga el banco de calibración (`tests/Fixtures/ai/banco-calibracion.json`) | [calibracion.md](calibracion.md) |
| `Services\Ai\Calibration\CalibrationBenchmark` | Corre el banco y arma el informe de `ai:benchmark` | [calibracion.md](calibracion.md) |
| `Services\Ai\Calibration\RetrievalProbe` | Diagnóstico de una consulta para `ai:probe` | [criterio-de-relevancia.md](criterio-de-relevancia.md) |
| `Observers\ExperienceEmbeddingObserver` | Indexa o quita del índice cuando cambia el estado de una experiencia | [embeddings.md](embeddings.md#sincronización-al-moderar) |
| `Observers\ExperienceEmbeddingCleanup` | Borra los embeddings antes de un borrado físico (FK) | [embeddings.md](embeddings.md#sincronización-al-moderar) |
| `Jobs\IndexExperienceEmbedding` | Indexación en cola cuando `AI_EMBEDDINGS_QUEUE` no es `sync` | [embeddings.md](embeddings.md#sincronización-al-moderar) |
| Comandos `ai:*` (`routes/console.php`) | Diagnóstico, embeddings y calibración; tarea diaria opcional | [sección 5](#5-comandos) |

## 2. Configuración

La tabla resume las variables de `config/ai.php`. En la columna «En `.env.example`», **sí** indica una línea activa y **comentada** indica una línea con `#` y su valor por defecto.

| Variable | Para qué sirve | Por defecto | En `.env.example` |
|---|---|---|---|
| `AI_PROVIDER` | Proveedor principal: `ollama` o `gemini` | `ollama` | sí |
| `AI_FALLBACK_PROVIDER` | Proveedor alternativo (vacío: ninguno) | vacío | sí |
| `AI_PROVIDER_COOLDOWN` | Segundos de pausa de un proveedor tras una falla reintentable (0: sin pausa) | `60` | comentada |
| `AI_SIMULATE_UNAVAILABLE` | Proveedores tratados como caídos, separados por comas (solo desarrollo; se ignora en producción) | vacío | comentada |
| `AI_ORIENTATION_ENABLED` | Orientación general cuando no hay evidencia | `false` | sí |
| `AI_ORIENTATION_PROVIDERS` | Proveedores admitidos para la orientación | `gemini` | sí |
| `AI_VALUE_VALIDATION` | Control de ajustes técnicos en la orientación. Las atribuciones comunitarias se verifican siempre | `true` | sí |
| `AI_MAX_QUESTION_LENGTH` | Largo máximo de la consulta (si es más larga, 422) | `1000` | sí |
| `AI_RATE_LIMIT_PER_MINUTE` | Consultas por usuario por minuto | `10` | sí |
| `AI_RATE_LIMIT_PER_DAY` | Consultas por usuario por día | `200` | sí |
| `AI_HEALTH_CACHE_SECONDS` | Caché de `GET /assistant/health` (0: sin caché) | `30` | sí |
| `AI_VECTOR_RETRIEVAL` | Búsqueda híbrida (suma la vectorial a la estructurada) | `false` | sí |
| `AI_VECTOR_MAX_RESULTS` | Máximo de resultados de la parte vectorial | `5` | sí |
| `AI_EMBEDDINGS_SCHEDULE` | Tarea diaria `ai:embeddings:generate` a las 03:00 | `false` | sí |
| `AI_EMBEDDINGS_CHUNK_SIZE` | Experiencias por lote al indexar | `50` | sí |
| `AI_EMBEDDINGS_AUTO_GENERATE` | Indexar al moderar (observer) | `true` | sí |
| `AI_EMBEDDINGS_QUEUE` | `sync` (en línea) u otra conexión de cola (necesita worker) | `sync` | sí |
| `AI_EMBEDDINGS_LOCK_SECONDS` | Duración del bloqueo de indexación en segundos | `225` | sí |
| `AI_EMBEDDINGS_LOCK_WAIT_SECONDS` | Espera para adquirir el bloqueo en segundos | `5` | sí |
| `AI_DEMO_PASSWORD` | Contraseña de los usuarios demo de `AiExperienceSeeder` | vacío (genera una) | comentada |
| `RAG_MAX_RESULTS` | Máximo de experiencias recuperadas | `5` | comentada |
| `RAG_MAX_CONTEXT_TOKENS` | Tope aproximado del contexto enviado al modelo | `3000` | comentada |
| `OLLAMA_URL` | URL de Ollama (servicio de Sail) | `http://ollama:11434` | sí |
| `OLLAMA_TIMEOUT` | Segundos de espera por respuesta | `120` | sí |
| `OLLAMA_CONNECT_TIMEOUT` | Segundos de espera para conectar | `3` | comentada |
| `OLLAMA_CHAT_MODEL` | Modelo de chat | `llama3.2` | sí |
| `OLLAMA_EMBED_MODEL` | Modelo de embeddings | `nomic-embed-text` | sí |
| `OLLAMA_MAX_OUTPUT_TOKENS` | Tope de tokens de la respuesta | `500` | comentada |
| `OLLAMA_QUERY_PREFIX` | Prefijo de consulta que exige `nomic-embed-text` | `search_query: ` | comentada |
| `OLLAMA_DOCUMENT_PREFIX` | Prefijo de documento que exige `nomic-embed-text` | `search_document: ` | comentada |
| `OLLAMA_SIMILARITY_THRESHOLD` | Umbral de la búsqueda vectorial con Ollama (**sin calibrar**) | `0.60` | sí |
| `OLLAMA_THINK` | Razonamiento de modelos que lo soportan (apagado: evita respuestas vacías) | `false` | sí |
| `OLLAMA_WARMUP_TIMEOUT` | Espera de la precarga con `ai:ping --warm` | `300` | comentada |
| `OLLAMA_KEEP_ALIVE` | Tiempo que los modelos quedan en memoria | `30m` | sí |
| `GEMINI_URL` | URL base de la Gemini API | `https://generativelanguage.googleapis.com/v1beta` | comentada |
| `GEMINI_API_KEY` | Clave personal (nunca en el repo) | vacío | sí (vacía) |
| `GEMINI_API_REVISION` | Revisión de la Interactions API | `2026-05-20` | comentada |
| `GEMINI_TIMEOUT` | Segundos de espera por respuesta | `30` | sí |
| `GEMINI_CONNECT_TIMEOUT` | Segundos de espera para conectar | `5` | comentada |
| `GEMINI_CHAT_MODEL` | Modelo de chat | `gemini-3.5-flash-lite` | sí |
| `GEMINI_EMBED_MODEL` | Modelo de embeddings | `gemini-embedding-2` | sí |
| `GEMINI_EMBED_DIMENSIONS` | Dimensión de los vectores | `768` | sí |
| `GEMINI_MAX_OUTPUT_TOKENS` | Tope de tokens de la respuesta | `1024` | comentada |
| `GEMINI_SIMILARITY_THRESHOLD` | Umbral de la búsqueda vectorial con Gemini (**calibrado**) | `0.77` | sí |

La reserva de la conexión dedicada se configura con `AI_EMBEDDINGS_RETRY_AFTER` en `config/queue.php`. Ver [conexión dedicada y presupuesto candidato](embeddings.md#conexión-dedicada-y-presupuesto-candidato).

Relacionadas con Docker, fuera de `config/ai.php`: `COMPOSE_PROFILES`, `COMPOSE_FILE` y `FORWARD_OLLAMA_PORT` (ver [ollama-docker.md](ollama-docker.md)).

## 3. Perfiles de equipo

Después de editar el `.env`: `./vendor/bin/sail artisan config:clear`.

| Perfil | Variables | Levantar | Umbral vectorial |
|---|---|---|---|
| **GPU NVIDIA** (Ollama en Docker) | `COMPOSE_PROFILES=ollama`, `COMPOSE_FILE=compose.yaml:compose.gpu.yaml`, `AI_PROVIDER=ollama` | `./vendor/bin/sail up -d` | Ollama 0.60, **sin calibrar** |
| **Solo CPU** (Ollama en Docker) | `COMPOSE_PROFILES=ollama` (sin `COMPOSE_FILE`), `AI_PROVIDER=ollama`; conviene subir `OLLAMA_TIMEOUT` | `./vendor/bin/sail up -d` y `./vendor/bin/sail artisan ai:ping --warm` | Ollama 0.60, **sin calibrar** |
| **Pocos recursos** (solo Gemini) | Sin `COMPOSE_PROFILES` ni `COMPOSE_FILE`; `AI_PROVIDER=gemini`, `GEMINI_API_KEY` | `./vendor/bin/sail up -d` | Gemini 0.77, **calibrado** |
| **Contingencia** (Gemini con Ollama de respaldo) | `COMPOSE_PROFILES=ollama` (más `COMPOSE_FILE` si hay GPU), `AI_PROVIDER=gemini`, `AI_FALLBACK_PROVIDER=ollama`, `GEMINI_API_KEY` | `./vendor/bin/sail up -d` | Gemini 0.77 calibrado; si responde Ollama, 0.60 sin calibrar |

- Requisitos de hardware, comprobación de la GPU y tiempos con CPU: [ollama-docker.md](ollama-docker.md).
- La clave de Gemini: [credenciales-gemini.md](credenciales-gemini.md).
- Las combinaciones de proveedores y la simulación de caída: [contingencia.md](contingencia.md).
- El umbral solo importa con `AI_VECTOR_RETRIEVAL=true`. Antes de encenderla con Ollama, correr `ai:benchmark --provider=ollama` ([calibracion.md](calibracion.md)).

## 4. Puesta en marcha

1. **Levantar los contenedores** con el perfil elegido (sección 3):

   ```bash
   ./vendor/bin/sail up -d
   ./vendor/bin/sail ps
   ```

2. **Verificar los modelos** (solo con Ollama). `ollama` tiene que estar `healthy` y `ollama-init` terminado con `Exited (0)`:

   ```bash
   ./vendor/bin/sail logs ollama-init | tail -3   # "Modelos listos: llama3.2, nomic-embed-text"
   ```

3. **Migraciones y datos**, siguiendo el flujo de SCRUM-224 ([datos-de-prueba.md](datos-de-prueba.md#comandos)). `DatabaseSeeder` carga solo los roles y los catálogos; los datos de demostración se cargan aparte:

   ```bash
   ./vendor/bin/sail artisan migrate              # base nueva o migraciones pendientes
   ./vendor/bin/sail artisan db:seed              # DatabaseSeeder: roles y catálogos
   ./vendor/bin/sail artisan db:seed --class=SampleDataSeeder
   ```

   Si los datos demo ya están, el seeder avisa "ya existen" y no toca nada.

4. **Índice de embeddings** (13 experiencias publicables por proveedor):

   ```bash
   ./vendor/bin/sail artisan ai:embeddings:generate
   ```

5. **Probar la cadena de proveedores**:

   ```bash
   ./vendor/bin/sail artisan ai:ping          # agregar --warm con Ollama en CPU
   ```

6. **Salud del asistente.** Con la sesión iniciada en el navegador, `GET /assistant/health` debe dar 200 con `ok` o `degraded`.

7. **Consulta de prueba.** Iniciar sesión con un usuario demo (`lucia.benitez@comunidad-laser.test`) y, desde la consola del navegador, `preguntar('grabar madera de pino con diodo')`. Las funciones `fetch` con CSRF y lo que se espera de cada caso están en [evidencia-manual.md](evidencia-manual.md).

## 5. Comandos

Las opciones salen de `artisan <comando> --help`.

| Comando | Opciones | Qué hace |
|---|---|---|
| `ai:ping` | `--provider=` · `--warm` · `--embed` | Sin `--provider`, prueba la cadena completa: muestra principal, alternativo, simulación y pausa, y hace un chat de prueba. Con `--embed` también vectoriza. Con `--provider=ollama` o `--provider=gemini` prueba solo ese proveedor (configurado, salud, chat). `--warm` precarga los modelos de Ollama. Si nadie responde, termina con código 1. |
| `ai:probe "<consulta>"` | `--provider=` | Diagnóstico sin chat: tema, detección, resultados con origen, similitud y relevancia, descartados y estado. Si no hay índice, usa solo la estructurada. |
| `ai:benchmark` | `--provider=` · `--vector` | Corre el banco de calibración (56 preguntas) sin chat: aciertos por categoría, fallas y similitudes. Guarda un informe en `storage/app/ai-benchmark/`. `--vector` enciende la búsqueda híbrida para la corrida. |
| `ai:embeddings:generate` | — | Indexa las publicables faltantes o desactualizadas con cada proveedor configurado, y borra las que dejaron de ser publicables. |
| `ai:embeddings:regenerate` | — | Igual, pero vuelve a vectorizar todo e ignora el hash. |

Más detalle: [embeddings.md](embeddings.md#comandos), [criterio-de-relevancia.md](criterio-de-relevancia.md) y [calibracion.md](calibracion.md).

## 6. Funcionamiento del RAG

- **Qué es publicable:** aprobada, sin eliminar, y con la revisión vigente aprobada. Hay una sola definición, `PublishableExperiences`, que comparten el asistente y el listado público ([recuperacion.md](recuperacion.md)).
- **Evidencia:** la decide Laravel antes de llamar al modelo. Un material específico exige esa variante ("roble" no se respalda con pino). Si la experiencia es de otra tecnología, de otro trabajo o de un material genérico, el respaldo es parcial ([criterio-de-relevancia.md](criterio-de-relevancia.md)).
- **`status` y `origin`:** `status` dice cuánta evidencia hay (community, partial, insufficient, out_of_scope, unavailable). `origin` dice de dónde sale el texto (community_context, sources_only, ai_orientation, none) ([rag.md](rag.md)).
- **Rótulos:** los pone Laravel según el origin y el status; hay `orientation_label` si y solo si hay `answer` ([rag.md](rag.md)).
- **Advertencia permanente:** `disclaimer` va en todas las respuestas, no se envía al modelo y no promete resultados (RNF09, [rag.md](rag.md)).
- **Validación de atribuciones.** Laravel contrasta cada hecho comunitario del JSON interno con la revisión y el campo citados, y las citas del usuario con la consulta sanitizada. El campo HTTP `answer` conserva el formato de texto ([rag.md](rag.md#validación-de-valores-técnicos)).
- **Orientación:** apagada por defecto. Sin evidencia, da un texto general rotulado como orientativo, sin fuentes y después del aviso ([orientacion.md](orientacion.md)).
- **Contingencia:** principal, alternativo y pausa. Si caen todos, se muestran las fuentes sin redacción (`sources_only`, `degraded`). `AI_SIMULATE_UNAVAILABLE` sirve para demostrarlo ([contingencia.md](contingencia.md)).
- **Límite de consultas:** por usuario, por minuto y por día. Al pasarse, 429 con `Retry-After` ([contrato](../assistant-http-contract.md#límite-de-consultas)).

## 7. Problemas frecuentes

| Síntoma | Causa | Solución |
|---|---|---|
| `ai:ping` con Ollama: *model "llama3.2" not found*, o health con modelos faltantes | `ollama-init` no terminó o falló la descarga | `./vendor/bin/sail logs ollama-init`; volver a levantar con `./vendor/bin/sail up -d` ([ollama-docker.md](ollama-docker.md)) |
| Ollama con CPU: la primera consulta da timeout (`motivo: timeout`) | Arranque en frío: cargar el modelo supera `OLLAMA_TIMEOUT` (120 s) | `./vendor/bin/sail artisan ai:ping --warm` después de `sail up`; subir `OLLAMA_TIMEOUT` |
| Gemini: `ai:ping --provider=gemini` dice "Configurado: no", o responde 401/403 | `GEMINI_API_KEY` vacía, inválida o sin la Gemini API habilitada | Revisar la clave en el `.env` y correr `config:clear` ([credenciales-gemini.md](credenciales-gemini.md)). Con Ollama de respaldo, el asistente sigue respondiendo con `provider: ollama` |
| `ai:probe` o `ai:benchmark` avisan "no hay índice de embeddings"; health con `indexed_experiences: 0` | No se corrió `ai:embeddings:generate`, o cambió el modelo de embeddings (cada modelo tiene su propio índice) | `./vendor/bin/sail artisan ai:embeddings:generate` ([embeddings.md](embeddings.md#un-índice-por-modelo)) |
| `ai:embeddings:generate` falla con *Table 'experience_embeddings' doesn't exist* | Migración pendiente | `./vendor/bin/sail artisan migrate:status` y después `./vendor/bin/sail artisan migrate`. **No** usar `migrate:fresh`, que borra todos los datos |
| `POST /assistant/ask` responde 429 | Se pasó el límite por minuto o por día del usuario | Esperar lo que indica `Retry-After`. En local se puede subir `AI_RATE_LIMIT_PER_MINUTE` |
| `GET /assistant/health` da 503 pero `ask` igual responde 200 | Es lo esperado: 503 significa que no hay IA; `ask` devuelve las experiencias sin redacción (`sources_only`, `degraded: true`) | Revisar los proveedores con `ai:ping`. Health se cachea 30 s: puede tardar en reflejar el cambio |

## 8. Limitaciones conocidas y notas de operación

Cada punto se verificó contra el código o los docs indicados.

- **Latencia según el proveedor** (evidencia manual del 30/11/2026, [evidencia-manual.md](evidencia-manual.md#5-resultados-de-la-corrida-del-30112026)). Con Gemini, alrededor de 1,1 s. Con Ollama, entre 5 y 8 s con el modelo cargado, y unos 32 s en la primera consulta tras levantarlo. La aceleración efectiva de Ollama en esa corrida no está verificada. Ver [Aceleración histórica y alcance temporal](evaluacion-semantica-v2.md#aceleración-histórica-y-alcance-temporal). Sin evidencia, menos de 100 ms, porque no se llama al modelo. Con todos los proveedores caídos, menos de 400 ms (solo fuentes).
- **Latencia de la corrección.** Si falla la validación, `RagService` puede solicitar una única corrección al mismo proveedor. Esa segunda llamada añade latencia. Si la respuesta sigue siendo inválida, se descarta el texto ([rag.md](rag.md#validación-de-valores-técnicos)).
- **Una consulta por vez.** No hay conversación (RFC05 está fuera del MVP). Si el pedido trae un `history`, se ignora: el modelo recibe un solo mensaje (`AssistantEndpointTest::un history extra se ignora…`).
- **El tope diario es una ventana de 24 h.** `Limit::perDay` del limitador de Laravel cuenta 24 h desde la primera consulta de la ventana; no se reinicia a medianoche (`AppServiceProvider::configureAssistantRateLimit`).
- **Health se cachea 30 s** (`AI_HEALTH_CACHE_SECONDS`). Además, el mensaje de `degraded` ("funciona con el proveedor de respaldo…") es impreciso cuando el principal responde pero solo está en pausa: el estado se calcula así aunque no haya un alternativo disponible (`ChatbotService`, cálculo del estado general).
- **`ai:embeddings:generate` sin la tabla** muestra la excepción completa de Laravel, con la traza, porque el comando no captura ese error (`routes/console.php`). La solución es la migración pendiente (sección 7).
- **Indexación al moderar.** Con `AI_EMBEDDINGS_QUEUE=sync` (predeterminado), la aprobación espera a que se vectorice la experiencia. SCRUM-247 incorporó la conexión dedicada `embeddings`. Antes de activarla hay que coordinar los tiempos del worker, el bloqueo y la reserva según [embeddings.md](embeddings.md#conexión-dedicada-y-presupuesto-candidato). La activación en producción sigue sin confirmarse. `SampleDataSeeder` prepara los datos locales sin generar embeddings.
- **El umbral de 0.77 es un compromiso.** Con 0.77, ninguna experiencia incorrecta queda por encima, pero en **22** preguntas del banco alguna correcta queda por debajo. Esas correctas las sigue trayendo la búsqueda estructurada (corrida del benchmark con Gemini del 27/11/2026, [calibracion.md](calibracion.md#similitudes-y-umbral-de-gemini)).
- **Preguntas que fallan, documentadas:**
  - "cortar policarbonato con CO2": da `partial` en vez de `insufficient`. Está fuera del catálogo y no se detecta como material, así que el corte con CO2 de acrílico y de MDF cuenta como evidencia parcial.
  - "¿qué es el grabado láser?": conceptual, sin evidencia en la base.

  Las dos están en [calibracion.md](calibracion.md).
- **Límites del validador.** La coincidencia con el registro citado acredita la procedencia del dato. La pertinencia y la calidad semántica de la respuesta requieren una evaluación aparte ([rag.md](rag.md#validación-de-valores-técnicos)).
- **Redacción de `llama3.2`** (evidencia manual del 30/11/2026). A veces no cita `[E#]`: en ese caso todas las fuentes quedan con `cited: false`, aunque estaban en el contexto (caso 3a). Y a veces copia el bloque del contexto en lugar de redactar (caso B1). Con Gemini la respuesta es redactada y citada (caso A1).
- **Sin aviso de seguridad para materiales peligrosos** (por ejemplo, PVC). Queda como trabajo futuro ([matriz-pruebas.md](matriz-pruebas.md#escenarios-de-tiftest-descartados)).
- **Escapar `answer` como HTML le toca al frontend.** La API devuelve texto plano; mostrarlo con `innerHTML` o como Markdown sin sanitizar abre la puerta a inyección ([matriz-pruebas.md](matriz-pruebas.md#escenarios-de-tiftest-descartados)).
- **Los tests de IA tardan unos 10 minutos** (574 s en la última corrida, 655 casos), porque cada test vuelve a sembrar la base con `AiExperienceSeeder` en su `beforeEach`. Una mejora posible es sembrar una vez por archivo.

## 9. Enlaces

- [Contrato HTTP del asistente](../assistant-http-contract.md): rutas, campos de la respuesta, códigos y límite de consultas (para el frontend).
- [rag.md](rag.md): estrategia RAG completa, `origin`, rótulos, advertencia y validación de valores.
- [recuperacion.md](recuperacion.md): qué es publicable, la detección y los puntajes, y la búsqueda híbrida.
- [criterio-de-relevancia.md](criterio-de-relevancia.md): reglas de evidencia, avisos y diagnóstico con `ai:probe`.
- [calibracion.md](calibracion.md): banco de calibración, resultados, umbral 0.77 y cómo repetirla.
- [contexto-tecnico.md](contexto-tecnico.md): qué texto de una experiencia llega al modelo.
- [embeddings.md](embeddings.md): índice de embeddings, comandos, sincronización al moderar y búsqueda.
- [fuera-de-tema.md](fuera-de-tema.md): cómo se detectan las consultas fuera de tema.
- [orientacion.md](orientacion.md): orientación adicional sin evidencia.
- [contingencia.md](contingencia.md): principal, alternativo, pausa, simulación de caída y salud.
- [ollama-docker.md](ollama-docker.md): Ollama en Docker con GPU o CPU, y sus problemas.
- [credenciales-gemini.md](credenciales-gemini.md): cómo obtener y configurar la clave de Gemini.
- [datos-de-prueba.md](datos-de-prueba.md): `AiExperienceSeeder`, los usuarios demo y el flujo de carga.
- [matriz-pruebas.md](matriz-pruebas.md): requisitos → tests automáticos, y escenarios descartados.
- [evidencia-manual.md](evidencia-manual.md): guía para probar a mano con proveedores reales, y resultados de la corrida del 30/11/2026.
- [informe-tif.md](informe-tif.md): texto sugerido para el capítulo de IA del informe del TIF.

## Evolución v2.0

La propuesta está en borrador. Para retomar el trabajo consultá el [estado de implementación](estado-implementacion.md).

- [Especificación funcional y arquitectónica](especificacion-v2.md)
- [Roadmap y decisiones pendientes](roadmap-v2.md)
- [Criterios funcionales y evidencia requerida](criterios-aceptacion-v2.md)
- [Auditoría de línea base y clasificación arquitectónica](auditoria-linea-base-v2.md)
- [Evaluación semántica, resultados y limitaciones](evaluacion-semantica-v2.md)
- [Diseño conceptual del asistente IA v2.0 — SCRUM-251](diseno-conceptual-v2.md): alcance documental reformulado, decisiones ratificadas y obligaciones funcionales pendientes.
- [Contexto conversacional del asistente IA v2.0 — SCRUM-252](contexto-conversacional-v2.md): delimitación documental, garantías existentes, restricciones y verificaciones pendientes.
- [Pertinencia y recuperación v2.0](pertinencia-recuperacion-v2.md): delimitación conceptual y trazabilidad documental de SCRUM-253, garantías existentes, antecedentes, limitaciones y obligaciones originales pendientes (alternativa B exclusivamente documental).
