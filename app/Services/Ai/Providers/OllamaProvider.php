<?php

namespace App\Services\Ai\Providers;

use App\Services\Ai\Contracts\AiProvider;
use App\Services\Ai\Exceptions\AiProviderException;
use GuzzleHttp\Handler\CurlHandler;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Proveedor de IA local mediante Ollama (servicio "ollama" de Sail, SCRUM-155).
 *
 * Las fallas se convierten en AiProviderException con mensajes que indican solo
 * el tipo de falla y el código HTTP: nunca la URL, el cuerpo de la petición ni el prompt.
 */
class OllamaProvider implements AiProvider
{
    /**
     * @param  array<string, mixed>  $config  config('ai.providers.ollama')
     */
    public function __construct(private readonly array $config) {}

    public function name(): string
    {
        return 'ollama';
    }

    public function isConfigured(): bool
    {
        return $this->string('url') !== '';
    }

    public function embeddingModel(): string
    {
        return $this->string('embed_model');
    }

    public function embeddingKey(): string
    {
        return 'ollama:'.$this->embeddingModel();
    }

    public function similarityThreshold(): float
    {
        return $this->float('similarity_threshold', 0.6);
    }

    public function embedQuery(string $text): array
    {
        return $this->embed($this->string('query_prefix').$text);
    }

    public function embedDocument(string $text, ?string $title = null): array
    {
        return $this->embed($this->string('document_prefix').$text, document: true);
    }

    public function chat(string $system, array $messages): string
    {
        $payload = [
            'model' => $this->string('chat_model'),
            'messages' => [['role' => 'system', 'content' => $system], ...$messages],
            'stream' => false,
            // Los modelos con razonamiento (Gemma 4) gastan el límite de tokens pensando.
            // Los modelos sin razonamiento (llama3.2) aceptan false, pero rechazan true con HTTP 400.
            'think' => $this->bool('think'),
            'options' => [
                'temperature' => 0.1,
                'num_predict' => $this->int('max_output_tokens', 500),
            ],
        ];

        $data = $this->post('/api/chat', $payload);
        $message = $data['message'] ?? null;
        $text = is_array($message) ? ($message['content'] ?? null) : null;

        if (! is_string($text) || trim($text) === '') {
            throw AiProviderException::invalidResponse('Ollama', 'devolvió una respuesta vacía.');
        }

        return trim($text);
    }

    public function health(): array
    {
        try {
            $response = $this->client()->timeout(5)->get('/api/tags');
        } catch (Throwable) {
            return ['reachable' => false, 'detail' => 'Sin conexión con el servidor.'];
        }

        if ($response->failed()) {
            return ['reachable' => false, 'detail' => "El servidor respondió HTTP {$response->status()}."];
        }

        $models = $response->json('models');
        $installed = collect(is_array($models) ? $models : [])
            ->map(fn (mixed $model): string => is_array($model) && is_string($model['name'] ?? null) ? $model['name'] : '')
            ->filter()
            ->all();

        $missing = array_values(array_filter(
            [$this->string('chat_model'), $this->string('embed_model')],
            fn (string $model): bool => ! in_array($model, $installed, true) && ! in_array("{$model}:latest", $installed, true),
        ));

        return $missing === []
            ? ['reachable' => true, 'detail' => 'Modelos disponibles.']
            : ['reachable' => false, 'detail' => 'Faltan modelos: '.implode(', ', $missing)];
    }

    /**
     * Precarga en memoria el modelo de chat y el de embeddings, para que la primera
     * consulta no supere el timeout por el arranque en frío. Usa warmup_timeout.
     *
     * @throws AiProviderException
     */
    public function warmUp(): void
    {
        $timeout = $this->int('warmup_timeout', 300);
        $keepAlive = $this->string('keep_alive') ?: '30m';

        // Sin prompt, /api/generate solo carga el modelo.
        $this->post('/api/generate', [
            'model' => $this->string('chat_model'),
            'keep_alive' => $keepAlive,
        ], $timeout);

        $this->post('/api/embed', [
            'model' => $this->string('embed_model'),
            'input' => 'warmup',
            'keep_alive' => $keepAlive,
        ], $timeout);
    }

    /**
     * @return array<int, float>
     *
     * @throws AiProviderException
     */
    private function embed(string $text, bool $document = false): array
    {
        $data = $this->post('/api/embed', [
            'model' => $this->string('embed_model'),
            'input' => $text,
        ], document: $document);

        $embeddings = $data['embeddings'] ?? null;
        $vector = is_array($embeddings) ? ($embeddings[0] ?? null) : null;

        if (! is_array($vector) || $vector === []) {
            throw AiProviderException::invalidResponse('Ollama', 'no devolvió un embedding.');
        }

        $floats = [];

        foreach ($vector as $value) {
            if (! is_int($value) && ! is_float($value)) {
                throw AiProviderException::invalidResponse('Ollama', 'devolvió un embedding inválido.');
            }

            $floats[] = (float) $value;
        }

        return $floats;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<mixed>
     *
     * @throws AiProviderException
     */
    private function post(string $path, array $payload, ?int $timeout = null, bool $document = false): array
    {
        try {
            $client = $this->client();

            if ($timeout !== null) {
                $client->timeout($timeout);
            }

            if ($document) {
                $client->withoutRedirecting()
                    ->setHandler(new CurlHandler(['handle_factory' => new DocumentCurlFactory]));
            }

            $response = $client->post($path, $payload);
        } catch (ConnectionException $e) {
            throw AiProviderException::fromConnectionFailure('Ollama', $e);
        } catch (Throwable $e) {
            throw AiProviderException::unexpected('Ollama', $e);
        }

        if ($document ? ! $response->successful() : $response->failed()) {
            throw AiProviderException::http('Ollama', $response->status());
        }

        $data = $response->json();

        return is_array($data) ? $data : [];
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->string('url'), '/'))
            ->acceptJson()
            ->connectTimeout($this->int('connect_timeout', 3))
            ->timeout($this->int('timeout', 120));
    }

    private function string(string $key): string
    {
        $value = $this->config[$key] ?? null;

        return is_string($value) ? $value : '';
    }

    private function int(string $key, int $default): int
    {
        $value = $this->config[$key] ?? null;

        return is_numeric($value) ? (int) $value : $default;
    }

    private function float(string $key, float $default): float
    {
        $value = $this->config[$key] ?? null;

        return is_numeric($value) ? (float) $value : $default;
    }

    private function bool(string $key): bool
    {
        return filter_var($this->config[$key] ?? false, FILTER_VALIDATE_BOOLEAN);
    }
}
