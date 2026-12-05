<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Moderation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * @phpstan-type RejectionSummary array{
 *     revision_id: int,
 *     version_number: int,
 *     decision: string,
 *     reason: string|null,
 *     observation: string|null,
 *     reviewed_at: \Illuminate\Support\Carbon
 * }
 */
class ListOwnExperiences
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array{
     *     id: int,
     *     status: string,
     *     created_at: CarbonImmutable|null,
     *     updated_at: CarbonImmutable|null,
     *     latest_revision: array{
     *         id: int,
     *         version_number: int,
     *         title: string,
     *         submitted_at: string|null
     *     }|null,
     *     can_edit: bool,
     *     can_start_new_revision: bool,
     *     can_create_correction: bool,
     *     latest_rejection: RejectionSummary|null
     * }>
     */
    public function execute(
        User $user,
        array $filters = []
    ): LengthAwarePaginator {
        if (Gate::forUser($user)->denies('viewOwnList', Experience::class)) {
            throw new AuthorizationException(
                __('experiences.own_list_forbidden')
            );
        }

        $validated = Validator::make($filters, [
            'status' => [
                'nullable',
                'string',
                Rule::in([
                    Experience::STATUS_PENDING,
                    Experience::STATUS_APPROVED,
                    Experience::STATUS_REJECTED,
                ]),
            ],
            'search' => ['nullable', 'string', 'max:100'],
            'sort_by' => [
                'sometimes',
                'string',
                Rule::in(['created_at', 'updated_at', 'id']),
            ],
            'sort_direction' => [
                'sometimes',
                'string',
                Rule::in(['asc', 'desc']),
            ],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ])->validate();

        $status = $validated['status'] ?? null;
        $search = trim((string) ($validated['search'] ?? ''));
        $sortBy = (string) ($validated['sort_by'] ?? 'created_at');
        $sortDirection = ($validated['sort_direction'] ?? 'desc') === 'asc'
            ? 'asc'
            : 'desc';
        $perPage = (int) ($validated['per_page'] ?? 15);
        $query = Experience::query()
            ->where('user_id', $user->id)
            ->with('latestRevision');

        if ($status !== null) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $query->whereHas(
                'latestRevision',
                function (Builder $revisionQuery) use ($search): void {
                    $revisionQuery->where(
                        'title',
                        'like',
                        '%'.$search.'%'
                    );
                }
            );
        }

        $query->orderBy($sortBy, $sortDirection);

        if ($sortBy !== 'id') {
            $query->orderBy('id', 'desc');
        }

        $paginator = $query->paginate($perPage);
        $experienceIds = $paginator->getCollection()
            ->map(fn (Experience $experience): int => $experience->id)
            ->all();
        $latestRejections = $this->latestRejections($experienceIds);

        $items = $paginator->getCollection()->map(
            function (Experience $experience) use ($user, $latestRejections): array {
                /** @var ExperienceRevision|null $revision */
                $revision = $experience->latestRevision;
                $latestRejection = $latestRejections[$experience->id] ?? null;

                return [
                    'id' => $experience->id,
                    'status' => $experience->status,
                    'created_at' => $experience->created_at,
                    'updated_at' => $experience->updated_at,
                    'latest_revision' => $revision === null ? null : [
                        'id' => $revision->id,
                        'version_number' => $revision->version_number,
                        'title' => $revision->title,
                        'submitted_at' => $revision->submitted_at,
                    ],
                    'can_edit' => $revision !== null
                        && Gate::forUser($user)
                            ->allows('update', $revision),
                    'can_start_new_revision' => Gate::forUser($user)
                        ->allows('resubmitApproved', $experience),
                    'can_create_correction' => $revision !== null
                        && $latestRejection !== null
                        && $latestRejection['revision_id'] === $revision->id
                        && Gate::forUser($user)->allows('correctRejected', $experience),
                    'latest_rejection' => $latestRejection,
                ];
            }
        );

        return (new LengthAwarePaginator(
            $items,
            $paginator->total(),
            $paginator->perPage(),
            $paginator->currentPage(),
            [
                'path' => $paginator->path(),
                'pageName' => $paginator->getPageName(),
            ]
        ))->appends($validated);
    }

    /**
     * @param  array<int, int>  $experienceIds
     * @return array<int, RejectionSummary>
     */
    private function latestRejections(array $experienceIds): array
    {
        if ($experienceIds === []) {
            return [];
        }

        $latestRejectionId = Moderation::query()
            ->join('experience_revisions', 'experience_revisions.id', '=', 'moderations.experience_revision_id')
            ->whereColumn('experience_revisions.experience_id', 'experiences.id')
            ->where('moderations.decision', Experience::STATUS_REJECTED)
            ->orderByDesc('experience_revisions.version_number')
            ->orderByDesc('moderations.reviewed_at')
            ->orderByDesc('moderations.id')
            ->select('moderations.id')
            ->limit(1);

        $moderations = Moderation::query()
            ->whereIn('id', Experience::query()
                ->whereKey($experienceIds)
                ->selectSub($latestRejectionId, 'latest_rejection_id'))
            ->with('experienceRevision:id,experience_id,version_number')
            ->get(['id', 'experience_revision_id', 'decision', 'reason', 'observation', 'reviewed_at']);

        $summaries = [];

        foreach ($moderations as $moderation) {
            $revision = $moderation->experienceRevision;

            if ($revision === null) {
                continue;
            }

            $summaries[$revision->experience_id] = [
                'revision_id' => $revision->id,
                'version_number' => $revision->version_number,
                'decision' => $moderation->decision,
                'reason' => $moderation->reason,
                'observation' => $moderation->observation,
                'reviewed_at' => Carbon::instance($moderation->getAttribute('reviewed_at')),
            ];
        }

        return $summaries;
    }
}
