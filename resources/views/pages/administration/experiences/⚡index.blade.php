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
        <div class="grid grid-cols-1 items-end gap-3 [&>*]:min-w-0 sm:grid-cols-2 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1.25fr)_auto]">
            <flux:input wire:model.live.debounce.350ms="search" :label="__('administration.experiences.search')" icon="magnifying-glass" maxlength="100" type="search" />
            <flux:select wire:model.live="status" :label="__('administration.experiences.status')">
                <flux:select.option value="">{{ __('administration.all') }}</flux:select.option>
                <flux:select.option value="pending">{{ __('administration.experiences.pending') }}</flux:select.option>
                <flux:select.option value="approved">{{ __('administration.experiences.approved') }}</flux:select.option>
                <flux:select.option value="rejected">{{ __('administration.experiences.rejected') }}</flux:select.option>
            </flux:select>
            <flux:select wire:model.live="submitted" :label="__('administration.experiences.submission')">
                <flux:select.option value="">{{ __('administration.all') }}</flux:select.option>
                <flux:select.option value="1">{{ __('administration.experiences.submitted') }}</flux:select.option>
                <flux:select.option value="0">{{ __('administration.experiences.unsubmitted') }}</flux:select.option>
            </flux:select>
            <flux:button wire:click="clearFilters" wire:loading.attr="disabled" class="min-h-11">{{ __('administration.clear') }}</flux:button>
        </div>

        <div class="grid min-w-0 gap-3 sm:grid-cols-2 xl:hidden">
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
                $labels = [
                    'id' => 'ID',
                    'title' => __('administration.experiences.current_title'),
                    'author' => __('administration.experiences.author'),
                    'status' => __('administration.experiences.status'),
                    'version' => __('administration.experiences.version'),
                    'submission' => __('administration.experiences.submission'),
                    'decision' => __('administration.experiences.decision'),
                    'created_at' => $sortLabels['created_at'],
                    'updated_at' => $sortLabels['updated_at'],
                ];

                $formatDate = static fn (string $date): string => \Illuminate\Support\Carbon::parse($date)
                    ->timezone(config('app.timezone'))->format('d/m/Y');

                $statusColors = ['pending' => 'amber', 'approved' => 'emerald', 'rejected' => 'red'];
                $historyLinkClasses = 'inline-flex min-h-11 items-center rounded-sm text-sm font-semibold text-[#3156A3] underline underline-offset-2 hover:text-[#8050C7] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-blue-300 dark:focus-visible:outline-[#c4b5fd]';

                $rows = $experiences->getCollection()->map(static function (array $experience) use ($formatDate, $statusColors): array {
                    $revision = $experience['latest_revision'];
                    $submittedAt = $revision['submitted_at'] ?? null;
                    $moderation = $revision['moderation'] ?? null;
                    $notApplicable = __('administration.experiences.not_applicable');

                    return [
                        'id' => [$experience['id']],
                        'title' => [$revision['title'] ?? __('administration.experiences.no_revision')],
                        'author' => [$experience['author']['name'].' '.$experience['author']['last_name']],
                        'status' => [
                            __('administration.experiences.'.$experience['status']),
                            $statusColors[$experience['status']] ?? 'zinc',
                        ],
                        'version' => [$revision['version_number'] ?? $notApplicable],
                        'submission' => match (true) {
                            $revision === null => [$notApplicable],
                            $submittedAt === null && $moderation === null => [__('administration.experiences.draft_submission')],
                            $submittedAt === null => [__('administration.experiences.unsubmitted')],
                            default => [
                                __('administration.experiences.submitted'),
                                __('administration.experiences.submitted_at').': '.$formatDate($submittedAt),
                            ],
                        },
                        'decision' => match (true) {
                            $revision === null => [$notApplicable],
                            $moderation === null => [__('administration.experiences.no_decision')],
                            default => [
                                __('administration.experiences.decisions.'.$moderation['decision']),
                                __('administration.experiences.reviewed_at').': '.$formatDate($moderation['reviewed_at']),
                            ],
                        },
                        'created_at' => [isset($experience['created_at']) ? $formatDate($experience['created_at']) : __('administration.date_unavailable')],
                        'updated_at' => [isset($experience['updated_at']) ? $formatDate($experience['updated_at']) : __('administration.date_unavailable')],
                    ];
                });
            @endphp

            <div class="hidden min-w-0 overflow-x-auto xl:block">
                <table class="w-full text-center text-sm">
                    <caption class="sr-only">{{ __('administration.experiences.title') }}</caption>
                    <thead class="border-b border-slate-200 text-[#172554] dark:border-zinc-700 dark:text-zinc-100">
                        <tr>
                            @foreach ($labels as $field => $label)
                                @php
                                    $sortable = in_array($field, \App\Actions\Experiences\ListAdminExperiences::SORT_COLUMNS, true);
                                    $active = $sortable && $sortColumn === $field;
                                @endphp
                                <th scope="col" @class([
                                    'px-1 pb-3 align-middle',
                                    'min-w-12 whitespace-nowrap' => $field === 'id',
                                    '[overflow-wrap:anywhere]' => $field !== 'id',
                                ])
                                    @if ($active) aria-sort="{{ $sortDirection === 'asc' ? 'ascending' : 'descending' }}" @endif
                                >
                                    @if ($sortable)
                                        <button
                                            type="button"
                                            wire:click="sortBy('{{ $field }}')"
                                            wire:loading.attr="disabled"
                                            aria-label="{{ __('administration.sort_column', ['column' => $label]) }}"
                                            class="inline-flex min-h-11 items-center justify-center gap-1 rounded-sm text-center hover:text-[#3156A3] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:hover:text-blue-200 dark:focus-visible:outline-[#C4B5FD]"
                                        >
                                            {{ $label }}
                                            <flux:icon :name="$active ? ($sortDirection === 'asc' ? 'chevron-up' : 'chevron-down') : 'arrows-up-down'" class="size-4 shrink-0 text-[#475569] dark:text-zinc-300" aria-hidden="true" />
                                        </button>
                                    @else
                                        {{ $label }}
                                    @endif
                                </th>
                            @endforeach
                            <th scope="col" class="w-[12%] px-1 pb-3 align-middle [overflow-wrap:anywhere]">{{ __('administration.experiences.history.column') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-zinc-700">
                        @foreach ($rows as $row)
                            <tr wire:key="experience-row-{{ $row['id'][0] }}">
                                @foreach ($row as $field => $lines)
                                    <td @class([
                                        'px-1 py-3 align-middle [overflow-wrap:anywhere]',
                                        'font-semibold text-[#172554] dark:text-zinc-100' => $field === 'title',
                                        'tabular-nums' => in_array($field, ['id', 'version'], true),
                                    ])>
                                        @if ($field === 'status')
                                            <flux:badge size="sm" :color="$lines[1]" class="max-w-full whitespace-normal">{{ $lines[0] }}</flux:badge>
                                        @else
                                            {{ $lines[0] }}
                                            @isset($lines[1])
                                                <span class="mt-0.5 block text-xs text-[#334155] dark:text-zinc-300">{{ $lines[1] }}</span>
                                            @endisset
                                        @endif
                                    </td>
                                @endforeach
                                <td class="px-1 py-3 align-middle [overflow-wrap:anywhere]">
                                    <a href="{{ route('administration.experiences.history', ['experience' => $row['id'][0]]) }}" wire:navigate class="{{ $historyLinkClasses }}">
                                        {{ __('administration.experiences.history.action') }}
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <ul class="space-y-3 xl:hidden">
                @foreach ($rows as $row)
                    <li wire:key="experience-card-{{ $row['id'][0] }}" class="rounded-lg border border-slate-200 p-3 dark:border-zinc-700">
                        <dl class="grid grid-cols-[minmax(0,1fr)_minmax(0,2fr)] gap-x-3 gap-y-2 text-sm [overflow-wrap:anywhere]">
                            @foreach (['id', 'status', 'title', 'author', 'version', 'submission', 'decision', 'created_at', 'updated_at'] as $field)
                                @php($lines = $row[$field])
                                <div @class([
                                    'min-w-0',
                                    'col-span-2' => in_array($field, ['title', 'author', 'decision'], true),
                                    'justify-self-end text-end' => $field === 'status',
                                    'border-t border-slate-200 pt-2 dark:border-zinc-700' => in_array($field, ['version', 'submission'], true),
                                ])>
                                    <dt class="text-xs font-medium text-[#334155] dark:text-zinc-300">{{ $labels[$field] }}</dt>
                                    <dd @class([
                                        'mt-0.5',
                                        'text-base font-semibold text-[#172554] dark:text-zinc-100' => $field === 'title',
                                        'tabular-nums' => in_array($field, ['id', 'version'], true),
                                    ])>
                                        @if ($field === 'status')
                                            <flux:badge size="sm" :color="$lines[1]" class="max-w-full whitespace-normal">{{ $lines[0] }}</flux:badge>
                                        @else
                                            {{ $lines[0] }}
                                            @isset($lines[1])
                                                <span class="block text-xs text-[#334155] dark:text-zinc-300">{{ $lines[1] }}</span>
                                            @endisset
                                        @endif
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                        <a href="{{ route('administration.experiences.history', ['experience' => $row['id'][0]]) }}" wire:navigate class="{{ $historyLinkClasses }}">
                            {{ __('administration.experiences.history.action') }}
                        </a>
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
