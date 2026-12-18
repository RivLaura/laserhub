<?php

namespace App\Actions\Users;

use App\Http\Responses\AdminPagination;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ListAdminUsers
{
    public const array SORT_COLUMNS = ['created_at', 'name', 'last_name', 'id'];

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array{id: int, name: string, last_name: string, email: string, roles: list<string>, is_verified: bool, created_at: string|null, avatar_url: string|null}>
     */
    public function execute(User $actor, array $filters = []): LengthAwarePaginator
    {
        Gate::forUser($actor)->authorize('viewAdminList', User::class);

        $validated = Validator::make($filters, [
            'search' => ['nullable', 'string', 'max:100'],
            'verified' => ['sometimes', 'required', 'boolean'],
            'sort_by' => ['sometimes', 'required', 'string', Rule::in(self::SORT_COLUMNS)],
            'sort_direction' => ['sometimes', 'required', 'string', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'required', 'integer', 'between:1,'.AdminPagination::MAX_PAGE],
            'per_page' => ['sometimes', 'required', 'integer', 'between:1,100'],
        ])->validate();

        $query = User::query()
            ->select(['id', 'name', 'last_name', 'email', 'email_verified_at', 'avatar_path', 'created_at'])
            ->with('roles:id,name');

        if (array_key_exists('verified', $validated)) {
            $query->whereNull('email_verified_at', not: (bool) $validated['verified']);
        }

        $search = trim((string) ($validated['search'] ?? ''));

        if ($search !== '') {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

            $query->where(function (Builder $user) use ($pattern): void {
                $user->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("last_name LIKE ? ESCAPE '!'", [$pattern]);
            });
        }

        $sortBy = $validated['sort_by'] ?? 'created_at';
        $query->orderBy($sortBy, $validated['sort_direction'] ?? 'desc');

        if ($sortBy !== 'id') {
            $query->orderByDesc('id');
        }

        return $query
            ->paginate(perPage: (int) ($validated['per_page'] ?? 15), page: (int) ($validated['page'] ?? 1))
            ->appends($validated)
            ->through(static fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'last_name' => $user->last_name,
                'email' => $user->email,
                'roles' => array_values(array_map(
                    static fn (mixed $roleName): string => (string) $roleName,
                    $user->getRoleNames()->sort(SORT_STRING)->all(),
                )),
                'is_verified' => $user->hasVerifiedEmail(),
                'created_at' => $user->created_at?->toISOString(),
                'avatar_url' => $user->avatar_path === null ? null : route('users.photo', [
                    'user' => $user->id,
                    'v' => substr(md5($user->avatar_path), 0, 10),
                ]),
            ]);
    }

    /** @return array{registered: int, verified: int, unverified: int} */
    public function totals(User $actor): array
    {
        Gate::forUser($actor)->authorize('viewAdminList', User::class);

        $counts = User::query()->toBase()
            ->selectRaw('COUNT(*) AS registered, COUNT(email_verified_at) AS verified')
            ->firstOrFail();

        $registered = (int) $counts->registered;
        $verified = (int) $counts->verified;

        return [
            'registered' => $registered,
            'verified' => $verified,
            'unverified' => $registered - $verified,
        ];
    }
}
