<?php

namespace App\Services\Ai;

use App\Models\Experience;
use App\Models\ExperienceEmbedding;
use App\Models\ExperienceRevision;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\Knowledge\PublishableExperiences;
use App\Services\Ai\Knowledge\RevisionTechnicalText;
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
 * - content_hash (sha256 del texto) evita volver a llamar al proveedor si nada cambió.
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
        ExperienceEmbedding::query()
            ->whereIn('experience_revision_id', $experience->revisions()->select('id'))
            ->delete();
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
        $current = [];
        $chunk = max(1, (int) config('ai.embeddings.chunk_size', 50));

        $this->publishable->query()->chunkById($chunk, function (Collection $experiences) use ($force, &$report, &$current): void {
            foreach ($experiences as $experience) {
                /** @var Experience $experience */
                $revisionId = $this->indexInto($experience, $force, $report);

                if ($revisionId !== null) {
                    $report['experiences']++;
                    $current[] = $revisionId;
                }
            }
        }, 'experiences.id', 'id');

        // Experiencias que ya no son publicables (rechazadas, eliminadas, con una
        // revisión nueva sin aprobar…): salen del índice.
        $report['removed'] = ExperienceEmbedding::query()
            ->when($current !== [], fn ($query) => $query->whereNotIn('experience_revision_id', $current))
            ->delete();

        return $report;
    }

    /**
     * ¿Hay algún embedding de ese proveedor + modelo?
     */
    public function hasIndex(string $provider, string $model): bool
    {
        return ExperienceEmbedding::query()->where(['provider' => $provider, 'model' => $model])->exists();
    }

    /**
     * Revisiones indexadas con ese proveedor + modelo (una por experiencia, porque se
     * borran las de revisiones anteriores).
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
        ExperienceEmbedding::query()
            ->where(['provider' => $provider, 'model' => $model])
            ->select(['id', 'experience_revision_id', 'vector'])
            ->toBase()
            ->lazyById(100)
            ->each(function (object $row) use ($queryVector, $dimensions, $threshold, &$scores): void {
                $decoded = is_string($row->vector ?? null) ? json_decode($row->vector, true) : null;
                $vector = is_array($decoded) ? array_values($decoded) : [];

                if (count($vector) !== $dimensions) {
                    return;
                }

                $similarity = $this->cosineSimilarity($queryVector, $vector);

                if ($similarity >= $threshold) {
                    $scores[(int) $row->experience_revision_id] = $similarity;
                }
            });

        if ($scores === []) {
            return [];
        }

        arsort($scores);

        $experienceIds = ExperienceRevision::query()->whereIn('id', array_keys($scores))->pluck('experience_id');
        $byRevision = $this->publishable->query()
            ->whereIn('experiences.id', $experienceIds)
            ->get()
            ->filter(fn (Experience $experience): bool => $experience->latestRevision !== null)
            ->keyBy(fn (Experience $experience): int => (int) $experience->latestRevision?->id);

        $hits = [];

        foreach ($scores as $revisionId => $similarity) {
            $experience = $byRevision->get($revisionId);
            $revision = $experience?->latestRevision;

            if ($experience === null || $revision === null) {
                continue;
            }

            $hits[] = ['experience' => $experience, 'revision' => $revision, 'similarity' => $similarity];

            if ($limit !== null && count($hits) >= $limit) {
                break;
            }
        }

        return $hits;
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
     * publicable, o null si no es publicable (y entonces la saca del índice).
     *
     * @param  SyncReport  $report
     */
    private function indexInto(Experience $experience, bool $force, array &$report): ?int
    {
        $revision = $this->publishable->revisionFor($experience);

        if ($revision === null) {
            $this->forget($experience);

            return null;
        }

        $text = $this->technicalText->technical($revision);
        $hash = hash('sha256', $text);

        foreach ($this->ai->embeddingProviders() as $provider) {
            $name = $provider->name();
            $model = $provider->embeddingModel();
            $report['providers'][$name] ??= ['model' => $model, 'written' => 0, 'skipped' => 0, 'failed' => 0];

            $current = ! $force && ExperienceEmbedding::query()
                ->where(['experience_revision_id' => $revision->id, 'provider' => $name, 'model' => $model, 'content_hash' => $hash])
                ->exists();

            if ($current) {
                $report['providers'][$name]['skipped']++;

                continue;
            }

            try {
                $embedding = $this->ai->embedDocument($text, (string) $revision->title, [$name]);
            } catch (AiProviderException $e) {
                // Sin el texto: solo el proveedor y el motivo.
                Log::warning('No se pudo generar el embedding de una experiencia', [
                    'experience_id' => $experience->id,
                    'provider' => $name,
                    'reason' => $e->reason,
                ]);
                $report['providers'][$name]['failed']++;

                continue;
            }

            ExperienceEmbedding::query()->updateOrCreate(
                ['experience_revision_id' => $revision->id, 'provider' => $embedding['provider'], 'model' => $embedding['model']],
                [
                    'dimensions' => count($embedding['vector']),
                    'vector' => $embedding['vector'],
                    'content_hash' => $hash,
                    'metadata' => ['experience_id' => (int) $experience->id, 'version_number' => (int) $revision->version_number],
                ],
            );

            $report['providers'][$name]['written']++;
            $report['written']++;
        }

        // Las revisiones anteriores de la misma experiencia ya no se usan.
        ExperienceEmbedding::query()
            ->whereIn('experience_revision_id', $experience->revisions()->where('id', '!=', $revision->id)->select('id'))
            ->delete();

        return (int) $revision->id;
    }

    /**
     * @return SyncReport
     */
    private function emptyReport(): array
    {
        return ['experiences' => 0, 'written' => 0, 'removed' => 0, 'providers' => []];
    }
}
