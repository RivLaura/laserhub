{{-- Sección del formulario de experiencias (SCRUM-78). Reutilizable en SCRUM-83 y en la edición de SCRUM-216. --}}
@props([
    'title',
    'description' => null,
])

<fieldset {{ $attributes->merge(['class' => 'min-w-0 rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 dark:border-zinc-700 dark:bg-zinc-800']) }}>
    <legend class="float-left w-full text-lg font-bold leading-snug text-[#172554] dark:text-zinc-100">
        {{ $title }}
    </legend>

    @if ($description)
        <p class="clear-both pt-1 text-sm leading-relaxed text-[#334155] dark:text-zinc-300">
            {{ $description }}
        </p>
    @endif

    <div class="clear-both grid gap-5 pt-4">
        {{ $slot }}
    </div>
</fieldset>
