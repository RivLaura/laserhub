<?php

namespace Tests\Support;

use App\Services\Ai\Contracts\AiProvider;
use Throwable;

/**
 * Proveedor de IA falso para pruebas: no hace llamadas HTTP.
 * Se registra con app(AiManager::class)->extend($name, fn () => $fake).
 */
class FakeAiProvider implements AiProvider
{
    /** @var array<int, array{system: string, messages: array<int, array{role: string, content: string}>}> */
    public array $chatCalls = [];

    /** @var array<int, array{text: string, title: ?string, type: string}> */
    public array $embedCalls = [];

    /**
     * @param  string|Throwable  $chatResponse  Texto a devolver o excepción a lanzar en chat().
     * @param  array<int, float>  $embedding  Vector fijo que devuelven embedQuery() y embedDocument().
     * @param  Throwable|null  $embedFailure  Excepción que lanzan embedQuery() y embedDocument().
     */
    public function __construct(
        private string $name = 'fake',
        private bool $configured = true,
        private string|Throwable $chatResponse = 'Respuesta de prueba',
        private array $embedding = [1.0, 0.0, 0.0],
        private string $embeddingModel = 'fake-embed',
        private float $threshold = 0.6,
        private ?Throwable $embedFailure = null,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function embeddingModel(): string
    {
        return $this->embeddingModel;
    }

    public function embeddingKey(): string
    {
        return $this->name.':'.$this->embeddingModel.':'.count($this->embedding);
    }

    public function similarityThreshold(): float
    {
        return $this->threshold;
    }

    public function embedQuery(string $text): array
    {
        $this->embedCalls[] = ['text' => $text, 'title' => null, 'type' => 'query'];

        if ($this->embedFailure !== null) {
            throw $this->embedFailure;
        }

        return $this->embedding;
    }

    public function embedDocument(string $text, ?string $title = null): array
    {
        $this->embedCalls[] = ['text' => $text, 'title' => $title, 'type' => 'document'];

        if ($this->embedFailure !== null) {
            throw $this->embedFailure;
        }

        return $this->embedding;
    }

    public function chat(string $system, array $messages): string
    {
        $this->chatCalls[] = ['system' => $system, 'messages' => $messages];

        if ($this->chatResponse instanceof Throwable) {
            throw $this->chatResponse;
        }

        return $this->chatResponse;
    }

    public function health(): array
    {
        return [
            'reachable' => $this->configured,
            'detail' => $this->configured ? 'Proveedor de prueba disponible.' : 'Proveedor de prueba sin configurar.',
        ];
    }
}
