<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

/**
 * Límite por hora para el registro y para el pedido de enlace de recuperación de
 * contraseña. Fortify solo limita el inicio de sesión y la verificación; sin este tope,
 * un script puede crear cuentas y disparar correos sin límite y agotar la cuota del SMTP.
 */
class ThrottleAccountAbuse
{
    private const int WINDOW_SECONDS = 3600;

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST')) {
            if ($request->routeIs('register.store')) {
                $this->limit('register:'.$request->ip(), (int) config('security.throttle.register_per_hour', 10));
            } elseif ($request->routeIs('password.email')) {
                $this->limit('password-email-ip:'.$request->ip(), (int) config('security.throttle.password_email_per_hour', 10));

                $address = Str::lower(trim((string) $request->input(Fortify::email())));

                if ($address !== '') {
                    $this->limit(
                        'password-email-address:'.sha1($address),
                        (int) config('security.throttle.password_email_per_address_per_hour', 3),
                    );
                }
            }
        }

        return $next($request);
    }

    private function limit(string $key, int $maxAttempts): void
    {
        $maxAttempts = max(1, $maxAttempts);

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            throw new ThrottleRequestsException(
                'Hiciste demasiados intentos. Esperá un momento y volvé a intentar.',
                null,
                ['Retry-After' => (string) max(1, RateLimiter::availableIn($key))],
            );
        }

        RateLimiter::hit($key, self::WINDOW_SECONDS);
    }
}
