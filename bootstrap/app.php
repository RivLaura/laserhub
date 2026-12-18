<?php

use App\Http\Middleware\EnsureAdministratorHasTwoFactor;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ThrottleAccountAbuse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Env;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Proxies de confianza (balanceador o proxy inverso). Se lee con Env::get porque
        // este archivo corre antes de cargar la configuración. Con config:cache, la variable
        // debe estar definida en el entorno del servidor. Vacía: no se confía en ningún proxy.
        $trustedProxies = Env::get('TRUSTED_PROXIES');

        if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
            $middleware->trustProxies(at: trim($trustedProxies) === '*'
                ? '*'
                : array_values(array_filter(array_map('trim', explode(',', $trustedProxies)))));
        }

        $middleware->append(SecurityHeaders::class);
        $middleware->web(append: [ThrottleAccountAbuse::class, EnsureAdministratorHasTwoFactor::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
