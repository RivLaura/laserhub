<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class ListCommunityFilterOptions
{
    /**
     * @return array{
     *     materials: Collection<int, array{id: int, name: string}>,
     *     work_types: Collection<int, array{id: int, name: string}>
     * }
     */
    public function execute(?User $user): array
    {
        Gate::forUser($user)->authorize('viewAny', Experience::class);

        return [
            'materials' => Material::query()
                ->active()
                ->orderBy('name')
                ->orderBy('id')
                ->get(['id', 'name'])
                ->toBase()
                ->map(static fn (Material $material): array => [
                    'id' => $material->id,
                    'name' => $material->name,
                ]),

            'work_types' => WorkType::query()
                ->active()
                ->orderBy('name')
                ->orderBy('id')
                ->get(['id', 'name'])
                ->toBase()
                ->map(static fn (WorkType $workType): array => [
                    'id' => $workType->id,
                    'name' => $workType->name,
                ]),
        ];
    }
}
