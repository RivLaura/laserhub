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
- La limpieza posterior a moderación o eliminación lógica comprueba bajo bloqueo que la experiencia siga sin ser publicable. `forget($experience)` queda disponible para el borrado explícito.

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
- **Sync o cola:** con `AI_EMBEDDINGS_QUEUE=sync` (por defecto) indexa en línea, al terminar la moderación. Con otra conexión encola `App\Jobs\IndexExperienceEmbedding` y necesita un worker (`queue:work`). El trabajo admite tres fallos de ejecución con 60 s de backoff y una ventana de reintentos de 20 minutos. Quitar del índice no necesita la IA: siempre es en línea.
- **Una falla nunca afecta la moderación:** todo está en `try/catch`. Se registra solo `experience_id`, la acción y la clase de la excepción. Si un proveedor falla, la aprobación se completa igual y la experiencia queda sin indexar hasta el próximo `generate`.
- **Se apaga** con `AI_EMBEDDINGS_AUTO_GENERATE=false` (en los tests está forzado así; `EmbeddingSyncTest` lo activa).
- **Borrado físico:** la FK de `experience_embeddings` es `restrictOnDelete`, así que `App\Observers\ExperienceEmbeddingCleanup` borra los embeddings **en línea, antes** de borrar una revisión (`ExperienceRevision::deleting`) y antes de un `forceDelete` de la experiencia. Corre siempre, aunque `auto_generate` esté apagado. No puede esperar al commit: con `ShouldHandleEventsAfterCommit` el borrado llegaría primero y la FK lo bloquearía.

**Red de seguridad.** `ai:embeddings:generate` (y la tarea diaria, si está activa) corrige lo que la sincronización no ve:
- experiencias que quedaron sin indexar porque el proveedor estaba caído al aprobar;
- cambios de estado con un update masivo (`Experience::where(...)->update(...)`), que no disparan eventos de Eloquent;
- cambios de catálogo: renombrar un material, una máquina o un tipo de trabajo cambia el texto técnico (y su hash) sin cambiar el `status` de la experiencia.

## Transporte HTTP de documentos

Gemini y Ollama requieren el endpoint final para `embedDocument()`. El cliente deshabilita redirecciones en esa solicitud y exige estado 2xx antes de leer el vector. El error conserva el estado y la clasificación del proveedor, sin URL, cabeceras, cuerpo ni documento. Las consultas, chat, salud y precarga conservan su política HTTP anterior.

El timeout de conexión forma parte del tiempo total de la transferencia. En embeddings de documentos, cada proveedor tiene un plazo monotónico desde que se prepara el primer handle de cURL. Si Guzzle reenvía el documento, la fábrica del mismo handler aplica el tiempo restante a la transferencia. Cuando queda menos de un milisegundo, el reenvío falla como timeout sin abrir otro handle. Así, los timeouts de 30 s para Gemini y 120 s para Ollama acotan a 150 s el presupuesto nominal acumulado de sus transferencias sucesivas. La preparación local y las operaciones SQL se presupuestan por separado.

## Conexión dedicada y presupuesto candidato

`AI_EMBEDDINGS_QUEUE=sync` es el valor predeterminado. Para el modo asíncrono aprobado se usará `AI_EMBEDDINGS_QUEUE=embeddings`, con la conexión database `embeddings`, cola `embeddings` y reserva `AI_EMBEDDINGS_RETRY_AFTER`. Comparte la tabla configurada de jobs con la conexión general, pero usa otro nombre de cola y reserva propia. Las otras conexiones siguen disponibles para configuraciones existentes y requieren coordinar sus propios límites. El job admite tres fallos de ejecución y usa 60 s de backoff para excepciones. Laravel aplica el timeout explícito del worker porque el job no declara uno. El timeout de Laravel cuenta como excepción. Una terminación abrupta sin ejecutar ese manejador se contabiliza al readquirir la reserva mediante la marca de procesamiento de Laravel. Si el intento aún no es terminal, la fila puede quedar reservada hasta `retry_after`. Los workers dedicados deben compartir `CACHE_STORE=database` y el prefijo de caché para conservar estos contadores entre procesos.

| Componente | Aceptación aislada propuesta | Candidato operativo |
|---|---:|---:|
| Timeout total HTTP por proveedor | 2 s | Gemini 30 s, Ollama 120 s |
| Timeout de conexión | 1 s | Gemini 5 s, Ollama 3 s |
| Espera de lock (`AI_EMBEDDINGS_LOCK_WAIT_SECONDS`) | 1 s | 5 s |
| Timeout de worker (`--timeout`) | 8 s | 210 s |
| Expiración del lock (`AI_EMBEDDINGS_LOCK_SECONDS`) | 12 s | 225 s |
| Reserva (`AI_EMBEDDINGS_RETRY_AFTER`) | 15 s | 240 s |

El candidato parte de 150 s nominales para dos solicitudes directas sucesivas, más 5 s de espera lógica y un margen local estrictamente menor de 55 s para sostener un timeout de 210 s. El margen incluye arranque, preparación, acceso a caché, SQL y manejo de respuestas. Las expiraciones se cuentan desde eventos distintos: reserva, temporizador del worker y adquisición del lock. Medir esos desfases y mantener márgenes para finalizar antes de que venzan el lock y la reserva.

Configurar `AI_EMBEDDINGS_WORKER_MYSQL_LOCK_WAIT_SECONDS=2` solo en el entorno del grupo dedicado. PDO aplica `SET SESSION innodb_lock_wait_timeout` al abrir cada conexión MySQL, incluidas las reconexiones. Si se usa configuración cacheada, generar un caché separado para estos procesos con esa variable efectiva. El límite opera por espera de lock de fila de InnoDB. Varias esperas pueden acumularse y los locks de metadatos o los bloqueos de red quedan fuera de esa cota. Si MySQL devuelve el error 1205, Laravel revierte la transacción de persistencia, el job libera el lock por experiencia y el worker aplica la política de fallos y backoff. El valor de sesión no modifica la configuración global de MySQL. Mantener desactivada cualquier operación administrativa incompatible mientras se consumen jobs.

### Exclusión y consistencia

Ambos workers deben compartir el almacén database de caché, su tabla de locks y su prefijo. El job adquiere un lock por ID de experiencia antes de leer el estado vigente. Laravel libera el lock por propietario al terminar el callback o ante una excepción. Ante terminación abrupta, el lock vence por TTL. Al superar la espera del lock, el job vuelve a la cola con 60 s de demora. La reserva incrementa `attempts()` y la liberación por contención no incrementa el contador de excepciones. El plazo de 20 minutos queda fijo en el payload al encolar y limita la admisión de nuevos intentos. Un intento ya iniciado conserva el límite del worker. El tercer fallo de ejecución o el vencimiento del plazo termina en `failed_jobs` con el driver de fallidos configurado. El reintento relee la experiencia, la revisión y el hash vigentes. Los payloads anteriores a este cambio conservan sus límites anteriores hasta que se drenen.

HTTP ocurre antes de abrir la transacción. Para escribir se bloquea primero la fila de experiencia, como al publicar, y luego se releen publicabilidad, revisión e identidad preparada. Un resultado obsoleto termina sin escritura ni limpieza. Los vectores válidos obtenidos en esa pasada y la limpieza de revisiones anteriores se confirman juntos. Un proveedor fallido permite guardar los vectores válidos de otros cuando termina la pasada. Si el worker se interrumpe antes de la transacción, vuelve a intentar también los vectores que solo había obtenido en memoria. El índice único existente sigue vigente.

El barrido de `generate` y `regenerate` también relee bajo bloqueo cada experiencia antes de borrar. Estos comandos pueden repetir HTTP que esté haciendo un worker. Programarlos fuera de la ventana de consumo asíncrono y mantener apagado el scheduler durante la activación inicial. Los borrados físicos explícitos conservan sus hooks previos a la FK. Una herramienta administrativa que los ejecute debe pausar y drenar los workers o mantener el bloqueo de la experiencia durante toda su transacción; una limpieza explícita fuera de ese orden podría borrar el vector vigente o interferir con el borrado físico.

### Arranque, reinicio y recuperación

1. Validar con MySQL aislado la contención, la revisión tardía, el límite efectivo, el backoff y la recuperación. Antes del despliegue acordar los valores, confirmar `pcntl`, verificar la tabla de locks y `failed_jobs`, y comprobar que existe un supervisor dedicado con gracia de detención mayor que el timeout del worker. Evitar que los workers generales escuchen la cola `embeddings`.
2. Desplegar con `sync`. Conservar el scheduler apagado. Cargar la configuración coordinada y comprobarla en el mismo entorno y con el mismo binario PHP que ejecutará el supervisor. Comando candidato, sujeto a autorización operativa:

   ```bash
   php artisan queue:work embeddings --queue=embeddings --timeout=210 --no-interaction
   ```

3. Tras aprobar la aceptación y verificar el worker, cambiar el despacho a `embeddings` y recargar la configuración de los productores. Para cambios posteriores de código o plazos, reiniciar solo el grupo dedicado mediante su supervisor. Aplicar detención con señal de terminación y esperar que finalicen los jobs en curso antes de reemplazar los procesos.
4. Revisar `php artisan queue:failed --no-interaction`. Confirmar que el UUID pertenece a la conexión y cola dedicadas. Una vez resuelta la causa y vencido o liberado el lock, ejecutar `php artisan queue:retry UUID --no-interaction` para ese trabajo y comprobar el resultado. Conservar los fallidos y pendientes como evidencia hasta resolverlos.
5. Para volver a sync sin solapar productores, pausar temporalmente las operaciones que despachan indexaciones. Mantener el grupo dedicado activo hasta drenar las filas listas, reservadas y diferidas de la cola `embeddings`, incluida la recuperación de fallidos que corresponda. Confirmar el estado desde SQL y detener únicamente ese grupo. Los trabajos reservados o diferidos pueden no verse en un recuento de trabajos listos. Configurar `AI_EMBEDDINGS_QUEUE=sync`, recargar la configuración en todos los productores y reanudar sus operaciones.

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
