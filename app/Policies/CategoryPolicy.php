<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;

class CategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canManageCategories($user);
    }

    public function view(User $user, Category $category): bool
    {
        return $this->canManageCategories($user);
    }

    public function create(User $user): bool
    {
        return $this->canManageCategories($user);
    }

    public function updateAny(User $user): bool
    {
        return $this->canManageCategories($user);
    }

    public function update(User $user, Category $category): bool
    {
        return $this->canManageCategories($user);
    }

    private function canManageCategories(User $user): bool
    {
        return $user->hasVerifiedEmail()
            && $user->hasRole('administrador')
            && $user->can('admin.access')
            && $user->can('categories.manage');
    }
}
