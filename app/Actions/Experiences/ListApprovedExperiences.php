<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Services\Ai\Knowledge\PublishableExperiences;
use Illuminate\Database\Eloquent\Builder;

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
            'latestRevision.material',
            'latestRevision.workType',
        ]);
    }
}
