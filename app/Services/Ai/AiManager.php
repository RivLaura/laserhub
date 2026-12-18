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
 * si el principal falla, intenta con el alternativo, tanto en chat() como en
 * embedQuery() (SCRUM-175). Un proveedor que falla con un error reintentable
 * queda en pausa unos segundos (SCRUM-174).
 *
 * Para pruebas y demostraciones, AI_SIMULATE_UNAVAILABLE trata como caídos los
 * proveedores listados, sin llamarlos. En producción se ignora siempre.
 *
 * Privacidad (SCRUM-173): ningún texto llega a un proveedor sin pasar por
 * PrivacySanitizer, sin importar qué servicio llame a chat(), embedQuery() o
 * embedDocument(): el system, el contenido de cada mensaje, el texto a vectorizar y
 * el título se sanitizan acá, antes de elegir proveedor. Vale igual para Gemini y
 * para Ollama, así el tratamiento de los datos no depende del proveedor.
 *
 * RNF10: el proveedor solo cambia quién redacta o vectoriza. Las reglas de acceso,
 * de recuperación y de tratamiento de la información (qué experiencias se usan,
 * qué datos salen hacia el modelo, qué se registra) son las mismas con cualquiera.
 *
 * Se registra como singleton, así los drivers agregados con extend() valen
 * durante toda la petición.
 */
class AiManager
{
    private const EMBEDDING_PREPARATION_VERSION = 1;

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

    private bool $simulationWarningLogged = false;

    public function __construct(
        private readonly PrivacySanitizer $sanitizer = new PrivacySanitizer,
    ) {}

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

        foreach ($this->chainNames() as $name) {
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
        // Se sanitiza una sola vez, antes de elegir proveedor: lo mismo sale hacia cualquiera.
        $system = $this->sanitizer->clean($system);
        $messages = array_map(function (array $message): array {
            $message['content'] = $this->sanitizer->clean($message['content']);

            return $message;
        }, $messages);

        return $this->firstAvailable(
            'chat',
            $only,
            fn (AiProvider $provider): array => [
                'text' => $provider->chat($system, $messages),
                'provider' => $provider->name(),
            ],
            'Ningún proveedor de IA está disponible.',
        );
    }

    /**
     * Proveedores para vectorizar: el mismo orden que providers(), con los que
     * están en pausa al final (igual que en chat()).
     *
     * @return array<int, AiProvider>
     */
    public function embeddingProviders(): array
    {
        return $this->withCoolingDownLast($this->providers());
    }

    /**
     * Vectoriza una consulta con el primer proveedor que responda.
     *
     * Los vectores de modelos distintos NO son comparables: quien busque en el índice
     * tiene que usar solo los embeddings con el mismo provider + model que devuelve
     * este método (por ejemplo, gemini-embedding-2 y nomic-embed-text tienen 768
     * dimensiones, pero sus espacios no tienen relación). Cada modelo tiene su propio
     * índice. SCRUM-192 pasa en $only los proveedores que ya tienen índice.
     *
     * @param  array<int, string>|null  $only  Proveedores admitidos (null o vacío: todos).
     * @return array{vector: array<int, float>, provider: string, model: string, key: string}
     *
     * @throws AiProviderException si ningún proveedor pudo vectorizar
     */
    public function embedQuery(string $text, ?array $only = null): array
    {
        $text = $this->sanitizer->cleanEvidenceField($text);

        if ($text === null) {
            throw new AiProviderException('La consulta no contiene texto utilizable para embeddings.', AiProviderException::INVALID_RESPONSE);
        }

        return $this->firstAvailable(
            'embeddings',
            $only,
            fn (AiProvider $provider): array => [
                'vector' => $provider->embedQuery($text),
                'provider' => $provider->name(),
                'model' => $provider->embeddingModel(),
                'key' => $provider->embeddingKey(),
            ],
            'Ningún proveedor de embeddings está disponible.',
        );
    }

    /**
     * Vectoriza un documento (el texto técnico de una revisión) con el primer proveedor
     * que responda, con la misma contingencia y sanitización que embedQuery(). Lo usa
     * SCRUM-192 para indexar: el vector se guarda junto con el provider y el model que
     * devuelve este método, y $only limita a los proveedores con índice.
     *
     * @param  array<int, string>|null  $only  Proveedores admitidos (null o vacío: todos).
     * @return array{vector: array<int, float>, provider: string, model: string, key: string}
     *
     * @throws AiProviderException si ningún proveedor pudo vectorizar
     */
    public function embedDocument(string $text, ?string $title = null, ?array $only = null): array
    {
        $document = $this->prepareEmbeddingDocument($text, $title);

        if ($document === null) {
            throw new AiProviderException('El documento no contiene texto utilizable para embeddings.', AiProviderException::INVALID_RESPONSE);
        }

        return $this->firstAvailable(
            'embeddings',
            $only,
            fn (AiProvider $provider): array => [
                'vector' => $provider->embedDocument($document['text'], $document['title']),
                'provider' => $provider->name(),
                'model' => $provider->embeddingModel(),
                'key' => $provider->embeddingKey(),
            ],
            'Ningún proveedor de embeddings está disponible.',
        );
    }

    /**
     * Prepara los argumentos autorizados del adaptador y su identidad sin contactar a proveedores.
     *
     * @return array{text: string, title: ?string, hash: string}|null
     */
    public function prepareEmbeddingDocument(string $text, ?string $title = null): ?array
    {
        $text = $this->sanitizer->cleanEvidenceField($text);

        if ($text === null) {
            return null;
        }

        $title = $title === null ? null : $this->sanitizer->cleanEvidenceField($title);
        $identity = json_encode(
            [self::EMBEDDING_PREPARATION_VERSION, $text, $title],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        return ['text' => $text, 'title' => $title, 'hash' => hash('sha256', $identity)];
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
     * Proveedores con caída simulada (AI_SIMULATE_UNAVAILABLE) que están en efecto.
     * En producción la simulación se ignora siempre: un valor olvidado en el .env del
     * servidor no puede apagar el asistente. Si estaba configurada, se avisa una vez.
     *
     * @return array<int, string>
     */
    public function simulatedUnavailable(): array
    {
        $configured = config('ai.simulate_unavailable', []);
        $items = is_string($configured) ? explode(',', $configured) : (is_array($configured) ? $configured : []);
        $names = array_values(array_unique(array_filter(
            array_map(fn (mixed $name): string => is_string($name) ? trim($name) : '', $items),
            fn (string $name): bool => $name !== '',
        )));

        if ($names === []) {
            return [];
        }

        if (app()->isProduction()) {
            if (! $this->simulationWarningLogged) {
                $this->simulationWarningLogged = true;
                Log::warning('Simulación de caída de IA ignorada en producción', ['providers' => $names]);
            }

            return [];
        }

        return $names;
    }

    public function isSimulatedUnavailable(string $name): bool
    {
        return in_array($name, $this->simulatedUnavailable(), true);
    }

    /**
     * Principal y alternativo, sin vacíos ni duplicados (estén o no configurados).
     *
     * @return array<int, string>
     */
    public function chainNames(): array
    {
        $names = [];

        foreach ([config('ai.provider'), config('ai.fallback_provider')] as $name) {
            if (is_string($name) && trim($name) !== '') {
                $names[] = trim($name);
            }
        }

        return array_values(array_unique($names));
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
     * Recorre los proveedores (los en pausa al final) hasta que uno responda.
     * Cada falla se registra solo con provider, reason y status, y si es reintentable
     * pone al proveedor en pausa. Un éxito borra su pausa.
     *
     * @template T
     *
     * @param  array<int, string>|null  $only
     * @param  Closure(AiProvider): T  $call
     * @return T
     *
     * @throws AiProviderException con $failureMessage y el motivo común si ninguno respondió
     */
    private function firstAvailable(string $operation, ?array $only, Closure $call, string $failureMessage): mixed
    {
        $reasons = [];

        foreach ($this->withCoolingDownLast($this->providers()) as $provider) {
            $name = $provider->name();

            if (! empty($only) && ! in_array($name, $only, true)) {
                continue;
            }

            if ($this->isSimulatedUnavailable($name)) {
                // Caída simulada: no se hace la llamada y tampoco se pone en pausa, para
                // que al desactivar la simulación el proveedor vuelva a responder enseguida.
                Log::info('Caída simulada del proveedor de IA', ['provider' => $name]);
                $simulated = AiProviderException::connection(ucfirst($name));
                $reasons[] = $simulated->reason;
                $this->logFailure($operation, $name, $simulated->reason, $simulated->status);

                continue;
            }

            try {
                $result = $call($provider);
                $this->clearCooldown($name);

                return $result;
            } catch (AiProviderException $e) {
                $reasons[] = $e->reason;
                $this->logFailure($operation, $name, $e->reason, $e->status);

                if ($e->retryable()) {
                    $this->startCooldown($name);
                }
            } catch (Throwable $e) {
                // Un error de programación de un proveedor (TypeError, etc.) no debe dejar
                // al asistente sin contingencia. Su mensaje no se registra: podría contener datos.
                $reasons[] = AiProviderException::UNEXPECTED;
                $this->logFailure($operation, $name, AiProviderException::UNEXPECTED, null, $e::class);
            }
        }

        throw new AiProviderException($failureMessage, $this->commonReason($reasons));
    }

    /**
     * Nunca se registran el prompt, los mensajes, el texto a vectorizar, la URL ni la clave.
     */
    private function logFailure(string $operation, string $provider, string $reason, ?int $status, ?string $exception = null): void
    {
        $context = ['provider' => $provider, 'reason' => $reason, 'status' => $status];

        if ($exception !== null) {
            $context['exception'] = $exception;
        }

        Log::warning("Fallo del proveedor de IA en {$operation}", $context);
    }

    /**
     * Mantiene el orden configurado, pero pasa al final los proveedores en pausa.
     * Si todos están en pausa, el resultado es el orden normal: la pausa nunca
     * deja al asistente sin probar.
     *
     * @param  array<int, AiProvider>  $providers
     * @return array<int, AiProvider>
     */
    private function withCoolingDownLast(array $providers): array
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
