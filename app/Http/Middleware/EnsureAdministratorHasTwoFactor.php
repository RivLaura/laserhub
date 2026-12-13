<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Las cuentas administradoras solo pueden usar la aplicación con la verificación en
 * dos pasos activa. Mientras no la activen, todo redirige a Configuración > Seguridad
 * (o responde 403 si es una petición JSON), salvo lo necesario para activarla y salir.
 */
class EnsureAdministratorHasTwoFactor
{
    /** Rutas que siguen disponibles para activar el 2FA, confirmar la contraseña y salir. */
    private const array ALLOWED_ROUTES = [
        'security.edit',
        'logout',
        'password.confirm',
        'password.confirm.store',
        'password.confirmation',
        'verification.*',
        'two-factor.*',
        '*livewire.update',
        'profile.photo',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User
            || ! $user->requiresTwoFactor()
            || $user->hasEnabledTwoFactorAuthentication()
            || $request->routeIs(...self::ALLOWED_ROUTES)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, __('Two-factor authentication is required for administrators.'));
        }

        return redirect()->route('security.edit');
    }
}
