<?php

/*
 * Punto de entrada para el cron de Cloudways (tipo "PHP"), que solo acepta el
 * nombre de un archivo y no permite argumentos. Equivale a ejecutar
 * "php artisan schedule:run". Está en la raíz del proyecto, fuera de "public",
 * así que no se puede llamar desde la web (y además se niega fuera de la CLI).
 */

use Illuminate\Foundation\Application;
use Symfony\Component\Console\Input\ArrayInput;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (PHP_VERSION_ID < 80400) {
    fwrite(STDERR, 'cron-scheduler: se requiere PHP 8.4 o superior, se está usando '.PHP_VERSION.PHP_EOL);
    exit(1);
}

define('LARAVEL_START', microtime(true));

require __DIR__.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once __DIR__.'/bootstrap/app.php';

$status = $app->handleCommand(new ArrayInput(['command' => 'schedule:run']));

exit($status);
