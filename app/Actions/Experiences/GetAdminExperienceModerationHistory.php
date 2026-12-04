<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\Moderation;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * @phpstan-type ModerationDecision array{
 *     id: int, revision_id: int, version_number: int, decision: string, reviewed_at: string,
 *     moderator: array{id: int, name: string, last_name: string}, reason: string|null, observation: string|null
 * }
 */
class GetAdminExperienceModerationHistory
{
    /**
     * @return array{
     *     experience: array{id: int, status: string},
     *     latest_revision: array{id: int, version_number: int, submitted_at: string|null}|null,
     *     decisions: list<ModerationDecision>
     * }
     */
    public function execute(User $actor, int $experienceId): array
    {
        Gate::forUser($actor)->authorize('viewAdminList', Experience::class);

        return DB::transaction(function () use ($experienceId): array {
            $experience = Experience::query()
                ->select(['id', 'status'])
                ->with(['latestRevision' => static function (HasOne $revision): void {
                    $revision->select([
                        'experience_revisions.id',
                        'experience_revisions.experience_id',
                        'experience_revisions.version_number',
                        'experience_revisions.submitted_at',
                    ]);
                }])
                ->findOrFail($experienceId);

            $latestRevision = $experience->latestRevision;
            $moderations = Moderation::query()
                ->select(['id', 'experience_revision_id', 'moderator_id', 'decision', 'reviewed_at', 'reason', 'observation'])
                ->whereIn('experience_revision_id', $experience->revisions()->select('id'))
                ->with(['experienceRevision:id,version_number', 'moderator:id,name,last_name'])
                ->orderByDesc('reviewed_at')
                ->orderByDesc('moderations.id')
                ->get();

            $decisions = [];

            foreach ($moderations as $moderation) {
                $decisions[] = [
                    'id' => $moderation->id,
                    'revision_id' => $moderation->experience_revision_id,
                    'version_number' => $moderation->experienceRevision->version_number,
                    'decision' => $moderation->decision,
                    'reviewed_at' => $moderation->getAttribute('reviewed_at')->toISOString(),
                    'moderator' => [
                        'id' => $moderation->moderator_id,
                        'name' => $moderation->moderator->name,
                        'last_name' => $moderation->moderator->last_name,
                    ],
                    'reason' => $moderation->reason,
                    'observation' => $moderation->observation,
                ];
            }

            return [
                'experience' => [
                    'id' => $experience->id,
                    'status' => $experience->status,
                ],
                'latest_revision' => $latestRevision === null ? null : [
                    'id' => $latestRevision->id,
                    'version_number' => $latestRevision->version_number,
                    'submitted_at' => $latestRevision->getAttribute('submitted_at')?->toISOString(),
                ],
                'decisions' => $decisions,
            ];
        });
    }
}
