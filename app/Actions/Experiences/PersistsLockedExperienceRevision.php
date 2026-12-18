<?php

namespace App\Actions\Experiences;

use App\Models\ExperienceRevision;
use RuntimeException;

trait PersistsLockedExperienceRevision
{
    /** @param array<string, mixed> $attributes */
    private function persistLockedRevision(ExperienceRevision $revision, array $attributes): ExperienceRevision
    {
        if (! $revision->update($attributes)) {
            throw new RuntimeException('Experience revision update was cancelled.');
        }

        // Preserve the parent read under lock when refreshing the revision.
        $experience = $revision->experience;
        $revision->unsetRelation('experience');
        $revision->refreshForUpdate();
        $revision->setRelation('experience', $experience);

        return $revision;
    }
}
