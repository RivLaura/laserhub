<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Services\Ai\Knowledge\PublishableExperiences;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ListApprovedExperiences
{
    public function __construct(
        private readonly PublishableExperiences $publishableExperiences,
    ) {}

    /**
     * La equivalencia de acentos depende de la semántica LIKE y la colación del motor.
     *
     * @return Builder<Experience>
     */
    public function execute(
        ?string $title = null,
        ?int $materialId = null,
        ?int $workTypeId = null,
    ): Builder {
        $title = trim($title ?? '');
        $pattern = $title === '' ? null : '%'.strtr($title, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        /** @param Builder<ExperienceRevision> $revision */
        $matchesFilters = static function (Builder $revision) use ($pattern, $materialId, $workTypeId): void {
            if ($pattern !== null) {
                $revision->whereRaw("experience_revisions.title LIKE ? ESCAPE '!'", [$pattern]);
            }

            if ($materialId !== null) {
                $revision->where('experience_revisions.material_id', $materialId);
            }

            if ($workTypeId !== null) {
                $revision->where('experience_revisions.work_type_id', $workTypeId);
            }
        };

        $query = $this->publishableExperiences->query();
        if ($pattern !== null || $materialId !== null || $workTypeId !== null) {
            $query->whereHas('latestRevision', $matchesFilters);
        }

        return $query->withOnly([
            'latestRevision' => static function (HasOne $revision) use ($matchesFilters): void {
                $revision->whereHas(
                    'moderations',
                    static fn (Builder $moderation) => $moderation->where('decision', Experience::STATUS_APPROVED),
                );
                $matchesFilters($revision->getQuery());
            },
            'latestRevision.material',
            'latestRevision.workType',
        ]);
    }
}
