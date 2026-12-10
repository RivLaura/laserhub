# Matriz de pruebas del asistente de IA (SCRUM-176)

Relaciona cada requisito del asistente con los tests automáticos que lo verifican. Todos están en `tests/Feature/Ai/` y usan proveedores simulados (`Http::fake` o `tests/Support/FakeAiProvider.php`): ninguno llama a Gemini ni a Ollama reales. La evidencia manual, con proveedores reales, está en [evidencia-manual.md](evidencia-manual.md).

El formato es `Archivo::nombre exacto del test`. Si el test está dentro de un `describe`, el nombre va como `describe → test`, igual que lo muestra Pest. "(dataset)" indica que el test corre con varios casos.

## Fuentes de los requisitos

En el repo y en TifTEST no está el texto del Plan de Trabajo. La columna **Fuente** dice qué se encontró y dónde. Si aparece el texto literal del Plan, va a reemplazar las filas que no son cita.

| Req. | Qué exige | Fuente |
|---|---|---|
| RF18 | "experiencias aprobadas como contexto prioritario" | **Rótulo**: TifTEST `README.md:259` (en este repo no aparece) |
| RF19 | "aviso explícito de información insuficiente". También: "podrá proporcionar orientación adicional cuando corresponda, siempre que se identifique claramente como orientativa" | **Rótulo**: TifTEST `README.md:260`. **Cita parcial**: `docs/ai/orientacion.md:48`. **Paráfrasis**: `docs/ai/criterio-de-relevancia.md:82` ("informar la insuficiencia de forma explícita y antes de cualquier orientación") |
| RF20 | "diferenciar respaldo y orientación" | **Rótulo**: TifTEST `README.md:261`. **Paráfrasis**: `docs/ai/rag.md:86` ("cada respuesta indica de forma verificable de dónde sale") |
| RNF09 | "Ninguna respuesta generada mediante IA deberá presentarse como una configuración técnicamente certificada ni como garantía de un resultado determinado de grabado" | **Cita literal**: `docs/ai/rag.md:152` |
| RNF10 | "el proveedor solo cambia quién redacta o vectoriza. Las reglas de acceso, de recuperación y de tratamiento de la información … son las mismas con cualquiera" | **Paráfrasis**: `app/Services/Ai/AiManager.php:30-32` (en TifTEST no aparece; ahí RF09 y RF10 son requisitos de la plataforma, no RNF09 ni RNF10) |
| Privacidad | "ningún texto llega a un proveedor sin pasar por PrivacySanitizer … Vale igual para Gemini y para Ollama" | **Paráfrasis**: `app/Services/Ai/AiManager.php:24-28` (SCRUM-173) |
| Acceso | "Las dos rutas usan los middleware `web`, `auth` y `verified`" | **Contrato**: `docs/assistant-http-contract.md:12` |

## Requisitos → tests

### RF18: experiencias aprobadas como contexto
- `PlanAcceptanceTest::caso 1: consulta con información pertinente disponible`
- `RagServiceTest::pino con diodo: community con el contexto controlado y la fuente exacta`
- `RagServiceTest::el contexto nunca incluye experiencias no publicables ni datos de usuarios`
- `PublishableExperiencesTest::query() devuelve exactamente las 10 aprobadas`
- Lo demás, en los puntos [b](#b-solo-experiencias-aprobadas-con-la-versión-vigente) y [c](#c-exclusión-de-no-publicables-estructurada-y-vectorial).

### RF19: insuficiencia explícita y orientación identificada
- `PlanAcceptanceTest::caso 2: consulta sin evidencia suficiente`
- `PlanAcceptanceTest::caso 2: consulta sin evidencia suficiente, con la orientación habilitada (RF19)`
- `AiOrientationTest::por defecto está apagada: insufficient no llama al modelo`
- `AiOrientationTest::habilitada: insufficient trae la orientación con su origen y rótulo, sin fuentes`
- `EvidenceNoticeTest::insufficient con evidence insufficient y con none`
- `EvidenceNoticeTest::la insuficiencia no usa el mensaje de IA no disponible`
- Lo demás, en el punto [e](#e-evidencia-insuficiente).

### RF20: diferenciar respaldo y orientación
- `ResponseOriginTest::respuesta del modelo con fuentes: community_context, cited según las citas y url relativa`
- `ResponseOriginTest::proveedor caído: sources_only, degradada, sin citas y con url`
- `ResponseOriginTest::insufficient y out_of_scope: origin none y sin fuentes`
- `ResponseLabelsTest::ResponseLabels elige los rótulos según origin y status`
- `ResponseLabelsTest::integración con RagService → cada tipo de respuesta lleva sus rótulos y se cumple el invariante` (dataset)
- `ValueValidationTest::valores inventados: se pide una corrección al mismo proveedor y se usa la corregida`
- `ValueValidationTest::si la corrección también inventa: se descarta el texto y quedan las fuentes`
- `PlanAcceptanceTest::caso 1: consulta con información pertinente disponible`
- `PlanAcceptanceTest::caso 2: consulta sin evidencia suficiente, con la orientación habilitada (RF19)`

### RNF09: nada se presenta como certificado ni garantizado
- `PermanentDisclaimerTest::todas las respuestas traen el disclaimer de config`
- `PermanentDisclaimerTest::el disclaimer no promete resultados`
- `PermanentDisclaimerTest::el disclaimer no se envía al modelo`
- `EvidenceNoticeTest::con los datos demo → ningún aviso presenta algo como certificado o garantizado`
- `EvidenceNoticeTest::un partial sin motivo o un estado desconocido nunca afirma respaldo`
- `ValueValidationTest::citas a experiencias inexistentes: se descarta si la corrección las mantiene`
- `ValueValidationTest::orientación sin evidencia → con configuraciones inventadas se pide corrección y, si siguen, se descarta`
- `TechnicalValueValidatorTest::detecta los valores y las citas no verificados`
- `PlanAcceptanceTest::caso 2: consulta sin evidencia suficiente, con la orientación habilitada (RF19)` (el aviso va antes que la orientación)

### RNF10: el proveedor no cambia las reglas
- `AiContingencyTest::las reglas de acceso no cambian según el proveedor` (dataset: community, partial, insufficient). Con Gemini y con Ollama da el mismo 401/403, el mismo status y origin, y las mismas fuentes (refs e ids). Solo cambia `provider`.
- `AiPrivacyEgressTest::el alternativo también recibe el texto sanitizado`
- `HybridRetrieverTest::usa el umbral y el modelo del proveedor que vectorizó`
- `AiOrientationTest::habilitada: con dos proveedores en la cadena solo se llama al admitido`

### Privacidad
Ver el punto [f](#f-privacidad).

### Acceso
Ver el punto [a](#a-acceso-solo-para-usuarios-autenticados-y-verificados).

## Puntos de la prueba funcional → tests

### a. Acceso solo para usuarios autenticados y verificados
- `AssistantEndpointTest::visitante: 401`
- `AssistantEndpointTest::usuario sin verificar: 403`
- `AssistantEndpointTest::la ruta existe con los middleware auth y verified`
- `AssistantHealthTest::invitado: 401; sin verificar: 403`
- `AssistantRateLimitTest::un invitado sigue recibiendo 401, también después de muchos intentos`
- `AiContingencyTest::las reglas de acceso no cambian según el proveedor` (dataset)

### b. Solo experiencias aprobadas, con la versión vigente
- `PublishableExperiencesTest::query() devuelve exactamente las 10 aprobadas`
- `PublishableExperiencesTest::para la cerámica corregida devuelve la versión 2`
- `PublishableExperiencesTest::cada revisión publicable cumple la policy de Laura para un usuario común`
- `StructuredRetrieverTest::la cerámica devuelve la revisión versión 2`
- `RagServiceTest::la cerámica usa la revisión versión 2`
- `EmbeddingServiceTest::solo se indexan las 10 publicables, con su revisión vigente`
- `EmbeddingServiceTest::una revisión nueva aprobada reemplaza el embedding de la anterior`
- `EmbeddingServiceTest::search ordena por similitud, respeta el umbral, el modelo, la dimensión y la vigencia`
- `PlanAcceptanceTest::caso 1: consulta con información pertinente disponible` (cada fuente es publicable y trae su revisión vigente)

### c. Exclusión de no publicables (estructurada y vectorial)
Estructurada:
- `PublishableExperiencesTest::query() nunca devuelve pendientes, rechazadas, borradores, eliminadas ni la aprobada y modificada`
- `PublishableExperiencesTest::las no publicables no tienen revisión y la policy tampoco deja verlas`
- `StructuredRetrieverTest::la aprobada y luego modificada nunca aparece`
- `StructuredRetrieverTest::la eliminada nunca aparece`
- `EvidenceStatusTest::solo experiencias no aprobadas de un material: none`
- `EvidenceStatusTest::con todas las experiencias pendientes es insufficient y none para el material`
- `RagServiceTest::el contexto nunca incluye experiencias no publicables ni datos de usuarios`

Índice y búsqueda vectorial:
- `EmbeddingServiceTest::una experiencia no publicable no se indexa y sale del índice`
- `EmbeddingServiceTest::indexMissing borra los embeddings de una experiencia que dejó de ser publicable`
- `EmbeddingServiceTest::search ignora el embedding que quedó de una experiencia no publicable` (dataset: pendiente, borrador, rechazada, aprobada y modificada, eliminada con soft delete)
- `HybridRetrieverTest::encendida, un embedding sobrante de una no publicable no llega a los resultados ni al contexto`
- `EmbeddingSyncTest::rechazar no indexa`
- `EmbeddingSyncTest::modificar una aprobada la quita; aprobar la nueva revisión la indexa solo con esa`
- `EmbeddingSyncTest::eliminar (DeleteExperience) la quita del índice`
- `EmbeddingSyncTest::la eliminación definitiva no falla por la FK y no deja embeddings` (force delete)
- `EmbeddingSyncTest::forceDeleting limpia en línea, antes del borrado, aunque auto_generate esté apagado`

### d. Respuesta con evidencia
- `PlanAcceptanceTest::caso 1: consulta con información pertinente disponible`
- `RagServiceTest::pino con diodo: community con el contexto controlado y la fuente exacta`
- `RagServiceTest::las refs de las fuentes coinciden con los bloques del contexto`
- `ResponseOriginTest::respuesta del modelo con fuentes: community_context, cited según las citas y url relativa`
- `ResponseOriginTest::cited exige la ref exacta: [E01] o E1 sin corchetes no cuentan`
- `AssistantEndpointTest::usuario verificado: 200 con el contrato completo, en orden`
- `EvidenceEvaluatorTest::el texto del material no cuenta como tecnología láser: MDF "Fibra de densidad media" no respalda un láser de fibra`

### e. Evidencia insuficiente
- `PlanAcceptanceTest::caso 2: consulta sin evidencia suficiente`
- `PlanAcceptanceTest::caso 2: consulta sin evidencia suficiente, con la orientación habilitada (RF19)`
- `RagServiceTest::corcho: insufficient con no_experiences y sin modelo`
- `RagServiceTest::roble: insufficient sin modelo y sin mostrar las relacionadas`
- `RagServiceTest::madera genérica: partial con la instrucción de material genérico completa`
- `ResponseOriginTest::insufficient y out_of_scope: origin none y sin fuentes`
- `AiOrientationTest::habilitada: insufficient trae la orientación con su origen y rótulo, sin fuentes`
- `EvidenceNoticeTest::la insuficiencia no usa el mensaje de IA no disponible`
- `EvidenceStatusTest::hay publicables del material pero no respaldan lo pedido: insufficient`

### f. Privacidad
- `AiPrivacyEgressTest::de punta a punta: POST /assistant/ask no envía a Gemini ni registra datos personales`
- `AiPrivacyEgressTest::chat() envía el system y cada mensaje sanitizados`
- `AiPrivacyEgressTest::el alternativo también recibe el texto sanitizado`
- `AiPrivacyEgressTest::embedQuery() envía el texto sanitizado`
- `AiPrivacyEgressTest::embedDocument() envía el texto y el título sanitizados y devuelve el vector con su clave`
- `AiPrivacyEgressTest::el JSON enviado a Gemini no contiene datos personales`
- `PrivacySanitizerTest::reemplaza cada dato personal por su marcador`
- `PrivacySanitizerTest::no altera los valores técnicos`
- `RevisionTechnicalTextTest::el texto no contiene datos personales, fotos, moderaciones, estados, fechas ni IDs`
- `EmbeddingServiceTest::el texto enviado a embedDocument no contiene datos del autor`

Logs:
- `AiManagerTest::el log de una falla no incluye el prompt ni los mensajes`
- `AiErrorHandlingTest::el log de las fallas no contiene el prompt, los mensajes ni la clave`
- `ChatbotServiceTest::log del caso normal: info con status y response_time_ms, sin la consulta ni el answer`
- `ChatbotServiceTest::log de la excepción: error con la clase, sin el mensaje ni la consulta`
- `ValueValidationTest::el log registra la cantidad y el proveedor, nunca el texto ni la consulta`
- `HybridRetrieverTest::sin índice, cae a la estructurada sin vectorizar y registra un warning sin la consulta`

### g. Errores y timeouts
- `AiErrorHandlingTest::una falla de red se clasifica como conexión o tiempo agotado y es reintentable` (dataset)
- `AiErrorHandlingTest::los errores http se clasifican por código` (dataset)
- `AiErrorHandlingTest::una respuesta vacía o malformada es una respuesta inválida` (dataset)
- `AiErrorHandlingTest::gemini sin clave es una falla de configuración no reintentable`
- `AiErrorHandlingTest::un proveedor que lanza un TypeError no impide la contingencia`
- `AiErrorHandlingTest::tras una falla reintentable el principal queda en pausa y responde primero el alternativo`
- `AiErrorHandlingTest::las fallas que no se arreglan esperando no generan pausa` (dataset)
- `AiErrorHandlingTest::existe el mensaje de asistente no disponible`
- `ChatbotServiceTest::si RagService::query lanza, ask() no lanza y devuelve unavailable`
- `ChatbotServiceTest::por el endpoint, una falla inesperada responde 200 con unavailable`
- `RagServiceTest::si el proveedor falla se muestran las experiencias con su aviso`

### h. Contingencia
(a) Gemini cae y responde Ollama:
- `PlanAcceptanceTest::caso 3: indisponibilidad del proveedor externo — (a) Gemini falla y responde Ollama` (dataset: búsqueda vectorial apagada y encendida)
- `GeminiProviderTest::si gemini falla responde ollama como contingencia`
- `AiContingencyTest::embedQuery con proveedores reales usa el modelo de ollama si gemini falla`
- `HybridRetrieverTest::usa el umbral y el modelo del proveedor que vectorizó`

(b) Simulación con `AI_SIMULATE_UNAVAILABLE`:
- `PlanAcceptanceTest::caso 3: indisponibilidad del proveedor externo — (b) Gemini simulado caído con AI_SIMULATE_UNAVAILABLE`
- `AiContingencyTest::con gemini simulado caído responde ollama sin llamar a gemini`
- `AiContingencyTest::la simulación también aplica a los embeddings y acepta una lista separada por comas`
- `AiContingencyTest::en producción la simulación se ignora y se avisa una sola vez`
- `AssistantHealthTest::un proveedor simulado como caído no hace la llamada HTTP`

(c) Todos caídos:
- `PlanAcceptanceTest::caso 3: indisponibilidad del proveedor externo — (c) todos caídos`
- `ChatbotServiceTest::con el modelo caído no es unavailable: community, sources_only y degraded`
- `ResponseOriginTest::proveedor caído: sources_only, degradada, sin citas y con url`
- `AssistantHealthTest::ninguno responde: unavailable, 503, con fuentes disponibles`
- `AiContingencyTest::ai:ping con todos caídos muestra el motivo y termina con código 1`

**Nota sobre 3a con la búsqueda vectorial encendida.** `PlanAcceptanceTest` verifica que, después de fallar Gemini, Ollama vectorice la consulta con su modelo. Que la búsqueda use el índice y el umbral de Ollama lo prueba `HybridRetrieverTest::usa el umbral y el modelo del proveedor que vectorizó`, porque la similitud no forma parte de la respuesta del asistente.

## SCRUM-251 · Línea base de garantías (CA06 y CA07)

Trazabilidad documental de garantías existentes que SCRUM-251 debe conservar. **No declara satisfechos el CA06 ni el CA07 originales:** el CA06 original exige demostrar la conservación después de un cambio funcional autorizado, y el CA07 original exige además pruebas de clasificación, que no forman parte de esta línea base. El control temático del CA06 original queda fuera de esta sección. Los CA06 y CA07 reformulados se evalúan en el [diseño conceptual](diseno-conceptual-v2.md#9-matriz-de-trazabilidad-de-ca01ca07-reformulados).

| Garantía | Garantía documentada | Cobertura existente identificada |
|---|---|---|
| Autenticación y autorización | [Contrato HTTP](../assistant-http-contract.md), «Operaciones y sesión» y «Errores» | Punto [a](#a-acceso-solo-para-usuarios-autenticados-y-verificados). Widget: `AssistantWidgetTest::rechaza con 403 el componente montado a mano por un invitado`, `AssistantWidgetTest::rechaza con 403 el componente montado a mano por un no verificado` (dataset) y `AssistantWidgetTest::rechaza con 403 la consulta si el usuario dejó de estar verificado` |
| Privacidad y minimización de datos | Fila Privacidad de [Fuentes de los requisitos](#fuentes-de-los-requisitos) | Punto [f](#f-privacidad): texto sanitizado hacia los proveedores y logs sin la consulta, el answer ni el prompt |
| Protección de información personal | [Contrato HTTP](../assistant-http-contract.md): las fuentes no traen datos del autor | Punto [f](#f-privacidad) (texto técnico y embeddings sin datos personales ni del autor). `RagServiceTest::el contexto nunca incluye experiencias no publicables ni datos de usuarios` (punto [c](#c-exclusión-de-no-publicables-estructurada-y-vectorial)) |
| Compatibilidad contractual | [Contrato HTTP](../assistant-http-contract.md), «Pedido», «Respuesta» y «Errores» | `AssistantEndpointTest::usuario verificado: 200 con el contrato completo, en orden` (punto [d](#d-respuesta-con-evidencia)), `AssistantEndpointTest::consulta inválida: 422` (dataset), `AssistantEndpointTest::GET: 405`, `AssistantEndpointTest::un history extra se ignora: el modelo recibe un solo mensaje` y `ChatbotServiceTest::si también falla unavailable(), devuelve el mínimo con las mismas claves`. Fallas de la IA en `POST /assistant/ask`: punto [g](#g-errores-y-timeouts) |

**Evidencia histórica de CI.** El [CI #182](https://github.com/RivLaura/comunidad-laser/actions/runs/48431642085), de la integración de SCRUM-250 en `5428716`, ejecutó la suite con resultado satisfactorio. Es evidencia histórica del conjunto ejecutado, no una demostración individual de cada garantía ni de su conservación ante cambios posteriores.

**Comprobaciones pendientes:**
- Paridad entre los consumidores HTTP y Livewire. Que ambos usen `ChatbotService::ask()` no la demuestra por sí solo. La revisión estática de D.1 no identificó una prueba que compare los dos consumidores; falta confirmarlo de forma exhaustiva.
- Diferenciación de las salidas `insufficient` que no evalúan evidencia. No se identificó cobertura específica. Corresponde a la separación funcional pendiente entre comprensión y evidencia del CA03 original, que no queda satisfecho.
- Nueva ejecución de esta línea base después de cualquier cambio funcional autorizado, a cargo de la persona usuaria.
- Pruebas de clasificación del CA07 original, que dependen del incremento funcional.

## SCRUM-252 — Trazabilidad documental de garantías y verificaciones pendientes

Sección de la alternativa C de [SCRUM-252](https://comunidad-laser.atlassian.net/browse/SCRUM-252), aprobada por el equipo y de alcance exclusivamente documental. Se relaciona con los CA05, CA06 y CA07 reformulados ([contexto conversacional §8](contexto-conversacional-v2.md#8-trazabilidad-de-ca01ca07-reformulados)). No acredita los criterios originales de SCRUM-252, registrados en el §9 de ese documento. Reutiliza la [línea base de SCRUM-251](#scrum-251--línea-base-de-garantías-ca06-y-ca07) y los puntos de esta matriz sin repetir sus listados.

| Garantía | Referencia documental | Cobertura previamente identificada | Limitaciones y verificaciones pendientes |
|---|---|---|---|
| Autenticación y autorización | [Contrato HTTP](../assistant-http-contract.md), «Operaciones y sesión» y «Errores» | Punto [a](#a-acceso-solo-para-usuarios-autenticados-y-verificados) y las pruebas 403 del widget de la línea base de SCRUM-251 | Identificada por lectura; sin nuevas verificaciones |
| Privacidad, minimización y sanitización | Fila Privacidad de [Fuentes de los requisitos](#fuentes-de-los-requisitos) | Punto [f](#f-privacidad), incluidos los logs | Ídem |
| Protección de información personal | [Contrato HTTP](../assistant-http-contract.md): las fuentes no traen datos del autor | Punto [f](#f-privacidad) y `RagServiceTest::el contexto nunca incluye experiencias no publicables ni datos de usuarios` (punto [c](#c-exclusión-de-no-publicables-estructurada-y-vectorial)) | Ídem |
| Compatibilidad contractual | [Contrato HTTP](../assistant-http-contract.md), «Pedido», «Respuesta» y «Errores» | Fila «Compatibilidad contractual» de la línea base de SCRUM-251 | Cobertura del consumidor HTTP; la paridad con Livewire no está demostrada |
| Ausencia de transmisión del historial | [Contrato HTTP](../assistant-http-contract.md), «Pedido»: cada consulta es independiente y los campos extra se ignoran | `AssistantEndpointTest::un history extra se ignora: el modelo recibe un solo mensaje` | Garantía parcial preexistente del contrato vigente; no acredita el CA06 original de SCRUM-252 |
| Aislamiento | [Auditoría §4](auditoria-linea-base-v2.md#4-recorrido-http-y-livewire): mensajes del widget por usuario y renderizado protegido | No se identificó cobertura específica suficiente de aislamiento entre usuarios y conversaciones ni de pruebas multivuelta | Pendiente de confirmación exhaustiva |

**Alcance de las referencias a pruebas.** Esta sección es un inventario documental de pruebas ya identificadas. No implica su revisión funcional, su modificación ni su ejecución en SCRUM-252.

**Evidencias históricas.** El [CI #182](https://github.com/RivLaura/comunidad-laser/actions/runs/48431642085) corresponde a la integración de SCRUM-250. El [CI #183](https://github.com/RivLaura/comunidad-laser/actions/runs/48458105795/job/148851274618) corresponde a la integración documental de SCRUM-251: Success, 9/9 pasos exitosos, 2.783 pruebas aprobadas, 17.506 aserciones y análisis estático sin errores. Ninguno acredita individualmente los criterios de SCRUM-252 ni la seguridad integral.

**Limitaciones:**
- La paridad entre los consumidores HTTP y Livewire no está demostrada.
- La revisión documental no identificó cobertura específica suficiente de aislamiento y multivuelta.
- Las garantías parciales preexistentes no atribuyen cumplimiento al CA06 original.
- No se realizaron nuevas verificaciones específicas en SCRUM-252.
- H-01 sigue abierto y crítico. La evaluación experimental sigue suspendida y la validación integral, diferida a SCRUM-257.

**Estado.** CA05, CA06 y CA07 reformulados cuentan con dictamen documental favorable del consultor y aceptación formal del equipo dentro del alcance reformulado. Las verificaciones funcionales pendientes conservan su condición y esta aceptación no acredita el cumplimiento integral de los criterios originales.

## Escenarios de TifTEST descartados

Comparación con `TifTEST/tests/Feature/Ai/ChatbotRequirementsTest.php`. Quedan afuera:
- los de conversación (RFC05, fuera del MVP: líneas 552–594 y 677–806);
- los de Livewire (líneas 243, 292, 806, 1014, 1045–1079 y 1108–1139).

| Escenario | Motivo |
|---|---|
| `test_when_all_ai_fails_a_text_search_replaces_the_answer`, `test_text_search_fallback_also_ignores_unapproved_experiences`, `test_unavailable_message_is_shown_when_the_ai_service_is_down`, `test_vectors_of_another_model_are_not_compared` | En TifTEST la recuperación dependía de los embeddings: sin IA no se sabía si había evidencia y se respondía `UNAVAILABLE`. Acá la recuperación estructurada no usa IA. Con todo caído se mantiene el estado de evidencia y se responde `sources_only` con `degraded` (punto h, caso c). |
| `test_conceptual_questions_…`, `test_general_knowledge_needs_to_be_enabled`, `test_general_answer_rejects_exact_settings_…`, `test_related_topics_*`, `test_fallback_model_does_not_answer_general_knowledge_when_restricted`, `test_related_experiences_of_concept_questions_…` | No hay estado `GENERAL` ni respuesta a temas relacionados: la orientación es la única salida sin evidencia ([orientacion.md](orientacion.md)). "¿Qué es el grabado láser?" es una limitación documentada en [calibracion.md](calibracion.md). La restricción por proveedor la cubre `AiOrientationTest::habilitada: con dos proveedores en la cadena solo se llama al admitido`. |
| `test_safety_questions_reinforce_the_prompt`, `test_hazardous_material_gets_a_fixed_warning_and_never_a_processing_method` (PVC y otros) | **Fuera de alcance.** No existe un aviso de seguridad (`safety_notice`) ni un prompt de seguridad. **Queda como limitación para SCRUM-204.** |
| `test_missing_machine_data_asks_…`, `test_incomplete_question_gets_follow_up_questions`, `test_follow_up_questions_derive_from_the_query_…` | El contrato no tiene `follow_up_questions`; las preguntas para precisar se apoyan en la conversación (RFC05). |
| `test_health_is_public_and_reveals_no_configuration` | Nuestro contrato exige autenticación también para health. La parte de no revelar la configuración la cubre `AssistantHealthTest::la respuesta nunca contiene la clave ni la URL del proveedor`. |
| `test_core_features_keep_working_when_ai_is_down` (listado de experiencias) | El listado es del dominio de Laura y no usa IA. La parte de IA la cubre `EmbeddingSyncTest::si el proveedor falla, la aprobación se completa igual`. |
| `test_source_link_page_renders*`, `test_admin_dashboard_…`, `test_create_experience_page_renders` | Son páginas del dominio de Laura o paneles que no existen en este repo. |
| `test_orientation_with_technical_values_is_replaced_by_a_method_without_values` | Otro diseño: acá la orientación con valores inventados se descarta y no se reemplaza (`ValueValidationTest::orientación sin evidencia → con configuraciones inventadas se pide corrección y, si siguen, se descarta`). |
| `test_model_output_cannot_inject_html` | **Le toca al frontend.** La API devuelve `answer`, `notice` y los textos de las fuentes como texto plano en JSON, sin HTML. El frontend (Alejandro) tiene que mostrarlos escapados (`textContent` o equivalente, nunca `innerHTML` ni Markdown sin sanitizar). Ningún test del backend puede garantizarlo. |

## Correr solo los tests de IA

```bash
./vendor/bin/sail stop ollama
./vendor/bin/sail bash -c 'ulimit -v 3000000; php -d memory_limit=512M vendor/bin/pest tests/Feature/Ai'
```

Solo los casos de aceptación:

```bash
./vendor/bin/sail bash -c 'ulimit -v 3000000; php -d memory_limit=512M vendor/bin/pest tests/Feature/Ai/PlanAcceptanceTest.php'
```

## SCRUM-253 · Trazabilidad documental de garantías y verificaciones pendientes

Sección de la alternativa B de [SCRUM-253](https://comunidad-laser.atlassian.net/browse/SCRUM-253), aprobada por el equipo y de alcance exclusivamente documental. Se vincula con los CA04 y CA07 reformulados ([pertinencia y recuperación §9](pertinencia-recuperacion-v2.md#9-trazabilidad-de-ca01ca07-reformulados)) y complementa las [garantías documentadas](pertinencia-recuperacion-v2.md#7-garantías-documentadas) y el [inventario de antecedentes](pertinencia-recuperacion-v2.md#6-inventario-documental-de-antecedentes-históricos) de ese documento. Distingue garantías documentadas, cobertura previamente identificada, resultados históricos y verificaciones pendientes. Referencia los puntos de esta matriz sin repetir sus listados.

| Garantía o aspecto | Referencia documental existente | Cobertura previamente identificada | Limitaciones | Verificaciones pendientes fuera del alcance reformulado | CA reformulado |
|---|---|---|---|---|---|
| Moderación y elegibilidad | [Recuperación](recuperacion.md), «Qué es "publicable"»; auditoría C09 | Puntos [b](#b-solo-experiencias-aprobadas-con-la-versión-vigente) y [c](#c-exclusión-de-no-publicables-estructurada-y-vectorial) | Garantía documentada; no acredita integralmente el CA04 original | Las del CA04 original | CA04, CA07 |
| Vigencia histórica de referencias | Auditoría C10 y BRECHA-006; evaluación F06 | No se identificó cobertura del ciclo histórico completo | F06 con «P/I, N integral»: solo estado previo, falta secuencia histórica. Se conserva la recomendación de C10 sin reasignar responsabilidades | Vigencia al reutilizar fuentes | CA04 |
| Autorización | [Contrato HTTP](../assistant-http-contract.md), «Operaciones y sesión» | Punto [a](#a-acceso-solo-para-usuarios-autenticados-y-verificados) | Identificada por lectura; sin verificaciones nuevas ni garantía universal | — | CA07 |
| Privacidad | Fila Privacidad de [Fuentes de los requisitos](#fuentes-de-los-requisitos) | Punto [f](#f-privacidad) | Ídem | — | CA07 |
| Trazabilidad | Contrato HTTP, «Respuesta» (referencias de experiencia y revisión) | Punto [d](#d-respuesta-con-evidencia) | Ídem | — | CA07 |
| Relevancia | [Criterio de relevancia](criterio-de-relevancia.md); evaluación R01–R08 | Puntos [d](#d-respuesta-con-evidencia) y [e](#e-evidencia-insuficiente) | Sin mediciones nuevas ni mejoras atribuidas. Cada antecedente R conserva su propia clasificación y limitación ([inventario](pertinencia-recuperacion-v2.md#6-inventario-documental-de-antecedentes-históricos)); R07 no evaluado | Regresión de relevancia medida | CA07 |
| Contingencia | [Contingencia](contingencia.md) | Puntos [g](#g-errores-y-timeouts) y [h](#h-contingencia) | Antecedentes documentados; validación integral pendiente; E2 suspendido | Alternancia real de proveedores | CA07 |
| Compatibilidad contractual | Contrato HTTP | Líneas base de [SCRUM-251](#scrum-251--línea-base-de-garantías-ca06-y-ca07) y [SCRUM-252](#scrum-252--trazabilidad-documental-de-garantías-y-verificaciones-pendientes) | Contrato vigente preservado; paridad integral entre consumidores no demostrada | Paridad entre consumidores | CA07 |

**Alcance de las referencias a pruebas.** Esta sección es un inventario documental. No implica la revisión funcional, la modificación ni la ejecución de pruebas en SCRUM-253.

**Evidencias históricas.** Los CI #182 a #185 son evidencias generales de integración de sus respectivas incidencias. El [CI #185](https://github.com/RivLaura/comunidad-laser/actions/runs/48470242128/job/148892344971) corresponde a SCRUM-252: 9/9 pasos exitosos, 2.783 pruebas aprobadas, 17.506 aserciones y análisis estático sin errores. Ninguno se atribuye a SCRUM-253 ni acredita individualmente sus criterios originales. Clasificación histórica: E0 y E0-b, aceptación metodológica condicionada, incluido el ensayo; ensayo en seco, sin evaluación de la respuesta de un proveedor; E1 (Gemini), diagnóstico provisional; Ollama y E2, suspendidos; H-01, abierto y crítico.

**Estado.** CA04 y CA07 reformulados cuentan con dictamen documental favorable del consultor y aceptación formal del equipo dentro del alcance reformulado. Las verificaciones funcionales pendientes conservan su condición, y los criterios originales conservan sus limitaciones y obligaciones pendientes ([pertinencia y recuperación §10](pertinencia-recuperacion-v2.md#10-obligaciones-originales-pendientes)). La evaluación experimental sigue suspendida y el diferimiento a SCRUM-257 no habilita su inicio.
