<?php

namespace App\Actions\Experiences;

use App\Models\ExperienceRevision;
use App\Models\TechnicalParameter;
use App\Models\User;
use App\Validators\TechnicalParametersValidator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class StoreTechnicalParameters
{
    public function __construct(
        private readonly TechnicalParametersValidator $parametersValidator,
        private readonly LockExperienceRevision $writer = new LockExperienceRevision
    ) {}

    /**
     * @param  array<int, array{
     *     name: string,
     *     value: string|int|float|bool,
     *     unit?: string|null,
     *     value_type: string,
     *     observation?: string|null,
     *     display_order?: int|null
     * }>  $parameters
     * @return Collection<int, TechnicalParameter>
     */
    public function execute(
        User $user,
        ExperienceRevision $revision,
        array $parameters
    ): Collection {
        [$experienceId, $revisionId] = $this->writer->identity($revision);

        return DB::transaction(function () use (
            $user,
            $experienceId,
            $revisionId,
            $parameters
        ): Collection {
            $currentRevision = $this->writer->editable($user, $experienceId, $revisionId);

            $validatedParameters = $this->parametersValidator
                ->validate($parameters);

            $currentRevision->technicalParameters()->delete();

            foreach ($validatedParameters as $parameter) {
                $created = $currentRevision->technicalParameters()->create([
                    'name' => $parameter['name'],
                    'value' => $parameter['value'],
                    'unit' => $parameter['unit'] ?? null,
                    'value_type' => $parameter['value_type'],
                    'observation' => $parameter['observation'] ?? null,
                    'display_order' => $parameter['display_order'] ?? null,
                ]);

                if (! $created->exists) {
                    throw new RuntimeException('Technical parameter creation was cancelled.');
                }
            }

            return $currentRevision->technicalParameters()
                ->orderBy('display_order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
        });
    }
}
