<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use App\Validators\ExperienceTechnicalDataValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class UpdateTechnicalInformation
{
    public function __construct(
        private readonly ExperienceTechnicalDataValidator $technicalValidator
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(
        User $user,
        ExperienceRevision $revision,
        array $data
    ): ExperienceRevision {
        return DB::transaction(function () use (
            $user,
            $revision,
            $data
        ): ExperienceRevision {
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

            $validated = $this->technicalValidator
                ->validate($data);

            $currentRevision->update([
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

            return $currentRevision->refresh();
        });
    }
}
