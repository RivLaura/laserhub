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
    Fila del catálogo: foto, título con material y tipo de trabajo, y a la derecha la placa con los
    parámetros reconocidos, alineados en columnas para comparar de un vistazo. Toda la fila es clicable.
--}}
<article {{ $attributes->class('group relative grid min-w-0 grid-cols-[6rem_minmax(0,1fr)] gap-x-4 gap-y-3 border-b border-grafito/12 py-5 has-[a:focus-visible]:outline-3 has-[a:focus-visible]:outline-offset-2 has-[a:focus-visible]:outline-ventana sm:grid-cols-[9.5rem_minmax(0,1fr)] sm:gap-x-6 xl:grid-cols-[9.5rem_minmax(0,1fr)_minmax(0,24rem)] dark:border-zinc-700') }}>
    <div
        x-data="{ unavailable: false }"
        class="relative row-span-2 grid aspect-[4/3] w-full place-items-center self-start overflow-hidden rounded-[6px] bg-aluminio xl:row-span-1 dark:bg-zinc-800"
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

            <span x-show="unavailable" style="display: none" class="px-2 text-center text-xs text-grafito-700 dark:text-zinc-200">
                Fotografía no disponible
            </span>
        @else
            <span class="px-2 text-center text-xs text-grafito-700 dark:text-zinc-200">
                Sin fotografía
            </span>
        @endif
    </div>

    <div class="flex min-w-0 flex-col gap-2">
        <h2 class="font-sans text-lg leading-snug font-semibold tracking-normal text-grafito [font-stretch:100%] sm:text-xl dark:text-zinc-100">
            <a href="{{ $href }}" wire:navigate class="[overflow-wrap:anywhere] outline-none group-hover:underline group-hover:decoration-ventana group-hover:decoration-2 group-hover:underline-offset-4 after:absolute after:inset-0 after:content-['']">
                {{ $title }}
            </a>
        </h2>

        @if ($material || $workType)
            <dl class="flex flex-wrap gap-x-2 gap-y-1 text-sm text-grafito-500 dark:text-zinc-400">
                @if ($workType)
                    <div class="min-w-0">
                        <dt class="sr-only">Tipo de trabajo</dt>
                        <dd class="truncate font-medium text-grafito-700 dark:text-zinc-200" title="{{ $workType }}">{{ $workType }}</dd>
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

        {{-- Las acciones quedan por encima del enlace que cubre toda la fila. --}}
        @if (! $slot->isEmpty())
            <div class="relative z-10 mt-auto pt-1">{{ $slot }}</div>
        @endif
    </div>

    {{-- v1.2: parámetros reconocidos (potencia, velocidad…), en su unidad canónica. --}}
    @if ($parameters !== [])
        <dl class="col-start-2 grid min-w-0 grid-cols-2 gap-px self-start overflow-hidden rounded-[6px] bg-grafito/10 sm:grid-cols-4 xl:col-start-3 xl:grid-cols-2 dark:bg-zinc-700">
            @foreach ($parameters as $parameter)
                <div class="plate min-w-0 px-2.5 py-2 tabular-nums sm:px-3">
                    <dt class="text-xs text-grafito-500 dark:text-zinc-400">{{ $parameter['label'] }}:</dt>
                    <dd class="font-display truncate text-base leading-tight sm:text-lg font-bold text-grafito [font-stretch:105%] dark:text-zinc-100">{{ $parameter['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    @endif
</article>
