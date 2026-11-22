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
                    'experience' => 'La experiencia no puede enviarse en su estado actual.',
                ]);
            }

            if ($currentRevision->submitted_at !== null) {
                throw ValidationException::withMessages([
                    'revision' => 'Esta revisión ya fue enviada a moderación.',
                ]);
            }

            $latestRevisionId = $experience->revisions()
                ->orderByDesc('version_number')
                ->value('id');

            if ($latestRevisionId !== $currentRevision->id) {
                throw ValidationException::withMessages([
                    'revision' => 'Solo puede enviarse la revisión vigente.',
                ]);
            }

            if ($currentRevision->moderations()->exists()) {
                throw ValidationException::withMessages([
                    'revision' => 'Una revisión moderada no puede volver a enviarse.',
                ]);
            }

            Gate::forUser($user)->authorize('update', $currentRevision);

            foreach (['title', 'description', 'result'] as $field) {
                if (trim((string) $currentRevision->getAttribute($field)) === '') {
                    throw ValidationException::withMessages([
                        $field => 'Debe completar los datos obligatorios de la experiencia.',
                    ]);
                }
            }

            if (! $currentRevision->material_id || ! $currentRevision->work_type_id) {
                throw ValidationException::withMessages([
                    'revision' => 'Debe indicar el material y el tipo de trabajo.',
                ]);
            }

            if (! $this->photoValidator->hasValidPhoto($currentRevision)) {
                throw ValidationException::withMessages([
                    'photos' => 'Debe incorporar al menos una fotografía válida.',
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
