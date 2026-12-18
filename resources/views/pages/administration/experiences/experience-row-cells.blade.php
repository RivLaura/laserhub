{{--
    Celdas de una experiencia en "Todas las experiencias": se usa como fila de la tabla (`cell` = td)
    y como tarjeta en pantallas chicas (`cell` = div). Recibe `row`, `stateStyles`, `canReview` e `iconButton`.
--}}
<{{ $cell }} data-cell="experience" @class(['px-2 py-3 align-middle [overflow-wrap:anywhere]' => $cell === 'td', 'min-w-0' => $cell === 'div'])>
    <p class="font-semibold text-[#172554] dark:text-zinc-100">{{ $row['title'] }}</p>
    <p class="mt-0.5 flex items-center gap-1.5 text-xs text-[#475569] dark:text-zinc-400">
        <span aria-hidden="true" class="grid size-5 shrink-0 place-items-center rounded-full bg-[#EDE7FA] text-[0.6rem] font-bold text-[#4C2889] dark:bg-[#8050C7]/25 dark:text-[#C4B5FD]">{{ $row['initials'] }}</span>
        <span><span class="sr-only">{{ __('administration.experiences.author') }}: </span>{{ $row['author'] }}</span>
        <span aria-hidden="true">·</span>
        <span>#{{ $row['id'] }}</span>
    </p>
</{{ $cell }}>

<{{ $cell }} data-cell="state" @class(['px-2 py-3 align-middle' => $cell === 'td'])>
    <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold {{ $stateStyles[$row['state']] ?? $stateStyles['no_revision'] }}">
        {{ __('administration.experiences.states.'.$row['state']) }}
    </span>
</{{ $cell }}>

<{{ $cell }} data-cell="version" @class(['px-2 py-3 align-middle tabular-nums' => $cell === 'td', 'text-[#334155] dark:text-zinc-300' => $cell === 'div'])>
    @if ($cell === 'div')<span class="font-medium">{{ __('administration.experiences.version') }}:</span>@endif
    {{ $row['version'] }}
</{{ $cell }}>

<{{ $cell }} data-cell="decision" @class(['px-2 py-3 align-middle' => $cell === 'td'])>
    @if ($row['decision'] === null)
        <span class="text-[#475569] dark:text-zinc-400">{{ __('administration.experiences.no_decision') }}</span>
    @else
        <span @class([
            'font-semibold',
            'text-emerald-800 dark:text-emerald-300' => $row['decision']['decision'] === 'approved',
            'text-red-700 dark:text-red-300' => $row['decision']['decision'] === 'rejected',
        ])>{{ $row['decision']['label'] }}</span>
        <span class="text-[#475569] dark:text-zinc-400">· <time datetime="{{ $row['decision']['date']->toDateString() }}">{{ $row['decision']['date']->copy()->timezone(config('app.display_timezone'))->format('d/m/Y') }}</time></span>
    @endif
</{{ $cell }}>

<{{ $cell }} data-cell="updated" @class(['px-2 py-3 align-middle' => $cell === 'td', 'text-[#334155] dark:text-zinc-300' => $cell === 'div'])>
    @if ($row['updated_at'] === null)
        {{ __('administration.date_unavailable') }}
    @else
        @if ($cell === 'div')<span class="font-medium">{{ __('administration.experiences.updated') }}:</span>@endif
        <time datetime="{{ $row['updated_at']->toDateString() }}">{{ $row['updated_at']->copy()->timezone(config('app.display_timezone'))->format('d/m/Y') }}</time>
        <span class="block text-xs text-[#475569] dark:text-zinc-400">{{ $row['updated_at']->diffForHumans() }}</span>
    @endif
</{{ $cell }}>

<{{ $cell }} data-cell="actions" @class(['px-2 py-3 align-middle whitespace-nowrap' => $cell === 'td', 'flex gap-2' => $cell === 'div'])>
    @if ($canReview && $row['state'] === 'in_review' && $row['revision_id'] !== null)
        <flux:tooltip :content="__('administration.experiences.review.action')">
            <a
                href="{{ route('administration.experiences.review', ['experience' => $row['id'], 'revision' => $row['revision_id']]) }}"
                wire:navigate
                data-action="review"
                aria-label="{{ __('administration.experiences.review.action') }}: {{ $row['title'] }}"
                class="{{ $iconButton }} border-transparent bg-[#3156A3] text-white hover:bg-[#274784]"
            >
                <flux:icon.clipboard-document-check class="size-5" aria-hidden="true" />
            </a>
        </flux:tooltip>
    @endif
    <flux:tooltip :content="__('administration.experiences.history.action')">
        <a
            href="{{ route('administration.experiences.history', ['experience' => $row['id']]) }}"
            wire:navigate
            data-action="history"
            aria-label="{{ __('administration.experiences.history.action') }}: {{ $row['title'] }}"
            class="{{ $iconButton }} border-slate-300 bg-white text-[#172554] hover:border-[#8050C7] hover:bg-[#F7F4FD] dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-100 dark:hover:bg-zinc-700"
        >
            <flux:icon.clock class="size-5" aria-hidden="true" />
        </a>
    </flux:tooltip>
</{{ $cell }}>
