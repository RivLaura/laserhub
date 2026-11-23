<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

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
     *     can_start_new_revision: bool
     * }>
     */
    public function execute(
        User $user,
        array $filters = []
    ): LengthAwarePaginator {
        if (
            ! $user->hasVerifiedEmail()
            || ! $user->can('experiences.update-own')
        ) {
            throw new AuthorizationException(
                'No tiene permisos para consultar sus experiencias.'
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

        $items = $paginator->getCollection()->map(
            function (Experience $experience) use ($user): array {
                /** @var ExperienceRevision|null $revision */
                $revision = $experience->latestRevision;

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
}
