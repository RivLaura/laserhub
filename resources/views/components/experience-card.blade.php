@props([
    'title',
    'href',
    'material' => null,
    'workType' => null,
    'image' => null,
    'imageAlt' => '',
])

{{-- Ficha de experiencia: foto, título y una fila con material y tipo de trabajo. Toda la ficha es clicable. --}}
<article {{ $attributes->class('group relative flex min-w-0 flex-col overflow-hidden rounded-[10px] border border-rule bg-white transition-colors hover:border-brand/60 has-[a:focus-visible]:outline-2 has-[a:focus-visible]:outline-offset-2 has-[a:focus-visible]:outline-beam dark:border-zinc-700 dark:bg-zinc-800 dark:hover:border-brand-300/60') }}>
    <div
        x-data="{ unavailable: false }"
        class="relative grid aspect-[4/3] w-full place-items-center overflow-hidden border-b border-rule bg-paper dark:border-zinc-700 dark:bg-zinc-700"
    >
        @if ($image)
            <img
                src="{{ $image }}"
                alt="{{ $imageAlt }}"
                loading="lazy"
                x-on:error="unavailable = true"
                x-init="unavailable = $el.complete && $el.naturalWidth === 0"
                x-show="!unavailable"
                class="absolute inset-0 h-full w-full object-cover transition-transform duration-500 group-hover:scale-[1.03] motion-reduce:transition-none motion-reduce:group-hover:scale-100"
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
        <h2 class="font-display px-4 pt-3 pb-3 text-[1.0625rem] font-semibold leading-snug text-ink dark:text-zinc-100">
            <a href="{{ $href }}" wire:navigate class="[overflow-wrap:anywhere] outline-none after:absolute after:inset-0 after:content-['']">
                {{ $title }}
            </a>
        </h2>

        @if ($material || $workType)
            <dl class="mt-auto grid grid-cols-2 border-t border-rule text-sm dark:border-zinc-700">
                @if ($material)
                    <div @class(['min-w-0 px-4 py-2.5', 'col-span-2' => ! $workType])>
                        <dt class="text-xs text-slate-500 dark:text-zinc-400">Material base</dt>
                        <dd class="truncate font-medium text-ink dark:text-zinc-100" title="{{ $material }}">{{ $material }}</dd>
                    </div>
                @endif

                @if ($workType)
                    <div @class(['min-w-0 px-4 py-2.5', 'border-s border-rule dark:border-zinc-700' => $material, 'col-span-2' => ! $material])>
                        <dt class="text-xs text-slate-500 dark:text-zinc-400">Tipo de trabajo</dt>
                        <dd class="truncate font-medium text-ink dark:text-zinc-100" title="{{ $workType }}">{{ $workType }}</dd>
                    </div>
                @endif
            </dl>
        @endif
    </div>
</article>
