<?php

namespace App\Concerns\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\HatchConfiguration;
use App\Models\HatchParameter;
use App\Models\TechnicalParameter;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

trait CreatesApprovedExperienceVersion
{
    use PersistsExperienceCollections;

    /** @return array{Experience, ExperienceRevision} */
    private function lockApprovedSource(User $user, int $experienceId, int $revisionId): array
    {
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
            || $this->writer->identity($latestRevision)[1] !== $revisionId
        ) {
            throw ValidationException::withMessages([
                'revision' => __('experiences.version_requires_current_revision'),
            ]);
        }

        return [$experience, $latestRevision];
    }

    /**
     * @param  array<string, mixed>  $changes
     * @param  array<int, array<string, mixed>>|null  $parameters
     * @param  array<int, array<string, mixed>>|null  $configurations
     * @param  (Closure(ExperienceRevision): void)|null  $beforePending
     */
    private function createApprovedVersion(
        Experience $experience,
        ExperienceRevision $source,
        array $changes,
        ?array $parameters = null,
        ?array $configurations = null,
        ?Closure $beforePending = null,
    ): ExperienceRevision {
        $technicalData = $this->technicalValidator->validateForNewRevision(
            $source,
            $changes,
            preserveInheritedEquipment: $changes === [],
        );

        $target = $experience->revisions()->create([
            'version_number' => $source->version_number + 1,
            ...$technicalData,
            'title' => $changes['title'] ?? $source->title,
            'description' => $changes['description'] ?? $source->description,
            'result' => $changes['result'] ?? $source->result,
        ]);

        if (! $target->exists) {
            throw new RuntimeException('Experience revision creation was cancelled.');
        }

        $this->insertTechnicalParameters($target, $parameters ?? $this->versionParameters($source), copy: $parameters === null);
        $this->insertHatchConfigurations($target, $configurations ?? $this->versionConfigurations($source), copy: $configurations === null);

        if ($beforePending !== null) {
            $beforePending($target);
        }

        if (! $experience->update(['status' => Experience::STATUS_PENDING])) {
            throw new RuntimeException('Experience status update was cancelled.');
        }

        return $target->refreshForUpdate();
    }

    /** @return array<int, array<string, mixed>> */
    private function versionParameters(ExperienceRevision $source): array
    {
        return $source->technicalParameters()
            ->orderBy('display_order')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->map(fn (TechnicalParameter $parameter): array => $parameter->only([
                'name', 'value', 'unit', 'value_type', 'observation', 'display_order',
            ]))
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function versionConfigurations(ExperienceRevision $source): array
    {
        return $source->hatchConfigurations()
            ->orderBy('display_order')
            ->orderBy('id')
            ->lockForUpdate()
            ->with(['hatchParameters' => fn ($query) => $query
                ->orderBy('display_order')
                ->orderBy('id')
                ->lockForUpdate()])
            ->get()
            ->map(fn (HatchConfiguration $configuration): array => [
                ...$configuration->only(['name', 'observation', 'display_order']),
                'parameters' => $configuration->hatchParameters
                    ->map(fn (HatchParameter $parameter): array => $parameter->only([
                        'name', 'value', 'unit', 'value_type', 'display_order',
                    ]))
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }
}
