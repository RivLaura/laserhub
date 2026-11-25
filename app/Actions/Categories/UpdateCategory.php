<?php

namespace App\Actions\Categories;

use App\Models\Category;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class UpdateCategory
{
    /**
     * @param  array{name?: string, description?: string|null}  $data
     */
    public function execute(User $user, Category $category, array $data): Category
    {
        Gate::forUser($user)->authorize('update', $category);

        try {
            return $category->getConnection()->transaction(function () use ($category, $data): Category {
                $currentCategory = $category->newQuery()
                    ->whereKey($category->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $currentCategory->fill(Arr::only($data, ['name', 'description']));

                if ($currentCategory->isDirty()) {
                    $currentCategory->save();
                }

                return $currentCategory;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'name' => 'Ya existe una categoría con ese nombre para el tipo seleccionado.',
            ]);
        }
    }
}
