<?php

namespace App\Services\Ai;

use App\Models\Experience;
use App\Models\ExperienceEmbedding;
use App\Models\ExperienceRevision;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\Knowledge\PublishableExperiences;
use App\Services\Ai\Knowledge\RevisionTechnicalText;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Índice de embeddings de las experiencias publicables (SCRUM-192). Guía:
 * docs/ai/embeddings.md.
 *
 * - Se indexa solo la revisión vigente publicable (PublishableExperiences), con el texto
 *   de RevisionTechnicalText::technical(): el mismo que ve el modelo, sin datos del autor.
 * - Un embedding por revisión + proveedor + modelo: cada modelo tiene su propio índice,
 *   porque los vectores de modelos distintos no son comparables (docs/ai/contingencia.md).
 * - content_hash (identidad del documento preparado) evita volver a llamar al proveedor si nada cambió.
 * - Al indexar una revisión nueva se borran los embeddings de las anteriores, y las
 *   pasadas completas borran los de experiencias que dejaron de ser publicables.
 * - search() calcula la similitud coseno en PHP (MySQL no la ofrece).
 *
 * El RAG usa search() a través de HybridRetriever solo con AI_VECTOR_RETRIEVAL (SCRUM-203,
 * apagada por defecto). La sincronización al moderar la hace ExperienceEmbeddingObserver
 * (SCRUM-193).
 *
 * @phpstan-type ProviderReport array{model: string, written: int, skipped: int, failed: int}
 * @phpstan-type SyncReport array{experiences: int, written: int, removed: int, providers: array<string, ProviderReport>}
 * @phpstan-type ExperienceReport array{publishable: bool, written: int, providers: array<string, ProviderReport>}
 * @phpstan-type SearchHit array{experience: Experience, revision: ExperienceRevision, similarity: float}
 */
class EmbeddingService
{
    public function __construct(
        private readonly AiManager $ai,
        private readonly PublishableExperiences $publishable,
        private readonly RevisionTechnicalText $technicalText,
        private readonly PrivacySanitizer $sanitizer,
    ) {}

    /**
     * Indexa la revisión vigente publicable de la experiencia con cada proveedor
     * configurado. Si no es publicable, la saca del índice. Devuelve la cantidad de
     * embeddings escritos (los que ya estaban al día no cuentan).
     */
    public function index(Experience $experience, bool $force = false): int
    {
        return $this->indexWithReport($experience, $force)['written'];
    }

    /**
     * Como index(), pero con el detalle por proveedor y si la experiencia es publicable.
     * Lo usa IndexExperienceEmbedding (SCRUM-193) para reintentar si fallaron todos.
     *
     * @return ExperienceReport
     */
    public function indexWithReport(Experience $experience, bool $force = false): array
    {
        $report = $this->emptyReport();

        $revisionId = $this->indexInto($experience, $force, $report);

        return ['publishable' => $revisionId !== null, 'written' => $report['written'], 'providers' => $report['providers']];
    }

    /**
     * Borra los embeddings de una revisión. Lo usa la limpieza previa al borrado de una
     * revisión (SCRUM-193): la FK es restrictOnDelete.
     */
    public function forgetRevision(ExperienceRevision $revision): void
    {
        ExperienceEmbedding::query()->where('experience_revision_id', $revision->id)->delete();
    }

    /**
     * Borra los embeddings de todas las revisiones de la experiencia.
     */
    public function forget(Experience $experience): void
    {
        $this->removeOldEmbeddings($experience, null);
    }

    public function forgetIfNotPublishable(Experience $experience): void
    {
        $this->reconcileStoredEmbeddings($experience, onlyUnpublishable: true);
    }

    /**
     * Indexa las publicables que faltan o cambiaron y limpia las que ya no son
     * publicables. Devuelve la cantidad de embeddings escritos.
     */
    public function indexMissing(): int
    {
        return $this->sync(false)['written'];
    }

    /**
     * Como indexMissing(), pero vuelve a vectorizar todo.
     */
    public function regenerateAll(): int
    {
        return $this->sync(true)['written'];
    }

    /**
     * Pasada completa con el detalle por proveedor (lo usan los comandos
     * ai:embeddings:generate y ai:embeddings:regenerate).
     *
     * @return SyncReport
     */
    public function sync(bool $force = false): array
    {
        $report = $this->emptyReport();
        $chunk = max(1, (int) config('ai.embeddings.chunk_size', 50));

        $this->publishable->query()->chunkById($chunk, function (Collection $experiences) use ($force, &$report): void {
            foreach ($experiences as $experience) {
                /** @var Experience $experience */
                $revisionId = $this->indexInto($experience, $force, $report);

                if ($revisionId !== null) {
                    $report['experiences']++;
                }
            }
        }, 'experiences.id', 'id');

        Experience::withTrashed()->whereHas('revisions.embeddings')
            ->chunkById($chunk, function (Collection $experiences) use (&$report): void {
                foreach ($experiences as $experience) {
                    $report['removed'] += $this->reconcileStoredEmbeddings($experience);
                }
            });

        return $report;
    }

    /**
     * ¿Hay algún embedding vigente de ese proveedor + modelo?
     */
    public function hasIndex(string $provider, string $model): bool
    {
        $found = false;

        $this->embeddingRows($provider, $model)->chunkById(100, function (Collection $rows) use (&$found): bool {
            $byRevision = $this->publishableByRevision($rows->pluck('experience_revision_id')->all());

            foreach ($rows as $row) {
                $revision = $byRevision->get((int) $row->experience_revision_id)?->latestRevision;

                if ($revision !== null && $this->vectorFromRow($row) !== [] && $this->matchesDocument($revision, $row->content_hash)) {
                    $found = true;

                    return false;
                }
            }

            return true;
        });

        return $found;
    }

    /**
     * Filas almacenadas del proveedor y modelo, incluidas las pendientes de actualización.
     */
    public function indexedCount(string $provider, string $model): int
    {
        return ExperienceEmbedding::query()->where(['provider' => $provider, 'model' => $model])->count();
    }

    /**
     * Revisiones más parecidas al vector de la consulta, de mayor a menor similitud.
     *
     * - Solo compara con embeddings del mismo proveedor + modelo.
     * - Ignora, sin error, los vectores vacíos o de otra dimensión.
     * - Doble control: solo revisiones que siguen siendo la vigente publicable.
     *
     * @param  array<int, float|int>  $queryVector
     * @return list<SearchHit>
     */
    public function search(string $provider, string $model, array $queryVector, float $threshold, ?int $limit = null): array
    {
        $queryVector = array_values($queryVector);
        $dimensions = count($queryVector);

        if ($dimensions === 0) {
            return [];
        }

        $scores = [];

        // Filas crudas (sin hidratar modelos): el vector llega como JSON y se decodifica acá,
        // así un valor corrupto se ignora en lugar de romper la búsqueda.
        $this->embeddingRows($provider, $model)
            ->lazyById(100)
            ->each(function (object $row) use ($queryVector, $dimensions, $threshold, &$scores): void {
                $vector = $this->vectorFromRow($row);

                if (count($vector) !== $dimensions) {
                    return;
                }

                $similarity = $this->cosineSimilarity($queryVector, $vector);

                if ($similarity >= $threshold) {
                    $scores[(int) $row->experience_revision_id] = ['similarity' => $similarity, 'hash' => $row->content_hash];
                }
            });

        if ($scores === []) {
            return [];
        }

        uasort($scores, fn (array $a, array $b): int => $b['similarity'] <=> $a['similarity']);

        $byRevision = $this->publishableByRevision(array_keys($scores));

        $hits = [];

        foreach ($scores as $revisionId => $score) {
            $experience = $byRevision->get($revisionId);
            $revision = $experience?->latestRevision;

            if ($experience === null || $revision === null || ! $this->matchesDocument($revision, $score['hash'])) {
                continue;
            }

            $hits[] = ['experience' => $experience, 'revision' => $revision, 'similarity' => $score['similarity']];

            if ($limit !== null && count($hits) >= $limit) {
                break;
            }
        }

        return $hits;
    }

    private function embeddingRows(string $provider, string $model): Builder
    {
        return ExperienceEmbedding::query()
            ->where(['provider' => $provider, 'model' => $model])
            ->select(['id', 'experience_revision_id', 'dimensions', 'vector', 'content_hash'])
            ->toBase();
    }

    /**
     * @param  array<int, int>  $revisionIds
     * @return Collection<int, Experience>
     */
    private function publishableByRevision(array $revisionIds): Collection
    {
        $experienceIds = ExperienceRevision::query()->whereIn('id', $revisionIds)->pluck('experience_id');

        return $this->publishable->query()
            ->whereIn('experiences.id', $experienceIds)
            ->get()
            ->filter(fn (Experience $experience): bool => $experience->latestRevision !== null)
            ->keyBy(fn (Experience $experience): int => (int) $experience->latestRevision?->id);
    }

    /**
     * @return list<float|int>
     */
    private function vectorFromRow(object $row): array
    {
        if (! isset($row->vector, $row->dimensions) || ! is_string($row->vector)) {
            return [];
        }

        $vector = json_decode($row->vector, true);

        if (! is_array($vector) || ! array_is_list($vector) || count($vector) !== (int) $row->dimensions) {
            return [];
        }

        foreach ($vector as $value) {
            if ((! is_float($value) && ! is_int($value)) || ! is_finite($value)) {
                return [];
            }
        }

        return $vector;
    }

    private function matchesDocument(ExperienceRevision $revision, string $hash): bool
    {
        return ($this->prepareDocument($revision)['hash'] ?? null) === $hash;
    }

    /**
     * @return array{text: string, title: ?string, hash: string}|null
     */
    private function prepareDocument(ExperienceRevision $revision): ?array
    {
        $fields = $this->technicalText->contextFields($revision);
        $body = array_diff_key($fields, ['title' => true]);
        $usable = array_any($body, function (array $field): bool {
            $values = isset($field['items']) ? array_column($field['items'], 'value') : [$field['value']];

            return array_any($values, fn (string $value): bool => $this->sanitizer->cleanEvidenceField($value) !== null);
        });

        if (! $usable) {
            return null;
        }

        $text = implode("\n", array_map($this->technicalText->fieldLine(...), $fields));

        return $this->ai->prepareEmbeddingDocument($text, (string) $revision->title);
    }

    /**
     * Similitud coseno entre -1 y 1. Devuelve 0.0 si algún vector es nulo, está vacío o
     * tienen distinta dimensión.
     *
     * @param  array<int, float|int>  $a
     * @param  array<int, float|int>  $b
     */
    public function cosineSimilarity(array $a, array $b): float
    {
        $a = array_values($a);
        $b = array_values($b);

        if ($a === [] || count($a) !== count($b)) {
            return 0.0;
        }

        $dot = $normA = $normB = 0.0;

        foreach ($a as $index => $value) {
            $x = (float) $value;
            $y = (float) $b[$index];
            $dot += $x * $y;
            $normA += $x * $x;
            $normB += $y * $y;
        }

        return $normA > 0.0 && $normB > 0.0 ? $dot / (sqrt($normA) * sqrt($normB)) : 0.0;
    }

    /**
     * Indexa una experiencia y suma al reporte. Devuelve el id de la revisión vigente
     * publicable, o null si dejó de ser publicable o cambió durante la indexación.
     *
     * @param  SyncReport  $report
     */
    private function indexInto(Experience $experience, bool $force, array &$report): ?int
    {
        $revision = $this->publishable->revisionFor($experience);

        if ($revision === null) {
            $this->forgetIfNotPublishable($experience);

            return null;
        }

        $document = $this->prepareDocument($revision);

        $pending = $document === null ? [] : $this->generateEmbeddings($experience, $revision, $document, $force, $report);

        $hash = $document['hash'] ?? null;

        return $experience->getConnection()->transaction(function () use ($experience, $revision, $hash, $pending, &$report): ?int {
            // Mismo primer lock que la publicación de revisiones.
            $fresh = Experience::withTrashed()->lockForUpdate()->find($experience->id);
            $current = $fresh === null ? null : $this->publishable->revisionFor($fresh);

            if ($fresh === null || $current === null || $current->id !== $revision->id
                || ($this->prepareDocument($current)['hash'] ?? null) !== $hash) {
                return null;
            }

            foreach ($pending as $name => $embedding) {
                ExperienceEmbedding::query()->updateOrCreate(
                    ['experience_revision_id' => $current->id, 'provider' => $embedding['provider'], 'model' => $embedding['model']],
                    [
                        'dimensions' => count($embedding['vector']),
                        'vector' => $embedding['vector'],
                        'content_hash' => $hash,
                        'metadata' => ['experience_id' => (int) $fresh->id, 'version_number' => (int) $current->version_number],
                    ],
                );

                $report['providers'][$name]['written']++;
                $report['written']++;
            }

            $this->removeOldEmbeddings($fresh, (int) $current->id);

            return (int) $current->id;
        });
    }

    private function reconcileStoredEmbeddings(Experience $experience, bool $onlyUnpublishable = false): int
    {
        return $experience->getConnection()->transaction(function () use ($experience, $onlyUnpublishable): int {
            $fresh = Experience::withTrashed()->lockForUpdate()->find($experience->id);

            if ($fresh === null) {
                return 0;
            }

            $current = $this->publishable->revisionFor($fresh);

            if ($onlyUnpublishable && $current !== null) {
                return 0;
            }

            return $this->removeOldEmbeddings($fresh, $current === null ? null : (int) $current->id);
        });
    }

    private function removeOldEmbeddings(Experience $experience, ?int $keepRevisionId): int
    {
        $revisions = $experience->revisions()->select('id');

        if ($keepRevisionId !== null) {
            $revisions->where('id', '!=', $keepRevisionId);
        }

        return ExperienceEmbedding::query()->whereIn('experience_revision_id', $revisions)->delete();
    }

    /**
     * @param  array{text: string, title: ?string, hash: string}  $document
     * @param  SyncReport  $report
     * @return array<string, array{provider: string, model: string, vector: array<int, float>}>
     */
    private function generateEmbeddings(Experience $experience, ExperienceRevision $revision, array $document, bool $force, array &$report): array
    {
        $pending = [];

        foreach ($this->ai->embeddingProviders() as $provider) {
            $name = $provider->name();
            $model = $provider->embeddingModel();
            $report['providers'][$name] ??= ['model' => $model, 'written' => 0, 'skipped' => 0, 'failed' => 0];

            $stored = $force ? null : $this->embeddingRows($name, $model)
                ->where(['experience_revision_id' => $revision->id, 'content_hash' => $document['hash']])
                ->first();

            if ($stored !== null && $this->vectorFromRow($stored) !== []) {
                $report['providers'][$name]['skipped']++;

                continue;
            }

            try {
                $pending[$name] = $this->ai->embedDocument($document['text'], $document['title'], [$name]);
            } catch (AiProviderException $e) {
                // Sin el texto: solo el proveedor y el motivo.
                Log::warning('No se pudo generar el embedding de una experiencia', [
                    'experience_id' => $experience->id,
                    'provider' => $name,
                    'reason' => $e->reason,
                ]);
                $report['providers'][$name]['failed']++;
            }
        }

        return $pending;
    }

    /**
     * @return SyncReport
     */
    private function emptyReport(): array
    {
        return ['experiences' => 0, 'written' => 0, 'removed' => 0, 'providers' => []];
    }
}
