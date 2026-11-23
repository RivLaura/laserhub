<?php

use App\Services\Ai\AiManager;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\Providers\OllamaProvider;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Diagnóstico del asistente de IA. Nunca muestra URLs, claves ni la configuración completa.
Artisan::command('ai:ping {--provider=} {--warm}', function (AiManager $ai) {
    $option = $this->option('provider');
    $default = config('ai.provider');
    $name = is_string($option) && $option !== '' ? $option : (is_string($default) ? $default : '');

    try {
        $provider = $ai->make($name);
    } catch (InvalidArgumentException) {
        $this->error("Proveedor de IA desconocido: {$name}");

        return 1;
    }

    $this->line("Proveedor: {$provider->name()}");

    if (! $provider->isConfigured()) {
        $this->error('Configurado: no. Revisá las variables del proveedor en el .env.');

        return 1;
    }

    $this->line('Configurado: sí');

    $health = $provider->health();
    $this->line('Disponible: '.($health['reachable'] ? 'sí' : 'no')." ({$health['detail']})");

    if ($this->option('warm')) {
        if ($provider instanceof OllamaProvider) {
            $start = hrtime(true);

            try {
                $provider->warmUp();
                $this->line('Precarga de modelos: '.(int) ((hrtime(true) - $start) / 1e6).' ms');
            } catch (AiProviderException $e) {
                $this->warn("Precarga de modelos fallida: {$e->getMessage()}");
            }
        } else {
            $this->line('Precarga de modelos: no aplica a este proveedor.');
        }
    }

    $start = hrtime(true);

    try {
        $answer = $provider->chat('Respondé únicamente con la palabra OK.', [['role' => 'user', 'content' => 'ping']]);
    } catch (AiProviderException $e) {
        $this->error("Chat: sin respuesta ({$e->getMessage()}) en ".(int) ((hrtime(true) - $start) / 1e6).' ms');

        return 1;
    }

    $this->info("Chat: {$answer} (".(int) ((hrtime(true) - $start) / 1e6).' ms)');

    return 0;
})->purpose('Comprobar la conexión con un proveedor de IA');
