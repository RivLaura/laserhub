@props([
    'title',
    'href',
    'material' => null,
    'workType' => null,
    'image' => null,
    'imageAlt' => '',
    'parameters' => [],
])

{{--
    Ficha de experiencia del catálogo. Arriba la foto; abajo el tipo de trabajo con su color de capa,
    el material, el título y los parámetros reconocidos. Toda la ficha es clicable.
--}}
<article {{ $attributes->class('group relative flex min-w-0 flex-col rounded-sheet border border-ink/15 bg-white hover:border-ink/50 has-[a:focus-visible]:outline-2 has-[a:focus-visible]:outline-offset-2 has-[a:focus-visible]:outline-beam dark:border-zinc-700 dark:bg-zinc-800 dark:hover:border-zinc-400') }}>
    <div
        x-data="{ unavailable: false }"
        class="relative m-1.5 mb-0 grid aspect-[4/3] place-items-center overflow-hidden rounded-[2px] bg-paper dark:bg-zinc-700"
    >
        @if ($image)
            <img
                src="{{ $image }}"
                alt="{{ $imageAlt }}"
                loading="lazy"
                x-on:error="unavailable = true"
                x-init="unavailable = $el.complete && $el.naturalWidth === 0"
                x-show="!unavailable"
                class="absolute inset-0 h-full w-full object-cover"
            >

            <span x-show="unavailable" style="display: none" class="flex items-center gap-2 px-3 text-sm text-ink-soft dark:text-zinc-200">
                <flux:icon.photo class="size-5 shrink-0" aria-hidden="true" />
                Fotografía no disponible
            </span>
        @else
            <span class="flex items-center gap-2 px-3 text-sm text-ink-soft dark:text-zinc-200">
                <flux:icon.photo class="size-5 shrink-0" aria-hidden="true" />
                Sin fotografía
            </span>
        @endif
    </div>

    <div class="flex flex-1 flex-col px-4 pt-3 pb-4">
        @if ($material || $workType)
            <dl class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-ink-soft dark:text-zinc-300">
                @if ($workType)
                    <div class="flex min-w-0 items-center gap-2">
                        <dt class="sr-only">Tipo de trabajo</dt>
                        <x-operation-swatch :name="$workType" />
                        <dd class="truncate font-bold text-ink dark:text-zinc-100" title="{{ $workType }}">{{ $workType }}</dd>
                    </div>
                @endif

                @if ($material)
                    <div class="min-w-0">
                        <dt class="sr-only">Material base</dt>
                        <dd class="truncate" title="{{ $material }}">{{ $material }}</dd>
                    </div>
                @endif
            </dl>
        @endif

        <h2 class="mt-1.5 text-[1.0625rem] leading-snug font-bold text-ink dark:text-zinc-100">
            <a href="{{ $href }}" wire:navigate class="[overflow-wrap:anywhere] outline-none after:absolute after:inset-0 after:content-[''] group-hover:underline group-hover:decoration-ink/40 group-hover:underline-offset-4">
                {{ $title }}
            </a>
        </h2>

        <div class="mt-auto">
            {{-- v1.2: parámetros reconocidos (potencia, velocidad…), en su unidad canónica. --}}
            @if ($parameters !== [])
                <dl class="mt-3 grid grid-cols-[repeat(auto-fit,minmax(5.5rem,1fr))] gap-x-3 gap-y-2 border-t border-ink/15 pt-3 tabular-nums dark:border-zinc-700">
                    @foreach ($parameters as $parameter)
                        <div class="min-w-0">
                            <dt class="text-xs text-ink-soft dark:text-zinc-400">{{ $parameter['label'] }}:</dt>
                            <dd class="font-bold text-ink dark:text-zinc-100">{{ $parameter['value'] }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif

            {{-- Las acciones quedan por encima del enlace que cubre toda la ficha. --}}
            @if (! $slot->isEmpty())
                <div class="relative z-10 mt-3">{{ $slot }}</div>
            @endif
        </div>
    </div>
</article>
