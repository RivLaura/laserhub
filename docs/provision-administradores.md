# Provisión de administradores iniciales

## Preparación del entorno

- Ejecutá el comando desde el entorno de operaciones de `production` o `staging`, con acceso a la consola restringido a las identidades autorizadas por el equipo. Confirmá el entorno y la titularidad del correo individual en la solicitud de alta aprobada.
- La aplicación debe tener `APP_DEBUG=false`, una `APP_URL` canónica con HTTPS y las rutas de recuperación y verificación de Fortify disponibles. Verificá que los registros de acceso, proxies y sistemas de monitoreo omitan los enlaces y tokens de recuperación y verificación.
- Debe existir el rol `administrador` del guard `web`. Si falta, el operador responsable del despliegue debe revisar la matriz y aplicar `RolePermissionSeeder` como una operación separada. El seeder sincroniza los permisos. Para esta preparación usá solamente el seeder específico de roles, ya que el seeder general incluye datos de ejemplo.
- Configurá `MAIL_MAILER=smtp` con un proveedor SMTP real y de confianza, remitente autorizado y credenciales administradas por el despliegue. Para STARTTLS usá `MAIL_SCHEME=smtp` y `MAIL_REQUIRE_TLS=true`. Para TLS implícito usá `MAIL_SCHEME=smtps`. La provisión requiere SMTP directo y no admite `MAIL_URL`, transportes de captura de pruebas, `log`, `array` ni transportes compuestos. Asegurate de que el proveedor y cualquier intermediario entreguen los mensajes y eviten registrar su contenido.
- Habilitá `ADMIN_PROVISIONING_ENABLED=true` desde la configuración controlada del despliegue durante la ventana de alta. Si se usa caché de configuración, regenerala mediante el procedimiento normal de despliegue tanto al habilitar como al deshabilitar esta opción.

## Alta y activación

Desde la consola del entorno autorizado ejecutá:

```bash
php artisan admin:provision 'administracion@example.test'
```

El correo del ejemplo es ficticio. El comando aplica la normalización de correo de Fortify, valida su formato y crea la cuenta con los nombres de perfil iniciales `Administración` y `Comunidad Láser`. Para una cuenta nueva, guarda la contraseña inicial aleatoria como hash, asigna `administrador` y deja el correo pendiente de verificación. La persona titular recibe el enlace individual de Fortify para elegir su contraseña. Luego entra por el inicio de sesión habitual y solicita el correo de verificación desde el aviso de Laravel. Las operaciones administrativas existentes requieren correo verificado y autorización del servidor.

Si el correo corresponde a una sola cuenta y su único rol de Spatie es `administrador` del guard `web`, el comando informa que la cuenta ya existe y termina correctamente. La cuenta conserva sus datos y no se envía otro enlace. Si la cuenta carece de roles, tiene un rol distinto, tiene cualquier rol adicional o el correo coincide con varias cuentas según la comparación normalizada, el comando devuelve un conflicto sin modificar datos ni enviar notificaciones.

## Verificar o revocar el rol

Un operador autorizado puede consultar una cuenta por su identificador interno previamente confirmado. En estos ejemplos, `123` es un identificador ficticio. Los comandos imprimen solamente el resultado booleano. Evitá volcar la instancia de `User` en una consola interactiva.

```bash
php artisan tinker --execute 'echo json_encode(App\Models\User::query()->findOrFail(123)->hasRole("administrador", "web")).PHP_EOL;'
```

Para revocar, verificá primero la identidad de la cuenta y la aprobación de la operación. En la consola autorizada, quitá el rol específico del guard `web` y comprobá el resultado.

```bash
php artisan tinker --execute '
echo json_encode((function (): bool {
    $user = App\Models\User::query()->findOrFail(123);
    $role = Spatie\Permission\Models\Role::findByName("administrador", "web");
    $user->removeRole($role);

    return $user->refresh()->hasRole("administrador", "web");
})()).PHP_EOL;
'
```

Si la cuenta tenía permisos administrativos directos concedidos por otro procedimiento, revisalos por separado. Retirar el rol limita las operaciones que lo exigen y conserva la cuenta.

## Recuperación ante fallos

- Si el comando rechaza el entorno, el correo, el transporte o el rol, corregí el requisito que indique el mensaje antes de reintentar. Ante un correo en conflicto, verificá la identidad de la cuenta con el equipo. El alta inicial no ofrece una opción de promoción.
- Si falla la base de datos, revisá la disponibilidad y el estado del rol. La cuenta y su asignación se guardan juntas.
- Si el comando indica que la cuenta quedó creada y el envío no se pudo confirmar, verificá el transporte sin registrar ni copiar enlaces o tokens. Una vez corregido, la persona titular puede iniciar la recuperación desde «¿Olvidaste tu contraseña?» en el login habitual. Si Fortify limita la solicitud, esperá el intervalo configurado en el broker. Reejecutar el comando conserva la cuenta y no dispara otro envío.
- La aceptación del mensaje por el transporte no confirma la entrega a la casilla. Si no llega el correo, confirmá la dirección y el estado de entrega mediante el proveedor aprobado antes de repetir la recuperación.
- Al terminar la ventana de altas, deshabilitá la provisión y aplicá la configuración del despliegue.
