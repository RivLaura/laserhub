<?php

namespace App\Http\Controllers;

use App\Actions\Categories\CreateCategory;
use App\Actions\Categories\GetAdminCategoryDetail;
use App\Actions\Categories\ListAdminCategories;
use App\Actions\Categories\UpdateCategory;
use App\Actions\Categories\UpdateCategoryStatus;
use App\Http\Responses\AdminPagination;
use App\Models\Category;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AdminCategoryController extends Controller
{
    public function index(Request $request, ListAdminCategories $action): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return AdminPagination::response($action->execute($actor, $request->query()));
    }

    public function show(Request $request, string $category, GetAdminCategoryDetail $action): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return response()->json($action->execute($actor, $category));
    }

    public function store(Request $request, CreateCategory $action): JsonResponse
    {
        Gate::authorize('create', Category::class);

        /** @var array{name: string, type: string, description?: string|null} $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', Rule::in(['material', 'work_type'])],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $category = $action->execute(
            $user,
            $validated['name'],
            $validated['type'],
            $validated['description'] ?? null,
        );

        return $this->categoryResponse($category, 201);
    }

    public function update(Request $request, string $category, UpdateCategory $action): JsonResponse
    {
        abort_unless(ctype_digit($category), 404);

        $category = $this->resolveCategory($category);

        /** @var array{name?: string, description?: string|null} $validated */
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        /** @var User $user */
        $user = $request->user();

        return $this->categoryResponse($action->execute($user, $category, $validated), 200);
    }

    public function updateStatus(Request $request, string $category, UpdateCategoryStatus $action): JsonResponse
    {
        $category = $this->resolveCategory($category);

        /** @var array{active: bool} $validated */
        $validated = $request->validate([
            'active' => ['required', 'boolean:strict'],
        ]);

        /** @var User $user */
        $user = $request->user();

        return $this->categoryResponse($action->execute($user, $category, $validated['active']), 200);
    }

    private function resolveCategory(string $categoryId): Category
    {
        Gate::authorize('updateAny', Category::class);

        $category = Category::query()->findOrFail($categoryId);

        Gate::authorize('update', $category);

        return $category;
    }

    private function categoryResponse(Category $category, int $status): JsonResponse
    {
        return response()->json([
            'category' => $category->only(['id', 'name', 'type', 'description', 'active']),
        ], $status);
    }
}
