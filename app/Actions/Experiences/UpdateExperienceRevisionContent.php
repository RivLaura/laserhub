<?php

namespace App\Actions\Experiences;

use App\Models\ExperienceRevision;
use App\Models\User;
use App\Validators\ExperienceTechnicalDataValidator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class UpdateExperienceRevisionContent
{
    use PersistsLockedExperienceRevision;

    public function __construct(
        private readonly LockExperienceRevision $writer,
        private readonly ExperienceTechnicalDataValidator $technicalValidator
    ) {}

    /** @param array<string, mixed> $data */
    public function execute(
        User $user,
        int $experienceId,
        int $revisionId,
        array $data
    ): ExperienceRevision {
        return DB::transaction(function () use ($user, $experienceId, $revisionId, $data): ExperienceRevision {
            $revision = $this->writer->editable($user, $experienceId, $revisionId, ownOnly: true);
            $validated = $this->technicalValidator->validateForCombinedUpdate($revision, $data);

            return $this->persistLockedRevision($revision, Arr::only($validated, [
                'title',
                'description',
                'result',
                'material_id',
                'work_type_id',
                'machine_id',
                'laser_technology_id',
                'material_thickness_unit',
                'material_color',
                'material_variant',
                'material_thickness',
                'software_id',
                'observations',
                'design_characteristics',
            ]));
        });
    }
}
