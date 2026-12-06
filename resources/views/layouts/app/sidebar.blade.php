<!DOCTYPE html>
<html lang="es">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-[#F5F7FB] text-[#172554] antialiased [--app-header-height:68px] dark:bg-zinc-900 dark:text-zinc-100">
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

        <header class="border-b border-slate-200 bg-white xl:sticky xl:top-0 xl:z-30 xl:h-[var(--app-header-height)] dark:border-zinc-700 dark:bg-zinc-950">
            <div class="flex min-h-[calc(var(--app-header-height)_-_1px)] items-center gap-2 px-3 py-2 sm:gap-5 sm:px-6 xl:h-full xl:py-0">
                <div class="xl:hidden">
                    <flux:modal.trigger name="authenticated-navigation">
                        <button type="button" aria-label="{{ __('Abrir menú') }}" class="grid size-11 place-items-center rounded-md text-[#334155] hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-[#8050C7] dark:text-zinc-300 dark:hover:bg-zinc-800 dark:focus-visible:outline-[#C4B5FD]">
                            <flux:icon.bars-3 class="size-6" aria-hidden="true" />
                        </button>
                    </flux:modal.trigger>
                </div>

                <x-app-logo
                    :sidebar="true"
                    :href="route('dashboard')"
                    wire:navigate
                    class="min-h-11 [&>span]:text-sm! sm:[&>span]:text-xl!"
                />

                <div class="ms-auto flex min-w-0 items-center gap-2 sm:gap-3">
                    @if ($roles !== '')
                        <span class="hidden max-w-48 truncate text-xs text-[#334155] md:block dark:text-zinc-300" title="{{ $roles }}">{{ $roles }}</span>
                    @endif

                    <x-desktop-user-menu />
                </div>
            </div>
        </header>

        <div class="min-h-[calc(100dvh_-_var(--app-header-height))] xl:grid xl:grid-cols-[232px_minmax(0,1fr)] xl:grid-rows-[auto]">
            <aside class="hidden border-e border-slate-200 bg-white px-3 py-6 xl:sticky xl:top-[var(--app-header-height)] xl:block xl:h-[calc(100dvh_-_var(--app-header-height))] xl:self-start xl:overflow-y-auto xl:overscroll-y-contain dark:border-zinc-700 dark:bg-zinc-950">
                @include('layouts.app.navigation')
            </aside>

            {{-- Flux assigns a grid and the body area to the direct parent of flux:main. --}}
            <div @class(['block! [grid-area:auto]! min-w-0', 'pb-24' => $showAssistant])>
                {{ $slot }}
            </div>
        </div>

        <flux:modal name="authenticated-navigation" variant="flyout" position="left" aria-labelledby="authenticated-navigation-heading" class="w-[min(19rem,100vw)] px-4!">
            <h2 id="authenticated-navigation-heading" class="mb-5 pe-8 text-lg font-semibold">{{ __('Navegación principal') }}</h2>
            @include('layouts.app.navigation')

            <p class="mt-6 break-words border-t border-slate-200 pt-4 text-sm dark:border-zinc-700">
                {{ $user->name }}
                @if ($roles !== '')
                    <span class="block text-[#334155] dark:text-zinc-300">{{ $roles }}</span>
                @endif
            </p>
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
