<?php

namespace App\Actions\Moderations;

use App\Actions\Experiences\RevisionPhotoValidator;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ApproveExperienceRevision
{
    public function __construct(
        private CreateModerationRecord $createModerationRecord,
        private readonly RevisionPhotoValidator $photoValidator
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(
        User $moderator,
        ExperienceRevision $revision,
        ?string $observation = null
    ): void {
        DB::transaction(function () use (
            $moderator,
            $revision,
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
                    'experience' => __('moderation.approval_pending_experience'),
                ]);
            }

            $latestRevisionId = $experience
                ->revisions()
                ->orderByDesc('version_number')
                ->value('id');

            if ((int) $latestRevisionId !== $revision->id) {
                throw ValidationException::withMessages([
                    'revision' => __('moderation.approval_current_revision'),
                ]);
            }

            $currentRevision = $experience->revisions()
                ->whereKey($revision->id)
                ->firstOrFail();

            if ($currentRevision->submitted_at === null) {
                throw ValidationException::withMessages([
                    'revision' => __('moderation.approval_submitted_revision'),
                ]);
            }

            if ($currentRevision->moderations()->exists()) {
                throw ValidationException::withMessages([
                    'revision' => __('moderation.already_decided'),
                ]);
            }

            // Revalidar los datos obligatorios antes de aprobar.
            // La revisión pudo quedar inconsistente después del envío.
            foreach (['title', 'description', 'result'] as $field) {
                if (trim((string) $currentRevision->getAttribute($field)) === '') {
                    throw ValidationException::withMessages([
                        $field => __('experiences.required_content'),
                    ]);
                }
            }

            if (! $this->photoValidator->hasValidPhoto($currentRevision)) {
                throw ValidationException::withMessages([
                    'photos' => __('moderation.approval_available_photo_required'),
                ]);
            }

            $this->createModerationRecord->execute(
                $currentRevision,
                $moderator,
                Experience::STATUS_APPROVED,
                null,
                $observation !== null ? trim($observation) : null
            );
        });
    }
}
