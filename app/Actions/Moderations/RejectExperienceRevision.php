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
                    'experience' => 'Solo una experiencia pendiente puede ser rechazada.',
                ]);
            }

            $latestRevisionId = $experience
                ->revisions()
                ->orderByDesc('version_number')
                ->value('id');

            if ((int) $latestRevisionId !== $revision->id) {
                throw ValidationException::withMessages([
                    'revision' => 'Solo la revisión vigente puede ser rechazada.',
                ]);
            }

            $currentRevision = $experience->revisions()
                ->whereKey($revision->id)
                ->firstOrFail();

            if ($currentRevision->submitted_at === null) {
                throw ValidationException::withMessages([
                    'revision' => 'La revisión debe enviarse a moderación antes de ser rechazada.',
                ]);
            }

            if ($currentRevision->moderations()->exists()) {
                throw ValidationException::withMessages([
                    'revision' => 'Esta revisión ya tiene una decisión de moderación.',
                ]);
            }

            if (trim($reason) === '') {
                throw ValidationException::withMessages([
                    'reason' => 'Debe indicar el motivo del rechazo.',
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
