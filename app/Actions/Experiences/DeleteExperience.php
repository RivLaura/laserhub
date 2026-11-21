<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class DeleteExperience
{
    /**
     * @throws AuthorizationException
     */
    public function execute(User $user, Experience $experience): void
    {
        if ($experience->user_id !== $user->id) {
            throw new AuthorizationException(
                'No está autorizado para eliminar esta experiencia.'
            );
        }

        $experience->delete();
    }
}
