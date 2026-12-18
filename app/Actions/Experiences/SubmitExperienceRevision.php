<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class SubmitExperienceRevision
{
    use PersistsLockedExperienceRevision;

    public function __construct(
        private readonly RevisionPhotoValidator $photoValidator,
        private readonly LockExperienceRevision $writer
    ) {}

    public function execute(
        User $user,
        ExperienceRevision $revision
    ): ExperienceRevision {
        [$experienceId, $revisionId] = $this->writer->identity($revision);

        return DB::transaction(function () use ($user, $experienceId, $revisionId): ExperienceRevision {
            $experience = Experience::query()
                ->whereKey($experienceId)
                ->lockForUpdate()
                ->firstOrFail();

            $currentRevision = $experience->revisions()
                ->whereKey($revisionId)
                ->lockForUpdate()
                ->firstOrFail();

            $currentRevision->setRelation('experience', $experience);

            Gate::forUser($user)->authorize('manageOwn', $experience);

            if (! in_array($experience->status, [
                Experience::STATUS_PENDING,
                Experience::STATUS_REJECTED,
            ], true)) {
                throw ValidationException::withMessages([
                    'experience' => __('experiences.submission_invalid_status'),
                ]);
            }

            if ($currentRevision->submitted_at !== null) {
                throw ValidationException::withMessages([
                    'revision' => __('experiences.submission_already_submitted'),
                ]);
            }

            $latestRevisionId = $experience->revisions()
                ->orderByDesc('version_number')
                ->lockForUpdate()
                ->value('id');

            if ($latestRevisionId !== $currentRevision->id) {
                throw ValidationException::withMessages([
                    'revision' => __('experiences.submission_current_revision'),
                ]);
            }

            if ($currentRevision->moderations()->lockForUpdate()->first(['id']) !== null) {
                throw ValidationException::withMessages([
                    'revision' => __('experiences.submission_already_moderated'),
                ]);
            }

            Gate::forUser($user)->authorize('update', [$currentRevision, true]);

            foreach (['title', 'description', 'result'] as $field) {
                if (trim((string) $currentRevision->getAttribute($field)) === '') {
                    throw ValidationException::withMessages([
                        $field => __('experiences.required_content'),
                    ]);
                }
            }

            if (! $currentRevision->material_id || ! $currentRevision->work_type_id) {
                throw ValidationException::withMessages([
                    'revision' => __('experiences.submission_required_catalogs'),
                ]);
            }

            if (! $this->photoValidator->hasValidPhoto($currentRevision, lockForUpdate: true)) {
                throw ValidationException::withMessages([
                    'photos' => __('experiences.submission_required_photo'),
                ]);
            }

            $submitted = $this->persistLockedRevision($currentRevision, ['submitted_at' => now()]);

            if ($experience->status === Experience::STATUS_REJECTED) {
                if (! $experience->update(['status' => Experience::STATUS_PENDING])) {
                    throw new RuntimeException('Experience status update was cancelled.');
                }
            }

            return $submitted;
        });
    }
}
