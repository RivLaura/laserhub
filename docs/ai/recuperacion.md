# Recuperación de experiencias aprobadas (SCRUM-159)

El asistente usa como conocimiento solo experiencias **publicables**, y entre ellas solo las **pertinentes** para la consulta. El modelo nunca accede a la base: recibe únicamente el texto técnico de cada revisión (`RevisionTechnicalText`, SCRUM-161).

## Qué es "publicable"

`App\Services\Ai\Knowledge\PublishableExperiences` es la única definición. Replica la regla del dominio para un usuario común (ni el autor ni un administrador). Una experiencia es publicable si cumple todo esto:

| Condición | Regla de Laura |
|---|---|
| No está eliminada (SoftDeletes) | `ExperiencePolicy::view()` |
| `status = approved` | `ExperienceRevisionPolicy::view()` |
| La revisión usada es la vigente (mayor `version_number`, `Experience::latestRevision()`) | `ExperienceRevisionPolicy::isLatestRevision()` |
| Esa revisión tiene una moderación con `decision = approved` | `ExperienceRevisionPolicy::view()` |

Quedan afuera:
- las pendientes y los borradores;
- las rechazadas;
- las eliminadas;
- las aprobadas que se modificaron y tienen una revisión nueva sin aprobar.

Si la regla del dominio cambia, se cambia en `PublishableExperiences` y en ningún otro lado.

**Nota para SCRUM-214:** el listado público del Sprint 3 debería usar `PublishableExperiences::query()`, así el listado y el asistente muestran exactamente las mismas experiencias.

## Cómo se detecta qué pide la consulta

`StructuredRetriever` pasa la consulta a minúsculas y sin tildes ("CERÁMICA" queda como "ceramica") y busca los términos de `config/ai.php` → `retrieval`:

- **Abreviaturas** (`term_expansions`, SCRUM-203): antes de detectar, se reemplazan por la palabra completa ("inox" → "inoxidable"), también como palabra completa. Lo hace `normalizeQuestion()`, que usan también `EvidenceEvaluator` y `TopicGuard`.
- **Material** (`materials`): sinónimos por material del catálogo (pino → Madera, pizarra → Piedra, eva → Goma, trupán → MDF, etc.). Se buscan como palabra completa, admitiendo plural. Las listas se ampliaron en la calibración ([calibracion.md](calibracion.md#listas-de-términos-ampliadas)).
- **Tecnología** (`technologies`): diodo, co2, fibra o mopa, uv o ultravioleta. Es palabra completa, así que "uva" no es UV.
- **Tipo de trabajo** (`work_types`): raíces al comienzo de una palabra: `grab`, `marc`, `cort`. "Corte y grabado" coincide cuando aparecen `cort` y `grab`.
- **Palabras clave:** las de 3 letras o más que no son `stopwords` ni números.

Los nombres del catálogo se buscan por `name` en la base. Si alguno no existe, simplemente no hay resultados para ese material, sin error.

## Puntajes

| Coincidencia | Puntos |
|---|---|
| Material de la revisión | +3 |
| La variante (`material_variant`) contiene un término nombrado (pino, acero, inoxidable…) | +1 |
| Tipo de trabajo | +2 |
| Tecnología (la de la máquina o, sin máquina, la de la revisión) | +2 |
| Cada palabra clave presente en el título o la descripción | +0,5 (tope +2) |

**Restricción por material:** si la consulta nombra uno o más materiales, solo se consideran experiencias de esos materiales. "cortar acrílico" nunca trae madera, y "grabar corcho" no trae nada porque no hay aprobadas de corcho. Si no nombra materiales, se consideran todas las publicables.

Solo se devuelven resultados con puntaje mayor a 0, por puntaje descendente y, ante empate, por `experience_id` ascendente, así el orden es determinista. Se devuelven hasta `max_results` (`RAG_MAX_RESULTS`, 5 por defecto).

Cada resultado trae la experiencia, la revisión vigente aprobada (con todo precargado), el puntaje y qué coincidió (`matched`). Los ids exactos de la experiencia y la revisión son la referencia de trazabilidad.

## Búsqueda híbrida (SCRUM-203)

`App\Services\Ai\Retrieval\HybridRetriever` es lo que usa el asistente (`EvidenceStatus::assess()`). Tiene la misma firma y el mismo formato de resultado que `StructuredRetriever::retrieve()`.

| `AI_VECTOR_RETRIEVAL` | Qué devuelve |
|---|---|
| `false` (por defecto) | Exactamente lo de `StructuredRetriever`, sin campos extra. No vectoriza. |
| `true` | Los estructurados más los del índice de embeddings ([embeddings.md](embeddings.md)) que superan el umbral |

Encendida:

1. Parte de los resultados estructurados.
2. Vectoriza la consulta con `AiManager::embedQuery($question, $proveedoresConIndice)`: solo los proveedores configurados que tienen índice con su modelo actual, con la misma contingencia y sanitización que el resto.
3. Busca en el índice del proveedor que vectorizó, con **su** `similarity_threshold` y su modelo, hasta `AI_VECTOR_MAX_RESULTS` (5).
4. Agrega los resultados vectoriales que no estén ya en la lista:
   - `matched` se calcula con la misma detección que la estructurada;
   - `score` = similitud × 3 (el puntaje de material), así que nunca supera a un resultado estructurado con material, y ante empate va después.
5. Ordena por puntaje y respeta `RAG_MAX_RESULTS` sobre la unión.

Cada resultado trae además `similarity` (`null` si no salió de la búsqueda vectorial) y `origin` (`structured`, `vector` o `both`). Son para `ai:probe` y `ai:benchmark`: **no** forman parte del contrato de respuesta del asistente.

**Por qué no se usa el umbral 0.0 de TifTEST.** TifTEST bajaba el umbral a 0.0 cuando la consulta nombraba un material, para que "metal" no dejara afuera al acero inoxidable. Acá la búsqueda estructurada ya trae todas las experiencias del material nombrado; en la unión, el umbral 0.0 solo sumaría ruido.

**Quién decide la evidencia.** `EvidenceEvaluator` recalcula material, tecnología y tipo de trabajo desde la revisión. Un resultado vectorial de otro material queda como relacionado; uno sin material nombrado, solo es evidencia si coincide con la tecnología y el trabajo pedidos ([criterio-de-relevancia.md](criterio-de-relevancia.md)).

### Respaldo

Sin índice, o si falla `embedQuery()` o la búsqueda, devuelve solo los estructurados y registra un warning con el proveedor y el motivo (o la clase de la excepción), **nunca la consulta**. La parte vectorial nunca lanza: una falla de embeddings no cambia la respuesta del asistente.

## Límite conocido

Los candidatos se traen en una sola consulta (más una por relación precargada) y se puntúan en memoria. Con muchos datos, y sobre todo si la consulta no nombra material, eso carga muchas experiencias. La búsqueda vectorial (SCRUM-192) es la que escala; la búsqueda híbrida la suma, pero sigue haciendo también la estructurada. Si los resultados alcanzan como evidencia lo decide SCRUM-164.
