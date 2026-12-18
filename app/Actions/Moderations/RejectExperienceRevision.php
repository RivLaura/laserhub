<?php

namespace App\Actions\Moderations;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RejectExperienceRevision
{
    public function __construct(
        private CreateModerationRecord $createModerationRecord
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(
        User $moderator,
        ExperienceRevision $revision,
        string $reason,
        ?string $observation = null
    ): void {
        DB::transaction(function () use (
            $moderator,
            $revision,
            $reason,
            $observation
        ): void {
            $experience = Experience::query()
                ->whereKey($revision->experience_id)
                ->lockForUpdate()
                ->firstOrFail();

            Gate::forUser($moderator)->authorize(
                'moderate',
                $experience
            );

            if ($experience->status !== Experience::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'experience' => __('moderation.rejection_pending_experience'),
                ]);
            }

            $latestRevisionId = $experience
                ->revisions()
                ->orderByDesc('version_number')
                ->value('id');

            if ((int) $latestRevisionId !== $revision->id) {
                throw ValidationException::withMessages([
                    'revision' => __('moderation.rejection_current_revision'),
                ]);
            }

            $currentRevision = $experience->revisions()
                ->whereKey($revision->id)
                ->firstOrFail();

            if ($currentRevision->submitted_at === null) {
                throw ValidationException::withMessages([
                    'revision' => __('moderation.rejection_submitted_revision'),
                ]);
            }

            if ($currentRevision->moderations()->exists()) {
                throw ValidationException::withMessages([
                    'revision' => __('moderation.already_decided'),
                ]);
            }

            if (trim($reason) === '') {
                throw ValidationException::withMessages([
                    'reason' => __('moderation.rejection_reason_required'),
                ]);
            }

            $this->createModerationRecord->execute(
                $currentRevision,
                $moderator,
                Experience::STATUS_REJECTED,
                trim($reason),
                $observation !== null ? trim($observation) : null
            );

        });
    }
}
