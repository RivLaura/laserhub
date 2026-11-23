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
