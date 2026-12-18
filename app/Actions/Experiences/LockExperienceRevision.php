<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;

class LockExperienceRevision
{
    /** @return array{int, int} */
    public function identity(ExperienceRevision|Photo $model): array
    {
        $parentKey = $model instanceof Photo ? 'experience_revision_id' : 'experience_id';
        $parentId = $model->getRawOriginal($parentKey);
        $modelId = $model->getRawOriginal('id');

        if (! $model->exists || $parentId === null || $modelId === null
            || $model->isDirty(['id', $parentKey])) {
            throw (new ModelNotFoundException)->setModel($model::class);
        }

        return [(int) $parentId, (int) $modelId];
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
