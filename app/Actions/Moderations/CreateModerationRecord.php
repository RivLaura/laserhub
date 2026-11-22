<?php

namespace App\Actions\Moderations;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Moderation;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CreateModerationRecord
{
    public function execute(
        ExperienceRevision $revision,
        User $moderator,
        string $decision,
        ?string $reason = null,
        ?string $observation = null
    ): Moderation {
        Gate::forUser($moderator)->authorize(
            'moderate',
            $revision->experience
        );

        // Validar que la decisión sea permitida.
        if (! in_array($decision, [
            Experience::STATUS_APPROVED,
            Experience::STATUS_REJECTED,
        ], true)) {
            throw ValidationException::withMessages([
                'decision' => 'La decisión de moderación no es válida.',
            ]);
        }

        return Moderation::create([
            'experience_revision_id' => $revision->id,
            'moderator_id' => $moderator->id,
            'decision' => $decision,
            'reason' => $reason,
            'observation' => $observation,
            'reviewed_at' => now(),
        ]);
    }
}
