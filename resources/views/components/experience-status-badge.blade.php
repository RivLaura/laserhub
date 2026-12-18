{{--
    SCRUM-216 — Etiqueta del estado de una experiencia (solo presentación, sin consultas ni autorización).
    Componente compartido acordado con Laura el 27/11: props `status` (pending, approved o rejected, tal como
    lo devuelve el backend) y `submitted` (si la revisión que se muestra ya fue enviada a moderación).
    No decide permisos: las acciones dependen de las banderas del backend (can_edit, etc.), nunca de esta etiqueta.
    data-status lleva un valor estable en inglés para los tests: draft, in_review, approved, rejected
    (unknown si llega un estado que no se conoce; se muestra tal cual, escapado).
--}}
@props([
    'status',
    'submitted' => false,
])

@php
    $key = match (true) {
        $status === 'pending' && ! $submitted => 'draft',
        $status === 'pending' => 'in_review',
        $status === 'approved' => 'approved',
        $status === 'rejected' => 'rejected',
        default => 'unknown',
    };

    $label = match ($key) {
        'draft' => __('Borrador'),
        'in_review' => __('En revisión'),
        'approved' => __('Aprobada'),
        'rejected' => __('Rechazada'),
        default => (string) $status,
    };

    $classes = match ($key) {
        'draft' => 'border-slate-300 bg-slate-100 text-[#334155] dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-200',
        'in_review' => 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700/60 dark:bg-amber-950/40 dark:text-amber-200',
        'approved' => 'border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-700/60 dark:bg-emerald-950/40 dark:text-emerald-200',
        'rejected' => 'border-red-300 bg-red-50 text-red-900 dark:border-red-800/60 dark:bg-red-950/40 dark:text-red-200',
        default => 'border-slate-300 bg-white text-[#334155] dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-200',
    };
@endphp

<span
    data-status="{{ $key }}"
    {{ $attributes->class(['inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold', $classes]) }}
>
    {{ $label }}
</span>
