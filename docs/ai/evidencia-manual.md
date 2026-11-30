# Evidencia manual del asistente de IA (SCRUM-176)

Guía para correr a mano, con Gemini y Ollama reales, los mismos tres casos que `tests/Feature/Ai/PlanAcceptanceTest.php` prueba con proveedores simulados. Matriz de requisitos y tests: [matriz-pruebas.md](matriz-pruebas.md). Los resultados de la corrida del 30/11/2026 están en la [sección 5](#5-resultados-de-la-corrida-del-30112026).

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

## 5. Resultados de la corrida del 30/11/2026

Entorno: local con Sail, Ollama en Docker con CPU (`llama3.2` y `nomic-embed-text`) y Gemini como principal. La columna "Proveedor" es la configuración de la ronda; "provider" es lo que devolvió el JSON. La latencia es la del navegador (pestaña Network) y, entre paréntesis, el `response_time_ms` del servidor cuando se registró. El caso opcional A2b (orientación) no se corrió en esta ronda.

Las capturas **no se commitean**: quedan fuera del repositorio, para el informe.

### Preparación

- `db:seed --class=AiExperienceSeeder`: respondió "ya existen".
- `ai:embeddings:generate`: gemini, 10 al día; ollama, 10 generados.
- `ai:ping`: respondió gemini en 929 ms.

### Consultas, salud y `ai:ping`

| Caso | Proveedor | Pregunta | status | origin | provider | degraded | Fuentes | Latencia navegador (servidor) | OK / observación |
|---|---|---|---|---|---|---|---|---|---|
| A1 | Solo Gemini (`AI_SIMULATE_UNAVAILABLE=ollama`) | grabar madera de pino con diodo | community | community_context | gemini | false | 1 (E1, citada) | 1283 ms (1095 ms) | OK. Cita [E1] y reproduce los parámetros reales de la experiencia |
| A2 | Solo Gemini | ¿cómo grabar corcho? | insufficient | none | null | false | 0 | 91 ms (12 ms) | OK. Aviso de que no hay experiencias sobre corcho; no se llama al modelo |
| A-health | Solo Gemini | — | ok (200) | — | — | — | — | — | OK. Ollama simulated, no reachable; índices de 10 y 10 |
| B1 / 3b | Solo Ollama (`AI_SIMULATE_UNAVAILABLE=gemini`) | grabar madera de pino con diodo | community | community_context | ollama | false | 1 (E1, citada) | 7982 ms (7734 ms) | OK funcional. Observación: llama3.2 copió casi textual el bloque [E1] del contexto dentro de la respuesta, después de una recomendación genérica |
| B2 | Solo Ollama | ¿cómo grabar corcho? | insufficient | none | — | false | 0 | 86 ms | OK, igual que con Gemini |
| B-health | Solo Ollama | — | degraded (200) | — | — | — | — | — | OK. Aviso: "funciona con el proveedor de respaldo: las respuestas pueden tardar más" |
| B-ping | Solo Ollama | — | — | — | ollama | — | — | 32274 ms | Primera llamada tras levantar Ollama: carga del modelo en memoria |
| 3a | Gemini caído real (`GEMINI_URL=https://gemini-caido.invalid/v1beta`) | grabar madera de pino con diodo | community | community_context | ollama | false | 1 (E1, NO citada) | 5583 ms (5286 ms) | OK, la contingencia funciona. llama3.2 no escribió [E1]: cited false. `ai:ping`: gemini falló y respondió ollama en 951 ms. Nota: `ai:ping` dejó a Gemini en pausa 60 s; la consulta se hizo al vencer esa espera, así que no se puede asegurar si el ask intentó Gemini o lo salteó por la pausa |
| 3a-health | Gemini caído real | — | degraded (200) | — | — | — | — | — | OK. Gemini no reachable y en pausa |
| 3c | Todos caídos (`AI_SIMULATE_UNAVAILABLE=gemini,ollama`) | grabar madera de pino con diodo | community | sources_only | null | true | 1 (E1, no citada) | 330 ms (46 ms) | OK. answer null; aviso "el asistente de IA no está disponible, pero estas experiencias aprobadas coinciden" |
| 3c-health | Todos caídos | — | unavailable (503) | — | — | — | — | — | OK. sources_available true |
| 3c-ping | Todos caídos | — | — | — | — | — | — | 11 ms | "ningún proveedor respondió (motivo: connection)" |

### Observaciones

- **Latencia típica:** con Gemini, alrededor de 1,1 s; con Ollama en CPU, entre 5 y 8 s con el modelo cargado, y unos 32 s en la primera consulta tras levantarlo; sin evidencia, menos de 100 ms, porque no se llama al modelo; con todos los proveedores caídos, menos de 400 ms (solo fuentes).
- **Redacción de `llama3.2`:** a veces no cita [E#] (cited false, caso 3a) y a veces copia el bloque del contexto en lugar de redactar (caso B1). Con Gemini la respuesta es redactada y citada (caso A1).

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
