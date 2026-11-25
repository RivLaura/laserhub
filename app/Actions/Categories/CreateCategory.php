<?php

namespace App\Actions\Categories;

use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CreateCategory
{
    public function execute(User $user, string $name, string $type, ?string $description): Category
    {
        Gate::forUser($user)->authorize('create', Category::class);

        $category = Category::query()->createOrFirst(
            ['name' => $name, 'type' => $type],
            ['description' => $description, 'active' => true],
        );

        if (! $category->wasRecentlyCreated) {
            throw ValidationException::withMessages([
                'name' => 'Ya existe una categoría con ese nombre para el tipo seleccionado.',
            ]);
        }

        return $category;
    }
}
