<?php

namespace App\Actions\Moderations;

use App\Actions\Experiences\RevisionPhotoValidator;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Moderation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CreateModerationRecord
{
    public function __construct(
        private readonly RevisionPhotoValidator $photoValidator
    ) {}

    public function execute(
        ExperienceRevision $revision,
        User $moderator,
        string $decision,
        ?string $reason = null,
        ?string $observation = null
    ): Moderation {
        if (! in_array($decision, [
            Experience::STATUS_APPROVED,
            Experience::STATUS_REJECTED,
        ], true)) {
            throw ValidationException::withMessages([
                'decision' => 'La decisión de moderación no es válida.',
            ]);
        }

        return DB::transaction(function () use (
            $revision,
            $moderator,
            $decision,
            $reason,
            $observation
        ): Moderation {

            $experience = Experience::query()
                ->withTrashed()
                ->whereKey($revision->experience_id)
                ->lockForUpdate()
                ->firstOrFail();

            Gate::forUser($moderator)->authorize(
                'moderate',
                $experience
            );

            if ($experience->status !== Experience::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'experience' => 'Solo una experiencia pendiente puede ser moderada.',
                ]);
            }

            $currentRevision = $experience->revisions()
                ->whereKey($revision->id)
                ->firstOrFail();

            $latestRevisionId = $experience->revisions()
                ->orderByDesc('version_number')
                ->value('id');

            if ((int) $latestRevisionId !== $currentRevision->id) {
                throw ValidationException::withMessages([
                    'revision' => 'Solo puede moderarse la revisión vigente.',
                ]);
            }

            if ($currentRevision->submitted_at === null) {
                throw ValidationException::withMessages([
                    'revision' => 'La revisión debe enviarse antes de ser moderada.',
                ]);
            }

            if ($currentRevision->moderations()->exists()) {
                throw ValidationException::withMessages([
                    'revision' => 'Esta revisión ya tiene una decisión de moderación.',
                ]);
            }

            if (
                $decision === Experience::STATUS_APPROVED
                && ! $this->photoValidator->hasValidPhoto($currentRevision)
            ) {
                throw ValidationException::withMessages([
                    'photos' => 'La revisión debe tener una fotografía válida para ser aprobada.',
                ]);
            }

            if (
                $decision === Experience::STATUS_REJECTED
                && trim((string) $reason) === ''
            ) {
                throw ValidationException::withMessages([
                    'reason' => 'Debe indicar el motivo del rechazo.',
                ]);
            }

            $moderation = $currentRevision->moderations()->create([
                'moderator_id' => $moderator->id,
                'decision' => $decision,
                'reason' => $decision === Experience::STATUS_REJECTED
                    ? trim((string) $reason)
                    : null,
                'observation' => $observation !== null
                    ? trim($observation)
                    : null,
                'reviewed_at' => now(),
            ]);

            $experience->update([
                'status' => $decision,
            ]);

            return $moderation;
        });
    }
}
