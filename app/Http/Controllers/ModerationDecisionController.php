<?php

namespace App\Http\Controllers;

use App\Actions\Moderations\ApproveExperienceRevision;
use App\Actions\Moderations\RejectExperienceRevision;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ModerationDecisionController extends Controller
{
    public function approve(
        Request $request,
        ApproveExperienceRevision $action,
        string $experience,
        string $revision
    ): JsonResponse {
        /** @var User $moderator */
        $moderator = $request->user();

        $revisionModel = $this->resolveRevision(
            $moderator,
            $experience,
            $revision
        );

        /** @var array{observation?: string|null} $validated */
        $validated = $request->validate([
            'observation' => [
                'sometimes',
                'nullable',
                'string',
                'max:2000',
            ],
        ]);

        $action->execute(
            $moderator,
            $revisionModel,
            $validated['observation'] ?? null
        );

        return $this->decisionResponse($revisionModel);
    }

    public function reject(
        Request $request,
        RejectExperienceRevision $action,
        string $experience,
        string $revision
    ): JsonResponse {
        /** @var User $moderator */
        $moderator = $request->user();

        $revisionModel = $this->resolveRevision(
            $moderator,
            $experience,
            $revision
        );

        /** @var array{
         *     reason: string,
         *     observation?: string|null
         * } $validated
         */
        $validated = $request->validate([
            'reason' => [
                'required',
                'string',
                'max:2000',
            ],
            'observation' => [
                'sometimes',
                'nullable',
                'string',
                'max:2000',
            ],
        ]);

        $action->execute(
            $moderator,
            $revisionModel,
            $validated['reason'],
            $validated['observation'] ?? null
        );

        return $this->decisionResponse($revisionModel);
    }

    private function resolveRevision(
        User $moderator,
        string $experienceId,
        string $revisionId
    ): ExperienceRevision {
        Gate::forUser($moderator)->authorize('viewModerationQueue', Experience::class);

        // El soft delete excluye experiencias eliminadas.
        $experience = Experience::query()
            ->whereKey($experienceId)
            ->firstOrFail();

        Gate::forUser($moderator)->authorize(
            'moderate',
            $experience
        );

        // Impedir que se utilicen IDs de otra experiencia.
        return $experience->revisions()
            ->whereKey($revisionId)
            ->firstOrFail();
    }

    private function decisionResponse(
        ExperienceRevision $revision
    ): JsonResponse {
        // Recuperar la decisión registrada por la Action.
        $moderation = $revision->moderations()
            ->orderByDesc('id')
            ->firstOrFail();

        $experience = $revision->experience()
            ->firstOrFail();

        return response()->json([
            'experience' => [
                'id' => $experience->id,
                'status' => $experience->status,
            ],
            'revision' => [
                'id' => $revision->id,
                'version_number' => $revision->version_number,
            ],
            'moderation' => $moderation->only([
                'id',
                'moderator_id',
                'decision',
                'reason',
                'observation',
                'reviewed_at',
            ]),
        ]);
    }
}
