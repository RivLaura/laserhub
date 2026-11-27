# Contingencia local con Ollama (SCRUM-175)

Permite usar Ollama para pruebas o demostraciones cuando Gemini o la conectividad no están disponibles.

## Combinaciones

| Caso | Variables | Uso |
|---|---|---|
| (a) Solo Ollama | `AI_PROVIDER=ollama` | Desarrollo con GPU |
| (b) Solo Gemini | `AI_PROVIDER=gemini` | Equipos sin Ollama y despliegue |
| (c) Gemini con Ollama de respaldo | `AI_PROVIDER=gemini` y `AI_FALLBACK_PROVIDER=ollama` | Contingencia y demostración |

## Cómo funciona el respaldo

`AiManager` recorre la cadena (principal y después alternativo) y usa el primero que responde:

- **Chat** (`AiManager::chat()`): devuelve el texto y el nombre del proveedor que respondió.
- **Embeddings** (`AiManager::embedQuery()`): devuelve el vector junto con `provider`, `model` y `key` del proveedor que lo generó.

Cada falla se registra en `storage/logs/laravel.log` solo con `provider`, `reason` y `status`. Nunca se registran el prompt, los mensajes, la URL ni la clave. Si ninguno responde, se lanza `AiProviderException` con el motivo común de las fallas.

## Pausa de proveedores caídos

Si un proveedor falla por un motivo que puede resolverse solo (sin conexión, tiempo agotado, límite de uso o HTTP 5xx), queda en pausa `AI_PROVIDER_COOLDOWN` segundos (60 por defecto). Durante la pausa se intenta al final, así no se espera su timeout en cada consulta. Si todos están en pausa se intentan igual, en el orden normal. Una respuesta exitosa borra la pausa. Los errores de autenticación o de configuración no generan pausa: no se arreglan esperando.

## Un índice por modelo

Los embeddings se guardan con `provider`, `model` y `dimensions`. Los vectores de modelos distintos **no son comparables**: `gemini-embedding-2` y `nomic-embed-text` generan 768 dimensiones, pero cada uno en su propio espacio, así que la similitud entre un vector de uno y uno del otro no significa nada. Por eso, si la consulta se vectorizó con Ollama, la búsqueda usa solo el índice de `nomic-embed-text`, y si se vectorizó con Gemini, solo el de `gemini-embedding-2`. Para que el respaldo sirva en la búsqueda, las experiencias tienen que estar indexadas con los dos modelos (SCRUM-192).

## Producción

En producción no hay Ollama: la cadena es solo Gemini y la contingencia es local (desarrollo y demostraciones). La simulación de caída (`AI_SIMULATE_UNAVAILABLE`) se ignora siempre en producción, y si quedó configurada se registra una advertencia.

## Guion de demostración (caso 3 del plan de trabajo)

Requiere la combinación (c) y el profile `ollama` activo.

```bash
# 1. Levantar Ollama y precargar los modelos
./vendor/bin/sail start ollama
./vendor/bin/sail artisan ai:ping --provider=ollama --warm

# 2. Situación normal: responde Gemini
./vendor/bin/sail artisan ai:ping --embed

# 3. Simular la caída de Gemini, sin editar el .env
./vendor/bin/sail exec -e AI_SIMULATE_UNAVAILABLE=gemini laravel.test php artisan ai:ping --embed
#    → "Simulación de caída: gemini" y "Chat: respondió ollama ..."

# 4. Sin la simulación: vuelve a responder Gemini
./vendor/bin/sail artisan ai:ping

# 5. Detener Ollama
./vendor/bin/sail stop ollama
```

También puede simularse para toda la aplicación (por ejemplo, para mostrarlo desde el asistente): agregar `AI_SIMULATE_UNAVAILABLE=gemini` al `.env`, ejecutar `./vendor/bin/sail artisan config:clear`, y al terminar quitar la línea y volver a ejecutar `config:clear`. Si la configuración está cacheada (`config:cache`), la variable no se toma hasta limpiar la caché.

La caída simulada no hace la llamada a Gemini ni lo pone en pausa, así que al desactivarla Gemini vuelve a responder enseguida. En el log queda `Caída simulada del proveedor de IA` (info) y la falla normal con `reason: connection`.

## Si fallan todos

El usuario ve el mensaje `config('ai.messages.ai_unavailable')`: *"El asistente de IA no está disponible en este momento. El resto de la plataforma sigue funcionando."* (lo muestra el endpoint del asistente, SCRUM-194).

Para saberlo antes de consultar, el frontend usa `GET /assistant/health` (SCRUM-201): informa por cada proveedor de la cadena si está configurado, responde, está en pausa o tiene la caída simulada, y un estado general `ok`, `degraded` (solo responde el alternativo, o el principal está en pausa) o `unavailable`. Aun con `unavailable` el asistente devuelve las experiencias (`sources_only`). Detalle en [Disponibilidad del asistente](../assistant-http-contract.md#disponibilidad-del-asistente).

## Diagnóstico

- `ai:ping` (sin `--provider`): la configuración vigente, el estado de cada proveedor de la cadena (configurado, en pausa, simulado) y quién respondió. Termina con código 0 si alguno respondió y 1 si no.
- `ai:ping --embed`: además vectoriza "madera de pino" y muestra el proveedor, el modelo y la dimensión.
- `ai:ping --provider=gemini|ollama`: prueba un solo proveedor.
