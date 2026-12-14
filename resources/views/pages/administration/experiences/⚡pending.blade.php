<?php

use App\Actions\Experiences\ListAdminExperiences;
use App\Actions\Moderations\ListPendingModerationRevisions;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Moderation;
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
        $totals = null;

        try {
            $revisions = $action->execute($actor, self::PER_PAGE);

            if ($revisions->currentPage() > $revisions->lastPage()) {
                $this->resetPage();
                $revisions = $action->execute($actor, self::PER_PAGE);
            }

            $totals = [
                'pending' => $revisions->total(),
                ...app(ListAdminExperiences::class)->statusTotals($actor),
            ];
        } catch (QueryException $exception) {
            report($exception);
            $revisions = null;
        }

        // Experiencias con algún rechazo: una versión mayor a 1 de ellas es una corrección; si no, una nueva versión.
        $rejectedExperienceIds = $revisions === null ? [] : Moderation::query()
            ->where('decision', Experience::STATUS_REJECTED)
            ->whereHas('experienceRevision', fn ($query) => $query->whereIn(
                'experience_id',
                $revisions->getCollection()->pluck('experience_id')->all(),
            ))
            ->with('experienceRevision:id,experience_id')
            ->get(['id', 'experience_revision_id'])
            ->map(fn (Moderation $moderation): ?int => $moderation->experienceRevision?->experience_id)
            ->filter()
            ->unique()
            ->all();
        $showAvatars = Gate::forUser($actor)->allows('viewAdminList', User::class);

        $rows = $revisions?->getCollection()->map(static function (ExperienceRevision $revision) use ($rejectedExperienceIds, $showAvatars): array {
            $author = $revision->experience->user;

            $photo = $revision->photos->sortBy([
                ['display_order', 'asc'],
                ['id', 'asc'],
            ])->first();

            return [
                'experience_id' => $revision->experience_id,
                'revision_id' => $revision->id,
                'title' => $revision->title,
                'author' => $author->name,
                'author_full_name' => trim($author->name.' '.$author->last_name),
                'author_initials' => mb_strtoupper(mb_substr((string) $author->name, 0, 1).mb_substr((string) $author->last_name, 0, 1)),
                'author_avatar' => $showAvatars && $author->avatar_path !== null
                    ? route('users.photo', ['user' => $author->id, 'v' => substr(md5($author->avatar_path), 0, 10)])
                    : null,
                'version_kind' => $revision->version_number <= 1
                    ? null
                    : (in_array($revision->experience_id, $rejectedExperienceIds, true) ? 'correction' : 'new_version'),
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
            'totals' => $totals,
            'pagination' => $revisions === null ? null : [
                'current' => $revisions->currentPage(),
                'last' => $revisions->lastPage(),
            ],
        ])->title(__('administration.experiences.review_queue.title'));
    }
};
?>

<div class="w-full min-w-0 space-y-6">
    @include('pages.administration.experiences.navigation-and-totals', ['activeRoute' => 'administration.experiences.pending'])

    @if ($notice = session('moderation-review-notice'))
        <p role="status" class="rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm font-medium text-[#172554] dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
            {{ $notice }}
        </p>
    @endif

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
            <p class="text-sm text-[#475569] dark:text-zinc-400">{{ __('administration.experiences.review_queue.oldest_first') }}</p>

            <ul class="@container divide-y divide-slate-200 dark:divide-zinc-700">
                @foreach ($rows as $row)
                    <li wire:key="pending-review-{{ $row['experience_id'] }}-{{ $row['revision_id'] }}" class="grid gap-3 py-4 first:pt-0 last:pb-0 @min-[20rem]:grid-cols-[6rem_minmax(0,1fr)] @min-[36rem]:grid-cols-[9rem_minmax(0,1fr)] @min-[52rem]:grid-cols-[11rem_minmax(0,1fr)_auto] @min-[52rem]:items-center">
                        <div wire:key="pending-photo-{{ $row['revision_id'] }}-{{ $row['photo']['id'] ?? 'missing' }}" x-data="{ unavailable: false }" class="relative grid aspect-[4/3] w-24 max-w-full place-items-center self-start overflow-hidden rounded-lg border border-slate-200 bg-slate-50 @min-[36rem]:w-36 @min-[52rem]:w-44 @min-[52rem]:self-center dark:border-zinc-700 dark:bg-zinc-900">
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

                        <div class="min-w-0 space-y-1.5 [overflow-wrap:anywhere]">
                            <h2 class="text-lg font-semibold text-[#172554] dark:text-zinc-100">{{ $row['title'] }}</h2>
                            <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-[#475569] dark:text-zinc-400">
                                <span class="inline-flex items-center gap-1.5 font-medium text-[#172554] dark:text-zinc-100">
                                    @if ($row['author_avatar'] !== null)
                                        <img src="{{ $row['author_avatar'] }}" alt="" loading="lazy" class="size-6 shrink-0 rounded-full object-cover">
                                    @else
                                        <span aria-hidden="true" class="grid size-6 shrink-0 place-items-center rounded-full bg-[#EDE7FA] text-[0.65rem] font-bold text-[#4C2889] dark:bg-[#8050C7]/25 dark:text-[#C4B5FD]">{{ $row['author_initials'] }}</span>
                                    @endif
                                    <span class="sr-only">{{ __('administration.experiences.author') }}:</span>
                                    {{ $row['author_full_name'] }}
                                </span>
                                @if (filled($row['material']) || filled($row['work_type']))
                                    <span aria-hidden="true">·</span>
                                    <span>{{ collect([$row['material'], $row['work_type']])->filter()->implode(' · ') }}</span>
                                @endif
                                <span aria-hidden="true">·</span>
                                <span data-version="{{ $row['version'] }}" class="rounded-full bg-[#EDE7FA] px-2 py-0.5 text-xs font-semibold text-[#4C2889] dark:bg-[#8050C7]/25 dark:text-[#C4B5FD]">
                                    {{ __('administration.experiences.review_queue.version_label', ['version' => $row['version']]) }}@if ($row['version_kind'] !== null) · {{ __('administration.experiences.review_queue.'.$row['version_kind']) }}@endif
                                </span>
                                <span aria-hidden="true">·</span>
                                <span data-photo-count="{{ $row['photo_count'] }}">{{ trans_choice('administration.experiences.review_queue.photos', $row['photo_count'], ['count' => $row['photo_count']]) }}</span>
                            </p>
                            <p class="flex items-center gap-1.5 text-sm text-amber-800 dark:text-amber-200">
                                <flux:icon.clock class="size-4 shrink-0" aria-hidden="true" />
                                @if ($row['submitted_at'] !== null)
                                    <span>
                                        {{ __('administration.experiences.review_queue.submitted_ago', ['ago' => $row['submitted_at']->copy()->locale('es')->diffForHumans()]) }}
                                        ·
                                        <time datetime="{{ $row['submitted_at']->toIso8601String() }}">{{ $row['submitted_at']->copy()->timezone(config('app.display_timezone'))->format('d/m/Y H:i') }}</time>
                                    </span>
                                @else
                                    <span>{{ __('administration.date_unavailable') }}</span>
                                @endif
                            </p>
                        </div>
                        <div class="min-w-0 @min-[20rem]:col-span-2 @min-[52rem]:col-span-1 @min-[52rem]:justify-self-end">
                            <flux:button
                                :href="route('administration.experiences.review', ['experience' => $row['experience_id'], 'revision' => $row['revision_id']])"
                                wire:navigate
                                variant="primary"
                                class="min-h-11 w-full [--color-accent:#3156A3] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] @min-[52rem]:w-auto dark:focus-visible:outline-[#C4B5FD]"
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
