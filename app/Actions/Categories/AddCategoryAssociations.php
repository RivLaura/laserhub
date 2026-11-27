<?php

namespace App\Actions\Categories;

use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AddCategoryAssociations
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{category: array<string, mixed>, associations: list<array<string, mixed>>}
     */
    public function execute(User $actor, string $categoryId, array $input): array
    {
        $gate = Gate::forUser($actor);
        $gate->authorize('updateAny', Category::class);
        $id = GetAdminCategoryDetail::resolveId($categoryId);

        return (new Category)->getConnection()->transaction(function () use ($actor, $gate, $id, $input): array {
            $category = Category::query()->lockForUpdate()->findOrFail($id);
            $gate->authorize('update', $category);

            $field = match ($category->type) {
                'material' => 'material_ids',
                'work_type' => 'work_type_ids',
                default => throw ValidationException::withMessages(['category' => __('categories.incompatible_association')]),
            };

            if (! $category->active) {
                throw ValidationException::withMessages(['category' => __('categories.inactive_category')]);
            }

            $otherField = $field === 'material_ids' ? 'work_type_ids' : 'material_ids';

            /** @var array<string, list<int>> $validated */
            $validated = Validator::make($input, [
                $field => ['bail', 'required', 'array', 'list', 'max:100'],
                $field.'.*' => ['bail', 'integer:strict', 'min:1', 'distinct:strict'],
                $otherField => ['missing'],
            ], [
                $otherField.'.missing' => __('categories.incompatible_association'),
            ])->validate();

            $ids = $validated[$field];
            $relation = GetAdminCategoryDetail::relation($category);
            $catalog = $relation->getRelated()->newQuery()
                ->whereIn('id', $ids)->orderBy('id')->lockForUpdate()
                ->get(['id', 'active'])->keyBy('id');
            $relatedKey = $relation->getRelatedPivotKeyName();
            $existing = $relation->newPivotQuery()->whereIn($relatedKey, $ids)
                ->orderBy($relatedKey)->lockForUpdate()->pluck($relatedKey)->mapWithKeys(
                    static fn (int|string $relatedId): array => [(int) $relatedId => true],
                );

            $errors = [];
            foreach ($ids as $index => $relatedId) {
                $candidate = $catalog->get($relatedId);
                if ($candidate === null || ! $candidate->active) {
                    $errors[$field.'.'.$index] = __('categories.unavailable_association');
                } elseif ($existing->has($relatedId)) {
                    $errors[$field.'.'.$index] = __('categories.duplicate_association');
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $relation->attach($ids);

            return GetAdminCategoryDetail::representation($actor, $category);
        }, attempts: 3);
    }
}
