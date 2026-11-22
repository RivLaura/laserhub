<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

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
        return DB::transaction(function () use (
            $user,
            $revision,
            $data
        ): ExperienceRevision {
            $experience = Experience::query()
                ->whereKey($revision->experience_id)
                ->lockForUpdate()
                ->firstOrFail();

            Gate::forUser($user)->authorize(
                'manageOwn',
                $experience
            );

            if ($experience->status !== Experience::STATUS_APPROVED) {
                throw ValidationException::withMessages([
                    'experience' => 'Solo una experiencia aprobada puede reenviarse mediante este flujo.',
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
                    'revision' => 'Solo la revisión vigente aprobada puede utilizarse para generar una nueva versión.',
                ]);
            }

            if (! $this->hasRelevantChanges($latestRevision, $data)) {
                return $latestRevision;
            }

            $nextVersion = $latestRevision->version_number + 1;

            $newRevision = $experience->revisions()->create([
                'version_number' => $nextVersion,
                'material_id' => $data['material_id'] ?? $latestRevision->material_id,
                'material_color' => array_key_exists('material_color', $data)
                    ? $data['material_color']
                    : $latestRevision->material_color,
                'material_variant' => array_key_exists('material_variant', $data)
                    ? $data['material_variant']
                    : $latestRevision->material_variant,
                'material_thickness' => array_key_exists('material_thickness', $data)
                    ? $data['material_thickness']
                    : $latestRevision->material_thickness,
                'material_thickness_unit' => array_key_exists('material_thickness_unit', $data)
                    ? $data['material_thickness_unit']
                    : $latestRevision->material_thickness_unit,
                'work_type_id' => $data['work_type_id'] ?? $latestRevision->work_type_id,
                'laser_technology_id' => array_key_exists('laser_technology_id', $data)
                    ? $data['laser_technology_id']
                    : $latestRevision->laser_technology_id,
                'machine_id' => array_key_exists('machine_id', $data)
                    ? $data['machine_id']
                    : $latestRevision->machine_id,
                'software_id' => array_key_exists('software_id', $data)
                    ? $data['software_id']
                    : $latestRevision->software_id,
                'title' => $data['title'] ?? $latestRevision->title,
                'description' => $data['description'] ?? $latestRevision->description,
                'result' => $data['result'] ?? $latestRevision->result,
                'observations' => array_key_exists('observations', $data)
                    ? $data['observations']
                    : $latestRevision->observations,
                'design_characteristics' => array_key_exists('design_characteristics', $data)
                    ? $data['design_characteristics']
                    : $latestRevision->design_characteristics,
            ]);

            $this->copyTechnicalParameters(
                $latestRevision,
                $newRevision
            );

            $this->copyHatchConfigurations(
                $latestRevision,
                $newRevision
            );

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
