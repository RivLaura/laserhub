<?php

namespace App\Actions\Experiences;

use App\Http\Responses\AdminPagination;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * @phpstan-import-type AdminAuthor from AdminExperienceSummary
 * @phpstan-import-type AdminRevision from AdminExperienceSummary
 */
class ListAdminExperiences
{
    public const array SORT_COLUMNS = ['created_at', 'updated_at', 'id'];

    public function __construct(private AdminExperienceSummary $summary) {}

    /**
     * El conteo, la página y las relaciones se leen en la misma transacción.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array{id: int, status: string, author: AdminAuthor, created_at: string|null, updated_at: string|null, latest_revision: AdminRevision|null}>
     */
    public function execute(User $actor, array $filters = []): LengthAwarePaginator
    {
        Gate::forUser($actor)->authorize('viewAdminList', Experience::class);

        $validated = Validator::make($filters, [
            'status' => ['sometimes', 'required', 'string', Rule::in([
                Experience::STATUS_PENDING,
                Experience::STATUS_APPROVED,
                Experience::STATUS_REJECTED,
            ])],
            'submitted' => ['sometimes', 'required', 'boolean'],
            'search' => ['nullable', 'string', 'max:100'],
            'sort_by' => ['sometimes', 'required', 'string', Rule::in(self::SORT_COLUMNS)],
            'sort_direction' => ['sometimes', 'required', 'string', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'required', 'integer', 'between:1,'.AdminPagination::MAX_PAGE],
            'per_page' => ['sometimes', 'required', 'integer', 'between:1,100'],
        ])->validate();

        $query = $this->summary->query();

        if (isset($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        $search = trim((string) ($validated['search'] ?? ''));
        $submitted = isset($validated['submitted']) ? (bool) $validated['submitted'] : null;

        if ($search !== '') {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

            // Coincide con el título vigente o con el nombre o el apellido de quien publicó.
            /** @param Builder<Experience> $matches */
            $query->where(static function (Builder $matches) use ($pattern): void {
                $matches->whereHas(
                    'latestRevision',
                    /** @param Builder<ExperienceRevision> $revision */
                    static function (Builder $revision) use ($pattern): void {
                        $revision->whereRaw("experience_revisions.title LIKE ? ESCAPE '!'", [$pattern]);
                    },
                )->orWhereHas(
                    'user',
                    /** @param Builder<User> $author */
                    static function (Builder $author) use ($pattern): void {
                        $author->whereRaw("users.name LIKE ? ESCAPE '!'", [$pattern])
                            ->orWhereRaw("users.last_name LIKE ? ESCAPE '!'", [$pattern]);
                    },
                );
            });
        }

        if ($submitted !== null) {
            /** @param Builder<ExperienceRevision> $revision */
            $query->whereHas('latestRevision', static function (Builder $revision) use ($submitted): void {
                $revision->whereNull('experience_revisions.submitted_at', not: $submitted);
            });
        }

        $sortBy = $validated['sort_by'] ?? 'created_at';
        $query->orderBy($sortBy, $validated['sort_direction'] ?? 'desc');

        if ($sortBy !== 'id') {
            $query->orderByDesc('id');
        }

        return DB::transaction(fn (): LengthAwarePaginator => $query
            ->paginate(perPage: (int) ($validated['per_page'] ?? 15), page: (int) ($validated['page'] ?? 1))
            ->appends($validated)
            ->through(fn (Experience $experience): array => [
                ...$this->summary->experience($experience),
                'created_at' => $experience->created_at?->toISOString(),
                'updated_at' => $experience->updated_at?->toISOString(),
                'latest_revision' => $this->summary->revision($experience),
            ]));
    }

    /** @return array{approved: int, rejected: int} */
    public function statusTotals(User $actor): array
    {
        Gate::forUser($actor)->authorize('viewAdminList', Experience::class);

        $counts = Experience::query()->toBase()
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) AS approved, COUNT(CASE WHEN status = ? THEN 1 END) AS rejected', [
                Experience::STATUS_APPROVED,
                Experience::STATUS_REJECTED,
            ])
            ->firstOrFail();

        return ['approved' => (int) $counts->approved, 'rejected' => (int) $counts->rejected];
    }
}
