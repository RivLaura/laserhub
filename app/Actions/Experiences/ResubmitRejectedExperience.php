<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ResubmitRejectedExperience
{
    public function __construct(
        private readonly SubmitExperienceRevision $submitExperienceRevision
    ) {}

    public function execute(
        User $user,
        ExperienceRevision $revision
    ): ExperienceRevision {
        $experience = $revision->experience;

        Gate::forUser($user)->authorize('manageOwn', $experience);

        if ($experience->status !== Experience::STATUS_REJECTED) {
            throw ValidationException::withMessages([
                'experience' => __('experiences.resubmission_requires_rejected_experience'),
            ]);
        }

        return $this->submitExperienceRevision->execute(
            $user,
            $revision
        );
    }
}
