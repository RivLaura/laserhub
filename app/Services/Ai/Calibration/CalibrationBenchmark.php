<?php

namespace App\Services\Ai\Calibration;

use App\Models\Experience;
use App\Services\Ai\EvidenceStatus;
use App\Services\Ai\Knowledge\PublishableExperiences;
use App\Services\Ai\Retrieval\HybridRetriever;
use App\Services\Ai\TopicGuard;

/**
 * Corre el banco de calibración por TopicGuard y EvidenceStatus, sin llamar al chat
 * (SCRUM-203, comando ai:benchmark). Guía: docs/ai/criterio-de-relevancia.md, "Calibración".
 *
 * - Con $vector, la búsqueda híbrida queda activa para esta corrida (sin tocar la config).
 * - Si el proveedor tiene índice, calcula además la similitud de cada pregunta con TODAS
 *   las experiencias indexadas (también en modo estructurado), para elegir el umbral:
 *   "correctas" son las experiencias de expected_titles; "incorrectas", el resto. Las
 *   preguntas fuera de tema no cuentan: TopicGuard las corta antes de recuperar.
 * - El informe no tiene datos personales: solo preguntas del banco, títulos e ids.
 *
 * @phpstan-import-type BankEntry from CalibrationBank
 *
 * @phpstan-type Evidence array{experience_id: int, revision_id: int, title: string, relevance: string, origin: string, similarity: ?float}
 * @phpstan-type QuestionReport array{question: string, category: string, expected_status: string, obtained_status: string, status_ok: bool, expected_titles: list<string>, evidence: list<Evidence>, related: list<Evidence>, titles_ok: bool, ok: bool, known_gap: bool, note: ?string, max_correct_similarity: ?float, min_correct_similarity: ?float, max_incorrect_similarity: ?float}
 * @phpstan-type SimilaritySummary array{available: bool, provider: ?string, model: ?string, threshold: ?float, min_correct: ?float, max_correct: ?float, max_incorrect: ?float, correct_below_threshold: int, incorrect_above_threshold: int, by_category: array<string, array{min_correct: ?float, max_incorrect: ?float}>}
 * @phpstan-type BenchmarkReport array{provider: string, mode: string, vector_requested: bool, generated_at: string, totals: array{ok: int, total: int}, categories: array<string, array{ok: int, total: int}>, failures: list<array{question: string, category: string, expected_status: string, obtained_status: string, titles_ok: bool, known_gap: bool}>, similarity: SimilaritySummary, questions: list<QuestionReport>}
 */
class CalibrationBenchmark
{
    public const MODE_STRUCTURED = 'estructurada';

    public const MODE_VECTOR = 'vector';

    public function __construct(
        private readonly CalibrationBank $bank,
        private readonly TopicGuard $topicGuard,
        private readonly PublishableExperiences $publishable,
    ) {}

    /**
     * @param  list<BankEntry>|null  $entries  Por defecto, el banco completo.
     * @return BenchmarkReport
     */
    public function run(?string $provider = null, bool $vector = false, ?array $entries = null): array
    {
        $entries ??= $this->bank->load();
        $hybrid = app(HybridRetriever::class)->with(vector: $vector, provider: $provider);
        $status = app()->make(EvidenceStatus::class, ['retriever' => $hybrid]);
        $titles = $this->publishableTitles();

        $questions = [];
        $usedProvider = null;
        $usedModel = null;
        $threshold = null;

        foreach ($entries as $entry) {
            $topic = $this->topicGuard->check($entry['question']);
            $similarities = null;
            $evidence = [];
            $related = [];

            if ($topic['topic'] !== TopicGuard::IN_SCOPE) {
                $obtained = 'out_of_scope';
            } else {
                // Primero las similitudes: assess() reutiliza el mismo vector de la consulta.
                $similarities = $hybrid->similarities($entry['question']);
                $assessment = $status->assess($entry['question']);
                $obtained = $assessment['classification']['status'];
                $scores = $similarities['scores'] ?? [];

                if ($similarities !== null) {
                    $usedProvider ??= $similarities['provider'];
                    $usedModel ??= $similarities['model'];
                    $threshold ??= $similarities['threshold'];
                }

                foreach ($assessment['evaluation']['hits'] as $hit) {
                    $evidence[] = $this->evidence($hit, $scores);
                }

                foreach ($assessment['evaluation']['related'] as $item) {
                    $related[] = $this->evidence($item, $scores);
                }
            }

            $correct = [];
            $incorrect = [];

            foreach ($similarities['scores'] ?? [] as $experienceId => $similarity) {
                if (CalibrationBank::isExpected($titles[$experienceId] ?? '', $entry['expected_titles'])) {
                    $correct[] = $similarity;
                } else {
                    $incorrect[] = $similarity;
                }
            }

            $statusOk = $obtained === $entry['expected_status'];
            $titlesOk = CalibrationBank::titlesMatch($entry['expected_titles'], array_column($evidence, 'title'));

            $questions[] = [
                'question' => $entry['question'],
                'category' => $entry['category'],
                'expected_status' => $entry['expected_status'],
                'obtained_status' => $obtained,
                'status_ok' => $statusOk,
                'expected_titles' => $entry['expected_titles'],
                'evidence' => $evidence,
                'related' => $related,
                'titles_ok' => $titlesOk,
                'ok' => $statusOk && $titlesOk,
                'known_gap' => $entry['known_gap'],
                'note' => $entry['note'],
                'max_correct_similarity' => $correct !== [] ? max($correct) : null,
                'min_correct_similarity' => $correct !== [] ? min($correct) : null,
                'max_incorrect_similarity' => $incorrect !== [] ? max($incorrect) : null,
            ];
        }

        return [
            'provider' => $provider ?? $usedProvider ?? 'ninguno',
            'mode' => $vector ? self::MODE_VECTOR : self::MODE_STRUCTURED,
            'vector_requested' => $vector,
            'generated_at' => now()->toIso8601String(),
            'totals' => [
                'ok' => count(array_filter($questions, fn (array $q): bool => $q['ok'])),
                'total' => count($questions),
            ],
            'categories' => $this->categories($questions),
            'failures' => array_values(array_map(fn (array $q): array => [
                'question' => $q['question'],
                'category' => $q['category'],
                'expected_status' => $q['expected_status'],
                'obtained_status' => $q['obtained_status'],
                'titles_ok' => $q['titles_ok'],
                'known_gap' => $q['known_gap'],
            ], array_filter($questions, fn (array $q): bool => ! $q['ok']))),
            'similarity' => $this->similaritySummary($questions, $usedProvider, $usedModel, $threshold),
            'questions' => $questions,
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<int, float>  $scores
     * @return Evidence
     */
    private function evidence(array $item, array $scores): array
    {
        /** @var Experience $experience */
        $experience = $item['experience'];
        $id = (int) $experience->id;
        $origin = $item['origin'] ?? HybridRetriever::ORIGIN_STRUCTURED;

        return [
            'experience_id' => $id,
            'revision_id' => (int) $item['revision']->id,
            'title' => (string) $item['revision']->title,
            'relevance' => is_string($item['relevance'] ?? null) ? $item['relevance'] : '',
            'origin' => is_string($origin) ? $origin : HybridRetriever::ORIGIN_STRUCTURED,
            'similarity' => isset($scores[$id]) ? round($scores[$id], 4) : null,
        ];
    }

    /**
     * experience_id → título de la revisión vigente publicable.
     *
     * @return array<int, string>
     */
    private function publishableTitles(): array
    {
        $titles = [];

        foreach ($this->publishable->query()->get() as $experience) {
            $revision = $this->publishable->revisionFor($experience);

            if ($revision !== null) {
                $titles[(int) $experience->id] = (string) $revision->title;
            }
        }

        return $titles;
    }

    /**
     * @param  list<QuestionReport>  $questions
     * @return array<string, array{ok: int, total: int}>
     */
    private function categories(array $questions): array
    {
        $categories = [];

        foreach ($questions as $question) {
            $categories[$question['category']] ??= ['ok' => 0, 'total' => 0];
            $categories[$question['category']]['total']++;

            if ($question['ok']) {
                $categories[$question['category']]['ok']++;
            }
        }

        return $categories;
    }

    /**
     * @param  list<QuestionReport>  $questions
     * @return SimilaritySummary
     */
    private function similaritySummary(array $questions, ?string $provider, ?string $model, ?float $threshold): array
    {
        $minCorrect = [];
        $maxCorrect = [];
        $maxIncorrect = [];
        $byCategory = [];
        $correctBelow = 0;
        $incorrectAbove = 0;

        foreach ($questions as $question) {
            $category = $question['category'];

            if ($question['min_correct_similarity'] !== null) {
                $minCorrect[] = $question['min_correct_similarity'];
                $byCategory[$category]['min_correct'][] = $question['min_correct_similarity'];
                $correctBelow += $threshold !== null && $question['min_correct_similarity'] < $threshold ? 1 : 0;
            }

            if ($question['max_correct_similarity'] !== null) {
                $maxCorrect[] = $question['max_correct_similarity'];
            }

            if ($question['max_incorrect_similarity'] !== null) {
                $maxIncorrect[] = $question['max_incorrect_similarity'];
                $byCategory[$category]['max_incorrect'][] = $question['max_incorrect_similarity'];
                $incorrectAbove += $threshold !== null && $question['max_incorrect_similarity'] >= $threshold ? 1 : 0;
            }
        }

        $round = fn (array $values, bool $max): ?float => $values === [] ? null : round($max ? max($values) : min($values), 4);

        return [
            'available' => $provider !== null,
            'provider' => $provider,
            'model' => $model,
            'threshold' => $threshold,
            'min_correct' => $round($minCorrect, false),
            'max_correct' => $round($maxCorrect, true),
            'max_incorrect' => $round($maxIncorrect, true),
            // Preguntas con alguna experiencia correcta bajo el umbral actual, y con alguna
            // incorrecta sobre el umbral actual.
            'correct_below_threshold' => $correctBelow,
            'incorrect_above_threshold' => $incorrectAbove,
            'by_category' => array_map(fn (array $values): array => [
                'min_correct' => $round($values['min_correct'] ?? [], false),
                'max_incorrect' => $round($values['max_incorrect'] ?? [], true),
            ], $byCategory),
        ];
    }
}
