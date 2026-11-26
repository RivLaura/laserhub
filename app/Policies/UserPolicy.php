<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAdminList(User $user): bool
    {
        return $user->hasVerifiedEmail()
            && $user->hasRole('administrador')
            && $user->can('admin.access')
            && $user->can('users.view');
    }
}
