@props([
    'title' => null,
    'href' => null,
    'material' => null,
    'workType' => null,
    'image' => null,
    'imageAlt' => '',
    'placeholder' => false,
])

<article {{ $attributes->class([
    'overflow-hidden rounded-xl bg-white shadow-sm dark:bg-zinc-800',
    'border border-slate-200 dark:border-zinc-700' => ! $placeholder,
    'border-2 border-dashed border-slate-200 dark:border-zinc-700' => $placeholder,
]) }}>
    <div class="aspect-[2/1] w-full overflow-hidden bg-slate-100 dark:bg-zinc-700">
        @if ($placeholder)
            <div class="flex h-full w-full items-center justify-center" aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="size-8 text-slate-300 dark:text-zinc-500">
                    <rect x="3" y="4" width="18" height="16" rx="2" />
                    <circle cx="8.5" cy="9.5" r="1.5" />
                    <path d="m21 15-5-5L5 20" />
                </svg>
            </div>
        @elseif ($image)
            <img
                src="{{ $image }}"
                alt="{{ $imageAlt }}"
                loading="lazy"
                class="h-full w-full object-cover"
            >
        @else
            <div class="flex h-full items-center justify-center gap-2 text-sm text-slate-500 dark:text-zinc-300">
                <flux:icon.photo class="size-5" aria-hidden="true" />
                Sin fotografía
            </div>
        @endif
    </div>

    <div class="p-4">
        @if ($placeholder)
            <div class="h-5 w-3/4 rounded bg-slate-100 dark:bg-zinc-700" aria-hidden="true"></div>

            <div class="mt-3 flex flex-wrap gap-2" aria-hidden="true">
                <span class="h-6 w-20 rounded-full bg-[#F0E9FA] dark:bg-[#8050C7]/20"></span>
                <span class="h-6 w-20 rounded-full bg-[#E8F2FC] dark:bg-[#3156A3]/20"></span>
            </div>
        @else
            <h3 class="text-lg font-bold leading-snug text-[#172554] dark:text-zinc-100">
                @if ($href !== null)
                    <a href="{{ $href }}" wire:navigate class="rounded-sm [overflow-wrap:anywhere] hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:focus-visible:outline-[#c4b5fd]">
                        {{ $title }}
                    </a>
                @else
                    {{ $title }}
                @endif
            </h3>

            <div class="mt-3 flex flex-wrap gap-2">
                @if ($material)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-[#F0E9FA] px-2.5 py-1 text-xs font-medium text-[#8050C7] dark:bg-[#8050C7]/20 dark:text-[#c4b5fd]">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="size-3.5" aria-hidden="true">
                            <path d="M12 3 3 7.5 12 12l9-4.5L12 3Z" />
                            <path d="m3 12 9 4.5 9-4.5" />
                            <path d="m3 16.5 9 4.5 9-4.5" />
                        </svg>
                        {{ $material }}
                    </span>
                @endif

                @if ($workType)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-[#E8F2FC] px-2.5 py-1 text-xs font-medium text-[#3156A3] dark:bg-[#3156A3]/20 dark:text-[#93c5fd]">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" class="size-3.5" aria-hidden="true">
                            <circle cx="12" cy="12" r="7" />
                            <circle cx="12" cy="12" r="2.5" />
                            <path d="M12 2v3M12 19v3M2 12h3M19 12h3" />
                        </svg>
                        {{ $workType }}
                    </span>
                @endif
            </div>
        @endif
    </div>
</article>
