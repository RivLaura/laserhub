<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;

class LockExperienceRevision
{
    /** @return array{int, int} */
    public function identity(ExperienceRevision $revision): array
    {
        $experienceId = $revision->getRawOriginal('experience_id');
        $revisionId = $revision->getRawOriginal('id');

        if (! $revision->exists || $experienceId === null || $revisionId === null
            || $revision->isDirty(['id', 'experience_id'])) {
            throw (new ModelNotFoundException)->setModel(ExperienceRevision::class);
        }

        return [(int) $experienceId, (int) $revisionId];
    }

    public function editable(User $user, int $experienceId, int $revisionId, bool $ownOnly = false): ExperienceRevision
    {
        $experience = Experience::query()
            ->whereKey($experienceId)
            ->when($ownOnly, fn ($query) => $query->where('user_id', $user->id))
            ->lockForUpdate()
            ->firstOrFail();

        $revision = $experience->revisions()
            ->whereKey($revisionId)
            ->lockForUpdate()
            ->firstOrFail();

        $revision->setRelation('experience', $experience);

        Gate::forUser($user)->authorize('update', [$revision, true]);

        return $revision;
    }
}
