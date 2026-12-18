@props([
    'title',
    'description',
])

<div class="flex w-full flex-col">
    <h1 class="font-display text-[2.25rem] leading-[1.02] font-bold text-night dark:text-white">{{ $title }}</h1>
    <p class="mt-3 text-grafito-500 dark:text-zinc-300">{{ $description }}</p>
</div>
