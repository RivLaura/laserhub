<?php

namespace App\Actions\Categories;

use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class UpdateCategoryStatus
{
    public function execute(User $user, Category $category, bool $active): Category
    {
        Gate::forUser($user)->authorize('update', $category);

        return $category->getConnection()->transaction(function () use ($category, $active): Category {
            $currentCategory = $category->newQuery()
                ->whereKey($category->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($currentCategory->active !== $active) {
                $currentCategory->active = $active;
                Category::withoutTimestamps(fn (): bool => $currentCategory->save());
            }

            return $currentCategory;
        });
    }
}
