<?php

namespace App\Policies;

use App\Models\Experience;
use App\Models\User;

class ExperiencePolicy
{
    /**
     * Cualquier visitante, con o sin sesión, puede acceder al listado (catálogo público v1.1).
     * La consulta debe filtrar las experiencias publicables.
     */
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function viewOwnList(User $user): bool
    {
        return $user->hasVerifiedEmail()
            && $user->can('experiences.update-own');
    }

    /**
     * Consultar una experiencia concreta.
     */
    public function view(?User $user, Experience $experience): bool
    {
        if ($experience->trashed()) {
            return false;
        }

        if ($experience->status === Experience::STATUS_APPROVED) {
            return true;
        }

        // Un visitante sin sesión solo ve experiencias aprobadas.
        if ($user === null) {
            return false;
        }

        if (
            $experience->user_id === $user->id
            && $user->hasVerifiedEmail()
            && $user->can('experiences.update-own')
        ) {
            return true;
        }

        return $this->moderate($user, $experience);
    }

    /**
     * Crear experiencias.
     */
    public function create(User $user): bool
    {
        return $user->hasVerifiedEmail()
            && $user->can('experiences.create');
    }

    /**
     * Editar una experiencia propia en preparación.
     * Las revisiones se controlan adicionalmente
     * mediante ExperienceRevisionPolicy.
     */
    public function update(User $user, Experience $experience): bool
    {
        return $this->canManageOwn($user, $experience)
            && in_array($experience->status, [
                Experience::STATUS_PENDING,
                Experience::STATUS_REJECTED,
            ], true);
    }

    /**
     * Eliminar lógicamente una experiencia propia.
     */
    public function delete(User $user, Experience $experience): bool
    {
        return ! $experience->trashed()
            && $experience->user_id === $user->id
            && $user->hasVerifiedEmail()
            && $user->can('experiences.delete-own');
    }

    /**
     * Moderar experiencias.
     */
    public function moderate(User $user, Experience $experience): bool
    {
        return ! $experience->trashed()
            && $this->viewModerationQueue($user);
    }

    /**
     * Iniciar una corrección de una experiencia rechazada.
     */
    public function correctRejected(
        User $user,
        Experience $experience
    ): bool {
        return $this->canManageOwn($user, $experience)
            && $experience->status === Experience::STATUS_REJECTED;
    }

    /**
     * Generar una nueva revisión de una experiencia aprobada.
     */
    public function resubmitApproved(
        User $user,
        Experience $experience
    ): bool {
        return $this->canManageOwn($user, $experience)
            && $experience->status === Experience::STATUS_APPROVED;
    }

    /**
     * Reenviar una experiencia rechazada corregida.
     */
    public function resubmitRejected(
        User $user,
        Experience $experience
    ): bool {
        return $this->canManageOwn($user, $experience)
            && $experience->status === Experience::STATUS_REJECTED;
    }

    /**
     * Autorizar operaciones de gestión sobre experiencias propias.
     */
    public function manageOwn(User $user, Experience $experience): bool
    {
        return $this->canManageOwn($user, $experience);
    }

    /**
     * Condiciones comunes de gestión de experiencias propias.
     */
    private function canManageOwn(
        User $user,
        Experience $experience
    ): bool {
        return ! $experience->trashed()
            && $experience->user_id === $user->id
            && $user->hasVerifiedEmail()
            && $user->can('experiences.update-own');
    }

    public function viewAdminList(User $user): bool
    {
        return $this->viewModerationQueue($user);
    }

    public function viewModerationQueue(User $user): bool
    {
        return $user->hasVerifiedEmail()
            && $user->hasRole('administrador')
            && $user->can('admin.access')
            && $user->can('experiences.moderate');
    }
}
