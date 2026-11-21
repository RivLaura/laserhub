<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class ResubmitRejectedExperience
{
    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(
        User $user,
        ExperienceRevision $revision
    ): ExperienceRevision {
        $experience = $revision->experience;

        if ($experience->user_id !== $user->id) {
            throw new AuthorizationException(
                'No está autorizado para reenviar esta experiencia.'
            );
        }

        if ($experience->status !== Experience::STATUS_REJECTED) {
            throw ValidationException::withMessages([
                'experience' => 'Solo una experiencia rechazada puede reenviarse mediante este flujo.',
            ]);
        }

        $latestRevisionId = $experience
            ->revisions()
            ->orderByDesc('version_number')
            ->value('id');

        if ($latestRevisionId !== $revision->id) {
            throw ValidationException::withMessages([
                'revision' => 'Solo la revisión vigente puede reenviarse a moderación.',
            ]);
        }

        if ($revision->moderations()->exists()) {
            throw ValidationException::withMessages([
                'revision' => 'La revisión debe corregirse antes de volver a enviarse a moderación.',
            ]);
        }

        if (! $revision->photos()->exists()) {
            throw ValidationException::withMessages([
                'photos' => 'Debe agregar al menos una fotografía válida antes de enviar la revisión a moderación.',
            ]);
        }

        $experience->update([
            'status' => Experience::STATUS_PENDING,
        ]);

        return $revision;
    }
}
