<?php

namespace App\Actions\Experiences;

use App\Concerns\Actions\Experiences\PersistsExperienceCollections;
use App\Models\ExperienceRevision;
use App\Models\TechnicalParameter;
use App\Models\User;
use App\Validators\TechnicalParametersValidator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StoreTechnicalParameters
{
    use PersistsExperienceCollections;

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

            $this->insertTechnicalParameters($currentRevision, $validatedParameters);

            return $currentRevision->technicalParameters()
                ->orderBy('display_order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
        });
    }
}
