<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

class DeleteExperience
{
    /**
     * @throws AuthorizationException
     */
    public function execute(User $user, Experience $experience): void
    {
        Gate::forUser($user)->authorize('delete', $experience);

        $experience->delete();
    }
}
