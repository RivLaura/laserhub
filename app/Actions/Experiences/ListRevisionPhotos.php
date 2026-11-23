<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

class ListRevisionPhotos
{
    /**
     * @return Collection<int, Photo>
     */
    public function execute(
        User $user,
        ExperienceRevision $revision
    ): Collection {
        $experience = Experience::query()
            ->whereKey($revision->experience_id)
            ->firstOrFail();

        $currentRevision = $experience->revisions()
            ->whereKey($revision->id)
            ->firstOrFail();

        Gate::forUser($user)->authorize(
            'view',
            $currentRevision
        );

        return $currentRevision->photos()
            ->orderBy('display_order')
            ->orderBy('id')
            ->get();
    }
}
