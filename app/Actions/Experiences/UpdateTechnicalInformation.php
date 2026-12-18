<?php

namespace App\Actions\Experiences;

use App\Models\ExperienceRevision;
use App\Models\User;
use App\Validators\ExperienceTechnicalDataValidator;
use Illuminate\Support\Facades\DB;

class UpdateTechnicalInformation
{
    use PersistsLockedExperienceRevision;

    public function __construct(
        private readonly ExperienceTechnicalDataValidator $technicalValidator,
        private readonly LockExperienceRevision $writer
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(
        User $user,
        ExperienceRevision $revision,
        array $data
    ): ExperienceRevision {
        [$experienceId, $revisionId] = $this->writer->identity($revision);

        return DB::transaction(function () use ($user, $experienceId, $revisionId, $data): ExperienceRevision {
            $currentRevision = $this->writer->editable($user, $experienceId, $revisionId);

            $validated = $this->technicalValidator
                ->validate($data);

            return $this->persistLockedRevision($currentRevision, [
                'material_id' => $validated['material_id'],
                'material_color' => $validated['material_color'] ?? null,
                'material_variant' => $validated['material_variant'] ?? null,
                'material_thickness' => $validated['material_thickness'] ?? null,
                'material_thickness_unit' => $validated['material_thickness_unit'] ?? null,
                'work_type_id' => $validated['work_type_id'],
                'laser_technology_id' => $validated['laser_technology_id'] ?? null,
                'machine_id' => $validated['machine_id'] ?? null,
                'software_id' => $validated['software_id'] ?? null,
                'observations' => $validated['observations'] ?? null,
                'design_characteristics' => $validated['design_characteristics'] ?? null,
            ]);
        });
    }
}
