<?php

/*
|--------------------------------------------------------------------------
| Seguridad de la aplicación
|--------------------------------------------------------------------------
|
| Cabeceras HTTP y límites contra el abuso de registro y recuperación de
| contraseña. Guía de despliegue: docs/seguridad-produccion.md.
|
*/

return [

    'headers' => [
        // Apaga todas las cabeceras de seguridad. Solo para diagnóstico.
        'enabled' => (bool) env('SECURITY_HEADERS_ENABLED', true),

        // HSTS solo se envía en respuestas HTTPS y, por defecto, solo en producción.
        'hsts' => [
            'enabled' => (bool) env('SECURITY_HSTS_ENABLED', env('APP_ENV') === 'production'),
            'max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),
            'include_subdomains' => (bool) env('SECURITY_HSTS_INCLUDE_SUBDOMAINS', true),
        ],

        // 'report-only': informa las violaciones sin bloquear nada (valor inicial).
        // 'enforce': bloquea lo que la política no permita.
        // 'off': no envía Content-Security-Policy.
        'csp_mode' => env('SECURITY_CSP_MODE', 'report-only'),

        // Dirección que recibe los informes de violaciones (opcional).
        'csp_report_uri' => env('SECURITY_CSP_REPORT_URI'),
    ],

    // Verificación en dos pasos. Las cuentas con rol administrador no pueden usar la
    // aplicación hasta activarla. Apagarla solo tiene sentido en desarrollo local.
    'two_factor' => [
        'required_for_admins' => (bool) env('SECURITY_ADMIN_2FA_REQUIRED', true),
    ],

    // Intentos por hora. Se cuentan también los intentos con datos inválidos.
    'throttle' => [
        'register_per_hour' => (int) env('SECURITY_REGISTER_PER_HOUR', 10),
        'password_email_per_hour' => (int) env('SECURITY_PASSWORD_EMAIL_PER_HOUR', 10),
        'password_email_per_address_per_hour' => (int) env('SECURITY_PASSWORD_EMAIL_PER_ADDRESS_PER_HOUR', 3),
    ],

];
