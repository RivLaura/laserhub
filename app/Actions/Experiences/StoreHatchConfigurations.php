<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\HatchConfiguration;
use App\Models\User;
use App\Validators\HatchConfigurationsValidator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class StoreHatchConfigurations
{
    public function __construct(
        private readonly HatchConfigurationsValidator $hatchValidator
    ) {}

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
     * }>  $configurations
     * @return Collection<int, HatchConfiguration>
     */
    public function execute(
        User $user,
        ExperienceRevision $revision,
        array $configurations
    ): Collection {
        return DB::transaction(function () use (
            $user,
            $revision,
            $configurations
        ): Collection {
            $experience = Experience::query()
                ->whereKey($revision->experience_id)
                ->lockForUpdate()
                ->firstOrFail();

            $currentRevision = $experience->revisions()
                ->whereKey($revision->id)
                ->firstOrFail();

            Gate::forUser($user)->authorize(
                'update',
                $currentRevision
            );

            $validatedConfigurations = $this->hatchValidator
                ->validate($configurations);

            foreach (
                $currentRevision->hatchConfigurations()->get() as $configuration
            ) {
                $configuration->hatchParameters()->delete();
                $configuration->delete();
            }

            foreach ($validatedConfigurations as $configurationData) {
                $configuration = $currentRevision
                    ->hatchConfigurations()
                    ->create([
                        'name' => $configurationData['name'] ?? null,
                        'observation' => $configurationData['observation'] ?? null,
                        'display_order' => $configurationData['display_order'] ?? null,
                    ]);

                foreach ($configurationData['parameters'] as $parameter) {
                    $configuration->hatchParameters()->create([
                        'name' => $parameter['name'],
                        'value' => $parameter['value'],
                        'unit' => $parameter['unit'] ?? null,
                        'value_type' => $parameter['value_type'],
                        'display_order' => $parameter['display_order'] ?? null,
                    ]);
                }
            }

            return $currentRevision->hatchConfigurations()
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
