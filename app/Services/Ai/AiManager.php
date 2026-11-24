<?php

namespace App\Services\Ai;

use App\Services\Ai\Contracts\AiProvider;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\Providers\GeminiProvider;
use App\Services\Ai\Providers\OllamaProvider;
use Closure;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Selecciona el proveedor según la configuración y aplica la contingencia:
 * si el principal falla, intenta con el alternativo.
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
     * Pide la respuesta al primer proveedor disponible. El prompt y los mensajes
     * nunca se registran en los logs.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<int, string>|null  $only  Proveedores admitidos para esta respuesta (null o vacío: todos).
     * @return array{text: string, provider: string}
     *
     * @throws AiProviderException si ningún proveedor pudo responder
     */
    public function chat(string $system, array $messages, ?array $only = null): array
    {
        foreach ($this->providers() as $provider) {
            if (! empty($only) && ! in_array($provider->name(), $only, true)) {
                continue;
            }

            try {
                return ['text' => $provider->chat($system, $messages), 'provider' => $provider->name()];
            } catch (AiProviderException $e) {
                Log::warning('Fallo del proveedor de IA en chat', [
                    'provider' => $provider->name(),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        throw new AiProviderException('Ningún proveedor de IA está disponible.');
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
