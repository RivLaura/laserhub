<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;

class SubmitOwnExperienceRevision
{
    public function __construct(
        private readonly SubmitExperienceRevision $submitRevision,
        private readonly ResubmitRejectedExperience $resubmitRevision
    ) {}

    /**
     * Call with the revision resolved within the owner's experience.
     * Livewire can use ResolveEditableExperienceRevision before calling this adapter.
     */
    public function execute(User $user, ExperienceRevision $revision): ExperienceRevision
    {
        $experience = $revision->experience()->firstOrFail();

        return $experience->status === Experience::STATUS_REJECTED
            ? $this->resubmitRevision->execute($user, $revision)
            : $this->submitRevision->execute($user, $revision);
    }
}
