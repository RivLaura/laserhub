<?php

namespace App\Services\Ai\Calibration;

use App\Models\Experience;
use App\Services\Ai\EvidenceStatus;
use App\Services\Ai\Knowledge\PublishableExperiences;
use App\Services\Ai\Retrieval\HybridRetriever;
use App\Services\Ai\Retrieval\StructuredRetriever;
use App\Services\Ai\TopicGuard;

/**
 * Diagnóstico de una consulta para calibrar (SCRUM-203, comando ai:probe): qué detecta,
 * qué recupera la búsqueda híbrida (siempre activa acá, sin tocar la config), con qué
 * similitud, qué decide el evaluador y el estado final. No llama al chat.
 *
 * @phpstan-type ProbeRow array{experience_id: int, title: string, origin: string, similarity: ?float, above_threshold: ?bool, relevance: string, reason: string}
 * @phpstan-type ProbeReport array{question: string, topic: string, detection: array{materials: array<string, list<string>>, technologies: list<string>, work_types: list<string>}, vector: array{available: bool, provider: ?string, model: ?string, threshold: ?float}, rows: list<ProbeRow>, discarded: list<ProbeRow>, status: string, evidence: ?string, primary_reason: ?string}
 */
class RetrievalProbe
{
    /** Cuántas experiencias descartadas (las más parecidas por vector) se muestran. */
    public const DISCARDED_LIMIT = 5;

    public function __construct(
        private readonly StructuredRetriever $structured,
        private readonly TopicGuard $topicGuard,
        private readonly PublishableExperiences $publishable,
    ) {}

    /**
     * @return ProbeReport
     */
    public function probe(string $question, ?string $provider = null): array
    {
        $hybrid = app(HybridRetriever::class)->with(vector: true, provider: $provider);
        $status = app()->make(EvidenceStatus::class, ['retriever' => $hybrid]);
        $detection = $this->structured->detect($question);

        $similarities = $hybrid->similarities($question);
        $scores = $similarities['scores'] ?? [];
        $threshold = $similarities['threshold'] ?? null;
        $assessment = $status->assess($question);

        $rows = [];
        $listed = [];

        foreach ($assessment['evaluation']['hits'] as $hit) {
            $rows[] = $this->row($hit, 'hit '.$hit['relevance'], $hit['relevance_reason'], $scores, $threshold);
            $listed[(int) $hit['experience']->id] = true;
        }

        foreach ($assessment['evaluation']['related'] as $item) {
            $rows[] = $this->row($item, 'related', $item['relevance_reason'], $scores, $threshold);
            $listed[(int) $item['experience']->id] = true;
        }

        $discarded = [];
        $titles = $this->titles(array_keys($scores));

        foreach ($scores as $experienceId => $similarity) {
            if (isset($listed[$experienceId]) || count($discarded) >= self::DISCARDED_LIMIT) {
                continue;
            }

            $above = $threshold !== null && $similarity >= $threshold;
            $discarded[] = [
                'experience_id' => $experienceId,
                'title' => $titles[$experienceId] ?? '',
                'origin' => HybridRetriever::ORIGIN_VECTOR,
                'similarity' => round($similarity, 4),
                'above_threshold' => $above,
                'relevance' => 'descartado',
                'reason' => $above ? 'fuera del límite de resultados' : 'bajo el umbral',
            ];
        }

        return [
            'question' => $question,
            'topic' => $this->topicGuard->check($question)['topic'],
            'detection' => [
                'materials' => $detection['materials'],
                'technologies' => $detection['technologies'],
                'work_types' => $detection['work_types'],
            ],
            'vector' => [
                'available' => $similarities !== null,
                'provider' => $similarities['provider'] ?? null,
                'model' => $similarities['model'] ?? null,
                'threshold' => $threshold,
            ],
            'rows' => $rows,
            'discarded' => $discarded,
            'status' => $assessment['classification']['status'],
            'evidence' => $assessment['classification']['evidence'],
            'primary_reason' => $assessment['classification']['primary_reason'],
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<int, float>  $scores
     * @return ProbeRow
     */
    private function row(array $item, string $relevance, string $reason, array $scores, ?float $threshold): array
    {
        /** @var Experience $experience */
        $experience = $item['experience'];
        $id = (int) $experience->id;
        $similarity = $scores[$id] ?? null;
        $origin = $item['origin'] ?? HybridRetriever::ORIGIN_STRUCTURED;

        return [
            'experience_id' => $id,
            'title' => (string) $item['revision']->title,
            'origin' => is_string($origin) ? $origin : HybridRetriever::ORIGIN_STRUCTURED,
            'similarity' => $similarity !== null ? round($similarity, 4) : null,
            'above_threshold' => $similarity !== null && $threshold !== null ? $similarity >= $threshold : null,
            'relevance' => $relevance,
            'reason' => $reason,
        ];
    }

    /**
     * @param  list<int>  $experienceIds
     * @return array<int, string>
     */
    private function titles(array $experienceIds): array
    {
        if ($experienceIds === []) {
            return [];
        }

        $titles = [];

        foreach ($this->publishable->query()->whereIn('experiences.id', $experienceIds)->get() as $experience) {
            $revision = $this->publishable->revisionFor($experience);

            if ($revision !== null) {
                $titles[(int) $experience->id] = (string) $revision->title;
            }
        }

        return $titles;
    }
}
