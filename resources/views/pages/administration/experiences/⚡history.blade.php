<?php

use App\Actions\Experiences\GetAdminExperienceModerationHistory;
use App\Models\Experience;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public int $experienceId;

    public function boot(): void
    {
        Gate::authorize('viewAdminList', Experience::class);
    }

    public function mount(string $experience): void
    {
        $id = filter_var($experience, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if(! ctype_digit($experience) || $id === false, 404);

        $this->experienceId = $id;
    }

    public function render(): View
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        try {
            $history = app(GetAdminExperienceModerationHistory::class)->execute($actor, $this->experienceId);
        } catch (QueryException $exception) {
            report($exception);
            $history = null;
        }

        return $this->view(['history' => $history])->title(__('administration.experiences.history.title'));
    }
};
?>

<div class="w-full min-w-0 space-y-6 [overflow-wrap:anywhere]">
    <a href="{{ route('administration.experiences.index') }}" wire:navigate class="inline-flex min-h-11 items-center gap-1 rounded-sm text-sm font-semibold text-[#3156A3] hover:text-[#8050C7] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-blue-300 dark:focus-visible:outline-[#c4b5fd]">
        <flux:icon.arrow-left class="size-4" aria-hidden="true" />
        {{ __('administration.experiences.history.back') }}
    </a>

    <header class="space-y-2">
        <h1 class="text-3xl font-bold tracking-tight text-[#172554] dark:text-zinc-100">{{ __('administration.experiences.history.title') }}</h1>
        <p class="text-sm text-[#334155] dark:text-zinc-300">{{ __('administration.experiences.history.experience') }} #{{ $experienceId }}</p>
    </header>

    <div role="status" aria-live="polite">
        <p wire:loading class="text-sm text-[#334155] dark:text-zinc-300">{{ __('administration.experiences.history.loading') }}</p>
    </div>

    @if ($history === null)
        <flux:card class="space-y-3">
            <p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ __('administration.experiences.history.read_error') }}</p>
            <flux:button wire:click="$refresh" wire:loading.attr="disabled" class="min-h-11 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:focus-visible:outline-[#c4b5fd]">{{ __('administration.retry') }}</flux:button>
        </flux:card>
    @else
        @php
            $latestRevision = $history['latest_revision'];
        @endphp

        <flux:card class="space-y-4">
            <h2 class="text-xl font-semibold text-[#172554] dark:text-zinc-100">{{ __('Situación vigente') }}</h2>
            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-[#475569] dark:text-zinc-400">{{ __('administration.experiences.status') }}</dt>
                    <dd class="font-semibold text-[#172554] dark:text-zinc-100" data-experience-status="{{ $history['experience']['status'] }}">
                        {{ __('administration.experiences.'.$history['experience']['status']) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-[#475569] dark:text-zinc-400">{{ __('administration.experiences.version') }}</dt>
                    <dd class="font-semibold text-[#172554] dark:text-zinc-100">{{ $latestRevision['version_number'] ?? __('administration.experiences.no_revision') }}</dd>
                </div>
            </dl>
        </flux:card>

        <section class="space-y-4" aria-labelledby="moderation-history-decisions">
            <h2 id="moderation-history-decisions" class="text-xl font-semibold text-[#172554] dark:text-zinc-100">
                {{ __('Historial de decisiones') }}
            </h2>

            @if ($history['decisions'] === [])
                <p role="status" class="text-sm text-[#334155] dark:text-zinc-300">{{ __('administration.experiences.history.empty') }}</p>
            @else
                <ol class="space-y-3">
                    @foreach ($history['decisions'] as $moderation)
                        @php
                            $isCurrent = $moderation['revision_id'] === ($latestRevision['id'] ?? null);
                            $reviewedAt = Carbon::parse($moderation['reviewed_at'])->timezone(config('app.display_timezone'));
                        @endphp
                        <li wire:key="moderation-history-{{ $moderation['id'] }}" data-revision-id="{{ $moderation['revision_id'] }}" data-revision-position="{{ $isCurrent ? 'current' : 'historical' }}">
                            <flux:card class="space-y-3 [overflow-wrap:anywhere]">
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                                    <h3 class="font-semibold text-[#172554] dark:text-zinc-100">
                                        {{ __('administration.experiences.history.revision', ['id' => $moderation['revision_id'], 'version' => $moderation['version_number']]) }}
                                    </h3>
                                    <span class="text-sm text-[#475569] dark:text-zinc-400">{{ __('administration.experiences.history.'.($isCurrent ? 'current' : 'historical')) }}</span>
                                    <flux:badge size="sm" :color="$moderation['decision'] === Experience::STATUS_APPROVED ? 'emerald' : 'red'">
                                        {{ __('administration.experiences.decisions.'.$moderation['decision']) }}
                                    </flux:badge>
                                </div>

                                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                                    <div>
                                        <dt class="font-medium text-[#172554] dark:text-zinc-100">{{ __('administration.experiences.history.moderator') }}</dt>
                                        <dd class="text-[#334155] dark:text-zinc-300">{{ $moderation['moderator']['name'] }} {{ $moderation['moderator']['last_name'] }}</dd>
                                    </div>
                                    <div>
                                        <dt class="font-medium text-[#172554] dark:text-zinc-100">{{ __('administration.experiences.history.reviewed_at') }}</dt>
                                        <dd class="text-[#334155] dark:text-zinc-300"><time datetime="{{ $reviewedAt->toIso8601String() }}">{{ $reviewedAt->format('d/m/Y H:i') }}</time></dd>
                                    </div>
                                    @if ($moderation['decision'] === Experience::STATUS_REJECTED && filled($moderation['reason']))
                                        <div class="sm:col-span-2">
                                            <dt class="font-medium text-[#172554] dark:text-zinc-100">{{ __('administration.experiences.review.reason') }}</dt>
                                            <dd class="whitespace-pre-wrap text-[#334155] dark:text-zinc-300">{{ $moderation['reason'] }}</dd>
                                        </div>
                                    @endif
                                    @if (filled($moderation['observation']))
                                        <div class="sm:col-span-2">
                                            <dt class="font-medium text-[#172554] dark:text-zinc-100">{{ __('administration.experiences.history.observation') }}</dt>
                                            <dd class="whitespace-pre-wrap text-[#334155] dark:text-zinc-300">{{ $moderation['observation'] }}</dd>
                                        </div>
                                    @endif
                                </dl>
                            </flux:card>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    @endif
</div>
