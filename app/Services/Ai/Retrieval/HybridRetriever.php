<?php

namespace App\Services\Ai\Retrieval;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Services\Ai\AiManager;
use App\Services\Ai\Contracts\AiProvider;
use App\Services\Ai\EmbeddingService;
use App\Services\Ai\Exceptions\AiProviderException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Recuperación híbrida (SCRUM-203): los resultados de StructuredRetriever más, si está
 * activa, la búsqueda vectorial en el índice de embeddings (SCRUM-192). Misma firma y
 * mismo formato de resultado que StructuredRetriever::retrieve(). Guía:
 * docs/ai/recuperacion.md, "Búsqueda híbrida".
 *
 * - Apagada (config('ai.retrieval.vector.enabled'), por defecto false): devuelve
 *   exactamente lo de StructuredRetriever, sin campos extra.
 * - Encendida: vectoriza la consulta con AiManager::embedQuery() limitado a los
 *   proveedores que tienen índice, y busca con el umbral (similarity_threshold) y el
 *   modelo de ESE proveedor, hasta ai.retrieval.vector.max_results.
 * - Los resultados vectoriales que no estén ya entre los estructurados se agregan con su
 *   matched calculado con la misma detección y un score = similitud × MATERIAL_SCORE (como
 *   máximo MATERIAL_SCORE, y ante empate van después): nunca superan a un resultado
 *   estructurado con material. Cuando la consulta nombra un material, la búsqueda
 *   estructurada ya trae todas las experiencias de ese material, así que lo vectorial solo
 *   suma otros materiales, que EvidenceEvaluator deja como relacionados.
 * - Se respeta el límite (max_results) sobre la unión.
 * - Encendida, cada resultado trae además 'similarity' (?float: null si el resultado no
 *   salió de la búsqueda vectorial) y 'origin' (structured, vector o both), para ai:probe
 *   y ai:benchmark. No forman parte del contrato de respuesta del asistente.
 * - Respaldo: sin índice, o si falla embedQuery() o la búsqueda, devuelve solo los
 *   estructurados y registra un warning sin la consulta. Nunca lanza por la parte vectorial.
 *
 * EvidenceEvaluator recalcula material, tecnología y tipo de trabajo desde la revisión,
 * así que decide la evidencia igual, venga el resultado de donde venga.
 *
 * @phpstan-type Matched array{materials: list<string>, work_types: list<string>, technologies: list<string>, keywords: list<string>}
 * @phpstan-type HybridResult array{experience: Experience, revision: ExperienceRevision, score: float, matched: Matched, similarity?: ?float, origin?: string}
 * @phpstan-type Similarities array{provider: string, model: string, threshold: float, scores: array<int, float>}
 */
class HybridRetriever
{
    public const ORIGIN_STRUCTURED = 'structured';

    public const ORIGIN_VECTOR = 'vector';

    public const ORIGIN_BOTH = 'both';

    private ?bool $vectorOverride = null;

    private ?string $providerOverride = null;

    /**
     * Último vector de consulta (una sola entrada), para no vectorizar dos veces la misma
     * consulta cuando ai:probe o ai:benchmark piden similarities() y retrieve() seguidos.
     *
     * @var array{key: string, embedding: array{vector: array<int, float>, provider: string, model: string}}|null
     */
    private ?array $lastEmbedding = null;

    public function __construct(
        private readonly StructuredRetriever $structured,
        private readonly EmbeddingService $embeddings,
        private readonly AiManager $ai,
    ) {}

    /**
     * Copia con la búsqueda vectorial forzada (encendida o apagada) y, opcionalmente,
     * limitada al índice de un proveedor. La usan ai:probe y ai:benchmark.
     */
    public function with(?bool $vector = null, ?string $provider = null): static
    {
        $clone = clone $this;
        $clone->vectorOverride = $vector;
        $clone->providerOverride = $provider !== null && $provider !== '' ? $provider : null;
        $clone->lastEmbedding = null;

        return $clone;
    }

    public function vectorEnabled(): bool
    {
        return $this->vectorOverride ?? (bool) config('ai.retrieval.vector.enabled', false);
    }

    /**
     * @return list<HybridResult>
     */
    public function retrieve(string $question, ?int $limit = null): array
    {
        $limit ??= $this->maxResults();
        $structured = $this->structured->retrieve($question, $limit);

        if (! $this->vectorEnabled() || $limit <= 0) {
            return $structured;
        }

        $vector = $this->vectorHits($question);

        /** @var array<int, float> $similarity experience_id → similitud */
        $similarity = [];

        foreach ($vector as $hit) {
            $similarity[(int) $hit['experience']->id] = $hit['similarity'];
        }

        /** @var list<HybridResult> $results */
        $results = [];
        $present = [];

        foreach ($structured as $result) {
            $id = (int) $result['experience']->id;
            $present[$id] = true;
            $results[] = [
                ...$result,
                'similarity' => $similarity[$id] ?? null,
                'origin' => isset($similarity[$id]) ? self::ORIGIN_BOTH : self::ORIGIN_STRUCTURED,
            ];
        }

        $detection = $vector !== [] ? $this->structured->detect($question) : null;

        foreach ($vector as $hit) {
            $id = (int) $hit['experience']->id;

            if (isset($present[$id])) {
                continue;
            }

            $present[$id] = true;
            $results[] = [
                'experience' => $hit['experience'],
                'revision' => $hit['revision'],
                'score' => $this->vectorScore($hit['similarity']),
                'matched' => $this->structured->scoreRevision($hit['revision'], $detection)['matched'],
                'similarity' => $hit['similarity'],
                'origin' => self::ORIGIN_VECTOR,
            ];
        }

        // Por puntaje; ante empate, los estructurados primero y después por experience_id.
        usort($results, fn (array $a, array $b): int => [
            $b['score'],
            ($a['origin'] ?? null) === self::ORIGIN_VECTOR ? 1 : 0,
            $a['experience']->id,
        ] <=> [
            $a['score'],
            ($b['origin'] ?? null) === self::ORIGIN_VECTOR ? 1 : 0,
            $b['experience']->id,
        ]);

        return array_slice($results, 0, $limit);
    }

    /**
     * Similitud de la consulta con TODAS las experiencias indexadas del proveedor que
     * vectorizó, sin umbral (diagnóstico para ai:probe y ai:benchmark). null si no hay
     * índice o si falla la vectorización. Nunca lanza.
     *
     * @return Similarities|null
     */
    public function similarities(string $question): ?array
    {
        $embedding = $this->embedding($question);

        if ($embedding === null) {
            return null;
        }

        try {
            $hits = $this->embeddings->search($embedding['provider'], $embedding['model'], $embedding['vector'], -1.0);
        } catch (Throwable $e) {
            $this->warn('No se pudo buscar en el índice de embeddings', ['provider' => $embedding['provider'], 'exception' => $e::class]);

            return null;
        }

        $scores = [];

        foreach ($hits as $hit) {
            $scores[(int) $hit['experience']->id] = $hit['similarity'];
        }

        return [
            'provider' => $embedding['provider'],
            'model' => $embedding['model'],
            'threshold' => $embedding['threshold'],
            'scores' => $scores,
        ];
    }

    /**
     * Proveedores configurados que tienen índice con su modelo de embeddings actual (si
     * se forzó un proveedor, solo ese).
     *
     * @return list<AiProvider>
     */
    public function indexedProviders(): array
    {
        $indexed = [];

        foreach ($this->ai->embeddingProviders() as $provider) {
            if ($this->providerOverride !== null && $provider->name() !== $this->providerOverride) {
                continue;
            }

            if ($this->embeddings->hasIndex($provider->name(), $provider->embeddingModel())) {
                $indexed[] = $provider;
            }
        }

        return $indexed;
    }

    /**
     * Resultados de la búsqueda vectorial sobre el umbral del proveedor que vectorizó.
     * Lista vacía si no hay índice o si algo falla.
     *
     * @return list<array{experience: Experience, revision: ExperienceRevision, similarity: float}>
     */
    private function vectorHits(string $question): array
    {
        $embedding = $this->embedding($question);

        if ($embedding === null) {
            return [];
        }

        try {
            return $this->embeddings->search(
                $embedding['provider'],
                $embedding['model'],
                $embedding['vector'],
                $embedding['threshold'],
                $this->vectorMaxResults(),
            );
        } catch (Throwable $e) {
            $this->warn('No se pudo buscar en el índice de embeddings', ['provider' => $embedding['provider'], 'exception' => $e::class]);

            return [];
        }
    }

    /**
     * Vector de la consulta con el primer proveedor con índice que responda, con el umbral
     * de ese proveedor. null (con un warning sin la consulta) si no hay índice o si falla.
     *
     * @return array{vector: array<int, float>, provider: string, model: string, threshold: float}|null
     */
    private function embedding(string $question): ?array
    {
        try {
            $providers = $this->indexedProviders();
        } catch (Throwable $e) {
            $this->warn('No se pudo consultar el índice de embeddings', ['exception' => $e::class]);

            return null;
        }

        if ($providers === []) {
            $this->warn('Búsqueda vectorial sin índice: se usa solo la recuperación estructurada', [
                'provider' => $this->providerOverride,
            ]);

            return null;
        }

        $names = array_map(fn (AiProvider $provider): string => $provider->name(), $providers);
        $key = hash('sha256', implode(',', $names)."\n".$question);

        if ($this->lastEmbedding !== null && $this->lastEmbedding['key'] === $key) {
            $embedding = $this->lastEmbedding['embedding'];
        } else {
            try {
                $result = $this->ai->embedQuery($question, $names);
            } catch (AiProviderException $e) {
                $this->warn('No se pudo vectorizar la consulta: se usa solo la recuperación estructurada', [
                    'providers' => $names,
                    'reason' => $e->reason,
                ]);

                return null;
            } catch (Throwable $e) {
                $this->warn('No se pudo vectorizar la consulta: se usa solo la recuperación estructurada', [
                    'providers' => $names,
                    'exception' => $e::class,
                ]);

                return null;
            }

            $embedding = ['vector' => $result['vector'], 'provider' => $result['provider'], 'model' => $result['model']];
            $this->lastEmbedding = ['key' => $key, 'embedding' => $embedding];
        }

        $threshold = null;

        foreach ($providers as $provider) {
            if ($provider->name() === $embedding['provider']) {
                $threshold = $provider->similarityThreshold();
            }
        }

        if ($threshold === null) {
            return null;
        }

        return [...$embedding, 'threshold' => $threshold];
    }

    private function vectorScore(float $similarity): float
    {
        return round(max(0.0, min(1.0, $similarity)) * StructuredRetriever::MATERIAL_SCORE, 4);
    }

    /**
     * Nunca la consulta: solo proveedores, motivo o clase de la excepción.
     *
     * @param  array<string, mixed>  $context
     */
    private function warn(string $message, array $context): void
    {
        try {
            Log::warning($message, $context);
        } catch (Throwable) {
            // Un log que falla no puede romper la recuperación.
        }
    }

    private function maxResults(): int
    {
        $max = config('ai.retrieval.max_results', 5);

        return is_numeric($max) ? (int) $max : 5;
    }

    private function vectorMaxResults(): int
    {
        $max = config('ai.retrieval.vector.max_results', 5);

        return is_numeric($max) ? max(1, (int) $max) : 5;
    }
}
