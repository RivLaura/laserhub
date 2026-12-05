<?php

use App\Actions\Moderations\ListPendingModerationRevisions;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    private const int PER_PAGE = 15;

    public function boot(): void
    {
        Gate::authorize('viewModerationQueue', Experience::class);
    }

    public function render(): View
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        $action = app(ListPendingModerationRevisions::class);
        $revisions = null;

        try {
            $revisions = $action->execute($actor, self::PER_PAGE);

            if ($revisions->currentPage() > $revisions->lastPage()) {
                $this->resetPage();
                $revisions = $action->execute($actor, self::PER_PAGE);
            }
        } catch (QueryException $exception) {
            report($exception);
            $revisions = null;
        }

        $rows = $revisions?->getCollection()->map(static function (ExperienceRevision $revision): array {
            $photo = $revision->photos->sortBy([
                ['display_order', 'asc'],
                ['id', 'asc'],
            ])->first();

            return [
                'experience_id' => $revision->experience_id,
                'revision_id' => $revision->id,
                'title' => $revision->title,
                'author' => $revision->experience->user->name,
                'version' => $revision->version_number,
                'material' => $revision->material?->name,
                'work_type' => $revision->workType?->name,
                'submitted_at' => $revision->submitted_at,
                'photo_count' => $revision->photos->count(),
                'photo' => $photo === null ? null : [
                    'id' => $photo->id,
                    'url' => route('experience-photos.show', $photo),
                    'alt' => filled($photo->alt_text) ? $photo->alt_text : __('administration.experiences.review_queue.photo_alt', ['title' => $revision->title]),
                ],
            ];
        });

        return $this->view([
            'rows' => $rows,
            'pagination' => $revisions === null ? null : [
                'current' => $revisions->currentPage(),
                'last' => $revisions->lastPage(),
            ],
        ])->title(__('administration.experiences.review_queue.title'));
    }
};
?>

<div class="mx-auto w-full max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
    <a href="{{ route('administration.index') }}" wire:navigate class="inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-[#3156A3] hover:text-[#8050C7] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-blue-300">
        <flux:icon.arrow-left class="size-4" aria-hidden="true" />
        {{ __('administration.back') }}
    </a>

    <h1 class="text-3xl font-bold tracking-tight text-[#172554] sm:text-4xl dark:text-zinc-100">{{ __('administration.experiences.review_queue.title') }}</h1>

    @if ($notice = session('moderation-review-notice'))
        <p role="status" class="rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm font-medium text-[#172554] dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
            {{ $notice }}
        </p>
    @endif

    <flux:navbar :aria-label="__('administration.experiences.navigation')" class="flex-wrap gap-y-3">
        <flux:navbar.item :href="route('administration.experiences.pending')" :current="true" aria-current="page" wire:navigate class="min-h-11 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:focus-visible:outline-[#c4b5fd]">{{ __('administration.experiences.review_queue.title') }}</flux:navbar.item>
        <flux:navbar.item :href="route('administration.experiences.index')" wire:navigate class="min-h-11 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:focus-visible:outline-[#c4b5fd]">{{ __('administration.experiences.all_experiences') }}</flux:navbar.item>
    </flux:navbar>

    <flux:card class="space-y-4">
        <div role="status" aria-live="polite">
            <p wire:loading>{{ __('administration.experiences.review_queue.loading') }}</p>
        </div>

        @if ($rows === null)
            <div role="alert" class="space-y-2">
                <p class="text-sm text-red-700 dark:text-red-300">{{ __('administration.experiences.review_queue.read_error') }}</p>
                <flux:button wire:click="$refresh" wire:loading.attr="disabled" class="min-h-11">{{ __('administration.retry') }}</flux:button>
            </div>
        @elseif ($rows->isEmpty())
            <p role="status" class="text-sm text-[#334155] dark:text-zinc-300">{{ __('administration.experiences.review_queue.empty') }}</p>
        @else
            <ul class="@container divide-y divide-slate-200 dark:divide-zinc-700">
                @foreach ($rows as $row)
                    <li wire:key="pending-review-{{ $row['experience_id'] }}-{{ $row['revision_id'] }}" class="grid gap-3 py-4 first:pt-0 last:pb-0 @min-[20rem]:grid-cols-[6rem_minmax(0,1fr)] @min-[36rem]:grid-cols-[9rem_minmax(0,1fr)]">
                        <div wire:key="pending-photo-{{ $row['revision_id'] }}-{{ $row['photo']['id'] ?? 'missing' }}" x-data="{ unavailable: false }" class="relative grid aspect-[4/3] w-24 max-w-full place-items-center self-start overflow-hidden rounded-lg border border-slate-200 bg-slate-50 @min-[36rem]:w-36 dark:border-zinc-700 dark:bg-zinc-900">
                            @if ($row['photo'] !== null)
                                <img
                                    src="{{ $row['photo']['url'] }}"
                                    alt="{{ $row['photo']['alt'] }}"
                                    loading="lazy"
                                    x-show="!unavailable"
                                    x-on:error="unavailable = true"
                                    x-init="$nextTick(() => { if ($el.complete && !$el.naturalWidth) unavailable = true })"
                                    class="absolute inset-0 block h-full w-full object-cover"
                                >
                                <span x-show="unavailable" style="display: none" class="px-2 text-center text-sm text-slate-600 dark:text-zinc-300">{{ __('administration.experiences.review_queue.photo_unavailable') }}</span>
                            @else
                                <span class="px-2 text-center text-sm text-slate-600 dark:text-zinc-300">{{ __('administration.experiences.review_queue.photo_unavailable') }}</span>
                            @endif
                        </div>

                        <div class="min-w-0 space-y-2 [overflow-wrap:anywhere]">
                            <h2 class="text-lg font-semibold text-[#172554] dark:text-zinc-100">{{ $row['title'] }}</h2>
                            <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm lg:grid-cols-3">
                                @foreach ([
                                    'author' => 'author',
                                    'version' => 'version',
                                    'material' => 'review_queue.material',
                                    'work_type' => 'review_queue.work_type',
                                    'photo_count' => 'review_queue.photo_count',
                                ] as $field => $label)
                                    <div wire:key="pending-field-{{ $row['revision_id'] }}-{{ $field }}" class="min-w-0">
                                        <dt class="font-medium text-[#334155] dark:text-zinc-300">{{ __('administration.experiences.'.$label) }}</dt>
                                        <dd>{{ filled($row[$field]) ? $row[$field] : __('administration.experiences.review_queue.data_unavailable') }}</dd>
                                    </div>
                                @endforeach
                                <div>
                                    <dt class="font-medium text-[#334155] dark:text-zinc-300">{{ __('administration.experiences.submitted_at') }}</dt>
                                    <dd>
                                        @if ($row['submitted_at'] !== null)
                                            <time datetime="{{ $row['submitted_at']->toIso8601String() }}">{{ $row['submitted_at']->copy()->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</time>
                                        @else
                                            {{ __('administration.date_unavailable') }}
                                        @endif
                                    </dd>
                                </div>
                            </dl>
                            <flux:button
                                :href="route('administration.experiences.review', ['experience' => $row['experience_id'], 'revision' => $row['revision_id']])"
                                wire:navigate
                                class="min-h-11"
                            >
                                {{ __('administration.experiences.review.action') }}
                            </flux:button>
                        </div>
                    </li>
                @endforeach
            </ul>

            @if ($pagination['last'] > 1)
                <nav aria-label="{{ __('administration.experiences.review_queue.pagination') }}" class="flex flex-wrap items-center gap-3">
                    <flux:button wire:click="previousPage" :disabled="$pagination['current'] <= 1" wire:loading.attr="disabled" class="min-h-11">{{ __('administration.previous') }}</flux:button>
                    <p role="status" class="text-sm">{{ __('administration.page', $pagination) }}</p>
                    <flux:button wire:click="nextPage" :disabled="$pagination['current'] >= $pagination['last']" wire:loading.attr="disabled" class="min-h-11">{{ __('administration.next') }}</flux:button>
                </nav>
            @endif
        @endif
    </flux:card>
</div>
