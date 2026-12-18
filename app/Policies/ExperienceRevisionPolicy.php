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
        ?User $user,
        ExperienceRevision $revision
    ): bool {
        $experience = $revision->experience;

        if ($experience === null || $experience->trashed()) {
            return false;
        }

        // Un visitante sin sesión (catálogo público v1.1) solo ve lo publicable.
        if ($user === null) {
            return $this->isPublicRevision($experience, $revision);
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
        if ($user->can('moderate', $experience)) {
            return true;
        }

        // Los demás usuarios solo consultan la revisión
        // vigente y efectivamente aprobada.
        return $this->isPublicRevision($experience, $revision);
    }

    /**
     * La revisión vigente y efectivamente aprobada de una experiencia aprobada.
     */
    private function isPublicRevision(Experience $experience, ExperienceRevision $revision): bool
    {
        return $experience->status === Experience::STATUS_APPROVED
            && $this->isLatestRevision($experience, $revision)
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
        ExperienceRevision $revision,
        bool $forUpdate = false
    ): bool {
        $experience = $revision->experience;

        if ($experience === null || $experience->trashed()) {
            return false;
        }

        return (! $forUpdate || $revision->getConnection()->transactionLevel() > 0)
            && $user->can('update', $experience)
            && $this->isLatestRevision($experience, $revision, $forUpdate)
            && $revision->submitted_at === null
            && ($forUpdate
                ? $revision->moderations()->lockForUpdate()->first(['id']) === null
                : ! $revision->moderations()->exists());
    }

    /**
     * Comprueba que sea la revisión vigente.
     */
    private function isLatestRevision(
        Experience $experience,
        ExperienceRevision $revision,
        bool $forUpdate = false
    ): bool {
        $latestRevisionId = $experience
            ->revisions()
            ->orderByDesc('version_number')
            ->when($forUpdate, fn ($query) => $query->lockForUpdate())
            ->value('id');

        return $latestRevisionId !== null
            && (int) $latestRevisionId === $revision->id;
    }
}
