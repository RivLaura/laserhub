@props([
    'user',
    'roles' => '',
])

@php
    $fullName = trim($user->name.' '.($user->last_name ?? ''));
@endphp

{{-- Tarjeta de usuario al pie de la barra lateral: abre hacia arriba Configuración y Cerrar sesión. --}}
<flux:dropdown position="top" align="start" class="w-full">
    <button
        type="button"
        aria-label="{{ __('Menú de usuario') }}"
        data-test="sidebar-menu-button"
        class="flex min-h-14 w-full items-center gap-3 rounded-[var(--radius-control)] border border-rule bg-white p-2 text-start transition hover:border-ink/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:border-zinc-700 dark:hover:bg-zinc-800 dark:focus-visible:outline-beam-200"
    >
        @if ($user->avatarUrl())
            <img src="{{ $user->avatarUrl() }}" alt="" class="size-10 shrink-0 rounded-full object-cover">
        @else
            <span aria-hidden="true" class="flex size-10 shrink-0 items-center justify-center rounded-full bg-ink text-sm font-bold text-white">
                {{ $user->initials() }}
            </span>
        @endif

        <span class="grid min-w-0 flex-1 leading-tight">
            <span class="truncate text-sm font-semibold text-ink dark:text-zinc-100">{{ $fullName }}</span>
            @if ($roles !== '')
                <span class="truncate text-xs text-[#334155] dark:text-zinc-300" title="{{ $roles }}">{{ $roles }}</span>
            @endif
        </span>

        <flux:icon.chevron-up-down class="size-4 shrink-0 text-[#64748b] dark:text-zinc-400" aria-hidden="true" />
    </button>

    <flux:menu class="w-60">
        <div class="grid min-w-0 px-2 py-1.5 text-start text-sm leading-tight">
            <flux:heading class="truncate">{{ $fullName }}</flux:heading>
            <flux:text class="truncate">{{ $user->email }}</flux:text>
        </div>

        <flux:menu.separator />

        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
            {{ __('Configuración') }}
        </flux:menu.item>

        <form method="POST" action="{{ route('logout') }}" class="w-full">
            @csrf
            <flux:menu.item
                as="button"
                type="submit"
                icon="arrow-right-start-on-rectangle"
                class="w-full cursor-pointer"
                data-test="logout-button"
            >
                {{ __('Cerrar sesión') }}
            </flux:menu.item>
        </form>
    </flux:menu>
</flux:dropdown>
