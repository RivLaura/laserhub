<?php

namespace App\Services\Ai\Providers;

use App\Services\Ai\Contracts\AiProvider;
use App\Services\Ai\Exceptions\AiProviderException;
use GuzzleHttp\Handler\CurlHandler;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;
use Throwable;

/**
 * Proveedor de IA en la nube mediante la Gemini API (Interactions API y embedContent).
 *
 * La clave viaja solo en la cabecera x-goog-api-key, nunca en la URL. Ningún mensaje
 * de error incluye la clave, la URL, el prompt ni el cuerpo de la petición.
 */
class GeminiProvider implements AiProvider
{
    /**
     * @param  array<string, mixed>  $config  config('ai.providers.gemini')
     */
    public function __construct(#[SensitiveParameter] private readonly array $config) {}

    /**
     * Evita que un dump() o un log del objeto muestre la clave.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['config' => array_merge($this->config, ['api_key' => '***'])];
    }

    public function name(): string
    {
        return 'gemini';
    }

    public function isConfigured(): bool
    {
        return $this->string('api_key') !== '';
    }

    public function embeddingModel(): string
    {
        return $this->string('embed_model');
    }

    public function embeddingKey(): string
    {
        return "gemini:{$this->embeddingModel()}:{$this->dimensions()}";
    }

    public function similarityThreshold(): float
    {
        return $this->float('similarity_threshold', 0.6);
    }

    /**
     * gemini-embedding-2 no admite task_type: la tarea va como prefijo del texto.
     */
    public function embedQuery(string $text): array
    {
        return $this->embed("task: search result | query: {$text}");
    }

    public function embedDocument(string $text, ?string $title = null): array
    {
        $title = $title !== null && trim($title) !== '' ? $title : 'none';

        return $this->embed("title: {$title} | text: {$text}", document: true);
    }

    public function chat(string $system, array $messages): string
    {
        $data = $this->post('/interactions', [
            'model' => $this->string('chat_model'),
            // La instrucción de sistema va separada del contenido del usuario.
            'system_instruction' => $system,
            // Sin estado: Google no conserva la conversación.
            'store' => false,
            'input' => [[
                'type' => 'user_input',
                'content' => [['type' => 'text', 'text' => $this->flatten($messages)]],
            ]],
            'generation_config' => ['max_output_tokens' => $this->int('max_output_tokens', 1024)],
        ]);

        $text = $this->extractText($data);

        if ($text === null) {
            throw AiProviderException::invalidResponse('Gemini', 'devolvió una respuesta sin texto.');
        }

        return $text;
    }

    public function health(): array
    {
        if (! $this->isConfigured()) {
            return ['reachable' => false, 'detail' => 'Falta configurar la clave de Gemini.'];
        }

        try {
            $response = $this->client()->timeout(5)->get("/models/{$this->embeddingModel()}");
        } catch (Throwable) {
            return ['reachable' => false, 'detail' => 'Sin conexión con la API.'];
        }

        return $response->successful()
            ? ['reachable' => true, 'detail' => 'API disponible.']
            : ['reachable' => false, 'detail' => $this->httpFailure($response->status())->getMessage()];
    }

    /**
     * @return array<int, float>
     *
     * @throws AiProviderException
     */
    private function embed(string $text, bool $document = false): array
    {
        $data = $this->post("/models/{$this->embeddingModel()}:embedContent", [
            'content' => ['parts' => [['text' => $text]]],
            'output_dimensionality' => $this->dimensions(),
        ], document: $document);

        $embedding = $data['embedding'] ?? null;
        $vector = is_array($embedding) ? ($embedding['values'] ?? null) : null;

        if (! is_array($vector) || $vector === []) {
            throw AiProviderException::invalidResponse('Gemini', 'no devolvió un embedding.');
        }

        if (count($vector) !== $this->dimensions()) {
            throw AiProviderException::invalidResponse('Gemini', 'devolvió un embedding con una dimensión inesperada.');
        }

        $floats = [];

        foreach ($vector as $value) {
            if (! is_int($value) && ! is_float($value)) {
                throw AiProviderException::invalidResponse('Gemini', 'devolvió un embedding inválido.');
            }

            $floats[] = (float) $value;
        }

        return $floats;
    }

    /**
     * Varios mensajes se envían como un único texto, sin conservar estado en Google
     * (lo usa, por ejemplo, el turno de corrección de SCRUM-199).
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     */
    private function flatten(array $messages): string
    {
        $current = array_pop($messages)['content'] ?? '';

        if ($messages === []) {
            return $current;
        }

        $history = implode("\n", array_map(
            fn (array $message): string => ($message['role'] === 'user' ? 'Usuario: ' : 'Asistente: ').$message['content'],
            $messages,
        ));

        return "Conversación previa:\n{$history}\n\nConsulta actual:\n{$current}";
    }

    /**
     * El texto está en steps[].content[].text del último paso "model_output".
     *
     * @param  array<mixed>  $data
     */
    private function extractText(array $data): ?string
    {
        if (is_string($data['output_text'] ?? null) && trim($data['output_text']) !== '') {
            return trim($data['output_text']);
        }

        $steps = is_array($data['steps'] ?? null) ? $data['steps'] : [];

        foreach (array_reverse($steps) as $step) {
            if (! is_array($step) || ($step['type'] ?? 'model_output') !== 'model_output') {
                continue;
            }

            $text = '';

            foreach (is_array($step['content'] ?? null) ? $step['content'] : [] as $part) {
                if (is_array($part) && is_string($part['text'] ?? null)) {
                    $text .= $part['text'];
                }
            }

            if (trim($text) !== '') {
                return trim($text);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<mixed>
     *
     * @throws AiProviderException
     */
    private function post(string $path, array $payload, bool $document = false): array
    {
        if (! $this->isConfigured()) {
            throw AiProviderException::notConfigured('Gemini', 'la clave');
        }

        try {
            $client = $this->client();

            if ($document) {
                $client->withoutRedirecting()
                    ->setHandler(new CurlHandler(['handle_factory' => new DocumentCurlFactory]));
            }

            $response = $client->post($path, $payload);
        } catch (ConnectionException $e) {
            throw AiProviderException::fromConnectionFailure('Gemini', $e);
        } catch (Throwable $e) {
            throw AiProviderException::unexpected('Gemini', $e);
        }

        if ($document ? ! $response->successful() : $response->failed()) {
            throw $this->httpFailure($response->status());
        }

        $data = $response->json();

        return is_array($data) ? $data : [];
    }

    private function httpFailure(int $status): AiProviderException
    {
        return match ($status) {
            401, 403 => AiProviderException::auth('Gemini', $status),
            429 => AiProviderException::rateLimit('Gemini', $status),
            default => AiProviderException::http('Gemini', $status),
        };
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->string('url'), '/'))
            ->acceptJson()
            ->withHeaders([
                // La clave va solo en la cabecera, nunca en la URL ni en el query string.
                'x-goog-api-key' => $this->string('api_key'),
                'Api-Revision' => $this->string('api_revision'),
            ])
            ->connectTimeout($this->int('connect_timeout', 5))
            ->timeout($this->int('timeout', 30));
    }

    private function dimensions(): int
    {
        return $this->int('embed_dimensions', 768);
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
}
