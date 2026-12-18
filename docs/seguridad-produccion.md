# Seguridad en producción

Guía de las medidas de seguridad de la aplicación y de lo que se configura en el servidor.
Complementa `docs/provision-administradores.md`.

## Variables de entorno de producción

| Variable | Valor en producción | Para qué |
| --- | --- | --- |
| `APP_ENV` | `production` | Activa la política de contraseñas fuertes y `prohibitDestructiveCommands` |
| `APP_DEBUG` | `false` | Evita mostrar trazas, consultas y variables en los errores |
| `APP_URL` | `https://…` | URL canónica con HTTPS |
| `LOG_LEVEL` | `warning` | No registra prompts ni datos de depuración |
| `SESSION_SECURE_COOKIE` | `true` | La cookie de sesión solo viaja por HTTPS |
| `SESSION_ENCRYPT` | `true` | La sesión guarda la ficha de la conversación del asistente |
| `TRUSTED_PROXIES` | IPs del proxy, o `*` | Ver «Proxy de confianza» |
| `ADMIN_PROVISIONING_ENABLED` | `false` | Solo `true` durante la ventana de alta de administradores |
| `DEMO_ADMIN_PASSWORD`, `DEMO_USER_PASSWORD`, `AI_DEMO_PASSWORD` | sin definir | Son solo de local y testing |

Las claves (`APP_KEY`, `GEMINI_API_KEY`, `MAIL_PASSWORD`, `REDIS_PASSWORD`, `DB_PASSWORD`) son
distintas de las de desarrollo y se definen en el entorno del servidor, no en el repositorio.

## Cabeceras HTTP (`config/security.php`)

El middleware `App\Http\Middleware\SecurityHeaders` agrega a toda respuesta, sin pisar las
cabeceras que la respuesta ya traiga:

- `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`
  y `Permissions-Policy` sin cámara, micrófono, geolocalización, pagos ni USB.
- `Strict-Transport-Security`: solo en respuestas HTTPS y, por defecto, solo con `APP_ENV=production`
  (`SECURITY_HSTS_ENABLED`, `SECURITY_HSTS_MAX_AGE`).
- `Content-Security-Policy`: según `SECURITY_CSP_MODE`.

### De `report-only` a `enforce`

1. Dejar `SECURITY_CSP_MODE=report-only` (valor inicial). El navegador informa las violaciones en
   la consola y, si se define `SECURITY_CSP_REPORT_URI`, a esa dirección; no bloquea nada.
2. Navegar todas las pantallas (registro, experiencias, fotos, asistente, administración) y revisar
   las violaciones.
3. Cuando no queden violaciones sin explicar, pasar a `SECURITY_CSP_MODE=enforce`.

La política permite scripts y estilos en línea porque Livewire, Flux y Alpine los necesitan. Endurecerla
más (nonces, sin `unsafe-eval`) es un trabajo aparte.

Comprobación: `curl -sI https://tu-dominio/ | grep -iE 'x-frame|nosniff|referrer|permissions|content-security|strict-transport'`.

## Proxy de confianza

`TRUSTED_PROXIES` se lee en `bootstrap/app.php`. Detrás de un balanceador o proxy inverso hay que
definirlo: sin eso, `request()->ip()` es la IP del proxy (todos comparten los límites de intentos) y
las URLs firmadas pueden generarse con `http://`. Con `config:cache`, la variable debe estar en el
entorno real del servidor, porque en ese caso el archivo `.env` no se carga. Usá `*` solo si el
servidor únicamente es accesible a través del proxy. Vacía: no se confía en ningún proxy.

Comprobación: desde dos IPs distintas, cinco inicios de sesión fallidos de una no deben bloquear a la otra.

## Límites contra el abuso

- Inicio de sesión: 5 intentos por minuto por correo e IP (Fortify).
- Registro: 10 por hora por IP (`SECURITY_REGISTER_PER_HOUR`).
- Recuperación de contraseña: 10 por hora por IP y 3 por hora por dirección de correo
  (`SECURITY_PASSWORD_EMAIL_PER_HOUR`, `SECURITY_PASSWORD_EMAIL_PER_ADDRESS_PER_HOUR`).
  Se cuentan también los intentos con datos inválidos o de correos inexistentes, para no revelar qué cuentas existen.
- Asistente de IA: por minuto y por día por usuario (`AI_RATE_LIMIT_PER_MINUTE`, `AI_RATE_LIMIT_PER_DAY`).

## Sesiones

Al cambiar la contraseña desde Configuración > Seguridad se cierran las demás sesiones de la persona;
al restablecerla por correo se cierran todas (`App\Actions\Users\RevokeOtherSessions`). Solo actúa con
`SESSION_DRIVER=database`, que es el valor de la aplicación.

## Verificación en dos pasos (administradores)

Las cuentas con rol `administrador` no pueden usar la aplicación hasta activar la verificación en dos pasos (app autenticadora TOTP, sin servicios externos ni costo). Mientras no la activen, todo redirige a Configuración › Seguridad; los endpoints JSON responden 403.

- **Activar:** Configuración › Seguridad › «Activar verificación en dos pasos». Se escanea el QR, se confirma con un código de 6 dígitos y se guardan los códigos de recuperación.
- **Desactivar:** un administrador con el 2FA confirmado no puede desactivarlo (ni desde la pantalla ni por la ruta de Fortify). Las demás cuentas sí.
- **Variable:** `SECURITY_ADMIN_2FA_REQUIRED` (por defecto `true`). Solo apagarla en desarrollo local.
- **Primer administrador:** tras `admin:provision`, la persona debe activar el 2FA en su primer ingreso.
- **Pérdida del teléfono y de los códigos:** quien administra el servidor restablece el 2FA con `php artisan admin:reset-two-factor correo@dominio`. El comando también cierra las sesiones de esa cuenta, que deberá activar el 2FA de nuevo.
- **`APP_KEY`:** el secreto del 2FA se guarda cifrado con esa clave. Rotarla invalida el 2FA de todas las cuentas, así que hay que hacerlo antes del despliegue y no después.

## Auditoría de dependencias

La CI corre `composer audit --locked` (bloqueante) y `npm audit --omit=dev --audit-level=high`
(informativo hasta resolver los avisos de `vite-plus` y `ws`). Dependabot revisa Composer, npm y
GitHub Actions cada semana.

## Lista de comprobación antes de publicar

- [ ] `APP_ENV=production`, `APP_DEBUG=false`; un error 500 provocado muestra solo la página genérica
- [ ] Claves nuevas de producción y `APP_KEY` propia
- [ ] Sin `DEMO_*` ni `AI_DEMO_PASSWORD`; `ADMIN_PROVISIONING_ENABLED=false`
- [ ] `public/hot` no existe en el servidor; se ejecutó `npm ci && npm run build`
- [ ] `composer install --no-dev --optimize-autoloader`, `config:cache`, `route:cache`, `view:cache`
- [ ] Sin `.agents`, `.claude`, `.codex`, `.mcp.json`, `AGENTS.md`, `boost.json`, `opencode.json` ni `database/database.sqlite` en el servidor
- [ ] HTTPS con redirección desde HTTP y cabeceras verificadas con `curl -I`
- [ ] `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, `TRUSTED_PROXIES` definido
- [ ] MySQL sin puerto público, sin root remoto y con un usuario de mínimos permisos
- [ ] SPF, DKIM y DMARC del dominio del remitente de correo
- [ ] Cuota y presupuesto de Gemini con alertas
- [ ] Copia de seguridad hecha y restauración probada
