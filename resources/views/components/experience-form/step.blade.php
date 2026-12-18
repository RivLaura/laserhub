{{--
    Paso plegable de la edición de una experiencia. Lo abre y lo cierra el `step` de Alpine de la página
    (un paso abierto a la vez). El contenido queda montado aunque esté plegado, así no se pierde lo que no
    se guardó. `state`: complete, review, missing u optional (color del número). `dirtyTarget` marca
    "Sin guardar" cuando cambia esa propiedad de Livewire de la página.
--}}
@props([
    'key',
    'number',
    'title',
    'summary' => null,
    'state' => 'optional',
    'dirtyTarget' => null,
])

@php
    $badge = match ($state) {
        'complete' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200',
        'review' => 'bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-200',
        'missing' => 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200',
        default => 'bg-slate-100 text-slate-600 dark:bg-zinc-700 dark:text-zinc-300',
    };
    $stateLabel = match ($state) {
        'complete' => __('Completo'),
        'review' => __('Para revisar'),
        'missing' => __('Falta completar'),
        default => __('Opcional'),
    };
@endphp

<section
    {{ $attributes->merge(['class' => 'min-w-0 overflow-hidden rounded-3xl border transition-[background-color,border-color,box-shadow] duration-300 dark:bg-zinc-800']) }}
    x-bind:class="step === '{{ $key }}' ? 'border-night/10 bg-white shadow-[0_24px_60px_-30px_rgb(12_20_48/0.35)] dark:border-beam-200/50' : 'border-transparent bg-paper dark:border-zinc-700'"
    data-step="{{ $key }}" data-step-state="{{ $state }}"
>
    <h2>
        <button
            type="button"
            x-on:click="step = step === '{{ $key }}' ? null : '{{ $key }}'"
            x-bind:aria-expanded="(step === '{{ $key }}').toString()"
            aria-controls="step-panel-{{ $key }}"
            class="flex min-h-16 w-full items-center gap-4 px-5 py-4 text-left focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-beam sm:px-5 dark:focus-visible:outline-beam-200"
        >
            <span class="grid size-9 shrink-0 place-items-center rounded-full text-sm font-bold tabular-nums {{ $badge }}" aria-hidden="true">{{ $number }}</span>
            <span class="min-w-0 flex-1">
                <span class="block text-lg font-semibold text-night dark:text-zinc-100">{{ $title }}</span>
                @if (filled($summary))
                    <span x-show="step !== '{{ $key }}'" class="block truncate text-sm font-normal text-[#475569] dark:text-zinc-400">{{ $summary }}</span>
                @endif
            </span>
            <span class="sr-only">— {{ $stateLabel }}</span>
            @if ($dirtyTarget)
                <span wire:dirty wire:target="{{ $dirtyTarget }}" class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900 dark:bg-amber-900/40 dark:text-amber-200">{{ __('Sin guardar') }}</span>
            @endif
            <flux:icon.chevron-down class="size-5 shrink-0 text-[#475569] transition-transform dark:text-zinc-400" x-bind:class="step === '{{ $key }}' && 'rotate-180'" aria-hidden="true" />
        </button>
    </h2>

    <div id="step-panel-{{ $key }}" x-show="step === '{{ $key }}'" x-transition.opacity.duration.250ms x-cloak class="border-t border-night/[0.06] p-5 sm:p-6 dark:border-zinc-700">
        {{ $slot }}
    </div>
</section>
