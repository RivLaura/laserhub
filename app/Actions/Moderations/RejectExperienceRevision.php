<?php

namespace App\Actions\Moderations;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class RejectExperienceRevision
{
    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(
        User $moderator,
        ExperienceRevision $revision,
        string $reason
    ): void {
        if (! $moderator->can('experiences.moderate')) {
            throw new AuthorizationException(
                'No está autorizado para moderar experiencias.'
            );
        }

        $experience = $revision->experience;

        if ($experience->status !== Experience::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'experience' => 'Solo una experiencia pendiente puede ser rechazada.',
            ]);
        }

        $latestRevisionId = $experience
            ->revisions()
            ->orderByDesc('version_number')
            ->value('id');

        if ($latestRevisionId !== $revision->id) {
            throw ValidationException::withMessages([
                'revision' => 'Solo la revisión vigente puede ser rechazada.',
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => 'Debe indicar el motivo del rechazo.',
            ]);
        }

        $experience->update([
            'status' => Experience::STATUS_REJECTED,
        ]);
    }
}
