<?php

namespace App\Actions\Experiences;

use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class ResolveEditableExperienceRevision
{
    public function execute(
        User $user,
        int $experienceId,
        ?int $revisionId = null
    ): ExperienceRevision {
        $experience = $user->experiences()
            ->whereKey($experienceId)
            ->firstOrFail();

        $revision = $revisionId === null
            ? $experience->latestRevision()->firstOrFail()
            : $experience->revisions()->whereKey($revisionId)->firstOrFail();

        Gate::forUser($user)->authorize('update', $revision);

        return $revision;
    }
}
