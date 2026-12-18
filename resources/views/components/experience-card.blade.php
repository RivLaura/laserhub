@props([
    'title',
    'href',
    'material' => null,
    'workType' => null,
    'image' => null,
    'imageAlt' => '',
    'parameters' => [],
])

{{-- Ficha de experiencia: foto sin marco, título y una línea con material y tipo de trabajo. Toda la ficha es clicable. --}}
<article {{ $attributes->class('group relative flex min-w-0 flex-col rounded-2xl has-[a:focus-visible]:outline-2 has-[a:focus-visible]:outline-offset-4 has-[a:focus-visible]:outline-beam') }}>
    <div
        x-data="{ unavailable: false }"
        class="relative grid aspect-[4/3] w-full place-items-center overflow-hidden rounded-2xl bg-paper ring-1 ring-night/5 ring-inset dark:bg-zinc-800 dark:ring-white/5"
    >
        @if ($image)
            <img
                src="{{ $image }}"
                alt="{{ $imageAlt }}"
                loading="lazy"
                x-on:error="unavailable = true"
                x-init="unavailable = $el.complete && $el.naturalWidth === 0"
                x-show="!unavailable"
                class="absolute inset-0 h-full w-full object-cover transition-transform duration-700 ease-[cubic-bezier(0.16,1,0.3,1)] group-hover:scale-[1.05] motion-reduce:transition-none motion-reduce:group-hover:scale-100"
            >

            <span x-show="unavailable" style="display: none" class="flex items-center gap-2 px-3 text-sm text-[#334155] dark:text-zinc-200">
                <flux:icon.photo class="size-5 shrink-0" aria-hidden="true" />
                Fotografía no disponible
            </span>
        @else
            <span class="flex items-center gap-2 px-3 text-sm text-[#334155] dark:text-zinc-200">
                <flux:icon.photo class="size-5 shrink-0" aria-hidden="true" />
                Sin fotografía
            </span>
        @endif
    </div>

    <div class="flex flex-1 flex-col">
        <h2 class="font-display pt-4 text-lg font-semibold leading-snug text-night transition-colors group-hover:text-brand dark:text-zinc-100 dark:group-hover:text-brand-300">
            <a href="{{ $href }}" wire:navigate class="[overflow-wrap:anywhere] outline-none after:absolute after:inset-0 after:content-['']">
                {{ $title }}
            </a>
        </h2>

        <div class="mt-auto">
        @if ($material || $workType)
            <dl class="mt-2 flex flex-wrap gap-1.5 text-sm">
                @if ($material)
                    <div class="min-w-0 rounded-full bg-paper px-3 py-1 dark:bg-zinc-800">
                        <dt class="sr-only">Material base</dt>
                        <dd class="truncate text-slate-700 dark:text-zinc-200" title="{{ $material }}">{{ $material }}</dd>
                    </div>
                @endif

                @if ($workType)
                    <div class="min-w-0 rounded-full bg-paper px-3 py-1 dark:bg-zinc-800">
                        <dt class="sr-only">Tipo de trabajo</dt>
                        <dd class="truncate text-slate-700 dark:text-zinc-200" title="{{ $workType }}">{{ $workType }}</dd>
                    </div>
                @endif
            </dl>
        @endif

        {{-- v1.2: parámetros reconocidos (potencia, velocidad…), en su unidad canónica. --}}
        @if ($parameters !== [])
            <dl class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm tabular-nums">
                @foreach ($parameters as $parameter)
                    <div class="text-slate-500 dark:text-zinc-400">
                        <dt class="inline">{{ $parameter['label'] }}:</dt>
                        <dd class="inline font-semibold text-ink dark:text-zinc-100">{{ $parameter['value'] }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif

        {{-- Las acciones quedan por encima del enlace que cubre toda la ficha. --}}
        @if (! $slot->isEmpty())
            <div class="relative z-10 pt-3">{{ $slot }}</div>
        @endif
        </div>
    </div>
</article>
