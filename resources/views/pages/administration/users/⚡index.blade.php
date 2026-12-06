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
        <h1 class="text-3xl font-bold tracking-tight text-[#172554] sm:text-4xl dark:text-zinc-100">{{ __('administration.users') }}</h1>
        <p class="text-base text-[#334155] dark:text-zinc-300">{{ __('administration.users_description') }}</p>
    </header>

    @if ($totals !== null)
        <dl aria-label="{{ __('administration.users_totals') }}" class="grid gap-4 sm:grid-cols-3">
            @foreach ([
                'registered' => ['users_registered', 'users', 'bg-blue-50 text-[#3156A3] dark:bg-blue-950 dark:text-blue-200'],
                'verified' => ['verified_filter', 'check', 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'],
                'unverified' => ['unverified', 'envelope', 'bg-violet-50 text-[#5B3293] dark:bg-violet-950 dark:text-violet-200'],
            ] as $key => [$label, $icon, $colors])
                <div class="flex min-w-0 items-center gap-4 rounded-xl border border-slate-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-800">
                    <span class="grid size-12 shrink-0 place-items-center rounded-lg {{ $colors }}">
                        <flux:icon :name="$icon" class="size-6" aria-hidden="true" />
                    </span>
                    <div class="min-w-0 [overflow-wrap:anywhere]">
                        <dt class="text-sm font-semibold">{{ __('administration.'.$label) }}</dt>
                        <dd data-user-total="{{ $key }}" class="text-3xl font-bold tabular-nums">{{ $totals[$key] }}</dd>
                    </div>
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
            <div class="hidden min-w-0 overflow-x-auto lg:block">
                <table class="w-full text-left text-sm">
                    <caption class="sr-only">{{ __('administration.users') }}</caption>
                    <thead class="border-b border-slate-200 text-[#172554] dark:border-zinc-700 dark:text-zinc-100">
                        <tr>
                            @foreach ($columns as $column => $label)
                                @php
                                    $sortable = in_array($column, \App\Actions\Users\ListAdminUsers::SORT_COLUMNS, true);
                                    $active = $sortable && $sortColumn === $column;
                                @endphp
                                <th scope="col" class="px-2 py-2"
                                    @if ($active) aria-sort="{{ $sortDirection === 'asc' ? 'ascending' : 'descending' }}" @endif
                                >
                                    @if ($sortable)
                                        <button
                                            type="button"
                                            wire:click="sortBy('{{ $column }}')"
                                            wire:loading.attr="disabled"
                                            aria-label="{{ __('administration.sort_column', ['column' => __('administration.'.$label)]) }}"
                                            class="inline-flex min-h-11 items-center gap-1 rounded-sm text-left hover:text-[#3156A3] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:hover:text-blue-200 dark:focus-visible:outline-[#C4B5FD]"
                                        >
                                            {{ __('administration.'.$label) }}
                                            <flux:icon :name="$active ? ($sortDirection === 'asc' ? 'chevron-up' : 'chevron-down') : 'arrows-up-down'" class="size-4 shrink-0 text-[#475569] dark:text-zinc-300" aria-hidden="true" />
                                        </button>
                                    @else
                                        {{ __('administration.'.$label) }}
                                    @endif
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-zinc-700">
                        @foreach ($users as $user)
                            <tr wire:key="user-row-{{ $user['id'] }}">
                                @foreach ($columns as $column => $label)
                                    <td class="px-2 py-3 align-top [overflow-wrap:anywhere]">
                                        @if ($column === 'created_at')
                                            {{ $user['created_at'] === null ? __('administration.date_unavailable') : \Illuminate\Support\Carbon::parse($user['created_at'])->timezone(config('app.timezone'))->format('d/m/Y') }}
                                        @elseif ($column === 'is_verified')
                                            <flux:badge size="sm" :color="$user['is_verified'] ? 'emerald' : 'violet'">
                                                {{ __('administration.'.($user['is_verified'] ? 'verified' : 'unverified')) }}
                                            </flux:badge>
                                        @elseif ($column === 'roles')
                                            @forelse ($user['roles'] as $role)
                                                <flux:badge size="sm" color="blue" class="mb-1 max-w-full whitespace-normal">{{ $role }}</flux:badge>
                                            @empty
                                                <span class="text-slate-600 dark:text-zinc-300">{{ __('administration.no_roles') }}</span>
                                            @endforelse
                                        @else
                                            {{ $user[$column] }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <ul class="space-y-3 lg:hidden">
                @foreach ($users as $user)
                    <li wire:key="user-card-{{ $user['id'] }}" class="rounded-lg border border-slate-200 p-3 dark:border-zinc-700">
                        <dl class="grid grid-cols-2 gap-2 text-sm [overflow-wrap:anywhere]">
                            @foreach ($columns as $column => $label)
                                <dt class="font-semibold">{{ __('administration.'.$label) }}</dt>
                                <dd>
                                    @if ($column === 'created_at')
                                        {{ $user['created_at'] === null ? __('administration.date_unavailable') : \Illuminate\Support\Carbon::parse($user['created_at'])->timezone(config('app.timezone'))->format('d/m/Y') }}
                                    @elseif ($column === 'is_verified')
                                        {{ __('administration.'.($user['is_verified'] ? 'verified' : 'unverified')) }}
                                    @elseif ($column === 'roles')
                                        {{ $user['roles'] === [] ? __('administration.no_roles') : implode(', ', $user['roles']) }}
                                    @else
                                        {{ $user[$column] }}
                                    @endif
                                </dd>
                            @endforeach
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
