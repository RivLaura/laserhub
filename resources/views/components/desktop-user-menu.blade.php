<flux:dropdown position="bottom" align="end">
    <button
        type="button"
        aria-label="{{ __('Menú de usuario') }}"
        data-test="sidebar-menu-button"
        class="flex items-center gap-2 rounded-lg p-1.5 text-start transition hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:hover:bg-zinc-800"
    >
        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-paper text-ink ring-1 ring-ink/20">
            <flux:icon.user variant="solid" class="size-5" aria-hidden="true" />
        </span>

        <span class="hidden max-w-32 truncate text-[15px] font-semibold text-ink md:block dark:text-zinc-100">
            {{ auth()->user()->name }}
        </span>

        <flux:icon.chevron-down class="size-4 shrink-0 text-ink-soft/80 dark:text-zinc-400" aria-hidden="true" />
    </button>

    <flux:menu class="w-56">
        <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-paper text-ink ring-1 ring-ink/20">
                <flux:icon.user variant="solid" class="size-5" aria-hidden="true" />
            </span>

            <div class="grid min-w-0 flex-1 text-start text-sm leading-tight">
                <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
            </div>
        </div>

        <flux:menu.separator />

        <flux:menu.radio.group>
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
        </flux:menu.radio.group>
    </flux:menu>
</flux:dropdown>
