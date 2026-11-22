<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Gate;

class ResubmitApprovedExperience
{
    public function __construct(
        private readonly DetectTechnicalChanges $detectTechnicalChanges
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(
        User $user,
        ExperienceRevision $revision,
        array $data
    ): ExperienceRevision {
        $experience = $revision->experience;

        Gate::forUser($user)->authorize('manageOwn', $experience);

        if ($experience->status !== Experience::STATUS_APPROVED) {
            throw ValidationException::withMessages([
                'experience' => 'Solo una experiencia aprobada puede reenviarse mediante este flujo.',
            ]);
        }

        $latestRevisionId = $experience
            ->revisions()
            ->orderByDesc('version_number')
            ->value('id');

        if ($latestRevisionId !== $revision->id) {
            throw ValidationException::withMessages([
                'revision' => 'Solo la revisión vigente aprobada puede utilizarse para generar una nueva versión.',
            ]);
        }

        if (! $this->hasRelevantChanges($revision, $data)) {
            return $revision;
        }

        return DB::transaction(function () use (
            $experience,
            $revision,
            $data
        ): ExperienceRevision {
            $nextVersion = ((int) $experience
                ->revisions()
                ->max('version_number')) + 1;

            $newRevision = $experience->revisions()->create([
                'version_number' => $nextVersion,
                'material_id' => $data['material_id'] ?? $revision->material_id,
                'material_color' => array_key_exists('material_color', $data)
                    ? $data['material_color']
                    : $revision->material_color,
                'material_variant' => array_key_exists('material_variant', $data)
                    ? $data['material_variant']
                    : $revision->material_variant,
                'material_thickness' => array_key_exists('material_thickness', $data)
                    ? $data['material_thickness']
                    : $revision->material_thickness,
                'material_thickness_unit' => array_key_exists('material_thickness_unit', $data)
                    ? $data['material_thickness_unit']
                    : $revision->material_thickness_unit,
                'work_type_id' => $data['work_type_id'] ?? $revision->work_type_id,
                'laser_technology_id' => array_key_exists('laser_technology_id', $data)
                    ? $data['laser_technology_id']
                    : $revision->laser_technology_id,
                'machine_id' => array_key_exists('machine_id', $data)
                    ? $data['machine_id']
                    : $revision->machine_id,
                'software_id' => array_key_exists('software_id', $data)
                    ? $data['software_id']
                    : $revision->software_id,
                'title' => $data['title'] ?? $revision->title,
                'description' => $data['description'] ?? $revision->description,
                'result' => $data['result'] ?? $revision->result,
                'observations' => array_key_exists('observations', $data)
                    ? $data['observations']
                    : $revision->observations,
                'design_characteristics' => array_key_exists('design_characteristics', $data)
                    ? $data['design_characteristics']
                    : $revision->design_characteristics,
            ]);

            $this->copyTechnicalParameters($revision, $newRevision);
            $this->copyHatchConfigurations($revision, $newRevision);

            $experience->update([
                'status' => Experience::STATUS_PENDING,
            ]);

            return $newRevision->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function hasRelevantChanges(
        ExperienceRevision $revision,
        array $data
    ): bool {
        if ($this->detectTechnicalChanges->execute($revision, $data)) {
            return true;
        }

        foreach (['title', 'description', 'result'] as $field) {
            if (
                array_key_exists($field, $data)
                && (string) $revision->getAttribute($field) !== (string) $data[$field]
            ) {
                return true;
            }
        }

        return false;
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
