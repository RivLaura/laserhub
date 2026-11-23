<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use App\Validators\ExperienceTechnicalDataValidator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ResubmitApprovedExperience
{
    public function __construct(
        private readonly DetectTechnicalChanges $detectTechnicalChanges,
        private readonly ExperienceTechnicalDataValidator $technicalValidator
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

            $validatedTechnicalData = $this->technicalValidator
                ->validateForNewRevision($latestRevision, $data);

            $newRevision = $experience->revisions()->create([
                'version_number' => $nextVersion,
                ...$validatedTechnicalData,
                'title' => $data['title'] ?? $latestRevision->title,
                'description' => $data['description'] ?? $latestRevision->description,
                'result' => $data['result'] ?? $latestRevision->result,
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
