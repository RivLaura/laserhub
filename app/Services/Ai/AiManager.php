<?php

namespace App\Services\Ai;

use App\Services\Ai\Contracts\AiProvider;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\Providers\GeminiProvider;
use App\Services\Ai\Providers\OllamaProvider;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Selecciona el proveedor según la configuración y aplica la contingencia:
 * si el principal falla, intenta con el alternativo. Un proveedor que falla con
 * un error reintentable queda en pausa unos segundos (SCRUM-174).
 *
 * Se registra como singleton, así los drivers agregados con extend() valen
 * durante toda la petición.
 */
class AiManager
{
    /**
     * Drivers incluidos en la aplicación: Ollama (SCRUM-156) y Gemini (SCRUM-157).
     *
     * @var array<string, class-string<AiProvider>>
     */
    private const DRIVERS = [
        'ollama' => OllamaProvider::class,
        'gemini' => GeminiProvider::class,
    ];

    /** @var array<string, Closure(array<string, mixed>): AiProvider> */
    private array $factories = [];

    /**
     * Registra un driver adicional o reemplaza uno incluido.
     *
     * @param  Closure(array<string, mixed>): AiProvider  $factory  Recibe config("ai.providers.{$name}").
     */
    public function extend(string $name, Closure $factory): void
    {
        $this->factories[$name] = $factory;
    }

    /**
     * Proveedores registrados y configurados, el principal primero.
     * Un nombre desconocido se registra como advertencia y se omite.
     *
     * @return array<int, AiProvider>
     */
    public function providers(): array
    {
        $providers = [];

        foreach ($this->configuredNames() as $name) {
            if (! $this->isRegistered($name)) {
                Log::warning('Proveedor de IA desconocido', ['provider' => $name]);

                continue;
            }

            $provider = $this->make($name);

            if ($provider->isConfigured()) {
                $providers[] = $provider;
            }
        }

        return $providers;
    }

    /**
     * Pide la respuesta al primer proveedor disponible. Los proveedores en pausa
     * (ver isCoolingDown()) se intentan al final. El prompt, los mensajes y la
     * clave nunca se registran en los logs.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<int, string>|null  $only  Proveedores admitidos para esta respuesta (null o vacío: todos).
     * @return array{text: string, provider: string}
     *
     * @throws AiProviderException si ningún proveedor pudo responder
     */
    public function chat(string $system, array $messages, ?array $only = null): array
    {
        $reasons = [];

        foreach ($this->chatOrder($this->providers()) as $provider) {
            $name = $provider->name();

            if (! empty($only) && ! in_array($name, $only, true)) {
                continue;
            }

            try {
                $text = $provider->chat($system, $messages);
                $this->clearCooldown($name);

                return ['text' => $text, 'provider' => $name];
            } catch (AiProviderException $e) {
                $reasons[] = $e->reason;

                Log::warning('Fallo del proveedor de IA en chat', [
                    'provider' => $name,
                    'reason' => $e->reason,
                    'status' => $e->status,
                ]);

                if ($e->retryable()) {
                    $this->startCooldown($name);
                }
            } catch (Throwable $e) {
                // Un error de programación de un proveedor (TypeError, etc.) no debe dejar
                // al asistente sin contingencia. Su mensaje no se registra: podría contener datos.
                $reasons[] = AiProviderException::UNEXPECTED;

                Log::warning('Fallo del proveedor de IA en chat', [
                    'provider' => $name,
                    'reason' => AiProviderException::UNEXPECTED,
                    'status' => null,
                    'exception' => $e::class,
                ]);
            }
        }

        throw new AiProviderException('Ningún proveedor de IA está disponible.', $this->commonReason($reasons));
    }

    /**
     * Indica si el proveedor está en pausa tras una falla reintentable reciente
     * (provider_cooldown_seconds). Con la pausa desactivada siempre es false.
     */
    public function isCoolingDown(string $name): bool
    {
        if ($this->cooldownSeconds() <= 0) {
            return false;
        }

        try {
            return Cache::has($this->cooldownKey($name));
        } catch (Throwable) {
            // Sin caché disponible no hay pausa: se intenta el proveedor.
            return false;
        }
    }

    /**
     * @throws InvalidArgumentException si el proveedor no está registrado
     */
    public function make(string $name): AiProvider
    {
        $config = $this->providerConfig($name);

        if (isset($this->factories[$name])) {
            return ($this->factories[$name])($config);
        }

        $class = $this->drivers()[$name] ?? null;

        if ($class === null) {
            throw new InvalidArgumentException("Proveedor de IA desconocido: {$name}");
        }

        return app()->makeWith($class, ['config' => $config]);
    }

    /**
     * Mantiene el orden configurado, pero pasa al final los proveedores en pausa.
     * Si todos están en pausa, el resultado es el orden normal: la pausa nunca
     * deja al asistente sin probar.
     *
     * @param  array<int, AiProvider>  $providers
     * @return array<int, AiProvider>
     */
    private function chatOrder(array $providers): array
    {
        $available = [];
        $coolingDown = [];

        foreach ($providers as $provider) {
            if ($this->isCoolingDown($provider->name())) {
                $coolingDown[] = $provider;
            } else {
                $available[] = $provider;
            }
        }

        return [...$available, ...$coolingDown];
    }

    private function startCooldown(string $name): void
    {
        $seconds = $this->cooldownSeconds();

        if ($seconds <= 0) {
            return;
        }

        try {
            Cache::put($this->cooldownKey($name), true, $seconds);
        } catch (Throwable) {
            // Una caché caída no debe convertir una falla del proveedor en otra falla.
        }
    }

    private function clearCooldown(string $name): void
    {
        try {
            Cache::forget($this->cooldownKey($name));
        } catch (Throwable) {
            // Ídem startCooldown().
        }
    }

    private function cooldownKey(string $name): string
    {
        return "ai:cooldown:{$name}";
    }

    private function cooldownSeconds(): int
    {
        $seconds = config('ai.provider_cooldown_seconds', 60);

        return is_numeric($seconds) ? (int) $seconds : 0;
    }

    /**
     * Motivo común de las fallas, o UNEXPECTED si fueron de distinto tipo.
     * Sin ningún intento (ningún proveedor configurado o admitido): NOT_CONFIGURED.
     *
     * @param  array<int, string>  $reasons
     */
    private function commonReason(array $reasons): string
    {
        $unique = array_values(array_unique($reasons));

        return match (count($unique)) {
            0 => AiProviderException::NOT_CONFIGURED,
            1 => $unique[0],
            default => AiProviderException::UNEXPECTED,
        };
    }

    private function isRegistered(string $name): bool
    {
        return isset($this->factories[$name]) || isset($this->drivers()[$name]);
    }

    /**
     * Principal y alternativo, sin vacíos ni duplicados.
     *
     * @return array<int, string>
     */
    private function configuredNames(): array
    {
        $names = [];

        foreach ([config('ai.provider'), config('ai.fallback_provider')] as $name) {
            if (is_string($name) && trim($name) !== '') {
                $names[] = trim($name);
            }
        }

        return array_values(array_unique($names));
    }

    /** @return array<string, mixed> */
    private function providerConfig(string $name): array
    {
        $config = config("ai.providers.{$name}");

        /** @var array<string, mixed> */
        return is_array($config) ? $config : [];
    }

    /** @return array<string, class-string<AiProvider>> */
    private function drivers(): array
    {
        return self::DRIVERS;
    }
}
