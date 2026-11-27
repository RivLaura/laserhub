<?php

use App\Models\User;
use App\Services\Ai\AiManager;
use App\Services\Ai\EmbeddingService;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\Providers\OllamaProvider;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Fortify\Features;
use Spatie\Permission\Models\Role;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('admin:provision {email : Correo individual de la cuenta}', function (): int {
    if (config('auth.admin_provisioning_enabled') !== true
        || ! app()->environment('production', 'staging')
        || config('app.debug') !== false) {
        $this->error('La provisión administrativa no está habilitada en este entorno.');

        return 1;
    }

    $email = $this->argument('email');
    if (! is_string($email)) {
        $this->error('Ingresá un correo electrónico válido.');

        return 1;
    }

    $email = trim($email);
    if (config('fortify.lowercase_usernames')) {
        $email = Str::lower($email);
    }

    if (Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails()) {
        $this->error('Ingresá un correo electrónico válido.');

        return 1;
    }

    $mailer = config('mail.mailers.'.config('mail.default'));
    $scheme = $mailer['scheme'] ?? null;
    $tls = $scheme === 'smtps'
        || ($scheme === null && (int) ($mailer['port'] ?? 0) === 465)
        || (($scheme === 'smtp' || $scheme === null) && ($mailer['require_tls'] ?? false) === true);

    if (config('mail.driver') || ($mailer['transport'] ?? null) !== 'smtp'
        || blank($mailer['host'] ?? null) || isset($mailer['url']) || ! $tls
        || ! filter_var($mailer['verify_peer'] ?? true, FILTER_VALIDATE_BOOL)
        || ! Features::enabled(Features::resetPasswords()) || ! Route::has('password.reset')
        || parse_url((string) config('app.url'), PHP_URL_SCHEME) !== 'https'
        || ! parse_url((string) config('app.url'), PHP_URL_HOST)) {
        $this->error('La provisión requiere recuperación de contraseña por HTTPS y un transporte SMTP directo con TLS.');

        return 1;
    }

    try {
        $role = Role::query()->where(['name' => 'administrador', 'guard_name' => 'web'])->first();
        if ($role === null) {
            $this->error('Falta el rol administrador del guard web.');

            return 1;
        }

        $findAccounts = fn () => User::query()
            ->whereRaw('LOWER(email) = LOWER(?)', [$email])
            ->limit(2)
            ->get();

        $accounts = $findAccounts();
        if ($accounts->isEmpty()) {
            try {
                $user = DB::transaction(function () use ($email, $role): User {
                    $user = User::create([
                        'name' => 'Administración',
                        'last_name' => 'Comunidad Láser',
                        'email' => $email,
                        'password' => bin2hex(random_bytes(32)),
                    ]);

                    return $user->assignRole($role);
                });
            } catch (UniqueConstraintViolationException $exception) {
                $accounts = $findAccounts();
                if ($accounts->isEmpty()) {
                    throw $exception;
                }
            }
        }

        if ($accounts->isNotEmpty()) {
            $existingAccount = $accounts->first();
            if ($accounts->count() === 1 && $existingAccount->hasRole($role)
                && $existingAccount->roles->count() === 1) {
                $this->info('La cuenta ya es administradora.');

                return 0;
            }

            $this->error('El correo corresponde a una cuenta existente o ambigua.');

            return 1;
        }
    } catch (Throwable) {
        $this->error('No se pudo provisionar la cuenta. Revisá la disponibilidad de la base de datos y del rol.');

        return 1;
    }

    try {
        $status = Password::broker(config('fortify.passwords'))->sendResetLink(['email' => $user->email]);
    } catch (Throwable) {
        $status = null;
    }

    if ($status !== Password::RESET_LINK_SENT) {
        $this->error('La cuenta administradora quedó creada. No se pudo confirmar el envío. Usá la recuperación de contraseña después de revisar el correo.');

        return 1;
    }

    $this->info('Cuenta administradora creada. Se solicitó el envío del correo para configurar su contraseña.');

    return 0;
})->purpose('Provisionar una cuenta administradora inicial');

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

// Índice de embeddings de las experiencias publicables (SCRUM-192, docs/ai/embeddings.md).
// Muestra las cantidades por proveedor; nunca textos, URLs ni claves. Termina con código 1
// si ningún proveedor pudo vectorizar.
$runEmbeddings = function (Command $command, AiManager $ai, EmbeddingService $embeddings, bool $force): int {
    $providers = $ai->embeddingProviders();

    if ($providers === []) {
        $command->error('No hay proveedores de IA configurados para generar embeddings.');

        return 1;
    }

    $report = $embeddings->sync($force);
    $failedEverywhere = true;

    $command->line('Experiencias publicables: '.$report['experiences']);

    foreach ($providers as $provider) {
        $name = $provider->name();
        $model = $provider->embeddingModel();
        $stats = $report['providers'][$name] ?? ['written' => 0, 'skipped' => 0, 'failed' => 0];

        if ($stats['failed'] === 0 || $stats['written'] + $stats['skipped'] > 0) {
            $failedEverywhere = false;
        }

        $command->line(sprintf(
            '- %s (%s): %d generados, %d al día, %d con error; índice: %d experiencias',
            $name,
            $model,
            $stats['written'],
            $stats['skipped'],
            $stats['failed'],
            $embeddings->indexedCount($name, $model),
        ));
    }

    $command->line('Embeddings eliminados (experiencias que ya no son publicables): '.$report['removed']);

    if ($failedEverywhere) {
        $command->error('Ningún proveedor pudo generar embeddings. Revisá ai:ping y el log.');

        return 1;
    }

    $command->info("Embeddings escritos: {$report['written']}");

    return 0;
};

Artisan::command('ai:embeddings:generate', function (AiManager $ai, EmbeddingService $embeddings) use ($runEmbeddings): int {
    return $runEmbeddings($this, $ai, $embeddings, false);
})->purpose('Generar los embeddings faltantes o desactualizados de las experiencias publicables');

Artisan::command('ai:embeddings:regenerate', function (AiManager $ai, EmbeddingService $embeddings) use ($runEmbeddings): int {
    return $runEmbeddings($this, $ai, $embeddings, true);
})->purpose('Regenerar todos los embeddings de las experiencias publicables');

// Tarea diaria (requiere el scheduler), solo con AI_EMBEDDINGS_SCHEDULE=true.
Schedule::command('ai:embeddings:generate')
    ->dailyAt('03:00')
    ->when(fn (): bool => (bool) config('ai.embeddings.schedule', false))
    ->description('Generar los embeddings faltantes de las experiencias publicables');
