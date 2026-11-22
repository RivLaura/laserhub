<?php

namespace App\Actions\Experiences;

use App\Models\ExperienceRevision;
use App\Models\HatchConfiguration;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class StoreHatchConfigurations
{
    /**
     * @param  array<int, array{
     *     name?: string|null,
     *     observation?: string|null,
     *     display_order?: int|null,
     *     parameters?: array<int, array{
     *         name: string,
     *         value: string|int|float|bool,
     *         unit?: string|null,
     *         value_type: string,
     *         display_order?: int|null
     *     }>
     * }> $configurations
     * @return Collection<int, HatchConfiguration>
     */
    public function execute(
        User $user,
        ExperienceRevision $revision,
        array $configurations
    ): Collection {
        Gate::forUser($user)->authorize('update', $revision);

        return DB::transaction(function () use ($revision, $configurations): Collection {
            foreach ($revision->hatchConfigurations()->get() as $configuration) {
                $configuration->hatchParameters()->delete();
                $configuration->delete();
            }

            foreach ($configurations as $configurationData) {
                $configuration = $revision->hatchConfigurations()->create([
                    'name' => $configurationData['name'] ?? null,
                    'observation' => $configurationData['observation'] ?? null,
                    'display_order' => $configurationData['display_order'] ?? null,
                ]);

                foreach ($configurationData['parameters'] ?? [] as $parameter) {
                    $configuration->hatchParameters()->create([
                        'name' => $parameter['name'],
                        'value' => (string) $parameter['value'],
                        'unit' => $parameter['unit'] ?? null,
                        'value_type' => $parameter['value_type'],
                        'display_order' => $parameter['display_order'] ?? null,
                    ]);
                }
            }

            return $revision->hatchConfigurations()
                ->with([
                    'hatchParameters' => fn ($query) => $query
                        ->orderBy('display_order')
                        ->orderBy('id'),
                ])
                ->orderBy('display_order')
                ->orderBy('id')
                ->get();
        });
    }
}
