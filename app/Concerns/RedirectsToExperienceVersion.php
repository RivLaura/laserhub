<?php

namespace App\Concerns;

use App\Models\ExperienceRevision;

trait RedirectsToExperienceVersion
{
    private function redirectToCreatedVersion(ExperienceRevision $revision, bool $hasPhotos = false): void
    {
        $notice = ['revision_id' => $revision->id, 'version_number' => $revision->version_number];
        if ($hasPhotos) {
            $notice['has_photos'] = true;
        }

        session()->flash('my-experience-new-version', $notice);

        $this->redirectRoute('my-experiences.edit', [
            'experience' => $revision->experience_id,
            'revision' => $revision->id,
        ], navigate: true);
    }
}
