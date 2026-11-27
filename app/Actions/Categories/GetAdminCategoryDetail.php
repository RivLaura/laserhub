<?php

namespace App\Actions\Categories;

use App\Models\Category;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Gate;

class GetAdminCategoryDetail
{
    /** @return array{category: array<string, mixed>, associations: list<array<string, mixed>>} */
    public function execute(User $actor, string $categoryId): array
    {
        Gate::forUser($actor)->authorize('viewAny', Category::class);

        $category = Category::query()->findOrFail(self::resolveId($categoryId));

        return self::representation($actor, $category);
    }

    public static function resolveId(string $categoryId): int
    {
        $id = filter_var($categoryId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if(! ctype_digit($categoryId) || $id === false, 404);

        return $id;
    }

    /** @return (BelongsToMany<Material, Category>)|(BelongsToMany<WorkType, Category>) */
    public static function relation(Category $category): BelongsToMany
    {
        return match ($category->type) {
            'material' => $category->materials(),
            'work_type' => $category->workTypes(),
            default => abort(404),
        };
    }

    /** @return array{category: array<string, mixed>, associations: list<array<string, mixed>>} */
    public static function representation(User $actor, Category $category): array
    {
        Gate::forUser($actor)->authorize('view', $category);

        $relation = self::relation($category);
        $related = $relation->getRelated();
        $fields = ['id', 'name', 'active'];

        $associations = $relation
            ->orderBy($related->qualifyColumn('name'))->orderBy($related->qualifyColumn('id'))
            ->get($related->qualifyColumns($fields))
            ->map(static fn (Material|WorkType $record): array => $record->only($fields));

        return [
            'category' => $category->only(['id', 'name', 'type', 'description', 'active']),
            'associations' => array_values($associations->all()),
        ];
    }
}
