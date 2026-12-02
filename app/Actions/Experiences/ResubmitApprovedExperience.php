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
use RuntimeException;

class ResubmitApprovedExperience
{
    public function __construct(
        private readonly DetectTechnicalChanges $detectTechnicalChanges,
        private readonly ExperienceTechnicalDataValidator $technicalValidator,
        private readonly LockExperienceRevision $writer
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
        [$experienceId, $revisionId] = $this->writer->identity($revision);

        return DB::transaction(function () use ($user, $experienceId, $revisionId, $data): ExperienceRevision {
            $experience = Experience::query()
                ->whereKey($experienceId)
                ->lockForUpdate()
                ->firstOrFail();

            Gate::forUser($user)->authorize(
                'manageOwn',
                $experience
            );

            if ($experience->status !== Experience::STATUS_APPROVED) {
                throw ValidationException::withMessages([
                    'experience' => __('experiences.version_requires_approved_experience'),
                ]);
            }

            $latestRevision = $experience->revisions()
                ->orderByDesc('version_number')
                ->lockForUpdate()
                ->first();

            if (
                $latestRevision === null
                || $latestRevision->id !== $revisionId
            ) {
                throw ValidationException::withMessages([
                    'revision' => __('experiences.version_requires_current_revision'),
                ]);
            }

            $changes = $this->technicalValidator
                ->validateVersionChanges($latestRevision, $data);

            if (! $this->hasRelevantChanges($latestRevision, $changes)) {
                return $latestRevision;
            }

            $nextVersion = $latestRevision->version_number + 1;

            $validatedTechnicalData = $this->technicalValidator
                ->validateForNewRevision($latestRevision, $changes);

            $newRevision = $experience->revisions()->create([
                'version_number' => $nextVersion,
                ...$validatedTechnicalData,
                'title' => $changes['title'] ?? $latestRevision->title,
                'description' => $changes['description'] ?? $latestRevision->description,
                'result' => $changes['result'] ?? $latestRevision->result,
            ]);

            if (! $newRevision->exists) {
                throw new RuntimeException('Experience revision creation was cancelled.');
            }

            $this->copyTechnicalParameters(
                $latestRevision,
                $newRevision
            );

            $this->copyHatchConfigurations(
                $latestRevision,
                $newRevision
            );

            if (! $experience->update(['status' => Experience::STATUS_PENDING])) {
                throw new RuntimeException('Experience status update was cancelled.');
            }

            return $newRevision->refreshForUpdate();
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
        foreach ($source->technicalParameters()->lockForUpdate()->get() as $parameter) {
            $copiedParameter = $target->technicalParameters()->create([
                'name' => $parameter->name,
                'value' => $parameter->value,
                'unit' => $parameter->unit,
                'value_type' => $parameter->value_type,
                'observation' => $parameter->observation,
                'display_order' => $parameter->display_order,
            ]);

            if (! $copiedParameter->exists) {
                throw new RuntimeException('Technical parameter copy was cancelled.');
            }
        }
    }

    private function copyHatchConfigurations(
        ExperienceRevision $source,
        ExperienceRevision $target
    ): void {
        foreach (
            $source->hatchConfigurations()
                ->lockForUpdate()
                ->with(['hatchParameters' => fn ($parameters) => $parameters->lockForUpdate()])
                ->get() as $configuration
        ) {
            $newConfiguration = $target
                ->hatchConfigurations()
                ->create([
                    'name' => $configuration->name,
                    'observation' => $configuration->observation,
                    'display_order' => $configuration->display_order,
                ]);

            if (! $newConfiguration->exists) {
                throw new RuntimeException('Hatch configuration copy was cancelled.');
            }

            foreach ($configuration->hatchParameters as $parameter) {
                $copiedParameter = $newConfiguration->hatchParameters()->create([
                    'name' => $parameter->name,
                    'value' => $parameter->value,
                    'unit' => $parameter->unit,
                    'value_type' => $parameter->value_type,
                    'display_order' => $parameter->display_order,
                ]);

                if (! $copiedParameter->exists) {
                    throw new RuntimeException('Hatch parameter copy was cancelled.');
                }
            }
        }
    }
}
