<?php

namespace App\Actions\Moderations;

use App\Models\ExperienceRevision;
use App\Models\Moderation;
use App\Models\User;
use Carbon\CarbonInterface;

class CreateModerationRecord
{
    public function execute(
        ExperienceRevision $revision,
        User $moderator,
        string $decision,
        CarbonInterface $reviewedAt,
        ?string $reason = null,
        ?string $observation = null
    ): Moderation {
        return Moderation::create([
            'experience_revision_id' => $revision->id,
            'moderator_id' => $moderator->id,
            'decision' => $decision,
            'reason' => $reason,
            'observation' => $observation,
            'reviewed_at' => $reviewedAt,
        ]);
    }
}
