<?php

namespace App\Actions\Moderations;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApproveExperienceRevision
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
        ?string $observation = null
    ): void {
        if (! $moderator->can('experiences.moderate')) {
            throw new AuthorizationException(
                'No está autorizado para moderar experiencias.'
            );
        }

        $experience = $revision->experience;

        if ($experience->status !== Experience::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'experience' => 'Solo una experiencia pendiente puede ser aprobada.',
            ]);
        }

        $latestRevisionId = $experience
            ->revisions()
            ->orderByDesc('version_number')
            ->value('id');

        if ($latestRevisionId !== $revision->id) {
            throw ValidationException::withMessages([
                'revision' => 'Solo la revisión vigente puede ser aprobada.',
            ]);
        }

        DB::transaction(function () use (
            $experience,
            $revision,
            $moderator,
            $observation
        ): void {
            $experience->update([
                'status' => Experience::STATUS_APPROVED,
            ]);

            $this->createModerationRecord->execute(
                $revision,
                $moderator,
                Experience::STATUS_APPROVED,
                now(),
                null,
                $observation !== null ? trim($observation) : null
            );
        });
    }
}
