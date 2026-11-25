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
    public function execute(?string $title = null): Builder
    {
        $title = trim($title ?? '');
        $pattern = $title === '' ? null : '%'.strtr($title, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        /** @param Builder<ExperienceRevision> $revision */
        $matchesTitle = static function (Builder $revision) use ($pattern): void {
            if ($pattern !== null) {
                $revision->whereRaw("experience_revisions.title LIKE ? ESCAPE '!'", [$pattern]);
            }
        };

        $query = $this->publishableExperiences->query();
        if ($pattern !== null) {
            $query->whereHas('latestRevision', $matchesTitle);
        }

        return $query->withOnly([
            'latestRevision' => static function (HasOne $revision) use ($matchesTitle): void {
                $revision->whereHas(
                    'moderations',
                    static fn (Builder $moderation) => $moderation->where('decision', Experience::STATUS_APPROVED),
                );
                $matchesTitle($revision->getQuery());
            },
            'latestRevision.material',
            'latestRevision.workType',
        ]);
    }
}
