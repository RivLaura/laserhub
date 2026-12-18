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
        // Una luz de estado cuadrada, como el piloto de una máquina, y el estado escrito al lado.
        'draft' => 'text-ink-soft before:bg-slate-400 dark:text-zinc-300',
        'in_review' => 'text-amber-900 before:bg-amber-500 dark:text-amber-200',
        'approved' => 'text-emerald-900 before:bg-emerald-600 dark:text-emerald-200',
        'rejected' => 'text-red-800 before:bg-red-600 dark:text-red-200',
        default => 'text-ink-soft before:bg-transparent before:ring-1 before:ring-current dark:text-zinc-200',
    };
@endphp

<span
    data-status="{{ $key }}"
    {{ $attributes->class(['inline-flex items-center gap-1.5 text-sm font-bold before:size-2 before:shrink-0 before:rounded-[1px] before:content-[\'\']', $classes]) }}
>
    {{ $label }}
</span>
