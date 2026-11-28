# Evidencia manual del asistente de IA (SCRUM-176)

Guía para correr a mano, con Gemini y Ollama reales, los mismos tres casos que `tests/Feature/Ai/PlanAcceptanceTest.php` prueba con proveedores simulados. Matriz de requisitos y tests: [matriz-pruebas.md](matriz-pruebas.md).

Las preguntas son las mismas del test:

| Caso | Pregunta | Origen |
|---|---|---|
| 1 | `grabar madera de pino con diodo` | Seeder: experiencia "Grabado fotográfico en madera de pino 3 mm" (diodo) |
| 2 | `¿cómo grabar corcho?` | Banco de calibración: no hay experiencias de corcho |

> El `.env` lo editás vos. Después de cada cambio, corré `config:clear`. No hace falta (ni conviene) `migrate:fresh`.

## 1. Preparación

1. Levantar Sail con Ollama (para estas pruebas Ollama tiene que estar **encendido**, al revés que en los tests automáticos) y los assets para poder iniciar sesión:

   ```bash
   ./vendor/bin/sail up -d
   ./vendor/bin/sail npm run dev
   ```

2. En el `.env`, la combinación (c) de [contingencia.md](contingencia.md), con tu clave de Gemini ([credenciales-gemini.md](credenciales-gemini.md)):

   ```dotenv
   AI_PROVIDER=gemini
   AI_FALLBACK_PROVIDER=ollama
   AI_SIMULATE_UNAVAILABLE=
   AI_ORIENTATION_ENABLED=false
   AI_VECTOR_RETRIEVAL=false
   ```

   ```bash
   ./vendor/bin/sail artisan config:clear
   ```

3. Datos de prueba, sin borrar la base:

   ```bash
   ./vendor/bin/sail artisan db:seed --class=AiExperienceSeeder
   ```

   Si ya estaban cargados, responde "Los datos de prueba de IA ya existen…" y no toca nada. **Ignorá la sugerencia de `migrate:fresh` del mensaje:** con los datos existentes alcanza. La contraseña de los usuarios demo es la de `AI_DEMO_PASSWORD`, o la que mostró el seeder la primera vez ([datos-de-prueba.md](datos-de-prueba.md)).

4. Índice de embeddings para los dos proveedores:

   ```bash
   ./vendor/bin/sail artisan ai:embeddings:generate
   ```

   Esperado: 10 experiencias publicables, con una línea por proveedor (`gemini` y `ollama`).

5. Verificar la cadena:

   ```bash
   ./vendor/bin/sail artisan ai:ping
   ```

6. Iniciar sesión en el navegador con un usuario demo verificado (por ejemplo, `autora.ia@comunidad-laser.test`) y abrir las herramientas de desarrollo: pestañas **Console** y **Network**.

## 2. Funciones para la consola

Pegar una vez en la consola del navegador, con la sesión iniciada y en una página de la aplicación (mismo origen). El token CSRF sale de la cookie `XSRF-TOKEN`, como indica el [contrato](../assistant-http-contract.md).

```js
function xsrf() {
  const cookie = document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='));
  return cookie ? decodeURIComponent(cookie.split('=')[1]) : '';
}

async function preguntar(question) {
  const response = await fetch('/assistant/ask', {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-XSRF-TOKEN': xsrf(),
    },
    body: JSON.stringify({ question }),
  });
  const json = await response.json();
  console.log('HTTP', response.status);
  console.log(JSON.stringify(json, null, 2));
  console.table({
    status: json.status,
    origin: json.origin,
    provider: json.provider,
    degraded: json.degraded,
    fuentes: json.sources?.length,
    response_time_ms: json.response_time_ms,
  });
  return json;
}

async function salud() {
  const response = await fetch('/assistant/health', {
    credentials: 'same-origin',
    headers: { Accept: 'application/json' },
  });
  console.log('HTTP', response.status);
  console.log(JSON.stringify(await response.json(), null, 2));
}
```

Uso: `await preguntar('grabar madera de pino con diodo')` y `await salud()`.

- Un `419` significa que falta el token o venció la sesión: recargá la página y volvé a pegar las funciones.
- Un `429` significa que pasaste el límite de consultas (`AI_RATE_LIMIT_PER_MINUTE`): esperá un minuto.

## 3. Qué capturar en cada caso

1. **El JSON completo** de `preguntar(...)`: la salida de la consola.
2. **La salud**: `await salud()`, con el código HTTP y el JSON. Se cachea `AI_HEALTH_CACHE_SECONDS` (30 s por defecto), así que después de cambiar el `.env` esperá ese tiempo antes de pedirla.
3. **La salida de `ai:ping`** con la misma configuración.
4. **La latencia en Network**: la fila `ask`, columna *Time*. Si querés, también la pestaña *Timing*.

Nombrá las capturas con el caso, por ejemplo `A1-json.png`, `A1-health.png`, `A1-ping.png` y `A1-network.png`.

## 4. Rondas

Antes de cada ronda: editar el `.env`, correr `./vendor/bin/sail artisan config:clear` y esperar los 30 s de la caché de salud.

### Ronda A: solo Gemini

```dotenv
AI_SIMULATE_UNAVAILABLE=ollama
```

- **A1.** `await preguntar('grabar madera de pino con diodo')`. Se espera `status` community, `origin` community_context, `provider` gemini, `degraded` false, un `answer` que cite `[E1]` y fuentes solo de experiencias aprobadas.
- **A2.** `await preguntar('¿cómo grabar corcho?')`. Se espera `status` insufficient, `origin` none, sin `answer`, sin fuentes, y el aviso "La base de conocimiento no tiene experiencias aprobadas sobre corcho…". No se llama al modelo, así que `provider` queda vacío.
- **A2b (opcional, RF19).** Con `AI_ORIENTATION_ENABLED=true` y `config:clear`, la misma pregunta del caso 2. Se espera `origin` ai_orientation, `orientation_label` con el rótulo de orientación, sin fuentes, y el mismo aviso de insuficiencia. Después, volver a `AI_ORIENTATION_ENABLED=false`.
- `await salud()` y `ai:ping`. Se espera `ok`, 200: el principal (Gemini) responde, y Ollama aparece con `simulated` true y `reachable` false. Que se caiga el alternativo no degrada el estado general.

### Ronda B: solo Ollama (también es el caso 3b)

```dotenv
AI_SIMULATE_UNAVAILABLE=gemini
```

- **B1 / 3b.** `await preguntar('grabar madera de pino con diodo')`. Se espera `provider` ollama, community y community_context. A Gemini no se le hace ninguna llamada: `ai:ping` lo muestra como simulado.
- **B2.** `await preguntar('¿cómo grabar corcho?')`. Se espera lo mismo que en A2.
- `await salud()` y `ai:ping`. Se espera `degraded`, 200.

### Caso 3a: Gemini falla de verdad y responde Ollama

Para provocar una falla real de conexión sin tocar la clave, apuntá Gemini a un dominio que no existe. `.invalid` nunca resuelve, así que no sale ningún pedido:

```dotenv
AI_SIMULATE_UNAVAILABLE=
GEMINI_URL=https://gemini-caido.invalid/v1beta
```

- **3a.** `await preguntar('grabar madera de pino con diodo')`. Se espera `provider` ollama, community, community_context y `degraded` false.
- `await salud()` y `ai:ping`. Se espera `degraded`, con Gemini sin conexión.
- Después, **borrar la línea `GEMINI_URL`** y correr `config:clear`. Gemini queda en pausa `AI_PROVIDER_COOLDOWN` segundos (60 por defecto): esperá ese tiempo antes de la ronda siguiente.

### Caso 3c: todos caídos

```dotenv
AI_SIMULATE_UNAVAILABLE=gemini,ollama
```

- **3c.** `await preguntar('grabar madera de pino con diodo')`. Se espera HTTP 200, `origin` sources_only, `degraded` true, sin `answer`, con las fuentes de la comunidad y el aviso "El asistente de IA no está disponible, pero estas experiencias aprobadas coinciden con tu consulta.".
- `await salud()`. Se espera **HTTP 503**, `status` unavailable y `sources_available` true.
- `ai:ping`. Se espera que termine con error (código 1) y muestre los dos proveedores caídos.

## 5. Resultados

Completar con lo observado. La columna "Proveedor" es la configuración de la ronda; "provider" es lo que devolvió el JSON.

| Caso | Proveedor | Pregunta | status | origin | provider | degraded | Cant. fuentes | Latencia (Network) | Captura | OK / observación |
|---|---|---|---|---|---|---|---|---|---|---|
| A1 | Solo Gemini | grabar madera de pino con diodo | | | | | | | | |
| A2 | Solo Gemini | ¿cómo grabar corcho? | | | | | | | | |
| A2b | Solo Gemini + orientación | ¿cómo grabar corcho? | | | | | | | | |
| B1 / 3b | Solo Ollama (Gemini simulado caído) | grabar madera de pino con diodo | | | | | | | | |
| B2 | Solo Ollama (Gemini simulado caído) | ¿cómo grabar corcho? | | | | | | | | |
| 3a | Gemini con falla real → Ollama | grabar madera de pino con diodo | | | | | | | | |
| 3c | Todos caídos | grabar madera de pino con diodo | | | | | | | | |

Salud y `ai:ping` por ronda:

| Ronda | Health: HTTP / status | ai:ping: resultado / código | Captura | OK / observación |
|---|---|---|---|---|
| A | | | | |
| B / 3b | | | | |
| 3a | | | | |
| 3c | | | | |

## 6. Al terminar

Dejar el `.env` como estaba:

```dotenv
AI_SIMULATE_UNAVAILABLE=
AI_ORIENTATION_ENABLED=false
```

Sin la línea `GEMINI_URL` (si la agregaste en el caso 3a).

```bash
./vendor/bin/sail artisan config:clear
./vendor/bin/sail artisan ai:ping
```

Si después vas a correr los tests automáticos, detené Ollama: `./vendor/bin/sail stop ollama`.
