{{--
    Interruptor de estado de una categoría en el listado. Al tocarlo se abre la confirmación
    (confirmStatus) con el mismo texto que en el detalle; sin permiso de edición se muestra solo el estado.
--}}
@props(['category', 'canUpdate' => false, 'action' => null])

@php
    $label = __('category-management.'.($category['active'] ? 'active' : 'inactive'));
@endphp

@if ($canUpdate)
    <button
        type="button"
        role="switch"
        aria-checked="{{ $category['active'] ? 'true' : 'false' }}"
        aria-label="{{ __('category-management.state') }}: {{ $category['name'] }}"
        wire:click="{{ $action ?? 'confirmStatus('.$category['id'].', '.($category['active'] ? 'false' : 'true').')' }}"
        wire:loading.attr="disabled"
        data-status-switch="{{ $category['id'] }}"
        class="group inline-flex min-h-10 items-center gap-2 rounded-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:focus-visible:outline-[#C4B5FD]"
    >
        <span @class([
            'relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors',
            'bg-emerald-600 dark:bg-emerald-500' => $category['active'],
            'bg-slate-300 dark:bg-zinc-600' => ! $category['active'],
        ])>
            <span @class([
                'inline-block size-5 rounded-full bg-white shadow transition-transform',
                'translate-x-5' => $category['active'],
                'translate-x-0.5' => ! $category['active'],
            ])></span>
        </span>
        <span @class([
            'text-sm font-semibold',
            'text-emerald-800 dark:text-emerald-300' => $category['active'],
            'text-[#475569] dark:text-zinc-400' => ! $category['active'],
        ])>{{ $label }}</span>
    </button>
@else
    <flux:badge :color="$category['active'] ? 'emerald' : 'zinc'" size="sm">{{ $label }}</flux:badge>
@endif
