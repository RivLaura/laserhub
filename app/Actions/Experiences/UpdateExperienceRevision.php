<?php

namespace App\Actions\Experiences;

use App\Models\ExperienceRevision;
use App\Models\User;
use App\Validators\ExperienceContentValidator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

class UpdateExperienceRevision
{
    use PersistsLockedExperienceRevision;

    public function __construct(
        private readonly LockExperienceRevision $writer,
        private readonly ExperienceContentValidator $validator
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function execute(
        User $user,
        ExperienceRevision $revision,
        array $data
    ): ExperienceRevision {
        [$experienceId, $revisionId] = $this->writer->identity($revision);

        return DB::transaction(function () use ($user, $experienceId, $revisionId, $data): ExperienceRevision {
            $currentRevision = $this->writer->editable($user, $experienceId, $revisionId);
            $validated = $this->validator->validatePartial($data);

            return $this->persistLockedRevision($currentRevision, $validated);
        });
    }
}
