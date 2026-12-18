<?php

use App\Actions\Users\ListAdminUsers;
use App\Http\Responses\AdminPagination;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

new class extends Component
{
    public mixed $search = '';

    public mixed $verified = '';

    public mixed $page = 1;

    public mixed $sortColumn = 'created_at';

    public mixed $sortDirection = 'desc';

    public function boot(): void
    {
        Gate::authorize('viewAdminList', User::class);
    }

    public function mount(Request $request): void
    {
        $query = $request->query() + ['search' => '', 'verified' => '', 'page' => 1, 'sort_by' => 'created_at', 'sort_direction' => 'desc'];
        $this->search = $query['search'];
        $this->verified = $query['verified'];
        $this->page = $query['page'];
        $this->sortColumn = $query['sort_by'];
        $this->sortDirection = $query['sort_direction'];
    }

    public function updated(string $property): void
    {
        if (in_array(explode('.', $property)[0], ['search', 'verified', 'sortColumn', 'sortDirection'], true)) {
            $this->page = 1;
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'verified', 'page', 'sortColumn', 'sortDirection');
    }

    public function sortBy(mixed $column): void
    {
        $this->sortDirection = $column === $this->sortColumn && $this->sortDirection === 'asc' ? 'desc' : 'asc';
        $this->sortColumn = $column;
        $this->page = 1;
    }

    public function goToPage(mixed $page): void
    {
        $this->page = $page;
    }

    public function render()
    {
        $users = null;
        $queryError = null;
        $totals = null;

        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        $hasSearch = is_string($this->search) && trim($this->search) !== '';
        $hasVerificationFilter = $this->verified !== '';

        try {
            if (! is_int($this->page) && ! is_string($this->page)) {
                throw ValidationException::withMessages(['page' => __('administration.invalid_filters')]);
            }

            $filters = [
                'search' => $this->search,
                'page' => $this->page,
                'sort_by' => $this->sortColumn,
                'sort_direction' => $this->sortDirection,
            ];

            if ($hasVerificationFilter) {
                $filters['verified'] = $this->verified;
            }

            $action = app(ListAdminUsers::class);
            $users = $action->execute($actor, $filters);
            $totals = $action->totals($actor);
        } catch (ValidationException) {
            $queryError = 'invalid_filters';
        } catch (QueryException $exception) {
            report($exception);
            $queryError = 'read_error';
        }

        $emptyMessage = match (true) {
            $users !== null && $users->currentPage() > $users->lastPage() => 'page_empty',
            $hasSearch || $hasVerificationFilter => 'filtered_empty',
            default => 'empty',
        };

        return $this->view([
            'users' => $users,
            'totals' => $totals,
            'queryError' => $queryError,
            'emptyMessage' => $emptyMessage,
            'maxPage' => AdminPagination::MAX_PAGE,
        ])->title(__('administration.users'));
    }
};
?>

<div class="w-full min-w-0 space-y-6">
    <header class="space-y-2">
        <h1 class="font-display text-4xl leading-none font-extrabold tracking-[-0.03em] text-night [font-stretch:75%]! sm:text-5xl dark:text-zinc-100">{{ __('administration.users') }}</h1>
        <p class="text-base text-[#334155] dark:text-zinc-300">{{ __('administration.users_description') }}</p>
    </header>

    @if ($totals !== null)
        <dl aria-label="{{ __('administration.users_totals') }}" class="stat-strip grid overflow-hidden rounded-3xl bg-night text-white max-sm:divide-y max-sm:divide-white/10 sm:grid-cols-3 sm:divide-x sm:divide-white/10">
            @foreach ([
                'registered' => ['users_registered', 'users', 'bg-blue-50 text-brand dark:bg-blue-950 dark:text-blue-200'],
                'verified' => ['verified_filter', 'check', 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'],
                'unverified' => ['unverified', 'envelope', 'bg-violet-50 text-[#5B3293] dark:bg-violet-950 dark:text-violet-200'],
            ] as $key => [$label, $icon, $colors])
                <div class="flex min-w-0 flex-col gap-4 p-6 sm:p-7">
                    <dt class="flex min-w-0 items-center gap-3 text-sm text-white/65 [overflow-wrap:anywhere]">
                <span class="grid size-9 shrink-0 place-items-center rounded-full bg-white/10 text-beam-300">
                    <flux:icon :name="$icon" class="size-4.5" aria-hidden="true" />
                </span>
                {{ __('administration.'.$label) }}
            </dt>
                    <dd data-user-total="{{ $key }}" class="font-display text-5xl leading-none font-extrabold tabular-nums [font-stretch:75%]!">{{ $totals[$key] }}</dd>
                </div>
            @endforeach
        </dl>
    @endif

    @php
        $columns = [
            'id' => 'id',
            'name' => 'name',
            'last_name' => 'last_name',
            'email' => 'email',
            'roles' => 'roles',
            'is_verified' => 'verification',
            'created_at' => 'created_at',
        ];
    @endphp

    <flux:card class="space-y-4">
        <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] sm:items-end">
            <flux:input wire:model.live.debounce.350ms="search" :label="__('administration.search')" icon="magnifying-glass" :placeholder="__('administration.search_user_placeholder')" maxlength="100" type="search" />
            <flux:select wire:model.live="verified" :label="__('administration.verification')">
                <flux:select.option value="">{{ __('administration.all') }}</flux:select.option>
                <flux:select.option value="1">{{ __('administration.verified_filter') }}</flux:select.option>
                <flux:select.option value="0">{{ __('administration.unverified') }}</flux:select.option>
            </flux:select>
            <flux:button wire:click="clearFilters" wire:loading.attr="disabled" class="min-h-11">{{ __('administration.clear') }}</flux:button>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 lg:hidden">
            <flux:select wire:model.live="sortColumn" :label="__('administration.sort_by')">
                @foreach (\App\Actions\Users\ListAdminUsers::SORT_COLUMNS as $column)
                    <flux:select.option :value="$column">{{ __('administration.'.$columns[$column]) }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="sortDirection" :label="__('administration.sort_direction')">
                <flux:select.option value="asc">{{ __('administration.sort_ascending') }}</flux:select.option>
                <flux:select.option value="desc">{{ __('administration.sort_descending') }}</flux:select.option>
            </flux:select>
        </div>

        <div role="status" aria-live="polite">
            <p wire:loading>{{ __('administration.loading') }}</p>
        </div>

        @if ($queryError !== null)
            <div role="alert" class="space-y-2">
                <p class="text-sm text-red-700 dark:text-red-300">{{ __('administration.'.$queryError) }}</p>
                @if ($queryError === 'read_error')
                    <flux:button wire:click="$refresh" wire:loading.attr="disabled" class="min-h-11">{{ __('administration.retry') }}</flux:button>
                @endif
            </div>
        @elseif ($users->isEmpty())
            <p role="status" class="text-sm text-[#334155] dark:text-zinc-300">{{ __('administration.'.$emptyMessage) }}</p>
            @if ($users->currentPage() > 1)
                <flux:button wire:click="goToPage(1)" wire:loading.attr="disabled" class="min-h-11">{{ __('administration.first') }}</flux:button>
            @endif
        @else
            @php
                $initials = static fn (array $user): string => mb_strtoupper(
                    mb_substr((string) ($user['name'] ?? ''), 0, 1).mb_substr((string) ($user['last_name'] ?? ''), 0, 1)
                );
                $registeredAt = static fn (array $user): ?\Illuminate\Support\Carbon => $user['created_at'] === null
                    ? null
                    : \Illuminate\Support\Carbon::parse($user['created_at'])->timezone(config('app.display_timezone'))->locale('es');
                $sortButton = static fn (string $column): array => [
                    'active' => $sortColumn === $column,
                    'icon' => $sortColumn === $column ? ($sortDirection === 'asc' ? 'chevron-up' : 'chevron-down') : 'arrows-up-down',
                ];
                $roleClasses = static fn (string $role): string => $role === 'administrador'
                    ? 'border-beam/30 bg-beam-100 text-beam-800 dark:border-beam-200/30 dark:bg-beam/25 dark:text-beam-200'
                    : 'border-slate-200 bg-slate-100 text-[#334155] dark:border-zinc-600 dark:bg-zinc-700 dark:text-zinc-200';
            @endphp

            <div class="hidden min-w-0 overflow-x-auto lg:block">
                <table class="w-full text-left text-sm">
                    <caption class="sr-only">{{ __('administration.users') }}</caption>
                    <thead class="border-b border-slate-200 text-ink dark:border-zinc-700 dark:text-zinc-100">
                        <tr>
                            <th scope="col" class="px-2 py-2"
                                @if ($sortColumn === 'name') aria-sort="{{ $sortDirection === 'asc' ? 'ascending' : 'descending' }}" @endif
                            >
                                <button
                                    type="button"
                                    wire:click="sortBy('name')"
                                    wire:loading.attr="disabled"
                                    aria-label="{{ __('administration.sort_column', ['column' => __('administration.user')]) }}"
                                    class="inline-flex min-h-11 items-center gap-1 rounded-sm text-left hover:text-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:hover:text-blue-200 dark:focus-visible:outline-beam-200"
                                >
                                    {{ __('administration.user') }}
                                    <flux:icon :name="$sortButton('name')['icon']" class="size-4 shrink-0 text-[#475569] dark:text-zinc-300" aria-hidden="true" />
                                </button>
                            </th>
                            <th scope="col" class="px-2 py-2">{{ __('administration.roles') }}</th>
                            <th scope="col" class="px-2 py-2">{{ __('administration.verification') }}</th>
                            <th scope="col" class="px-2 py-2"
                                @if ($sortColumn === 'created_at') aria-sort="{{ $sortDirection === 'asc' ? 'ascending' : 'descending' }}" @endif
                            >
                                <button
                                    type="button"
                                    wire:click="sortBy('created_at')"
                                    wire:loading.attr="disabled"
                                    aria-label="{{ __('administration.sort_column', ['column' => __('administration.created_at')]) }}"
                                    class="inline-flex min-h-11 items-center gap-1 rounded-sm text-left hover:text-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:hover:text-blue-200 dark:focus-visible:outline-beam-200"
                                >
                                    {{ __('administration.created_at') }}
                                    <flux:icon :name="$sortButton('created_at')['icon']" class="size-4 shrink-0 text-[#475569] dark:text-zinc-300" aria-hidden="true" />
                                </button>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-zinc-700">
                        @foreach ($users as $user)
                            <tr wire:key="user-row-{{ $user['id'] }}" data-user-id="{{ $user['id'] }}">
                                <td class="px-2 py-3 align-middle [overflow-wrap:anywhere]">
                                    <div class="flex min-w-0 items-center gap-3">
                                        @if (($user['avatar_url'] ?? null) !== null)
                                            <img src="{{ $user['avatar_url'] }}" alt="" loading="lazy" class="size-10 shrink-0 rounded-full object-cover">
                                        @else
                                            <span aria-hidden="true" class="grid size-10 shrink-0 place-items-center rounded-full bg-beam-100 text-sm font-bold text-beam-800 dark:bg-beam/25 dark:text-beam-200">{{ $initials($user) }}</span>
                                        @endif
                                        <div class="min-w-0">
                                            <p class="font-semibold text-ink dark:text-zinc-100">{{ $user['name'] }} {{ $user['last_name'] }}</p>
                                            <p class="text-[#475569] dark:text-zinc-400">{{ $user['email'] }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-2 py-3 align-middle">
                                    <ul class="flex flex-wrap gap-1.5" aria-label="{{ __('administration.roles') }}">
                                        @forelse ($user['roles'] as $role)
                                            <li class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-semibold {{ $roleClasses($role) }}">
                                                @if ($role === 'administrador')
                                                    <flux:icon.shield-check class="size-3.5" aria-hidden="true" />
                                                @endif
                                                {{ $role }}
                                            </li>
                                        @empty
                                            <li class="text-slate-600 dark:text-zinc-300">{{ __('administration.no_roles') }}</li>
                                        @endforelse
                                    </ul>
                                    <span class="sr-only">{{ implode(', ', $user['roles']) }}</span>
                                </td>
                                <td class="px-2 py-3 align-middle">
                                    @if ($user['is_verified'])
                                        <span class="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-800 dark:border-emerald-700/60 dark:bg-emerald-950/40 dark:text-emerald-200">
                                            <flux:icon.check-circle class="size-3.5" aria-hidden="true" />
                                            {{ __('administration.verified') }}
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 rounded-full border border-amber-200 bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-900 dark:border-amber-700/60 dark:bg-amber-950/40 dark:text-amber-200">
                                            <flux:icon.clock class="size-3.5" aria-hidden="true" />
                                            {{ __('administration.unverified') }}
                                        </span>
                                    @endif
                                </td>
                                <td class="px-2 py-3 align-middle">
                                    @if ($registeredAt($user) === null)
                                        {{ __('administration.date_unavailable') }}
                                    @else
                                        <time datetime="{{ $registeredAt($user)->toDateString() }}" class="block">{{ $registeredAt($user)->format('d/m/Y') }}</time>
                                        <span class="text-xs text-[#475569] dark:text-zinc-400">{{ $registeredAt($user)->diffForHumans() }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <ul class="space-y-3 lg:hidden">
                @foreach ($users as $user)
                    <li wire:key="user-card-{{ $user['id'] }}" class="space-y-3 rounded-lg border border-slate-200 p-3 dark:border-zinc-700">
                        <div class="flex min-w-0 items-center gap-3 [overflow-wrap:anywhere]">
                            @if (($user['avatar_url'] ?? null) !== null)
                                <img src="{{ $user['avatar_url'] }}" alt="" loading="lazy" class="size-10 shrink-0 rounded-full object-cover">
                            @else
                                <span aria-hidden="true" class="grid size-10 shrink-0 place-items-center rounded-full bg-beam-100 text-sm font-bold text-beam-800 dark:bg-beam/25 dark:text-beam-200">{{ $initials($user) }}</span>
                            @endif
                            <div class="min-w-0">
                                <p class="font-semibold text-ink dark:text-zinc-100">{{ $user['name'] }} {{ $user['last_name'] }}</p>
                                <p class="text-sm text-[#475569] dark:text-zinc-400">{{ $user['email'] }}</p>
                            </div>
                        </div>
                        <dl class="grid grid-cols-2 gap-2 text-sm [overflow-wrap:anywhere]">
                            <dt class="font-semibold">{{ __('administration.roles') }}</dt>
                            <dd>{{ $user['roles'] === [] ? __('administration.no_roles') : implode(', ', $user['roles']) }}</dd>
                            <dt class="font-semibold">{{ __('administration.verification') }}</dt>
                            <dd>{{ __('administration.'.($user['is_verified'] ? 'verified' : 'unverified')) }}</dd>
                            <dt class="font-semibold">{{ __('administration.created_at') }}</dt>
                            <dd>
                                @if ($registeredAt($user) === null)
                                    {{ __('administration.date_unavailable') }}
                                @else
                                    {{ $registeredAt($user)->format('d/m/Y') }}
                                    <span class="block text-xs text-[#475569] dark:text-zinc-400">{{ $registeredAt($user)->diffForHumans() }}</span>
                                @endif
                            </dd>
                        </dl>
                    </li>
                @endforeach
            </ul>

            @if ($users->hasPages())
                <nav aria-label="{{ __('administration.pagination') }}" class="flex flex-wrap items-center gap-3">
                    <flux:button wire:click="goToPage({{ $users->currentPage() - 1 }})" :disabled="$users->onFirstPage()" wire:loading.attr="disabled" class="min-h-11">{{ __('administration.previous') }}</flux:button>
                    <p role="status" class="text-sm">{{ __('administration.page', ['current' => $users->currentPage(), 'last' => min($users->lastPage(), $maxPage)]) }}</p>
                    <flux:button wire:click="goToPage({{ $users->currentPage() + 1 }})" :disabled="! $users->hasMorePages() || $users->currentPage() >= $maxPage" wire:loading.attr="disabled" class="min-h-11">{{ __('administration.next') }}</flux:button>
                </nav>
            @endif
        @endif
    </flux:card>
</div>
