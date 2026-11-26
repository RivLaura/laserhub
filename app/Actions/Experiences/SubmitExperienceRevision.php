<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SubmitExperienceRevision
{
    public function __construct(
        private readonly RevisionPhotoValidator $photoValidator
    ) {}

    public function execute(
        User $user,
        ExperienceRevision $revision
    ): ExperienceRevision {
        return DB::transaction(function () use ($user, $revision): ExperienceRevision {
            $experience = Experience::query()
                ->whereKey($revision->experience_id)
                ->lockForUpdate()
                ->firstOrFail();

            $currentRevision = $experience->revisions()
                ->whereKey($revision->id)
                ->firstOrFail();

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
                ->value('id');

            if ($latestRevisionId !== $currentRevision->id) {
                throw ValidationException::withMessages([
                    'revision' => __('experiences.submission_current_revision'),
                ]);
            }

            if ($currentRevision->moderations()->exists()) {
                throw ValidationException::withMessages([
                    'revision' => __('experiences.submission_already_moderated'),
                ]);
            }

            Gate::forUser($user)->authorize('update', $currentRevision);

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

            if (! $this->photoValidator->hasValidPhoto($currentRevision)) {
                throw ValidationException::withMessages([
                    'photos' => __('experiences.submission_required_photo'),
                ]);
            }

            $currentRevision->submitted_at = now();
            $currentRevision->save();

            if ($experience->status === Experience::STATUS_REJECTED) {
                $experience->update([
                    'status' => Experience::STATUS_PENDING,
                ]);
            }

            return $currentRevision->refresh();
        });
    }
}
