<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CreateRejectedExperienceCorrection
{
    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(
        User $user,
        ExperienceRevision $revision
    ): ExperienceRevision {
        return DB::transaction(function () use (
            $user,
            $revision
        ): ExperienceRevision {
            $experience = Experience::query()
                ->whereKey($revision->experience_id)
                ->lockForUpdate()
                ->firstOrFail();

            Gate::forUser($user)->authorize(
                'manageOwn',
                $experience
            );

            if ($experience->status !== Experience::STATUS_REJECTED) {
                throw ValidationException::withMessages([
                    'experience' => 'Solo una experiencia rechazada puede corregirse mediante este flujo.',
                ]);
            }

            $latestRevision = $experience->revisions()
                ->orderByDesc('version_number')
                ->first();

            if (
                $latestRevision === null
                || $latestRevision->id !== $revision->id
            ) {
                throw ValidationException::withMessages([
                    'revision' => 'Solo la revisión vigente rechazada puede utilizarse para generar una corrección.',
                ]);
            }

            if (
                ! $latestRevision->moderations()
                    ->where('decision', Experience::STATUS_REJECTED)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'revision' => 'Solo puede generarse una corrección desde una revisión que haya sido rechazada por moderación.',
                ]);
            }

            $nextVersion = $latestRevision->version_number + 1;

            $newRevision = $experience->revisions()->create([
                'version_number' => $nextVersion,
                'material_id' => $latestRevision->material_id,
                'material_color' => $latestRevision->material_color,
                'material_variant' => $latestRevision->material_variant,
                'material_thickness' => $latestRevision->material_thickness,
                'material_thickness_unit' => $latestRevision->material_thickness_unit,
                'work_type_id' => $latestRevision->work_type_id,
                'laser_technology_id' => $latestRevision->laser_technology_id,
                'machine_id' => $latestRevision->machine_id,
                'software_id' => $latestRevision->software_id,
                'title' => $latestRevision->title,
                'description' => $latestRevision->description,
                'result' => $latestRevision->result,
                'observations' => $latestRevision->observations,
                'design_characteristics' => $latestRevision->design_characteristics,
            ]);

            $this->copyTechnicalParameters(
                $latestRevision,
                $newRevision
            );

            $this->copyHatchConfigurations(
                $latestRevision,
                $newRevision
            );

            return $newRevision->refresh();
        });
    }

    private function copyTechnicalParameters(
        ExperienceRevision $source,
        ExperienceRevision $target
    ): void {
        foreach ($source->technicalParameters()->get() as $parameter) {
            $target->technicalParameters()->create([
                'name' => $parameter->name,
                'value' => $parameter->value,
                'unit' => $parameter->unit,
                'value_type' => $parameter->value_type,
                'observation' => $parameter->observation,
                'display_order' => $parameter->display_order,
            ]);
        }
    }

    private function copyHatchConfigurations(
        ExperienceRevision $source,
        ExperienceRevision $target
    ): void {
        foreach (
            $source->hatchConfigurations()
                ->with('hatchParameters')
                ->get() as $configuration
        ) {
            $newConfiguration = $target
                ->hatchConfigurations()
                ->create([
                    'name' => $configuration->name,
                    'observation' => $configuration->observation,
                    'display_order' => $configuration->display_order,
                ]);

            foreach ($configuration->hatchParameters as $parameter) {
                $newConfiguration->hatchParameters()->create([
                    'name' => $parameter->name,
                    'value' => $parameter->value,
                    'unit' => $parameter->unit,
                    'value_type' => $parameter->value_type,
                    'display_order' => $parameter->display_order,
                ]);
            }
        }
    }
}
