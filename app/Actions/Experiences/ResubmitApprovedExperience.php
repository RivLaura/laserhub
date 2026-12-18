<?php

namespace App\Actions\Experiences;

use App\Concerns\Actions\Experiences\CreatesApprovedExperienceVersion;
use App\Models\ExperienceRevision;
use App\Models\User;
use App\Validators\ExperienceTechnicalDataValidator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResubmitApprovedExperience
{
    use CreatesApprovedExperienceVersion;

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
            [$experience, $latestRevision] = $this->lockApprovedSource($user, $experienceId, $revisionId);

            $changes = $this->technicalValidator
                ->validateVersionChanges($latestRevision, $data);

            if (! $this->hasRelevantChanges($latestRevision, $changes)) {
                return $latestRevision;
            }

            return $this->createApprovedVersion($experience, $latestRevision, $changes);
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
}
