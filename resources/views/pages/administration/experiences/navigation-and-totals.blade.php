<header class="space-y-2">
    <h1 class="font-display text-4xl leading-none font-extrabold tracking-[-0.03em] text-night [font-stretch:75%]! sm:text-5xl dark:text-zinc-100">{{ __('administration.experiences.review_title') }}</h1>
    <p class="text-base text-[#334155] dark:text-zinc-300">{{ __('administration.experiences.review_description') }}</p>
</header>

@if ($totals !== null)
    <dl aria-label="{{ __('administration.experiences.totals') }}" class="stat-strip grid overflow-hidden rounded-3xl bg-night text-white max-sm:divide-y max-sm:divide-white/10 sm:grid-cols-3 sm:divide-x sm:divide-white/10">
        @foreach ([
            'pending' => ['to_moderate', 'clock', 'bg-amber-50 text-amber-800 dark:bg-amber-950 dark:text-amber-200'],
            'approved' => ['approved_total', 'check', 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'],
            'rejected' => ['rejected_total', 'x-mark', 'bg-red-50 text-red-700 dark:bg-red-950 dark:text-red-200'],
        ] as $key => [$label, $icon, $colors])
            <div class="flex min-w-0 flex-col gap-4 p-6 sm:p-7">
                <dt class="flex min-w-0 items-center gap-3 text-sm text-white/65 [overflow-wrap:anywhere]">
                <span class="grid size-9 shrink-0 place-items-center rounded-full bg-white/10 text-beam-300">
                    <flux:icon :name="$icon" class="size-4.5" aria-hidden="true" />
                </span>
                {{ __('administration.experiences.'.$label) }}
            </dt>
                    <dd data-experience-total="{{ $key }}" class="font-display text-5xl leading-none font-extrabold tabular-nums [font-stretch:75%]!">{{ $totals[$key] }}</dd>
            </div>
        @endforeach
    </dl>
@endif

<nav aria-label="{{ __('administration.experiences.navigation') }}" class="flex flex-wrap gap-x-5 border-b border-slate-200 dark:border-zinc-700">
    @foreach ([
        'administration.experiences.pending' => ['viewModerationQueue', 'review_queue.title'],
        'administration.experiences.index' => ['viewAdminList', 'all_experiences'],
    ] as $route => [$ability, $label])
        @can($ability, \App\Models\Experience::class)
            <a href="{{ route($route) }}"
                wire:navigate
                @if ($activeRoute === $route) aria-current="page" @endif
                @class([
                    'inline-flex min-h-11 items-center border-b-2 px-2 py-2 text-sm focus-visible:outline-2 focus-visible:outline-beam dark:focus-visible:outline-beam-200',
                    'border-beam font-bold text-ink dark:border-beam-200 dark:text-zinc-100' => $activeRoute === $route,
                    'border-transparent font-medium text-[#475569] hover:text-brand dark:text-zinc-300 dark:hover:text-blue-200' => $activeRoute !== $route,
                ])
            >
                {{ __('administration.experiences.'.$label) }}
                @if ($route === 'administration.experiences.pending' && ($totals['pending'] ?? 0) > 0)
                    <span class="ms-2 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-bold text-amber-900 dark:bg-amber-900/50 dark:text-amber-100" aria-label="{{ trans_choice(':count pendiente|:count pendientes', $totals['pending'], ['count' => $totals['pending']]) }}">{{ $totals['pending'] }}</span>
                @endif
            </a>
        @endcan
    @endforeach
</nav>
