<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Moderation;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
    /** Filtros de estado que distinguen el borrador del envío a revisión (ambos son pending en la base). */
    public const string FILTER_DRAFT = 'draft';

    public const string FILTER_IN_REVIEW = 'in_review';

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
     *         submitted_at: string|null,
     *         material: string|null,
     *         work_type: string|null,
     *         cover_url: string|null,
     *         approved_at: Carbon|null
     *     }|null,
     *     can_edit: bool,
     *     can_start_new_revision: bool,
     *     can_create_correction: bool,
     *     can_delete: bool,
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
                    self::FILTER_DRAFT,
                    self::FILTER_IN_REVIEW,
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
            ->with([
                'latestRevision',
                'latestRevision.material:id,name',
                'latestRevision.workType:id,name',
                // Solo la primera foto, como portada de la tarjeta.
                'latestRevision.photos' => fn (HasMany $photos) => $photos
                    ->orderBy('display_order')->orderBy('id')->limit(1),
                'latestRevision.moderations' => fn (HasMany $moderations) => $moderations
                    ->where('decision', Experience::STATUS_APPROVED)
                    ->select('id', 'experience_revision_id', 'decision', 'reviewed_at'),
            ]);

        if ($status === self::FILTER_DRAFT || $status === self::FILTER_IN_REVIEW) {
            $this->whereSubmitted(
                $query->where('status', Experience::STATUS_PENDING),
                $status === self::FILTER_IN_REVIEW,
            );
        } elseif ($status !== null) {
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
                        'material' => $revision->material?->name,
                        'work_type' => $revision->workType?->name,
                        'cover_url' => $revision->photos->isEmpty()
                            ? null
                            : route('experience-photos.show', $revision->photos->first()),
                        'approved_at' => $this->approvedAt($revision),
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
                    'can_delete' => Gate::forUser($user)->allows('delete', $experience),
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
     * Cantidad de experiencias propias por estado, para las pestañas del listado.
     *
     * @return array{all: int, draft: int, in_review: int, approved: int, rejected: int}
     */
    public function statusCounts(User $user): array
    {
        if (Gate::forUser($user)->denies('viewOwnList', Experience::class)) {
            throw new AuthorizationException(
                __('experiences.own_list_forbidden')
            );
        }

        /** @var array<string, int> $byStatus */
        $byStatus = Experience::query()
            ->where('user_id', $user->id)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();

        $pending = $byStatus[Experience::STATUS_PENDING] ?? 0;
        $inReview = $pending === 0 ? 0 : $this->whereSubmitted(
            Experience::query()->where('user_id', $user->id)->where('status', Experience::STATUS_PENDING),
            true,
        )->count();

        return [
            'all' => array_sum($byStatus),
            'draft' => $pending - $inReview,
            'in_review' => $inReview,
            'approved' => $byStatus[Experience::STATUS_APPROVED] ?? 0,
            'rejected' => $byStatus[Experience::STATUS_REJECTED] ?? 0,
        ];
    }

    /**
     * @param  Builder<Experience>  $query
     * @return Builder<Experience>
     */
    private function whereSubmitted(Builder $query, bool $submitted): Builder
    {
        return $query->whereHas('latestRevision', function (Builder $revision) use ($submitted): void {
            $submitted ? $revision->whereNotNull('submitted_at') : $revision->whereNull('submitted_at');
        });
    }

    private function approvedAt(ExperienceRevision $revision): ?Carbon
    {
        $reviewedAt = $revision->moderations
            ->map(fn (Moderation $moderation): mixed => $moderation->getAttribute('reviewed_at'))
            ->filter(fn (mixed $date): bool => $date instanceof DateTimeInterface)
            ->sort()
            ->last();

        return $reviewedAt instanceof DateTimeInterface ? Carbon::instance($reviewedAt) : null;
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
