@props([
    'title',
    'description',
])

<div class="flex w-full flex-col">
    <h1 class="font-display text-[2.75rem] leading-none font-extrabold tracking-[-0.03em] text-night [font-stretch:75%]! dark:text-white">{{ $title }}</h1>
    <p class="mt-3 text-slate-600 dark:text-zinc-300">{{ $description }}</p>
</div>
