# Índice de embeddings (SCRUM-192)

`App\Services\Ai\EmbeddingService` genera y mantiene un vector (embedding) por cada experiencia publicable, y busca las más parecidas a una consulta por similitud coseno.

> **El RAG lo usa solo con `AI_VECTOR_RETRIEVAL=true`** (SCRUM-203). Está apagada por defecto: en la calibración no mejoró ningún resultado ([calibracion.md](calibracion.md)). Entonces `HybridRetriever` suma los resultados del índice a los de `StructuredRetriever` (ver [Búsqueda híbrida](recuperacion.md#búsqueda-híbrida-scrum-203)). El índice se mantiene solo al moderar (ver [Sincronización al moderar](#sincronización-al-moderar), SCRUM-193).

## Qué se indexa

- Solo las experiencias **publicables** (`Knowledge/PublishableExperiences`): aprobadas, sin eliminar y con la revisión vigente aprobada. Con los datos de prueba son 10 (ver [datos-de-prueba.md](datos-de-prueba.md)).
- De cada una, **la revisión vigente**, a partir de los campos y la representación técnica de `RevisionTechnicalText`, sin datos estructurados del autor, fotos ni moderaciones. Debe quedar algún valor técnico o cualitativo utilizable aparte del título y de las etiquetas de campo.
- El texto y el título pasan por la misma preparación de `AiManager` al calcular la identidad y al vectorizar. Se omite el título inutilizable. Si la consulta o el documento constan solo de espacios, separadores o marcadores de redacción, la operación se omite antes de seleccionar proveedores y sin activar su pausa. La sanitización es heurística y puede conservar datos personales no reconocidos.

Cada fila de `experience_embeddings` (tabla de SCRUM-191) guarda `experience_revision_id`, `provider`, `model`, `dimensions`, `vector`, `content_hash` y `metadata` (`experience_id` y `version_number`).

## Hash del contenido

`content_hash` es el SHA-256 del arreglo JSON UTF-8 `[versión, texto_sanitizado, título_sanitizado_o_null]`, sin espacios de formato y con Unicode y barras sin escapes innecesarios. La versión inicial es `1` y debe aumentarse cuando cambie la política de preparación de embeddings. El hash identifica los argumentos autorizados del adaptador. Cada proveedor puede serializarlos de forma diferente para su solicitud HTTP.

Se reutiliza un vector si corresponde a la revisión vigente publicable y coinciden proveedor, modelo e identidad. `regenerate` fuerza una nueva vectorización del contenido utilizable. Tras el despliegue, las filas con el hash histórico del texto permanecen almacenadas, pero quedan fuera de la recuperación. El asistente puede usar recuperación estructurada mientras se actualiza el índice. En una indexación autorizada posterior, las identidades desactualizadas se recalculan y solo se reemplaza el vector si el proveedor responde correctamente. Si la actualización falla, la fila anterior permanece excluida mientras su identidad esté desactualizada.

La ejecución de los comandos de indexación sobre experiencias reales requiere autorización independiente. Los cambios locales carecen de efecto sobre datos que ya se hayan enviado a proveedores.

## Un índice por modelo

Hay un embedding por revisión + proveedor + modelo. Los vectores de modelos distintos **no son comparables** (ver [contingencia.md](contingencia.md#un-índice-por-modelo)): por eso se indexa con **cada proveedor configurado** de la cadena (`AiManager::embeddingProviders()`), y la búsqueda compara solo dentro de un proveedor + modelo. Si se cambia de modelo (por ejemplo, otro `OLLAMA_EMBED_MODEL`), el nuevo modelo empieza con su propio índice vacío.

## Qué se borra

- Al indexar una experiencia, los embeddings de sus **revisiones anteriores** (una revisión nueva aprobada reemplaza a la anterior).
- En cada pasada completa (`generate` o `regenerate`), los de experiencias que **ya no son publicables**: rechazadas, eliminadas o con una revisión nueva sin aprobar.
- `forget($experience)` borra los de todas sus revisiones (lo usa la sincronización al moderar).

## Comandos

```bash
# Faltantes o desactualizados (no vuelve a llamar al proveedor si nada cambió)
./vendor/bin/sail artisan ai:embeddings:generate

# Todo, ignorando el hash
./vendor/bin/sail artisan ai:embeddings:regenerate
```

Salida de ejemplo:

```
Experiencias publicables: 10
- gemini (gemini-embedding-2): 10 generados, 0 al día, 0 con error; índice: 10 experiencias
Embeddings eliminados (experiencias que ya no son publicables): 0
Embeddings escritos: 10
```

- Terminan con código **1** si no hay proveedores configurados o si **ningún** proveedor pudo vectorizar (todos fallaron). Si falla uno y el otro funciona, terminan con 0 y el que falló muestra sus errores.
- Cada falla queda en el log como advertencia, solo con `experience_id`, `provider` y `reason`: nunca el texto.
- Las experiencias se recorren en lotes de `AI_EMBEDDINGS_CHUNK_SIZE` (50).
- `GET /assistant/health` informa las filas almacenadas en `indexed_experiences` por proveedor, incluidas las pendientes de actualización ([contrato](../assistant-http-contract.md#disponibilidad-del-asistente)).

## Tarea programada

Con `AI_EMBEDDINGS_SCHEDULE=true`, `ai:embeddings:generate` corre todos los días a las 03:00. Requiere el scheduler de Laravel (`schedule:run` cada minuto, o `schedule:work` en desarrollo). Está apagada por defecto: la sincronización al moderar mantiene el índice, y esta tarea es una red de seguridad.

## Sincronización al moderar

SCRUM-193. `App\Observers\ExperienceEmbeddingObserver`, registrado en `AppServiceProvider` (sin tocar el modelo ni las Actions), mantiene el índice al día:

| Evento de `Experience` | Qué hace |
|---|---|
| `updated`, solo si cambió `status` | Si quedó publicable (por ejemplo, se aprobó), la indexa con la revisión vigente. Si no (modificada y pendiente, rechazada), la quita del índice. |
| `deleted` (eliminación lógica) | La quita del índice. |
| `restored` | Igual que `updated`: si es publicable, la indexa. |

- **Después del commit** (`ShouldHandleEventsAfterCommit`): las Actions de moderación cambian el estado dentro de `DB::transaction`. Si la transacción hace rollback, el índice no se toca.
- **Sync o cola:** con `AI_EMBEDDINGS_QUEUE=sync` (por defecto) indexa en línea, al terminar la moderación. Con otra conexión encola `App\Jobs\IndexExperienceEmbedding` (3 intentos, 60 s entre cada uno; reintenta si fallaron todos los proveedores) y necesita un worker (`queue:work`). Quitar del índice no necesita la IA: siempre es en línea.
- **Una falla nunca afecta la moderación:** todo está en `try/catch`. Se registra solo `experience_id`, la acción y la clase de la excepción. Si un proveedor falla, la aprobación se completa igual y la experiencia queda sin indexar hasta el próximo `generate`.
- **Se apaga** con `AI_EMBEDDINGS_AUTO_GENERATE=false` (en los tests está forzado así; `EmbeddingSyncTest` lo activa).
- **Borrado físico:** la FK de `experience_embeddings` es `restrictOnDelete`, así que `App\Observers\ExperienceEmbeddingCleanup` borra los embeddings **en línea, antes** de borrar una revisión (`ExperienceRevision::deleting`) y antes de un `forceDelete` de la experiencia. Corre siempre, aunque `auto_generate` esté apagado. No puede esperar al commit: con `ShouldHandleEventsAfterCommit` el borrado llegaría primero y la FK lo bloquearía.

**Red de seguridad.** `ai:embeddings:generate` (y la tarea diaria, si está activa) corrige lo que la sincronización no ve:
- experiencias que quedaron sin indexar porque el proveedor estaba caído al aprobar;
- cambios de estado con un update masivo (`Experience::where(...)->update(...)`), que no disparan eventos de Eloquent;
- cambios de catálogo: renombrar un material, una máquina o un tipo de trabajo cambia el texto técnico (y su hash) sin cambiar el `status` de la experiencia.

## Búsqueda

```php
$hits = app(EmbeddingService::class)->search($provider, $model, $queryVector, $threshold, $limit);
// list<array{experience: Experience, revision: ExperienceRevision, similarity: float}>
```

- Similitud coseno en PHP (MySQL no la ofrece), solo con embeddings del mismo proveedor + modelo.
- Los vectores vacíos o de otra dimensión se ignoran, sin error.
- Comprueba la revisión vigente publicable y la identidad actual antes de aplicar el límite final. Así una fila histórica no desplaza a un candidato válido. La búsqueda no actualiza el índice.
- Ordenada de mayor a menor similitud, con las que alcanzan `$threshold` y hasta `$limit`.
- El vector de la consulta sale de `AiManager::embedQuery($question, [$provider])`. El umbral por proveedor (`similarity_threshold`) se calibró en SCRUM-203 ([calibracion.md](calibracion.md)): Gemini 0.77; Ollama 0.60, sin calibrar (correr `ai:benchmark --provider=ollama` antes de usar la búsqueda híbrida con Ollama).

### En el asistente

`HybridRetriever` (SCRUM-203, [recuperacion.md](recuperacion.md#búsqueda-híbrida-scrum-203)) llama a `search()` solo con `AI_VECTOR_RETRIEVAL=true`:

- vectoriza la consulta limitando `embedQuery()` a los proveedores configurados que tienen al menos un vector vigente y utilizable (`hasIndex()` con su modelo actual);
- busca con el `similarity_threshold` y el modelo del proveedor que **efectivamente** vectorizó: si Gemini falla y responde Ollama, se usan el índice y el umbral de Ollama;
- trae hasta `AI_VECTOR_MAX_RESULTS` (5).

**Respaldo:** sin índice, o si fallan la vectorización o la búsqueda, el asistente sigue solo con la recuperación estructurada y queda un warning en el log, sin la consulta. Nunca se informa "no disponible" por una falla de embeddings.
