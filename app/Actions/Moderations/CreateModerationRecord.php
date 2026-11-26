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
        private readonly RevisionPhotoValidator $photoValidator,
        private readonly ApprovalContentValidator $contentValidator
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
                'decision' => __('moderation.invalid_decision'),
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
                    'experience' => __('moderation.pending_experience_required'),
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
                    'revision' => __('moderation.current_revision_required'),
                ]);
            }

            if ($currentRevision->submitted_at === null) {
                throw ValidationException::withMessages([
                    'revision' => __('moderation.submitted_revision_required'),
                ]);
            }

            if ($currentRevision->moderations()->exists()) {
                throw ValidationException::withMessages([
                    'revision' => __('moderation.already_decided'),
                ]);
            }

            if ($decision === Experience::STATUS_APPROVED) {
                $this->contentValidator->validate($currentRevision);

                if (! $this->photoValidator->hasValidPhoto($currentRevision)) {
                    throw ValidationException::withMessages([
                        'photos' => __('moderation.approval_photo_required'),
                    ]);
                }
            }

            if (
                $decision === Experience::STATUS_REJECTED
                && trim((string) $reason) === ''
            ) {
                throw ValidationException::withMessages([
                    'reason' => __('moderation.rejection_reason_required'),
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
