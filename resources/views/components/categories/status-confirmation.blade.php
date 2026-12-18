{{--
    Contenido del cartel para activar o desactivar una categoría (listado y detalle).
    `activating` indica la acción pendiente; `name` es el nombre de la categoría.
    Cancelar recibe el foco al abrir, para que Enter no confirme por error.
--}}
@props(['activating', 'name', 'operationError' => null])

@php
    $key = $activating ? 'activate' : 'deactivate';
@endphp

<div class="flex gap-4" data-status-confirmation="{{ $key }}">
    <span @class([
        'grid size-10 shrink-0 place-items-center rounded-full',
        'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200' => $activating,
        'bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200' => ! $activating,
    ]) aria-hidden="true">
        @if ($activating)
            <flux:icon.play class="size-5" />
        @else
            <flux:icon.pause class="size-5" />
        @endif
    </span>
    <div class="min-w-0 space-y-2">
        <flux:heading id="category-status-title" size="lg" class="pe-6 [overflow-wrap:anywhere]">{{ __('category-management.'.$key.'_prompt', ['name' => $name]) }}</flux:heading>
        <flux:text>{{ __('category-management.'.$key.'_warning') }}</flux:text>
        <ul class="list-disc space-y-1 ps-5 text-sm text-[#475569] dark:text-zinc-400">
            @foreach (__('category-management.'.$key.'_points') as $point)
                <li>{{ $point }}</li>
            @endforeach
        </ul>
    </div>
</div>

@if ($operationError)
    <p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $operationError }}</p>
@endif

<div class="flex flex-wrap justify-end gap-2">
    <flux:modal.close>
        <flux:button type="button" autofocus>{{ __('category-management.cancel') }}</flux:button>
    </flux:modal.close>
    <button
        type="submit"
        wire:loading.attr="disabled"
        wire:target="updateStatus"
        @class([
            'inline-flex min-h-10 items-center gap-2 rounded-lg px-4 text-sm font-semibold text-white focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-60',
            'bg-emerald-700 hover:bg-emerald-800 focus-visible:outline-emerald-700 dark:bg-emerald-600 dark:hover:bg-emerald-700' => $activating,
            'bg-amber-700 hover:bg-amber-800 focus-visible:outline-amber-700 dark:bg-amber-600 dark:hover:bg-amber-700' => ! $activating,
        ])
    >
        @if ($activating)
            <flux:icon.play class="size-4" aria-hidden="true" />
        @else
            <flux:icon.pause class="size-4" aria-hidden="true" />
        @endif
        {{ __('category-management.'.$key.'_confirm') }}
    </button>
</div>
