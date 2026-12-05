<?php

namespace App\Actions\Experiences;

use App\Concerns\Actions\Experiences\PersistsExperienceCollections;
use App\Models\ExperienceRevision;
use App\Models\HatchConfiguration;
use App\Models\User;
use App\Validators\HatchConfigurationsValidator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class StoreHatchConfigurations
{
    use PersistsExperienceCollections;

    public function __construct(
        private readonly HatchConfigurationsValidator $hatchValidator,
        private readonly LockExperienceRevision $writer = new LockExperienceRevision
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
        [$experienceId, $revisionId] = $this->writer->identity($revision);

        return DB::transaction(function () use (
            $user,
            $experienceId,
            $revisionId,
            $configurations
        ): Collection {
            $currentRevision = $this->writer->editable($user, $experienceId, $revisionId);

            $validatedConfigurations = $this->hatchValidator
                ->validate($configurations);

            foreach (
                $currentRevision->hatchConfigurations()->orderBy('id')->lockForUpdate()->get() as $configuration
            ) {
                $configuration->hatchParameters()->delete();
                if (! $configuration->delete()) {
                    throw new RuntimeException('Hatch configuration deletion was cancelled.');
                }
            }

            $this->insertHatchConfigurations($currentRevision, $validatedConfigurations);

            return $currentRevision->hatchConfigurations()
                ->with([
                    'hatchParameters' => fn ($query) => $query
                        ->orderBy('display_order')
                        ->orderBy('id')
                        ->lockForUpdate(),
                ])
                ->orderBy('display_order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
        });
    }
}
