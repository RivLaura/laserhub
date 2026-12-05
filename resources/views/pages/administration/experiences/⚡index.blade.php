<?php

use App\Actions\Experiences\ListAdminExperiences;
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

    public function boot(): void
    {
        Gate::authorize('viewAdminList', Experience::class);
    }

    public function mount(Request $request): void
    {
        $query = $request->query() + ['search' => '', 'status' => '', 'submitted' => '', 'page' => 1];
        $this->search = $query['search'];
        $this->status = $query['status'];
        $this->submitted = $query['submitted'];
        $this->page = $query['page'];
    }

    public function updated(string $property): void
    {
        if (in_array(explode('.', $property)[0], ['search', 'status', 'submitted'], true)) {
            $this->page = 1;
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'submitted', 'page');
    }

    public function goToPage(mixed $page): void
    {
        $this->page = $page;
    }

    public function render(): View
    {
        $experiences = null;
        $queryError = null;

        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        $hasSearch = is_string($this->search) && trim($this->search) !== '';
        $hasStatusFilter = $this->status !== '';
        $hasSubmissionFilter = $this->submitted !== '';

        try {
            if (! is_int($this->page) && ! is_string($this->page)) {
                throw ValidationException::withMessages(['page' => __('administration.invalid_filters')]);
            }

            $filters = ['search' => $this->search, 'page' => $this->page];

            if ($hasStatusFilter) {
                $filters['status'] = $this->status;
            }

            if ($hasSubmissionFilter) {
                $filters['submitted'] = $this->submitted;
            }

            $experiences = app(ListAdminExperiences::class)->execute($actor, $filters);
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
            'queryError' => $queryError,
            'emptyMessage' => $emptyMessage,
            'maxPage' => AdminPagination::MAX_PAGE,
        ])->title(__('administration.experiences.title'));
    }
};
?>

<div class="mx-auto w-full max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
    <a href="{{ route('administration.index') }}" wire:navigate class="inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-[#3156A3] hover:text-[#8050C7] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-blue-300">
        <flux:icon.arrow-left class="size-4" aria-hidden="true" />
        {{ __('administration.back') }}
    </a>

    <header class="space-y-2">
        <h1 class="text-3xl font-bold tracking-tight text-[#172554] sm:text-4xl dark:text-zinc-100">{{ __('administration.experiences.title') }}</h1>
        <p class="text-sm text-[#334155] dark:text-zinc-300">{{ __('administration.experiences.description') }}</p>
    </header>

    <flux:navbar :aria-label="__('administration.experiences.navigation')" class="flex-wrap gap-y-3">
        <flux:navbar.item :href="route('administration.experiences.pending')" wire:navigate class="min-h-11 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:focus-visible:outline-[#c4b5fd]">{{ __('administration.experiences.review_queue.title') }}</flux:navbar.item>
        <flux:navbar.item :href="route('administration.experiences.index')" :current="true" aria-current="page" wire:navigate class="min-h-11 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:focus-visible:outline-[#c4b5fd]">{{ __('administration.experiences.all_experiences') }}</flux:navbar.item>
    </flux:navbar>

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
                    'id' => __('administration.id'),
                    'title' => __('administration.experiences.current_title'),
                    'author' => __('administration.experiences.author'),
                    'status' => __('administration.experiences.status'),
                    'version' => __('administration.experiences.version'),
                    'submission' => __('administration.experiences.submission'),
                    'decision' => __('administration.experiences.decision'),
                ];

                $formatDate = static fn (string $date): string => \Illuminate\Support\Carbon::parse($date)
                    ->timezone(config('app.timezone'))->format('d/m/Y');

                $statusColors = ['pending' => 'amber', 'approved' => 'emerald', 'rejected' => 'red'];
                $columnWidths = [
                    'id' => 'w-[7%]',
                    'author' => 'w-[14%]',
                    'status' => 'w-[13%]',
                    'version' => 'w-[9%]',
                    'submission' => 'w-[13%]',
                    'decision' => 'w-[14%]',
                ];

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
                    ];
                });
            @endphp

            <table class="hidden w-full table-fixed text-left text-sm lg:table">
                <caption class="sr-only">{{ __('administration.experiences.title') }}</caption>
                <thead class="border-b border-slate-200 text-[#172554] dark:border-zinc-700 dark:text-zinc-100">
                    <tr>
                        @foreach ($labels as $field => $label)
                            <th scope="col" class="pb-3 pe-2 align-bottom [overflow-wrap:anywhere] {{ $columnWidths[$field] ?? '' }}">{{ $label }}</th>
                        @endforeach
                        <th scope="col" class="w-[12%] pb-3 align-top">{{ __('administration.experiences.history.column') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-zinc-700">
                    @foreach ($rows as $row)
                        <tr wire:key="experience-row-{{ $row['id'][0] }}">
                            @foreach ($row as $field => $lines)
                                <td @class([
                                    'py-3 pe-2 align-top [overflow-wrap:anywhere]',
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
                            <td class="py-3 align-top [overflow-wrap:anywhere]">
                                <a href="{{ route('administration.experiences.history', ['experience' => $row['id'][0]]) }}" wire:navigate class="{{ $historyLinkClasses }}">
                                    {{ __('administration.experiences.history.action') }}
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <ul class="space-y-3 lg:hidden">
                @foreach ($rows as $row)
                    <li wire:key="experience-card-{{ $row['id'][0] }}" class="rounded-lg border border-slate-200 p-3 dark:border-zinc-700">
                        <dl class="grid grid-cols-[minmax(0,1fr)_minmax(0,2fr)] gap-x-3 gap-y-2 text-sm [overflow-wrap:anywhere]">
                            @foreach (['id', 'status', 'title', 'author', 'version', 'submission', 'decision'] as $field)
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
