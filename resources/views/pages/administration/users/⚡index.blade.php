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

    public function boot(): void
    {
        Gate::authorize('viewAdminList', User::class);
    }

    public function mount(Request $request): void
    {
        $query = $request->query() + ['search' => '', 'verified' => '', 'page' => 1];
        $this->search = $query['search'];
        $this->verified = $query['verified'];
        $this->page = $query['page'];
    }

    public function updated(string $property): void
    {
        if (in_array(explode('.', $property)[0], ['search', 'verified'], true)) {
            $this->page = 1;
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'verified', 'page');
    }

    public function goToPage(mixed $page): void
    {
        $this->page = $page;
    }

    public function render()
    {
        $users = null;
        $queryError = null;

        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        $hasSearch = is_string($this->search) && trim($this->search) !== '';
        $hasVerificationFilter = $this->verified !== '';

        try {
            if (! is_int($this->page) && ! is_string($this->page)) {
                throw ValidationException::withMessages(['page' => __('administration.invalid_filters')]);
            }

            $filters = ['search' => $this->search, 'page' => $this->page];

            if ($hasVerificationFilter) {
                $filters['verified'] = $this->verified;
            }

            $users = app(ListAdminUsers::class)->execute($actor, $filters);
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
            'queryError' => $queryError,
            'emptyMessage' => $emptyMessage,
            'maxPage' => AdminPagination::MAX_PAGE,
        ])->title(__('administration.users'));
    }
};
?>

<div class="mx-auto w-full max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
    <a href="{{ route('administration.index') }}" wire:navigate class="inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-[#3156A3] hover:text-[#8050C7] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-blue-300">
        <flux:icon.arrow-left class="size-4" aria-hidden="true" />
        {{ __('administration.back') }}
    </a>

    <header class="space-y-2">
        <h1 class="text-3xl font-bold tracking-tight text-[#172554] sm:text-4xl dark:text-zinc-100">{{ __('administration.users') }}</h1>
        <p class="text-sm text-[#334155] dark:text-zinc-300">{{ __('administration.users_description') }}</p>
    </header>

    <flux:card class="space-y-4">
        <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] sm:items-end">
            <flux:input wire:model.live.debounce.350ms="search" :label="__('administration.search')" icon="magnifying-glass" maxlength="100" type="search" />
            <flux:select wire:model.live="verified" :label="__('administration.verification')">
                <flux:select.option value="">{{ __('administration.all') }}</flux:select.option>
                <flux:select.option value="1">{{ __('administration.verified_filter') }}</flux:select.option>
                <flux:select.option value="0">{{ __('administration.unverified') }}</flux:select.option>
            </flux:select>
            <flux:button wire:click="clearFilters" wire:loading.attr="disabled" class="min-h-11">{{ __('administration.clear') }}</flux:button>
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
            <table class="hidden w-full table-fixed text-left text-sm md:table">
                <caption class="sr-only">{{ __('administration.users') }}</caption>
                <thead class="text-[#172554] dark:text-zinc-100">
                    <tr>
                        <th scope="col" class="w-1/6 pb-3">{{ __('administration.id') }}</th>
                        <th scope="col" class="pb-3">{{ __('administration.name') }}</th>
                        <th scope="col" class="pb-3">{{ __('administration.last_name') }}</th>
                        <th scope="col" class="pb-3">{{ __('administration.verification') }}</th>
                        <th scope="col" class="pb-3">{{ __('administration.created_at') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-zinc-700">
                    @foreach ($users as $user)
                        <tr wire:key="user-row-{{ $user['id'] }}">
                            <td class="py-3 pe-2">{{ $user['id'] }}</td>
                            <td class="py-3 pe-2 [overflow-wrap:anywhere]">{{ $user['name'] }}</td>
                            <td class="py-3 pe-2 [overflow-wrap:anywhere]">{{ $user['last_name'] }}</td>
                            <td class="py-3 pe-2">{{ __('administration.'.($user['is_verified'] ? 'verified' : 'unverified')) }}</td>
                            <td class="py-3">{{ $user['created_at'] === null ? __('administration.date_unavailable') : \Illuminate\Support\Carbon::parse($user['created_at'])->timezone(config('app.timezone'))->format('d/m/Y') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <ul class="space-y-3 md:hidden">
                @foreach ($users as $user)
                    <li wire:key="user-card-{{ $user['id'] }}" class="rounded-lg border border-slate-200 p-3 dark:border-zinc-700">
                        <dl class="grid grid-cols-2 gap-2 text-sm [overflow-wrap:anywhere]">
                            <dt class="font-semibold">{{ __('administration.id') }}</dt>
                            <dd>{{ $user['id'] }}</dd>
                            <dt class="font-semibold">{{ __('administration.name') }}</dt>
                            <dd>{{ $user['name'] }}</dd>
                            <dt class="font-semibold">{{ __('administration.last_name') }}</dt>
                            <dd>{{ $user['last_name'] }}</dd>
                            <dt class="font-semibold">{{ __('administration.verification') }}</dt>
                            <dd>{{ __('administration.'.($user['is_verified'] ? 'verified' : 'unverified')) }}</dd>
                            <dt class="font-semibold">{{ __('administration.created_at') }}</dt>
                            <dd>{{ $user['created_at'] === null ? __('administration.date_unavailable') : \Illuminate\Support\Carbon::parse($user['created_at'])->timezone(config('app.timezone'))->format('d/m/Y') }}</dd>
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
