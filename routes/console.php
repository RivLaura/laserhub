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
// Sin --provider prueba la cadena completa (principal y alternativo) con AiManager (SCRUM-175).
Artisan::command('ai:ping {--provider=} {--warm} {--embed}', function (AiManager $ai) {
    $option = $this->option('provider');

    if (! is_string($option) || $option === '') {
        $simulated = $ai->simulatedUnavailable();
        $chain = $ai->chainNames();

        $this->line('Modo: cadena de proveedores');
        $configured = fn (string $key): string => is_string(config($key)) && trim(config($key)) !== '' ? trim(config($key)) : 'ninguno';

        $this->line('Principal: '.$configured('ai.provider'));
        $this->line('Alternativo: '.$configured('ai.fallback_provider'));
        $this->line('Simulación de caída: '.($simulated === [] ? 'no' : implode(', ', $simulated)));

        foreach ($chain as $name) {
            try {
                $provider = $ai->make($name);
            } catch (InvalidArgumentException) {
                $this->warn("- {$name}: proveedor desconocido");

                continue;
            }

            $this->line(sprintf(
                '- %s: configurado %s, en pausa %s, simulado %s',
                $name,
                $provider->isConfigured() ? 'sí' : 'no',
                $ai->isCoolingDown($name) ? 'sí' : 'no',
                $ai->isSimulatedUnavailable($name) ? 'sí' : 'no',
            ));

            if ($this->option('warm') && $provider instanceof OllamaProvider && $provider->isConfigured() && ! $ai->isSimulatedUnavailable($name)) {
                $start = hrtime(true);

                try {
                    $provider->warmUp();
                    $this->line('  Precarga de modelos: '.(int) ((hrtime(true) - $start) / 1e6)." ms ({$name})");
                } catch (AiProviderException $e) {
                    $this->warn("  Precarga de modelos fallida ({$name}): {$e->getMessage()}");
                }
            }
        }

        $start = hrtime(true);

        try {
            $result = $ai->chat('Respondé únicamente con la palabra OK.', [['role' => 'user', 'content' => 'ping']]);
            $this->info("Chat: respondió {$result['provider']} en ".(int) ((hrtime(true) - $start) / 1e6)." ms (respuesta: {$result['text']})");
        } catch (AiProviderException $e) {
            $this->error("Chat: ningún proveedor respondió (motivo: {$e->reason}) en ".(int) ((hrtime(true) - $start) / 1e6).' ms');

            return 1;
        }

        if ($this->option('embed')) {
            $start = hrtime(true);

            try {
                $embedding = $ai->embedQuery('madera de pino');
                $this->info(sprintf(
                    'Embeddings: respondió %s con %s, dimensión %d, en %d ms',
                    $embedding['provider'],
                    $embedding['model'],
                    count($embedding['vector']),
                    (int) ((hrtime(true) - $start) / 1e6),
                ));
            } catch (AiProviderException $e) {
                $this->error("Embeddings: ningún proveedor respondió (motivo: {$e->reason}) en ".(int) ((hrtime(true) - $start) / 1e6).' ms');

                return 1;
            }
        }

        return 0;
    }

    $name = $option;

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
})->purpose('Comprobar la conexión con los proveedores de IA (cadena completa o uno con --provider)');
