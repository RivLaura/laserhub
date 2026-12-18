{{-- Bloque "Próximamente" para partes del formulario que todavía no están disponibles.
     `task` (por ejemplo, SCRUM-90) queda solo como dato de trazabilidad en data-task; no se muestra. --}}
@props([
    'title',
    'task' => null,
])

<div role="note" @if ($task) data-task="{{ $task }}" @endif {{ $attributes->merge(['class' => 'rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 py-3 dark:border-zinc-600 dark:bg-zinc-900/40']) }}>
    <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm font-semibold text-ink-soft dark:text-zinc-200">
        {{ $title }}
        <span class="text-[11px] font-semibold uppercase tracking-wide text-ink-soft/80 dark:text-zinc-400">Próximamente</span>
    </p>

    @if ($slot->isNotEmpty())
        <p class="mt-1 text-sm leading-relaxed text-ink-soft/80 dark:text-zinc-400">
            {{ $slot }}
        </p>
    @endif
</div>
