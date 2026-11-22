<?php

namespace App\Actions\Experiences;

use App\Models\ExperienceRevision;
use App\Models\TechnicalParameter;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class StoreTechnicalParameters
{
    /**
     * @param  array<int, array{
     *     name: string,
     *     value: string|int|float|bool,
     *     unit?: string|null,
     *     value_type: string,
     *     observation?: string|null,
     *     display_order?: int|null
     * }> $parameters
     * @return Collection<int, TechnicalParameter>
     */
    public function execute(
        User $user,
        ExperienceRevision $revision,
        array $parameters
    ): Collection {
        Gate::forUser($user)->authorize('update', $revision);

        return DB::transaction(function () use ($revision, $parameters): Collection {
            $revision->technicalParameters()->delete();

            foreach ($parameters as $parameter) {
                $revision->technicalParameters()->create([
                    'name' => $parameter['name'],
                    'value' => (string) $parameter['value'],
                    'unit' => $parameter['unit'] ?? null,
                    'value_type' => $parameter['value_type'],
                    'observation' => $parameter['observation'] ?? null,
                    'display_order' => $parameter['display_order'] ?? null,
                ]);
            }

            return $revision->technicalParameters()
                ->orderBy('display_order')
                ->orderBy('id')
                ->get();
        });
    }
}
