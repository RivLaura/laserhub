<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @phpstan-type AdminAuthor array{id: int, name: string, last_name: string}
 * @phpstan-type AdminRevision array{id: int, version_number: int, title: string, submitted_at: string|null, moderation: array{decision: string, reviewed_at: string}|null}
 */
class AdminExperienceSummary
{
    /** @return Builder<Experience> */
    public function query(): Builder
    {
        return Experience::query()
            ->select(['id', 'user_id', 'status', 'created_at', 'updated_at'])
            ->with([
                'user:id,name,last_name',
                'latestRevision' => static function (HasOne $revision): void {
                    $revision->select([
                        'experience_revisions.id',
                        'experience_revisions.experience_id',
                        'experience_revisions.version_number',
                        'experience_revisions.title',
                        'experience_revisions.submitted_at',
                    ]);
                },
                'latestRevision.moderations:id,experience_revision_id,decision,reviewed_at',
            ]);
    }

    /** @return array{id: int, status: string, author: AdminAuthor} */
    public function experience(Experience $experience): array
    {
        return [
            'id' => $experience->id,
            'status' => $experience->status,
            'author' => [
                'id' => $experience->user->id,
                'name' => $experience->user->name,
                'last_name' => $experience->user->last_name,
            ],
        ];
    }

    /** @return AdminRevision|null */
    public function revision(Experience $experience): ?array
    {
        $revision = $experience->latestRevision;

        if ($revision === null) {
            return null;
        }

        $moderation = $revision->moderations->first();

        return [
            'id' => $revision->id,
            'version_number' => $revision->version_number,
            'title' => $revision->title,
            'submitted_at' => $revision->getAttribute('submitted_at')?->toISOString(),
            'moderation' => $moderation === null ? null : [
                'decision' => $moderation->decision,
                'reviewed_at' => $moderation->getAttribute('reviewed_at')->toISOString(),
            ],
        ];
    }
}
