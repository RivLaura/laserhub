<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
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
        $experience = $revision->experience;

        if ($experience->user_id !== $user->id) {
            throw new AuthorizationException(
                'No está autorizado para modificar esta experiencia.'
            );
        }

        if ($experience->status !== Experience::STATUS_REJECTED) {
            throw ValidationException::withMessages([
                'experience' => 'Solo una experiencia rechazada puede corregirse mediante este flujo.',
            ]);
        }

        $latestRevisionId = $experience
            ->revisions()
            ->orderByDesc('version_number')
            ->value('id');

        if ($latestRevisionId !== $revision->id) {
            throw ValidationException::withMessages([
                'revision' => 'Solo la revisión vigente rechazada puede utilizarse para generar una corrección.',
            ]);
        }

        return DB::transaction(function () use (
            $experience,
            $revision
        ): ExperienceRevision {
            $nextVersion = ((int) $experience
                ->revisions()
                ->max('version_number')) + 1;

            $newRevision = $experience->revisions()->create([
                'version_number' => $nextVersion,
                'material_id' => $revision->material_id,
                'material_color' => $revision->material_color,
                'material_variant' => $revision->material_variant,
                'material_thickness' => $revision->material_thickness,
                'material_thickness_unit' => $revision->material_thickness_unit,
                'work_type_id' => $revision->work_type_id,
                'laser_technology_id' => $revision->laser_technology_id,
                'machine_id' => $revision->machine_id,
                'software_id' => $revision->software_id,
                'title' => $revision->title,
                'description' => $revision->description,
                'result' => $revision->result,
                'observations' => $revision->observations,
                'design_characteristics' => $revision->design_characteristics,
            ]);

            $this->copyTechnicalParameters($revision, $newRevision);
            $this->copyHatchConfigurations($revision, $newRevision);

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
