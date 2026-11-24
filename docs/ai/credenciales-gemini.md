# Credenciales de Gemini (SCRUM-172)

La clave de Gemini es secreta. Se gestiona solo en la configuración del servidor (`.env` local o variables de entorno) y nunca llega al navegador ni al repositorio.

## Cómo funciona

- La clave se lee una sola vez, en `config/ai.php` (`env('GEMINI_API_KEY')`). El resto del código usa `config('ai.providers.gemini.api_key')`.
- Ninguna variable de IA lleva el prefijo `VITE_`, porque Vite expone esas variables al navegador.
- La clave no se registra en logs, no se pasa a vistas y no se incluye en respuestas.
- `.gitignore` excluye `.env`, `.env.backup` y `.env.production`.

## Obtener una clave gratuita

1. Entrar a [Google AI Studio](https://aistudio.google.com/apikey) con una cuenta de Google.
2. Elegir **Create API key** y asociarla a un proyecto (se puede crear uno nuevo).
3. Copiar la clave. El nivel gratuito alcanza para desarrollo, con límites de consultas por minuto y por día.

## Dónde ponerla

**Solo en el `.env` local:**

```env
GEMINI_API_KEY=tu-clave
```

Nunca ponerla en `.env.example`, en el código, en commits, en capturas ni en mensajes. `.env.example` deja `GEMINI_API_KEY=` siempre vacío.

Después de cambiar el `.env`, limpiar la caché de configuración:

```bash
./vendor/bin/sail artisan config:clear
```

## Configuración sin Ollama

Para quien no levanta Ollama (por ejemplo, equipos con 8 GB de RAM), agregar al `.env`:

```env
AI_PROVIDER=gemini
AI_FALLBACK_PROVIDER=
GEMINI_API_KEY=tu-clave
```

No hace falta definir `COMPOSE_PROFILES` (ver [Ollama en Docker](ollama-docker.md), perfil c).

## Verificar la conexión (SCRUM-157)

```bash
./vendor/bin/sail artisan config:clear
./vendor/bin/sail artisan ai:ping --provider=gemini
```

El comando muestra si el proveedor está configurado, si la API está disponible y el tiempo de una respuesta de prueba. Nunca muestra la clave ni la URL. Con `--warm` informa que la precarga de modelos no aplica a Gemini (solo existe para Ollama).

Si falla, el mensaje indica la causa sin datos sensibles:

| Respuesta | Significado | Qué hacer |
|-----------|-------------|-----------|
| `Configurado: no` | `GEMINI_API_KEY` está vacía | Cargar la clave en el `.env` y ejecutar `config:clear`. |
| 401 / 403 — *rechazó la autenticación* | Clave inválida, revocada o sin permisos para la Gemini API | Verificar que sea una **API key de Google AI Studio** (las habituales empiezan con `AIza`) y que el proyecto tenga habilitada la Gemini API. |
| 429 — *límite de uso* | Se superó la cuota por minuto o por día del nivel gratuito | Esperar y volver a intentar; no es un error de configuración. |
| *Sin conexión con la API* | Sin red o tiempo de espera agotado | Revisar la conexión del contenedor. |

### Contingencia con Ollama

Con `AI_PROVIDER=gemini` y `AI_FALLBACK_PROVIDER=ollama`, si Gemini falla (cualquiera de los errores anteriores), `AiManager` registra una advertencia con el proveedor, el motivo y el código HTTP (sin clave, URL ni prompt) y pide la respuesta a Ollama. La respuesta indica qué proveedor contestó (`provider: ollama`). Si `GEMINI_API_KEY` está vacía, Gemini se omite directamente y responde Ollama.

Contingencia, pausa y guion de demostración: [contingencia.md](contingencia.md).

## Producción

En el servidor, `GEMINI_API_KEY` se define como variable de entorno del sistema o del panel del hosting, no en archivos versionados. Después de desplegar:

```bash
php artisan config:cache
```

## Si una clave se filtra

1. Revocarla de inmediato en [Google AI Studio](https://aistudio.google.com/apikey), con la opción de eliminar la clave.
2. Generar una nueva y actualizar el `.env` local o la variable del servidor.
3. Si llegó a un commit, avisar al equipo. Borrar el archivo no alcanza, porque la clave queda en el historial de git; por eso lo que la invalida es revocarla.

## Tests

Los tests nunca usan la clave real. `phpunit.xml` fija `GEMINI_API_KEY` vacía, `AI_PROVIDER=ollama` y `AI_FALLBACK_PROVIDER` vacío. Las pruebas de IA usan `Http::fake()` y no llaman a Ollama ni a Gemini reales.
