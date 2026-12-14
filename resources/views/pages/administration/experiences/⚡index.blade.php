<?php

use App\Actions\Experiences\ListAdminExperiences;
use App\Actions\Moderations\ListPendingModerationRevisions;
use App\Http\Responses\AdminPagination;
use App\Models\Experience;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

new class extends Component
{
    public mixed $search = '';

    public mixed $status = '';

    public mixed $submitted = '';

    public mixed $page = 1;

    public mixed $sortColumn = 'created_at';

    public mixed $sortDirection = 'desc';

    public function boot(): void
    {
        Gate::authorize('viewAdminList', Experience::class);
    }

    public function mount(Request $request): void
    {
        $query = $request->query() + ['search' => '', 'status' => '', 'submitted' => '', 'page' => 1, 'sort_by' => 'created_at', 'sort_direction' => 'desc'];
        $this->search = $query['search'];
        $this->status = $query['status'];
        $this->submitted = $query['submitted'];
        $this->page = $query['page'];
        $this->sortColumn = $query['sort_by'];
        $this->sortDirection = $query['sort_direction'];
    }

    public function updated(string $property): void
    {
        if (in_array(explode('.', $property)[0], ['search', 'status', 'submitted', 'sortColumn', 'sortDirection'], true)) {
            $this->page = 1;
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'submitted', 'page', 'sortColumn', 'sortDirection');
    }

    /** Los botones de estado combinan los filtros existentes de estado general y de envío. */
    public function filterState(string $state): void
    {
        [$this->status, $this->submitted] = match ($state) {
            'in_review' => [Experience::STATUS_PENDING, '1'],
            'drafts' => ['', '0'],
            'approved' => [Experience::STATUS_APPROVED, ''],
            'rejected' => [Experience::STATUS_REJECTED, ''],
            default => ['', ''],
        };
        $this->page = 1;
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

    public function render(): View
    {
        $experiences = null;
        $queryError = null;
        $totals = null;

        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        $hasSearch = is_string($this->search) && trim($this->search) !== '';
        $hasStatusFilter = $this->status !== '';
        $hasSubmissionFilter = $this->submitted !== '';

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

            if ($hasStatusFilter) {
                $filters['status'] = $this->status;
            }

            if ($hasSubmissionFilter) {
                $filters['submitted'] = $this->submitted;
            }

            $action = app(ListAdminExperiences::class);
            $experiences = $action->execute($actor, $filters);
            $totals = [
                'pending' => app(ListPendingModerationRevisions::class)->countEligible($actor),
                ...$action->statusTotals($actor),
            ];
        } catch (ValidationException) {
            $queryError = 'invalid_filters';
        } catch (QueryException $exception) {
            report($exception);
            $queryError = 'read_error';
        }

        $emptyMessage = match (true) {
            $experiences !== null && $experiences->currentPage() > $experiences->lastPage() => 'page_empty',
            $hasSearch || $hasStatusFilter || $hasSubmissionFilter => 'filtered_empty',
            default => 'empty',
        };

        return $this->view([
            'experiences' => $experiences,
            'totals' => $totals,
            'queryError' => $queryError,
            'emptyMessage' => $emptyMessage,
            'maxPage' => AdminPagination::MAX_PAGE,
        ])->title(__('administration.experiences.title'));
    }
};
?>

<div class="w-full min-w-0 space-y-6">
    @include('pages.administration.experiences.navigation-and-totals', ['activeRoute' => 'administration.experiences.index'])

    @php
        $sortLabels = [
            'id' => __('administration.id'),
            'created_at' => __('administration.experiences.created_at'),
            'updated_at' => __('administration.experiences.updated_at'),
        ];
    @endphp

    <flux:card class="space-y-4">
        @php
            // Los filtros llegan de la URL sin tipo fijo: un valor que no es escalar no marca ningún botón.
            $statusValue = is_scalar($status) ? (string) $status : null;
            $submittedValue = is_scalar($submitted) ? (string) $submitted : null;
            $activeState = match (true) {
                $statusValue === '' && $submittedValue === '' => 'all',
                $statusValue === Experience::STATUS_PENDING && $submittedValue === '1' => 'in_review',
                $statusValue === '' && $submittedValue === '0' => 'drafts',
                $statusValue === Experience::STATUS_APPROVED && $submittedValue === '' => 'approved',
                $statusValue === Experience::STATUS_REJECTED && $submittedValue === '' => 'rejected',
                default => null,
            };
        @endphp

        <div class="flex flex-col gap-3 lg:flex-row lg:items-center">
            <div class="min-w-0 flex-1">
                <flux:input wire:model.live.debounce.350ms="search" :aria-label="__('administration.experiences.search')" :placeholder="__('administration.experiences.search')" icon="magnifying-glass" maxlength="100" type="search" />
            </div>
            <div role="group" aria-label="{{ __('administration.experiences.filter_state') }}" class="flex flex-wrap gap-2" data-state-filters>
                @foreach ([
                    'all' => 'all',
                    'in_review' => 'in_review',
                    'drafts' => 'drafts',
                    'approved' => 'approved_plural',
                    'rejected' => 'rejected_plural',
                ] as $state => $label)
                    <button
                        type="button"
                        wire:click="filterState('{{ $state }}')"
                        wire:loading.attr="disabled"
                        aria-pressed="{{ $activeState === $state ? 'true' : 'false' }}"
                        data-state-filter="{{ $state }}"
                        @class([
                            'inline-flex min-h-10 items-center rounded-full border px-4 text-sm font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:focus-visible:outline-[#C4B5FD]',
                            'border-[#8050C7] bg-[#EDE7FA] text-[#4C2889] dark:border-[#C4B5FD]/60 dark:bg-[#8050C7]/25 dark:text-[#C4B5FD]' => $activeState === $state,
                            'border-slate-200 bg-white text-[#334155] hover:border-[#8050C7]/50 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300' => $activeState !== $state,
                        ])
                    >{{ __('administration.experiences.states.'.$label) }}</button>
                @endforeach
            </div>
            @if ($activeState !== 'all' || (is_string($search) && trim($search) !== ''))
                <flux:button wire:click="clearFilters" wire:loading.attr="disabled" variant="ghost" class="min-h-10">{{ __('administration.clear') }}</flux:button>
            @endif
        </div>

        <div class="grid min-w-0 gap-3 sm:grid-cols-2 lg:hidden">
            <flux:select wire:model.live="sortColumn" :label="__('administration.sort_by')">
                @foreach (\App\Actions\Experiences\ListAdminExperiences::SORT_COLUMNS as $column)
                    <flux:select.option :value="$column">{{ $sortLabels[$column] }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="sortDirection" :label="__('administration.sort_direction')">
                <flux:select.option value="asc">{{ __('administration.sort_ascending') }}</flux:select.option>
                <flux:select.option value="desc">{{ __('administration.sort_descending') }}</flux:select.option>
            </flux:select>
        </div>

        <div role="status" aria-live="polite">
            <p wire:loading>{{ __('administration.experiences.loading') }}</p>
        </div>

        @if ($queryError !== null)
            <div role="alert" class="space-y-2">
                <p class="text-sm text-red-700 dark:text-red-300">{{ __($queryError === 'invalid_filters' ? 'administration.invalid_filters' : 'administration.experiences.read_error') }}</p>
                @if ($queryError === 'read_error')
                    <flux:button wire:click="$refresh" wire:loading.attr="disabled" class="min-h-11">{{ __('administration.retry') }}</flux:button>
                @endif
            </div>
        @elseif ($experiences->isEmpty())
            <p role="status" class="text-sm text-[#334155] dark:text-zinc-300">{{ __('administration.experiences.'.$emptyMessage) }}</p>
            @if ($experiences->currentPage() > 1)
                <flux:button wire:click="goToPage(1)" wire:loading.attr="disabled" class="min-h-11">{{ __('administration.first') }}</flux:button>
            @endif
        @else
            @php
                $formatDate = static fn (string $date): \Illuminate\Support\Carbon => \Illuminate\Support\Carbon::parse($date)
                    ->timezone(config('app.display_timezone'))->locale('es');

                $stateStyles = [
                    'draft' => 'border-slate-300 bg-slate-100 text-[#334155] dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-200',
                    'correction' => 'border-slate-300 bg-slate-100 text-[#334155] dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-200',
                    'in_review' => 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700/60 dark:bg-amber-950/40 dark:text-amber-200',
                    'approved' => 'border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-700/60 dark:bg-emerald-950/40 dark:text-emerald-200',
                    'rejected' => 'border-red-300 bg-red-50 text-red-900 dark:border-red-800/60 dark:bg-red-950/40 dark:text-red-200',
                    'no_revision' => 'border-slate-300 bg-white text-[#334155] dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-200',
                ];
                $canReview = Gate::allows('viewModerationQueue', Experience::class);

                $rows = $experiences->getCollection()->map(static function (array $experience) use ($formatDate): array {
                    $revision = $experience['latest_revision'];
                    $submitted = ($revision['submitted_at'] ?? null) !== null;
                    $moderation = $revision['moderation'] ?? null;
                    $author = trim($experience['author']['name'].' '.$experience['author']['last_name']);

                    // Un solo estado que junta el estado general con el envío de la revisión vigente.
                    $state = match (true) {
                        $revision === null => 'no_revision',
                        $experience['status'] === Experience::STATUS_PENDING && ! $submitted => 'draft',
                        $experience['status'] === Experience::STATUS_PENDING => 'in_review',
                        $experience['status'] === Experience::STATUS_REJECTED && ! $submitted && $moderation === null => 'correction',
                        default => $experience['status'],
                    };

                    return [
                        'id' => $experience['id'],
                        'revision_id' => $revision['id'] ?? null,
                        'title' => $revision['title'] ?? __('administration.experiences.no_revision'),
                        'author' => $author,
                        'initials' => mb_strtoupper(mb_substr($experience['author']['name'], 0, 1).mb_substr($experience['author']['last_name'], 0, 1)),
                        'state' => $state,
                        'version' => $revision['version_number'] ?? __('administration.experiences.not_applicable'),
                        'decision' => $moderation === null ? null : [
                            'decision' => $moderation['decision'],
                            'label' => __('administration.experiences.decisions.'.$moderation['decision']),
                            'date' => $formatDate($moderation['reviewed_at']),
                        ],
                        'updated_at' => isset($experience['updated_at']) ? $formatDate($experience['updated_at']) : null,
                    ];
                });

                $iconButton = 'inline-grid size-10 place-items-center rounded-lg border focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:focus-visible:outline-[#C4B5FD]';
            @endphp

            <div class="hidden min-w-0 overflow-x-auto lg:block">
                <table class="w-full text-left text-sm">
                    <caption class="sr-only">{{ __('administration.experiences.title') }}</caption>
                    <thead class="border-b border-slate-200 text-[#172554] dark:border-zinc-700 dark:text-zinc-100">
                        <tr>
                            <th scope="col" class="px-2 pb-3 align-middle"
                                @if ($sortColumn === 'id') aria-sort="{{ $sortDirection === 'asc' ? 'ascending' : 'descending' }}" @endif
                            >
                                <button type="button" wire:click="sortBy('id')" wire:loading.attr="disabled" aria-label="{{ __('administration.sort_column', ['column' => __('administration.id')]) }}" class="inline-flex min-h-11 items-center gap-1 rounded-sm hover:text-[#3156A3] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:hover:text-blue-200 dark:focus-visible:outline-[#C4B5FD]">
                                    {{ __('administration.experiences.experience') }}
                                    <flux:icon :name="$sortColumn === 'id' ? ($sortDirection === 'asc' ? 'chevron-up' : 'chevron-down') : 'arrows-up-down'" class="size-4 shrink-0 text-[#475569] dark:text-zinc-300" aria-hidden="true" />
                                </button>
                            </th>
                            <th scope="col" class="px-2 pb-3 align-middle">{{ __('administration.experiences.state') }}</th>
                            <th scope="col" class="px-2 pb-3 align-middle">{{ __('administration.experiences.version') }}</th>
                            <th scope="col" class="px-2 pb-3 align-middle">{{ __('administration.experiences.last_decision') }}</th>
                            <th scope="col" class="px-2 pb-3 align-middle"
                                @if ($sortColumn === 'updated_at') aria-sort="{{ $sortDirection === 'asc' ? 'ascending' : 'descending' }}" @endif
                            >
                                <button type="button" wire:click="sortBy('updated_at')" wire:loading.attr="disabled" aria-label="{{ __('administration.sort_column', ['column' => __('administration.experiences.updated_at')]) }}" class="inline-flex min-h-11 items-center gap-1 rounded-sm hover:text-[#3156A3] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:hover:text-blue-200 dark:focus-visible:outline-[#C4B5FD]">
                                    {{ __('administration.experiences.updated') }}
                                    <flux:icon :name="$sortColumn === 'updated_at' ? ($sortDirection === 'asc' ? 'chevron-up' : 'chevron-down') : 'arrows-up-down'" class="size-4 shrink-0 text-[#475569] dark:text-zinc-300" aria-hidden="true" />
                                </button>
                            </th>
                            <th scope="col" class="px-2 pb-3 align-middle"><span class="sr-only">{{ __('administration.experiences.actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-zinc-700">
                        @foreach ($rows as $row)
                            <tr wire:key="experience-row-{{ $row['id'] }}" data-state="{{ $row['state'] }}">
                                @include('pages.administration.experiences.experience-row-cells', ['row' => $row, 'cell' => 'td'])
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <ul class="space-y-3 lg:hidden">
                @foreach ($rows as $row)
                    <li wire:key="experience-card-{{ $row['id'] }}" data-state="{{ $row['state'] }}" class="grid gap-2 rounded-lg border border-slate-200 p-3 text-sm dark:border-zinc-700">
                        @include('pages.administration.experiences.experience-row-cells', ['row' => $row, 'cell' => 'div'])
                    </li>
                @endforeach
            </ul>

            @if ($experiences->hasPages())
                <nav aria-label="{{ __('administration.experiences.pagination') }}" class="flex flex-wrap items-center gap-3">
                    <flux:button wire:click="goToPage({{ $experiences->currentPage() - 1 }})" :disabled="$experiences->onFirstPage()" wire:loading.attr="disabled" class="min-h-11">{{ __('administration.previous') }}</flux:button>
                    <p role="status" class="text-sm">{{ __('administration.page', ['current' => $experiences->currentPage(), 'last' => min($experiences->lastPage(), $maxPage)]) }}</p>
                    <flux:button wire:click="goToPage({{ $experiences->currentPage() + 1 }})" :disabled="! $experiences->hasMorePages() || $experiences->currentPage() >= $maxPage" wire:loading.attr="disabled" class="min-h-11">{{ __('administration.next') }}</flux:button>
                </nav>
            @endif
        @endif
    </flux:card>
</div>
