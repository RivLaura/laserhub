@props([
    'title',
    'href',
    'material' => null,
    'workType' => null,
    'image' => null,
    'imageAlt' => '',
    'parameters' => [],
])

<article {{ $attributes->class('min-w-0 overflow-hidden rounded-lg border border-slate-200 bg-white dark:border-zinc-700 dark:bg-zinc-800') }}>
    <div
        x-data="{ unavailable: false }"
        class="relative grid aspect-[5/3] w-full place-items-center overflow-hidden bg-slate-100 dark:bg-zinc-700"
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

    <div class="space-y-2 px-3 py-2.5">
        <h2 class="text-base font-bold leading-snug text-[#172554] dark:text-zinc-100">
            <a href="{{ $href }}" wire:navigate class="rounded-sm [overflow-wrap:anywhere] hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:focus-visible:outline-[#C4B5FD]">
                {{ $title }}
            </a>
        </h2>

        @if ($material || $workType)
            <ul class="space-y-1 text-sm text-[#334155] dark:text-zinc-200">
                @if ($material)
                    <li class="flex items-start gap-2 [overflow-wrap:anywhere]">
                        <flux:icon.square-3-stack-3d class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                        <span><span class="sr-only">Material base: </span>{{ $material }}</span>
                    </li>
                @endif

                @if ($workType)
                    <li class="flex items-start gap-2 [overflow-wrap:anywhere]">
                        <flux:icon.cog-6-tooth class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                        <span><span class="sr-only">Tipo de trabajo: </span>{{ $workType }}</span>
                    </li>
                @endif
            </ul>
        @endif

        {{-- v1.2: parámetros reconocidos (potencia, velocidad…), en su unidad canónica. --}}
        @if ($parameters !== [])
            <dl class="flex flex-wrap gap-1.5 text-xs">
                @foreach ($parameters as $parameter)
                    <div class="rounded-md bg-[#F5F3FC] px-2 py-1 text-[#4c2a85] dark:bg-zinc-700 dark:text-zinc-100">
                        <dt class="inline">{{ $parameter['label'] }}:</dt>
                        <dd class="inline font-semibold">{{ $parameter['value'] }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif

        @if (! $slot->isEmpty())
            <div class="pt-1">{{ $slot }}</div>
        @endif
    </div>
</article>
