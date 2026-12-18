<?php

namespace App\Actions\Categories;

use App\Http\Responses\AdminPagination;
use App\Models\Category;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class ListCategoryAssociationOptions
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array{id: int, name: string, active: bool}>
     */
    public function execute(User $actor, string $categoryId, array $filters = []): LengthAwarePaginator
    {
        $gate = Gate::forUser($actor);
        $gate->authorize('viewAny', Category::class);

        $category = Category::query()->findOrFail(GetAdminCategoryDetail::resolveId($categoryId));
        $gate->authorize('view', $category);

        $validated = Validator::make($filters, [
            'page' => ['sometimes', 'required', 'integer', 'between:1,'.AdminPagination::MAX_PAGE],
            'per_page' => ['sometimes', 'required', 'integer', 'between:1,100'],
        ])->validate();

        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 15);

        if (! $category->active) {
            return (new LengthAwarePaginator([], 0, $perPage, $page, [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
            ]))->appends($validated);
        }

        $relation = GetAdminCategoryDetail::relation($category);
        $fields = ['id', 'name', 'active'];

        return $relation->getRelated()->newQuery()
            ->where('active', true)
            ->whereNotIn('id', $relation->newPivotQuery()->select($relation->getRelatedPivotKeyName()))
            ->orderBy('name')->orderBy('id')
            ->paginate(perPage: $perPage, columns: $fields, page: $page)
            ->appends($validated)
            ->through(static fn (Material|WorkType $record): array => $record->only($fields));
    }
}
