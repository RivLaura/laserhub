# Índice de embeddings (SCRUM-192)

`App\Services\Ai\EmbeddingService` genera y mantiene un vector (embedding) por cada experiencia publicable, y busca las más parecidas a una consulta por similitud coseno.

> **Todavía no lo usa el RAG.** El asistente sigue recuperando con `StructuredRetriever` (SCRUM-159). La búsqueda vectorial se integra al flujo en SCRUM-203, junto con la calibración del umbral. La sincronización automática al moderar (aprobar, rechazar, eliminar) es SCRUM-193; mientras tanto, el índice se actualiza con los comandos.

## Qué se indexa

- Solo las experiencias **publicables** (`Knowledge/PublishableExperiences`): aprobadas, sin eliminar y con la revisión vigente aprobada. Con los datos de prueba son 10 (ver [datos-de-prueba.md](datos-de-prueba.md)).
- De cada una, **la revisión vigente**, con el texto de `RevisionTechnicalText::technical()`: el mismo que ve el modelo, sin datos del autor, fotos ni moderaciones. El título de la revisión se envía como título del documento.
- Todo pasa por `AiManager::embedDocument()`, que sanitiza el texto (SCRUM-173) y respeta la simulación de caída y la pausa.

Cada fila de `experience_embeddings` (tabla de SCRUM-191) guarda `experience_revision_id`, `provider`, `model`, `dimensions`, `vector`, `content_hash` y `metadata` (`experience_id` y `version_number`).

## Hash del contenido

`content_hash` es el sha256 del texto técnico. Si ya existe el embedding de esa revisión con el mismo proveedor, modelo y hash, no se vuelve a llamar al proveedor. Si cambia el texto (por ejemplo, se corrige un dato del catálogo que aparece en el texto), el hash cambia y se vuelve a vectorizar. `regenerate` ignora el hash y vectoriza todo.

## Un índice por modelo

Hay un embedding por revisión + proveedor + modelo. Los vectores de modelos distintos **no son comparables** (ver [contingencia.md](contingencia.md#un-índice-por-modelo)): por eso se indexa con **cada proveedor configurado** de la cadena (`AiManager::embeddingProviders()`), y la búsqueda compara solo dentro de un proveedor + modelo. Si se cambia de modelo (por ejemplo, otro `OLLAMA_EMBED_MODEL`), el nuevo modelo empieza con su propio índice vacío.

## Qué se borra

- Al indexar una experiencia, los embeddings de sus **revisiones anteriores** (una revisión nueva aprobada reemplaza a la anterior).
- En cada pasada completa (`generate` o `regenerate`), los de experiencias que **ya no son publicables**: rechazadas, eliminadas o con una revisión nueva sin aprobar.
- `forget($experience)` borra los de todas sus revisiones (lo usará SCRUM-193 al moderar).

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
- `GET /assistant/health` informa `indexed_experiences` por proveedor ([contrato](../assistant-http-contract.md#disponibilidad-del-asistente)).

## Tarea programada

Con `AI_EMBEDDINGS_SCHEDULE=true`, `ai:embeddings:generate` corre todos los días a las 03:00. Requiere el scheduler de Laravel (`schedule:run` cada minuto, o `schedule:work` en desarrollo). Está apagada por defecto: hasta SCRUM-193, el índice se actualiza a mano o con esta tarea.

## Búsqueda

```php
$hits = app(EmbeddingService::class)->search($provider, $model, $queryVector, $threshold, $limit);
// list<array{experience: Experience, revision: ExperienceRevision, similarity: float}>
```

- Similitud coseno en PHP (MySQL no la ofrece), solo con embeddings del mismo proveedor + modelo.
- Los vectores vacíos o de otra dimensión se ignoran, sin error.
- **Doble control:** solo devuelve revisiones que siguen siendo la vigente publicable, aunque el índice tenga un embedding viejo.
- Ordenada de mayor a menor similitud, con las que alcanzan `$threshold` y hasta `$limit`.
- El vector de la consulta sale de `AiManager::embedQuery($question, [$provider])`. El umbral por proveedor (`similarity_threshold`) se calibra en SCRUM-203.
