# Calibración del criterio de relevancia (SCRUM-203)

Este documento es la evidencia de la calibración. Responde tres preguntas: qué se midió, con qué resultado y qué se decidió. El criterio está en [criterio-de-relevancia.md](criterio-de-relevancia.md) y la búsqueda híbrida, en [recuperacion.md](recuperacion.md#búsqueda-híbrida-scrum-203).

## Resumen

| Decisión | Valor | Por qué |
|---|---|---|
| Búsqueda híbrida | **Apagada** (`AI_VECTOR_RETRIEVAL=false`) | Con estos datos no mejora ningún acierto. Queda como infraestructura para cuando haya muchas experiencias. |
| `GEMINI_SIMILARITY_THRESHOLD` | **0.77** (antes 0.60) | Apenas por encima de la máxima similitud incorrecta medida (0.766). Prioriza la precisión. |
| `OLLAMA_SIMILARITY_THRESHOLD` | **0.60, sin calibrar** | Ollama no tenía índice. Hay que correr `ai:benchmark --provider=ollama` antes de encender la búsqueda híbrida con Ollama. |
| Listas de términos | Ampliadas (ver abajo) | Los 7 sinónimos del banco no se detectaban. |
| Resultado en modo estructurada | **47/56 → 54/56** | Se observaron dos discrepancias en SCRUM-203. |

## Metodología

- **Banco:** `tests/Fixtures/ai/banco-calibracion.json`, 56 preguntas en 7 categorías, armadas con los escenarios reales de `AiExperienceSeeder` (10 experiencias publicables). Cada pregunta trae el estado esperado y los títulos que tienen que ser evidencia, ni más ni menos ([detalle](criterio-de-relevancia.md#calibración-scrum-203)).
- **Sin chat:** `ai:benchmark` pasa cada pregunta por `TopicGuard` y `EvidenceStatus::assess()`, el mismo camino que `RagService` antes de llamar al modelo. Solo vectoriza la consulta, una vez por pregunta.
- **Acierto:** coinciden el estado y los títulos de la evidencia.
- **Similitudes:** cada pregunta en tema se compara con **todas** las experiencias indexadas. Las "correctas" son las de `expected_titles`; las "incorrectas", el resto. Las preguntas fuera de tema no cuentan, porque `TopicGuard` las corta antes de recuperar.
- **Corridas** del benchmark con Gemini del 27/11/2026 (`gemini-embedding-2`, con el índice al día de 10 experiencias; Ollama sin índice): una en modo estructurada y otra en modo vectorial (`--vector`), con el umbral 0.60. Después de ampliar las listas y fijar el umbral en 0.77, una tercera corrida en modo estructurada confirmó el total de 54/56.

## Resultados por categoría (modo estructurada)

| Categoría | Preguntas | Antes | Después de ampliar las listas |
|---|---|---|---|
| `con_evidencia` | 15 | 15 | 15 |
| `otra_tecnologia` | 5 | 5 | 5 |
| `otro_trabajo` | 6 | 6 | 6 |
| `material_sin_experiencias` | 10 | 9 | 9 |
| `fuera_de_tema` | 6 | 6 | 6 |
| `conceptual` | 7 | 6 | 6 |
| `sinonimos` | 7 | 0 | **7** |
| **Total** | **56** | **47** | **54** |

La columna "después" la verifica `CalibrationBankTest` con la búsqueda vectorial apagada, que no depende del proveedor. Para confirmar el total con Gemini real, correr `ai:benchmark --provider=gemini` ([abajo](#cómo-repetir-la-calibración)).

**Cambio de expectativa:** en el banco, "grabar mayólicas con CO2" esperaba `community` y pasó a esperar `partial` (`generic_material`). La razón está en la sección siguiente. Con la expectativa original, el total sería 53/56.

## Listas de términos ampliadas

En `config/ai.php` → `retrieval`:

| Término | Dónde | Efecto | Caso del banco |
|---|---|---|---|
| trupán, fibropanel | `materials.MDF` y `material_aliases.MDF` | Otro nombre de MDF en general | cortar trupán / fibropanel con CO2 → `community` |
| perspex | `materials.Acrílico` y `material_aliases.Acrílico` | Otro nombre de acrílico en general | cortar perspex con CO2 → `community` |
| vaqueta | `materials.Cuero` y `material_aliases.Cuero` | Cuero en general. Como término específico, la experiencia de cuero vegetal no lo menciona y quedaría `insufficient` | grabar vaqueta con CO2 → `community` |
| mayólica | `materials.Cerámica` y `material_aliases.Cerámica` | Cerámica en general | grabar mayólicas con CO2 → `partial` / `generic_material` |
| algarrobo | `materials.Madera` (específico) | Como roble: la experiencia de pino no lo respalda | grabar tablas de algarrobo con diodo → `insufficient` |
| inox → inoxidable | `term_expansions` (nueva) | Se reemplaza en la consulta antes de detectar, como palabra completa | marcar placas de inox con fibra → `community` |

- **Por qué "inox" es una expansión y no un sinónimo más.** La detección es por palabra completa. Como sinónimo específico de Metal, "inox" exigiría que la experiencia dijera "inox", y su variante dice "Acero inoxidable": quedaría como relacionada. Reemplazarlo por "inoxidable" en la consulta (`StructuredRetriever::normalizeQuestion()`, que usan también `EvidenceEvaluator` y `TopicGuard`) la deja igual que "marcar acero inoxidable". "inoxidable" e "inoxx" no se tocan.
- **Por qué mayólica da `partial`.** Como alias, la consulta pide cerámica en general. La única experiencia de cerámica es de una variante específica (bizcocho / porcelana / azulejos), así que la regla b da `generic_material`. Como término específico, la experiencia no la menciona y daría `insufficient`. Para que diera `community` habría que cambiar la regla b, y eso también cambiaría "grabar cerámica". `partial` es además lo correcto: la mayólica es cerámica esmaltada y la experiencia advierte "NO esmaltado previo".
- **Efecto colateral en `TopicGuard`:** usa la misma normalización, así que "¿cómo marco inox?" ahora está en tema (antes, "marco" solo no alcanzaba). Ningún caso de `banco-preguntas.json` ni de los tests existentes cambió de resultado.

## Estructurada contra híbrida

| Modo | Total | Fallos |
|---|---|---|
| Estructurada | 47/56 | los 9 `known_gap` de la línea de base |
| Híbrida (`--vector`, umbral 0.60) | 47/56 | los mismos 9 |

Los resultados son **idénticos**. En la corrida híbrida, **ningún** resultado que trajo solo la búsqueda vectorial terminó como evidencia: todos quedaron como relacionados (otro material, otra tecnología u otro trabajo). La razón:

- Si la consulta nombra un material, la estructurada ya trae todas sus experiencias, así que lo vectorial solo suma otros materiales.
- Si no nombra material, el evaluador exige coincidir en tecnología y trabajo, y esas coincidencias también las encuentra la estructurada.
- En los sinónimos, el estado depende de la **detección**, no de la recuperación. Por eso se corrigió con las listas de términos y no con la búsqueda vectorial.

Por eso la búsqueda híbrida queda apagada. Con muchas experiencias, la estructurada deja de escalar (carga todos los candidatos en memoria). Ahí la vectorial sí puede servir, y conviene repetir esta calibración antes de encenderla.

## Similitudes y umbral de Gemini

`gemini-embedding-2`, 50 preguntas en tema:

| Medida | Valor |
|---|---|
| Mínima de las correctas | 0.679 ("cortar madera de pino") |
| Máxima de las correctas | 0.850 ("marcar frascos de vidrio borosilicato con UV") |
| Máxima de las incorrectas | 0.766 ("cortar papel kraft con diodo") |
| Con el umbral 0.60 | 0 preguntas con alguna correcta debajo; **48** con alguna incorrecta encima |

| Categoría | Mín. correctas | Máx. incorrectas |
|---|---|---|
| `con_evidencia` | 0.701 | 0.738 |
| `otra_tecnologia` | 0.716 | 0.726 |
| `otro_trabajo` | 0.679 | 0.714 |
| `material_sin_experiencias` | — | 0.766 |
| `conceptual` | — | 0.714 |
| `sinonimos` | 0.717 | 0.736 |

**No hay un umbral que separe** las correctas de las incorrectas: los rangos se superponen entre 0.679 y 0.766. Por ejemplo, en "cortar con CO2" la mejor correcta da 0.708 y la mejor incorrecta, 0.712. La similitud sola no alcanza para decidir la evidencia, y por eso la decide el evaluador.

**Elección de 0.77.** En la búsqueda híbrida, el umbral solo decide qué resultados vectoriales se **suman** a los estructurados. Las experiencias correctas ya las trae la estructurada. Entonces conviene un umbral que priorice la precisión: con 0.77, por encima de la máxima incorrecta medida (0.766), solo se agregan resultados más parecidos que cualquier incorrecta de esta medición. Las correctas por debajo de 0.77 no se pierden, porque las trae la estructurada. En la corrida del benchmark con Gemini del 27/11/2026, ya con el umbral en 0.77, hubo **22 preguntas en las que alguna experiencia correcta quedó por debajo de 0.77**, y **ninguna** con una incorrecta por encima. Ese es el compromiso del umbral: menos resultados vectoriales a cambio de no sumar ninguna incorrecta. Con más experiencias, la distribución puede cambiar: hay que repetir la medición.

**Ollama:** sin índice al calibrar, así que `OLLAMA_SIMILARITY_THRESHOLD` queda en 0.60 **sin calibrar**. Los vectores de `nomic-embed-text` no son comparables con los de Gemini ([contingencia.md](contingencia.md#un-índice-por-modelo)), así que su umbral no se puede deducir de esta medición. Antes de encender la búsqueda híbrida con Ollama:

```bash
./vendor/bin/sail artisan ai:embeddings:generate
./vendor/bin/sail artisan ai:benchmark --provider=ollama
```

## Discrepancias históricas y expectativas de SCRUM-229

| Pregunta | Esperado históricamente | Observado en SCRUM-203 | Expectativa en SCRUM-229 |
|---|---|---|---|
| cortar policarbonato con CO2 | `insufficient` | `partial` | `insufficient`, sin títulos pertinentes. Se reconoce que el material explícito está fuera del catálogo. |
| ¿qué es el grabado láser? | `insufficient` | `partial` | `insufficient`, sin títulos pertinentes. Nombrar el trabajo en una definición no respalda una consulta comunitaria. |

Se retiraron las marcas `known_gap` de ambos casos. `CalibrationBankTest` compara directamente estado y títulos de las 56 preguntas en siete categorías. El banco actualizado obtuvo **56/56 consultas conformes** dentro de la ejecución conjunta del módulo IA del 06/12/2026.

La prueba determinista ejercita la clasificación preliminar con la recuperación vectorial apagada. Las pruebas con proveedores simulados verifican el recorrido del RAG, incluidas la selección efectiva, la atribución, el renderizado y la contingencia. El benchmark histórico de recuperación vectorial examinó similitud y umbrales con el índice de entonces. Su resultado no acredita el comportamiento del índice tras B.4.2 ni la calidad semántica de las respuestas reales. Evaluar esa calidad requiere un protocolo y ejecuciones por separado.

## Validación conjunta del módulo IA (SCRUM-229)

El 06/12/2026, Laura ejecutó manualmente `php vendor/bin/pest --compact tests/Feature/Ai` con el preflight de aislamiento completo (19/19). La ejecución registró **860 pruebas aprobadas, 0 fallos y 6.102 aserciones** en **1125.13 segundos**. El total incluye las 56 consultas del banco y corresponde a esa única ejecución.

OBS-20 y OBS-21 quedaron validadas dinámicamente. Las 21 observaciones técnicas quedan resueltas dentro del alcance de las pruebas automatizadas del módulo IA. La evaluación semántica con proveedores reales y la validación integral de la etapa C quedan pendientes.

## Comandos de referencia

Los comandos de benchmark e indexación se conservan como referencia histórica. Una regeneración real requiere autorización independiente.

```bash
# 1. Índice al día para el proveedor a calibrar
./vendor/bin/sail artisan ai:embeddings:generate

# 2. Banco completo, sin chat: estructurada e híbrida
./vendor/bin/sail artisan ai:benchmark --provider=gemini
./vendor/bin/sail artisan ai:benchmark --provider=gemini --vector

# 3. Una consulta puntual: detección, origen, similitud, relevancia y estado
./vendor/bin/sail artisan ai:probe "cortar trupán de 6 mm con CO2" --provider=gemini

# 4. La línea de base sin proveedores (lo corre CI)
./vendor/bin/sail php -d memory_limit=512M vendor/bin/pest tests/Feature/Ai/CalibrationBankTest.php
```

- Los informes quedan en `storage/app/ai-benchmark/`, sin datos personales.
- `ai:benchmark` lee el banco de `tests/Fixtures/`. En un despliegue sin tests, avisa que no lo encuentra y termina con código 1.
- **Cuándo repetirla:**
  - al cambiar el modelo de embeddings;
  - antes de encender `AI_VECTOR_RETRIEVAL`;
  - al tocar las listas de `retrieval`;
  - cuando la base crezca bastante: con más experiencias, la distribución de similitudes cambia.
