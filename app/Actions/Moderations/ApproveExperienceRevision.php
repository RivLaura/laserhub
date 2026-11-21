<?php

namespace App\Actions\Moderations;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use Illuminate\Validation\ValidationException;

class ApproveExperienceRevision
{
    /**
     * @throws ValidationException
     */
    public function execute(ExperienceRevision $revision): void
    {
        $experience = $revision->experience;

        if ($experience->status !== Experience::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'experience' => 'Solo una experiencia pendiente puede ser aprobada.',
            ]);
        }

        $latestRevisionId = $experience
            ->revisions()
            ->orderByDesc('version_number')
            ->value('id');

        if ($latestRevisionId !== $revision->id) {
            throw ValidationException::withMessages([
                'revision' => 'Solo la revisión vigente puede ser aprobada.',
            ]);
        }

        $experience->update([
            'status' => Experience::STATUS_APPROVED,
        ]);
    }
}
