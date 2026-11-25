<?php

namespace App\Policies;

use App\Models\User;

class CategoryPolicy
{
    public function create(User $user): bool
    {
        return $user->hasVerifiedEmail()
            && $user->hasRole('administrador')
            && $user->can('categories.manage');
    }
}
