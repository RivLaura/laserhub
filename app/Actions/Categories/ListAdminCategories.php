<?php

namespace App\Actions\Categories;

use App\Http\Responses\AdminPagination;
use App\Models\Category;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class ListAdminCategories
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array{id: int, name: string, type: string, description: string|null, active: bool}>
     */
    public function execute(User $actor, array $filters = []): LengthAwarePaginator
    {
        Gate::forUser($actor)->authorize('viewAny', Category::class);

        $validated = Validator::make($filters, [
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['sometimes', 'required', 'string', 'in:material,work_type'],
            'active' => ['sometimes', 'required', 'boolean'],
            'page' => ['sometimes', 'required', 'integer', 'between:1,'.AdminPagination::MAX_PAGE],
            'per_page' => ['sometimes', 'required', 'integer', 'between:1,100'],
        ])->validate();

        $fields = ['id', 'name', 'type', 'description', 'active'];
        $query = Category::query()->select($fields);

        if (isset($validated['type'])) {
            $query->where('type', $validated['type']);
        }

        if (isset($validated['active'])) {
            $query->where('active', (bool) $validated['active']);
        }

        $search = trim((string) ($validated['search'] ?? ''));
        if ($search !== '') {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->whereRaw("name LIKE ? ESCAPE '!'", [$pattern]);
        }

        return $query->orderBy('name')->orderBy('id')
            ->paginate(perPage: (int) ($validated['per_page'] ?? 15), page: (int) ($validated['page'] ?? 1))
            ->appends($validated)
            ->through(static fn (Category $category): array => $category->only($fields));
    }

    /** @return array{total: int, active: int, inactive: int} */
    public function totals(User $actor): array
    {
        Gate::forUser($actor)->authorize('viewAny', Category::class);

        $counts = Category::query()->toBase()
            ->selectRaw('COUNT(*) AS total, COUNT(CASE WHEN active = ? THEN 1 END) AS active', [true])
            ->firstOrFail();

        $total = (int) $counts->total;
        $active = (int) $counts->active;

        return ['total' => $total, 'active' => $active, 'inactive' => $total - $active];
    }
}
