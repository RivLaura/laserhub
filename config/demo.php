<?php

return [
    'admin_password' => env('DEMO_ADMIN_PASSWORD'),
    'user_password' => env('DEMO_USER_PASSWORD'),

    // Permite cargar las experiencias de demostración aprobadas con demo:cargar-experiencias.
    'content_enabled' => (bool) env('DEMO_CONTENT_ENABLED', false),
];
