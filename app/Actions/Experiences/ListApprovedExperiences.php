<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Services\Ai\Knowledge\PublishableExperiences;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ListApprovedExperiences
{
    public function __construct(
        private readonly PublishableExperiences $publishableExperiences,
    ) {}

    /**
     * @return Builder<Experience>
     */
    public function execute(): Builder
    {
        return $this->publishableExperiences->query()->withOnly([
            'latestRevision' => static fn (HasOne $revision) => $revision->whereHas(
                'moderations',
                static fn (Builder $moderation) => $moderation->where('decision', Experience::STATUS_APPROVED),
            ),
            'latestRevision.material',
            'latestRevision.workType',
        ]);
    }
}
