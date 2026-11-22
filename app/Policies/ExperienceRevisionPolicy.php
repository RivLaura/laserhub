<?php

namespace App\Policies;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;

class ExperienceRevisionPolicy
{
    /**
     * Consultar una revisión según su visibilidad.
     */
    public function view(
        User $user,
        ExperienceRevision $revision
    ): bool {
        $experience = $revision->experience;

        if ($experience->trashed()) {
            return false;
        }

        // El propietario verificado puede consultar su historial.
        if (
            $experience->user_id === $user->id
            && $user->hasVerifiedEmail()
            && $user->can('experiences.update-own')
        ) {
            return true;
        }

        // El administrador puede consultar revisiones
        // para realizar tareas de moderación.
        if (
            $user->hasVerifiedEmail()
            && $user->hasRole('administrador')
            && $user->can('experiences.moderate')
        ) {
            return true;
        }

        // Los demás usuarios solo consultan la revisión
        // vigente y efectivamente aprobada.
        return $experience->status === Experience::STATUS_APPROVED
            && $this->isLatestRevision($revision)
            && $revision->moderations()
                ->where('decision', Experience::STATUS_APPROVED)
                ->exists();
    }

    /**
     * Modificar contenido, información técnica,
     * parámetros, Hatch o fotografías de una revisión.
     */
    public function update(
        User $user,
        ExperienceRevision $revision
    ): bool {
        $experience = $revision->experience;

        return $user->can('update', $experience)
            && $this->isLatestRevision($revision)
            && $revision->submitted_at === null
            && ! $revision->moderations()->exists();
    }

    /**
     * Comprueba que sea la revisión vigente.
     */
    private function isLatestRevision(
        ExperienceRevision $revision
    ): bool {
        $latestRevisionId = $revision->experience
            ->revisions()
            ->orderByDesc('version_number')
            ->value('id');

        return $latestRevisionId !== null
            && (int) $latestRevisionId === $revision->id;
    }
}
