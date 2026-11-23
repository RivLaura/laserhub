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
                    'experience' => 'Solo una experiencia pendiente puede ser aprobada.',
                ]);
            }

            $latestRevisionId = $experience
                ->revisions()
                ->orderByDesc('version_number')
                ->value('id');

            if ((int) $latestRevisionId !== $revision->id) {
                throw ValidationException::withMessages([
                    'revision' => 'Solo la revisión vigente puede ser aprobada.',
                ]);
            }

            $currentRevision = $experience->revisions()
                ->whereKey($revision->id)
                ->firstOrFail();

            if ($currentRevision->submitted_at === null) {
                throw ValidationException::withMessages([
                    'revision' => 'La revisión debe enviarse a moderación antes de ser aprobada.',
                ]);
            }

            if ($currentRevision->moderations()->exists()) {
                throw ValidationException::withMessages([
                    'revision' => 'Esta revisión ya tiene una decisión de moderación.',
                ]);
            }

            // Revalidar los datos obligatorios antes de aprobar.
            // La revisión pudo quedar inconsistente después del envío.
            foreach (['title', 'description', 'result'] as $field) {
                if (trim((string) $currentRevision->getAttribute($field)) === '') {
                    throw ValidationException::withMessages([
                        $field => 'Debe completar los datos obligatorios de la experiencia.',
                    ]);
                }
            }

            if (! $this->photoValidator->hasValidPhoto($currentRevision)) {
                throw ValidationException::withMessages([
                    'photos' => 'La revisión debe tener al menos una fotografía válida y disponible para ser aprobada.',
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
