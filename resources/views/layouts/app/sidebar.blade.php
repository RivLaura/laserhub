<!DOCTYPE html>
<html lang="es">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-[#F5F7FB] text-[#172554] antialiased [--app-header-height:64px] xl:[--app-header-height:0px] dark:bg-zinc-900 dark:text-zinc-100">
        @php
            $user = auth()->user();
            $verified = $user->hasVerifiedEmail();
            $roles = $user->getRoleNames()->sort()->map(fn (string $role): string => \Illuminate\Support\Str::headline($role))->implode(', ');
            $showAssistant = $verified && request()->routeIs(
                'dashboard',
                'community.experiences.index',
                'community.experiences.show',
                'my-experiences.index',
                'my-experiences.show',
                'my-experiences.create',
                'my-experiences.edit',
            );
        @endphp

        {{-- Solo en pantallas chicas: botón de menú y logo. En escritorio no hay barra superior. --}}
        <header class="border-b border-slate-200 bg-white xl:hidden dark:border-zinc-700 dark:bg-zinc-950">
            <div class="flex min-h-[calc(var(--app-header-height)_-_1px)] items-center gap-2 px-3 py-2 sm:gap-4 sm:px-6">
                <flux:modal.trigger name="authenticated-navigation">
                    <button type="button" aria-label="{{ __('Abrir menú') }}" class="grid size-11 place-items-center rounded-md text-[#334155] hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-[#8050C7] dark:text-zinc-300 dark:hover:bg-zinc-800 dark:focus-visible:outline-[#C4B5FD]">
                        <flux:icon.bars-3 class="size-6" aria-hidden="true" />
                    </button>
                </flux:modal.trigger>

                <x-app-logo
                    :sidebar="true"
                    :href="route('dashboard')"
                    wire:navigate
                    class="min-h-11 [&>span]:text-sm! sm:[&>span]:text-xl!"
                />
            </div>
        </header>

        <div class="min-h-[calc(100dvh_-_var(--app-header-height))] xl:grid xl:grid-cols-[248px_minmax(0,1fr)] xl:grid-rows-[auto]">
            {{-- Barra lateral de escritorio: logo arriba, navegación al medio y usuario al pie. --}}
            <aside class="hidden border-e border-slate-200 bg-white xl:sticky xl:top-0 xl:flex xl:h-dvh xl:flex-col xl:self-start dark:border-zinc-700 dark:bg-zinc-950">
                <div class="border-b border-slate-200 px-4 py-4 dark:border-zinc-700">
                    <x-app-logo
                        :sidebar="true"
                        :href="route('dashboard')"
                        wire:navigate
                        class="min-h-11"
                    />
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto overscroll-y-contain px-3 py-5">
                    @include('layouts.app.navigation')
                </div>

                <div class="border-t border-slate-200 p-3 dark:border-zinc-700">
                    <x-sidebar-user-menu :user="$user" :roles="$roles" />
                </div>
            </aside>

            {{-- Flux assigns a grid and the body area to the direct parent of flux:main. --}}
            <div @class(['block! [grid-area:auto]! min-w-0', 'pb-24' => $showAssistant])>
                {{ $slot }}
            </div>
        </div>

        <flux:modal name="authenticated-navigation" variant="flyout" position="left" aria-labelledby="authenticated-navigation-heading" class="w-[min(19rem,100vw)] px-4!">
            <h2 id="authenticated-navigation-heading" class="mb-5 pe-8 text-lg font-semibold">{{ __('Navegación principal') }}</h2>
            @include('layouts.app.navigation')

            <div class="mt-6 border-t border-slate-200 pt-4 dark:border-zinc-700">
                <x-sidebar-user-menu :user="$user" :roles="$roles" />
            </div>
        </flux:modal>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts

        @if ($showAssistant)
            @persist('assistant')
                <livewire:assistant />
            @endpersist
        @endif
    </body>
</html>
