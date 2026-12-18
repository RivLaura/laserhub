<?php

namespace App\Actions\Moderations;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

class ListPendingModerationRevisions
{
    /**
     * @return LengthAwarePaginator<int, ExperienceRevision>
     */
    public function execute(
        User $moderator,
        int $perPage = 15
    ): LengthAwarePaginator {
        Gate::forUser($moderator)->authorize(
            'viewModerationQueue',
            Experience::class
        );

        return $this->eligibleRevisions()
            ->with([
                'experience.user',
                'material',
                'workType',
                'photos',
            ])
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->paginate(max(1, min($perPage, 100)));
    }

    public function countEligible(User $moderator): int
    {
        Gate::forUser($moderator)->authorize('viewModerationQueue', Experience::class);

        return $this->eligibleRevisions()->count();
    }

    /** @return Builder<ExperienceRevision> */
    private function eligibleRevisions(): Builder
    {
        return ExperienceRevision::query()
            ->whereHas('experience', function (Builder $query): void {
                $query->where(
                    'status',
                    Experience::STATUS_PENDING
                );
            })
            ->whereNotNull('submitted_at')
            ->whereDoesntHave('moderations')
            ->whereHas('photos', function (Builder $query): void {
                $query
                    ->whereIn(
                        'mime_type',
                        (array) config('photos.allowed_mime_types')
                    )
                    ->where('file_size', '>', 0)
                    ->where(
                        'file_size',
                        '<=',
                        (int) config('photos.max_size_kb') * 1024
                    );
            })
            ->whereRaw("TRIM(experience_revisions.title) <> ''")
            ->whereRaw("TRIM(experience_revisions.description) <> ''")
            ->whereRaw("TRIM(experience_revisions.result) <> ''")
            ->whereNotExists(function (QueryBuilder $query): void {
                $query
                    ->selectRaw('1')
                    ->from('experience_revisions as newer')
                    ->whereColumn(
                        'newer.experience_id',
                        'experience_revisions.experience_id'
                    )
                    ->whereColumn(
                        'newer.version_number',
                        '>',
                        'experience_revisions.version_number'
                    );
            });
    }
}
