# Criterio de relevancia (SCRUM-164)

`App\Services\Ai\EvidenceEvaluator::evaluate($question, $results)` decide cuáles de las experiencias recuperadas (`StructuredRetriever`, SCRUM-159, o `HybridRetriever` con la búsqueda vectorial activa, SCRUM-203) **son evidencia** para la consulta y con qué relevancia. Recuperar una experiencia solo la convierte en candidata. La similitud vectorial tampoco acredita cobertura.

- Trabaja solo sobre esos resultados, sin consultar la base.
- Usa la misma detección de material, tecnología y tipo de trabajo que el retriever (`config/ai.php` → `retrieval`).

## Resultado

| Campo | Qué es |
|---|---|
| `hits` | Experiencias que **cuentan como evidencia**, con `relevance` `exacta` o `parcial` y `relevance_reason` |
| `related` | Experiencias relacionadas que **no** son evidencia (`indirecta`), con su razón |
| `material_scope` | `exact`, `generic` o `none` |
| `materials_requested` / `materials_found` | Materiales del catálogo nombrados y los de los hits |
| `technologies_requested` / `technology_matched` | Tecnologías nombradas y si algún hit usa una de ellas |
| `work_types_requested` / `work_types_found` / `work_matched` | Trabajos nombrados, los de los hits y si alguno coincide |
| `joint_match` / `split_match` | Coincidencia conjunta de los criterios técnicos o coincidencias repartidas que no acreditan esa combinación |
| `intent`, `uncovered_material_terms`, `independent_coverage_gap`, `coverage_complete` | Intención reconocida, términos sin cubrir, brecha independiente y cobertura final |
| `covered_alternative` | Opción inequívoca con respaldo completo, cuando se identifica una |

Si se pidió una tecnología o un tipo de trabajo y no hay hits, `technology_matched` y `work_matched` quedan en `false`.

## Reglas (con ejemplos de los datos demo)

**a. Material específico.** Si la consulta nombra un sinónimo específico (pino, roble, acero, aluminio, borosilicato…), la variante declarada acredita la coincidencia. Una mención en título o descripción puede aportar respaldo parcial si no hay una variante declarada incompatible. Para acreditar una forma registrada, como azulejo, deben documentarla tanto el título como el diseño. La forma y la variante son criterios distintos.
- *"grabar madera de roble"*: el pino queda en `related` ("otro material específico: se pidió roble y la experiencia es de Pino"). Una experiencia de pino no respalda una consulta sobre roble.
- *"marcar aluminio"*: el acero inoxidable queda en `related`. La de aluminio anodizado está rechazada y nunca se recupera.
- El nombre genérico y sus alias **no** son específicos. Así, "cortar plexiglas" pide acrílico en general. Los alias (`material_aliases`) son:
  - fibrofacil, trupán y fibropanel = MDF;
  - pmma, plexiglas, metacrilato y perspex = acrílico;
  - cristal = vidrio;
  - caucho = goma;
  - mayólica = cerámica;
  - vaqueta = cuero.
- Algarrobo es específico de Madera, como roble.
- **Expansiones** (`term_expansions`, SCRUM-203): antes de detectar, la consulta reemplaza "inox" por "inoxidable" como palabra completa (`StructuredRetriever::normalizeQuestion()`). "marcar inox" se trata igual que "marcar acero inoxidable".

**b. Material genérico.** Si solo nombra el material (madera, metal…), sus experiencias son evidencia.
- `material_scope = generic` si alguna es de una variante específica; esa experiencia es `parcial`.
- `material_scope = exact` si ninguna es de una variante específica.
- *"grabar madera"*: el pino es hit `parcial` ("material genérico: la experiencia es de Pino"), con `generic`.
- *"marcar metal"*: el acero inoxidable es hit `parcial`, con `generic`.

**c. Intención y cobertura.** La detección léxica reconoce consultas simples, trabajo combinado, comparaciones y alternativas explícitas mediante reglas acotadas. En una solicitud conjunta se exige cubrir los materiales y criterios reconocidos. Una comparación exige cubrir cada cláusula. Si se detecta una alternativa inequívoca, basta una opción con cobertura completa y se identifica cuál. Los criterios diferentes se asocian cuando la formulación permite reconocer la correspondencia. Los casos ambiguos, negaciones y exclusiones reconocidas impiden afirmar una combinación exacta. La detección tiene un alcance léxico, sin comprensión semántica general.

Una consulta conceptual o con material explícito no reconocido, como policarbonato, queda sin evidencia pertinente mediante esta política. Esto se distingue de una consulta que genuinamente omite el material.

**Sin material.** Una experiencia es evidencia solo si coincide con todas las dimensiones nombradas (tecnología y tipo de trabajo), y al menos una se nombró. `material_scope = none`.
- Si la consulta no nombra material, ni tecnología, ni tipo de trabajo, no hay evidencia y todo va a `related`.
- *"parámetros para grabar con diodo"*: los hits son el pino y el cartón ("Corte y grabado" cuenta como Grabado); los grabados con CO2 van a `related`.
- *"¿qué es el láser?"*: sin evidencia.

**d. Tecnología.** `technology_matched` es `true` si no se pidió tecnología o si algún hit usa una de las pedidas. La tecnología es la de la máquina o, sin máquina, la de la revisión. Si ninguno la usa, los hits siguen siendo evidencia, pero parcial: sus valores pueden no trasladarse.
- *"grabar pino con CO2"*: el pino (diodo) es hit `parcial` ("otra tecnología: Diodo") y `technology_matched = false`.

**e. Tipo de trabajo.** `work_matched` es `true` si no se pidió tipo de trabajo o si algún hit coincide. "Corte y grabado" coincide con Corte y con Grabado. Los hits del tipo pedido van primero. Si no hay ninguno, los hits son parciales: los valores de corte no son una receta de grabado.
- *"cortar madera de pino"*: el pino (Grabado) es hit `parcial` ("otro tipo de trabajo: Grabado") y `work_matched = false`.
- *"grabar vidrio"*: el grabado CO2 va antes que el marcado UV.

**f. Relevancia de cada hit.**
- `exacta`: los criterios de la combinación reconocida coinciden en la fuente. Puede haber una fuente exacta con cobertura global parcial si falta otra combinación solicitada.
- `parcial`: cualquier otro hit. Sin material nombrado, siempre es parcial.
- Las relacionadas son `indirecta`.
- *"grabar madera de pino con diodo"*: el pino es hit `exacta` ("mismo material, misma tecnología, mismo tipo de trabajo").

**g. Determinismo.** Se conserva el orden del retriever, salvo la preferencia por tipo de trabajo.

**Detección:** "marca" y "marcas" (de máquina) no detectan Marcado (`work_type_exclusions`). "¿qué marca de láser me conviene?" no pide un marcado.

## Tabla de casos

| Consulta | Hits | Relacionadas | Scope | Tecnología | Trabajo |
|---|---|---|---|---|---|
| grabar madera de pino con diodo | pino (exacta) | — | exact | true | true |
| grabar madera de roble | — | pino | exact | true | false |
| grabar madera | pino (parcial) | — | generic | true | true |
| grabar pino con CO2 | pino (parcial) | — | exact | **false** | true |
| cortar madera de pino | pino (parcial) | — | exact | true | **false** |
| marcar acero inoxidable | acero (exacta) | — | exact | true | true |
| marcar metal | acero (parcial) | — | generic | true | true |
| marcar aluminio | — | acero | exact | true | false |
| parámetros para grabar con diodo | pino, cartón (parcial) | grabados CO2 | none | true | true |
| cortar con CO2 | acrílico, MDF (parcial) | grabados CO2, cartón diodo | none | true | true |
| hola, ¿qué tal? / ¿qué es el láser? | — | — | none | true | true |

## Clasificación (SCRUM-165)

`App\Services\Ai\EvidenceStatus` clasifica la evaluación en un estado. RF19 exige informar la insuficiencia de forma explícita y **antes** de cualquier orientación. Por eso la decisión la toma Laravel antes de llamar al modelo: `EvidenceStatus` nunca llama al chat. Solo con la búsqueda vectorial activa (`AI_VECTOR_RETRIEVAL`, apagada por defecto) vectoriza la consulta; si eso falla, sigue con la recuperación estructurada ([recuperacion.md](recuperacion.md#búsqueda-híbrida-scrum-203)).

`assess($question)` encadena `retrieve()` → `evaluate()` → `classify()` y ofrece la evaluación preliminar. En generación, `RagService` reevalúa los campos efectivos seleccionados después de sanitizar y aplicar el presupuesto.

| Estado | Cuándo | `evidence` |
|---|---|---|
| `community` | Hay hits y cobertura completa, incluida la coincidencia conjunta que exige cada combinación | `null` |
| `partial` | Hay hits, pero falta alguna coincidencia (ver motivos) | `null` |
| `insufficient` | No hay hits | `none` o `insufficient` |

**Motivos parciales**, en orden de prioridad (la misma de TifTEST). `primary_reason` es el primero.

1. `work`: ningún hit es del tipo de trabajo pedido.
2. `technology`: ningún hit usa la tecnología pedida.
3. `generic_material`: se pidió el material en general y la experiencia es de una variante (`material_scope = generic`).
4. `unspecified_material`: la consulta no nombra material (`material_scope = none`).
5. `split_match`: los criterios técnicos aparecen por separado, sin acreditar la combinación.
6. `incomplete_coverage`: falta acreditar una parte de la solicitud o resolver su combinación y los otros motivos no describen por completo esa brecha.

*"cortar madera con CO2"* → `partial` con `[work, technology, generic_material]` y `primary_reason = work`.

**`none` frente a `insufficient`** (solo cuando no hay hits):

| Consulta | `evidence` | Por qué |
|---|---|---|
| grabar corcho | `none` | No existe ninguna experiencia publicable de Corcho |
| goma eva | `none` | La única de Goma está rechazada: no es publicable |
| grabar madera de roble | `insufficient` | Hay madera publicable (pino), pero no respalda roble |
| marcar aluminio | `insufficient` | Hay metal publicable (acero inoxidable), pero no es aluminio |
| hola | `insufficient` | La consulta no nombra material |

`details` trae los datos para los mensajes de SCRUM-166:
- `material`: el material pedido ("no hay experiencias sobre :material");
- `materials_found`: las etiquetas de los hits, por ejemplo "Madera (Pino, 3 mm)";
- `technology`;
- `work_requested` y `work_found`.

Para decidir `none`, si alguna experiencia relacionada ya es del material pedido no hace falta consultar la base. Si no, se hace una sola consulta sobre `PublishableExperiences::query()`.

Si la base no tiene ninguna experiencia publicable, el estado es `insufficient`: es cierto que no hay evidencia. Nunca es "no disponible", que queda solo para fallas de infraestructura (SCRUM-194). `out_of_scope` lo decide SCRUM-196 antes de llegar acá.

## Avisos (SCRUM-166)

`App\Services\Ai\EvidenceNotice::notice($classification)` arma el aviso que acompaña la respuesta. Lo arma **Laravel** con los textos de `config('ai.messages')`, y el modelo nunca los escribe ni los modifica (RF19, RNF09). La insuficiencia se informa de forma explícita y ningún aviso presenta la respuesta como certificada.

| Consulta | Estado | Aviso |
|---|---|---|
| grabar madera de pino con diodo | `community` | Respuesta respaldada por experiencias aprobadas de Comunidad Láser. |
| cortar madera de pino | `partial` / `work` | Respaldo parcial: hay experiencias de grabado, pero no de corte. Sus valores no son trasladables al trabajo que pediste. |
| grabar pino con CO2 | `partial` / `technology` | Respaldo parcial: hay experiencias relacionadas, pero ninguna indica usar CO2. Sus valores pueden no ser trasladables a tu máquina. |
| grabar madera | `partial` / `generic_material` | Respaldo parcial: preguntaste por madera en general y las experiencias son de madera (pino, 3 mm). Sus valores valen para ese material y pueden no servir para otro tipo de madera. |
| parámetros para grabar con diodo | `partial` / `unspecified_material` | Respaldo parcial: no indicaste el material. Las experiencias son de madera (pino, 3 mm) y cartón (ondulado, onda b, 4 mm) y sus valores valen solo para ese material. |
| grabar madera de roble | `insufficient` / `insufficient` | La base de conocimiento no dispone de experiencias aprobadas suficientes en Comunidad Láser para proporcionar una configuración respaldada. |
| grabar corcho | `insufficient` / `none` | La base de conocimiento no tiene experiencias aprobadas sobre corcho, por lo que no puedo proporcionar una configuración comprobada. |
| grabar corcho o tela | `insufficient` / `none` | … sobre corcho y tela, … |

Reglas del armado:
- Las listas se unen en español ("corcho, tela y papel") y en minúscula, salvo las siglas (MDF, CO2, UV, AISI).
- Si falta un dato, se usa un texto neutro ("otro material", "otro tipo de trabajo", "este material"), así nunca queda un marcador sin reemplazar.
- Una clasificación desconocida usa el aviso `insufficient`: nunca se afirma más respaldo del que hay.
- `ai_unavailable` no se usa para la falta de evidencia; es solo para fallas de infraestructura (SCRUM-174/194).

## Qué NO decide este criterio

- El estado de la respuesta: lo decide `EvidenceStatus` (SCRUM-165, sección anterior).
- Los mensajes y rótulos: SCRUM-166.
- Si la consulta está fuera de tema: SCRUM-196.
- El armado del contexto y la llamada al modelo: SCRUM-160.

Los umbrales y las listas de términos se calibraron en SCRUM-203 ([calibracion.md](calibracion.md)).

## Calibración (SCRUM-203)

> **Antecedentes y herramientas:** el 47/56 → 54/56 corresponde a SCRUM-203. El banco actualizado para SCRUM-229 obtuvo 56/56 consultas conformes en la ejecución del módulo IA del 06/12/2026. [Calibración](calibracion.md)

### Banco de calibración

`tests/Fixtures/ai/banco-calibracion.json` tiene 56 preguntas armadas con los escenarios de `AiExperienceSeeder` y la tabla de casos de arriba. Cada una tiene `question`, `category`, `expected_status` (`community`, `partial`, `insufficient` u `out_of_scope`) y, si hay evidencia, `expected_titles`: el comienzo de los títulos que tienen que ser evidencia, ni más ni menos.

| Categoría | Qué prueba | Preguntas |
|---|---|---|
| `con_evidencia` | Material, tecnología y trabajo con experiencias (community), y los casos parciales de la tabla | 15 |
| `otra_tecnologia` | Mismo material y trabajo, otra tecnología | 5 |
| `otro_trabajo` | Mismo material, otro tipo de trabajo | 6 |
| `material_sin_experiencias` | Corcho, tela, goma, papel (no publicable), roble, aluminio y un material fuera del catálogo | 10 |
| `fuera_de_tema` | Lo corta `TopicGuard` | 6 |
| `conceptual` | En tema, sin pedir una configuración | 7 |
| `sinonimos` | Nombran el material con palabras que, al armar el banco, no estaban en `retrieval.materials` ni en `material_aliases` (trupán, inox, vaqueta, perspex…). Se agregaron en la calibración | 7 |

`banco-preguntas.json` es otra cosa: la copia fiel del banco de TifTEST que usa `TopicGuardTest`. No se modifica.

### Regresión (búsqueda vectorial apagada)

`tests/Feature/Ai/CalibrationBankTest.php` verifica cada pregunta con la búsqueda vectorial apagada: `out_of_scope` con `TopicGuard` (como `RagService`) y el resto con `EvidenceStatus::assess()`.

Los casos de policarbonato y definición de grabado conservan el resultado esperado `insufficient` y se comprueban directamente. Los motivos `split_match` e `incomplete_coverage` se ejercitan en las regresiones focalizadas del clasificador y de los avisos.

### Comandos

```bash
# Una consulta: detección, cada resultado con su origen (estructurado, vectorial o ambos),
# similitud, si supera el umbral, relevancia (hit exacta/parcial, related o descartado) y estado.
./vendor/bin/sail artisan ai:probe "grabar madera de pino con diodo" --provider=gemini

# El banco completo por EvidenceStatus, sin llamar al chat.
./vendor/bin/sail artisan ai:benchmark --provider=gemini            # búsqueda estructurada
./vendor/bin/sail artisan ai:benchmark --provider=gemini --vector   # híbrida, solo para esa corrida
```

- `ai:probe` siempre prueba la búsqueda híbrida, aunque `AI_VECTOR_RETRIEVAL` esté apagada. Lista también las experiencias más parecidas por vector que no entraron ("descartado": bajo el umbral o fuera del límite).
- Con `--provider`, los dos usan el índice de ese proveedor. Si no tiene índice (o no está configurado), avisan y siguen solo con la estructurada. Un proveedor desconocido termina con código 1.
- `ai:benchmark` imprime los aciertos por categoría, las preguntas que fallan (y si son brecha conocida) y un resumen de similitudes.
- **Similitudes:** si hay índice, cada pregunta en tema se compara con **todas** las experiencias indexadas, también sin `--vector`. Las "correctas" son las de `expected_titles`; las "incorrectas", el resto. El resumen da la mínima de las correctas, la máxima de las incorrectas y cuántas preguntas quedan mal con el umbral actual, en total y por categoría. Las preguntas fuera de tema no cuentan, porque `TopicGuard` las corta antes de recuperar.
- Una sola vectorización por pregunta: `similarities()` y `assess()` comparten el vector.
- El informe va a `storage/app/ai-benchmark/{proveedor}-{modo}-{fecha}.json`, sin datos personales: solo preguntas del banco, títulos e ids de experiencia y revisión.

- El banco se lee de `tests/Fixtures/`. En un despliegue sin tests, `ai:benchmark` avisa que no lo encuentra y termina con código 1.

## Qué se corrigió respecto de TifTEST

El informe de auditoría de TifTEST (`docs/auditoria-chatbot/INFORME.md`, sección 2) encontró:

- **"Sin material ni palabra específica, cualquier experiencia contaba como evidencia"**: "¿Qué es LightBurn?" salía respaldada por la comunidad con experiencias de cuero o cerámica. Acá, sin material, una experiencia es evidencia solo si coincide con la tecnología y el tipo de trabajo nombrados. Sin ninguno, no hay evidencia (regla c).
- **Valores de corte presentados como receta de grabado** (MDF). Acá un hit de otro tipo de trabajo es siempre parcial, con la razón explícita, y los del tipo pedido van primero (regla e).
- **Un material genérico ("metal") quedaba afuera frente a uno específico ("acero inoxidable")** por el umbral de similitud. Acá el genérico acepta sus variantes como evidencia parcial (regla b).

Además, TifTEST comparaba el material contra el texto libre de la experiencia. Acá se compara contra el material del catálogo de la revisión, y solo la variante, el título o la descripción deciden si es la variante específica pedida.
