<!DOCTYPE html>
<html lang="es" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white text-[#172554] antialiased dark:bg-zinc-800 dark:text-zinc-100">
        @php
            $verified = auth()->user()->hasVerifiedEmail();
            $experiencesCurrent = match (true) {
                request()->routeIs('community.experiences.index') => 'page',
                request()->routeIs('community.experiences.show') => 'location',
                default => null,
            };
            $administrationCurrent = match (true) {
                request()->routeIs('administration.index') => 'page',
                request()->routeIs('administration.*') => 'location',
                default => null,
            };
            // SCRUM-244: mismo criterio que "Experiencias": page en el listado, location en el detalle y la edición.
            // my-experiences.create no cuenta: es "Publicar experiencia".
            $myExperiencesCurrent = match (true) {
                request()->routeIs('my-experiences.index') => 'page',
                request()->routeIs('my-experiences.show', 'my-experiences.edit') => 'location',
                default => null,
            };
        @endphp

        <!-- Encabezado de escritorio -->
        <header class="[grid-area:header] hidden border-b border-slate-200 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04)] lg:block dark:border-zinc-700 dark:bg-zinc-900">
            <div class="mx-auto flex h-[72px] w-full max-w-7xl items-center gap-8 px-6 lg:px-8">
                <x-app-logo href="{{ route('dashboard') }}" wire:navigate class="min-h-11" />

                <nav aria-label="{{ __('Navegación principal') }}" class="flex flex-1 items-center justify-center gap-4 xl:gap-8">
                    <a
                        href="{{ route('dashboard') }}"
                        @if (request()->routeIs('dashboard')) aria-current="page" @endif
                        class="flex h-[72px] items-center border-b-2 px-2 text-sm font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] {{ request()->routeIs('dashboard') ? 'border-[#8050C7] text-[#8050C7] dark:border-[#c4b5fd] dark:text-[#c4b5fd]' : 'border-transparent text-[#334155] hover:text-[#8050C7] dark:text-zinc-300 dark:hover:text-[#c4b5fd]' }}"
                    >
                        {{ __('Inicio') }}
                    </a>

                    <a
                        href="{{ route('community.experiences.index') }}"
                        wire:navigate
                        @if ($experiencesCurrent !== null) aria-current="{{ $experiencesCurrent }}" @endif
                        class="flex h-[72px] items-center border-b-2 px-2 text-sm font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] {{ $experiencesCurrent !== null ? 'border-[#8050C7] text-[#8050C7] dark:border-[#c4b5fd] dark:text-[#c4b5fd]' : 'border-transparent text-[#334155] hover:text-[#8050C7] dark:text-zinc-300 dark:hover:text-[#c4b5fd]' }}"
                    >
                        {{ __('Experiencias') }}
                    </a>

                    {{-- SCRUM-244: el acceso lo decide la habilidad viewOwnList (SCRUM-242). --}}
                    @can('viewOwnList', \App\Models\Experience::class)
                        <a
                            href="{{ route('my-experiences.index') }}"
                            wire:navigate
                            @if ($myExperiencesCurrent !== null) aria-current="{{ $myExperiencesCurrent }}" @endif
                            class="flex h-[72px] items-center border-b-2 px-2 text-sm font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] {{ $myExperiencesCurrent !== null ? 'border-[#8050C7] text-[#8050C7] dark:border-[#c4b5fd] dark:text-[#c4b5fd]' : 'border-transparent text-[#334155] hover:text-[#8050C7] dark:text-zinc-300 dark:hover:text-[#c4b5fd]' }}"
                        >
                            {{ __('Mis experiencias') }}
                        </a>
                    @else
                        <span
                            aria-disabled="true"
                            title="{{ $verified ? __('Próximamente') : __('Requiere verificación') }}"
                            class="flex h-[72px] items-center text-sm font-medium text-[#475569] dark:text-zinc-300"
                        >
                            {{ __('Mis experiencias') }}
                        </span>
                    @endcan
                    {{-- Fin SCRUM-244 --}}

                    {{-- SCRUM-78: el acceso lo decide la política del backend. --}}
                    @can('create', \App\Models\Experience::class)
                        <a
                            href="{{ route('my-experiences.create') }}"
                            wire:navigate
                            @if (request()->routeIs('my-experiences.create')) aria-current="page" @endif
                            class="flex h-[72px] items-center border-b-2 px-2 text-sm font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] {{ request()->routeIs('my-experiences.create') ? 'border-[#8050C7] text-[#8050C7] dark:border-[#c4b5fd] dark:text-[#c4b5fd]' : 'border-transparent text-[#334155] hover:text-[#8050C7] dark:text-zinc-300 dark:hover:text-[#c4b5fd]' }}"
                        >
                            {{ __('Publicar experiencia') }}
                        </a>
                    @else
                        <span
                            aria-disabled="true"
                            title="{{ $verified ? __('Próximamente') : __('Requiere verificación') }}"
                            class="flex h-[72px] items-center text-sm font-medium text-[#475569] dark:text-zinc-300"
                        >
                            {{ __('Publicar experiencia') }}
                        </span>
                    @endcan
                    @can('accessAdministration')
                        <a
                            href="{{ route('administration.index') }}"
                            wire:navigate
                            @if ($administrationCurrent !== null) aria-current="{{ $administrationCurrent }}" @endif
                            class="flex h-[72px] items-center border-b-2 px-2 text-sm font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] {{ $administrationCurrent !== null ? 'border-[#8050C7] text-[#8050C7] dark:border-[#c4b5fd] dark:text-[#c4b5fd]' : 'border-transparent text-[#334155] hover:text-[#8050C7] dark:text-zinc-300 dark:hover:text-[#c4b5fd]' }}"
                        >
                            {{ __('administration.navigation') }}
                        </a>
                    @endcan
                </nav>

                <div class="flex items-center gap-4">
                    <span title="{{ __('Próximamente') }}" class="inline-flex">
                        <button
                            type="button"
                            disabled
                            aria-disabled="true"
                            aria-label="{{ __('Notificaciones: próximamente') }}"
                            class="flex size-11 items-center justify-center rounded-xl border border-slate-300 bg-white text-[#172554] shadow-sm dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-100"
                        >
                            <flux:icon.bell class="size-5" aria-hidden="true" />
                        </button>
                    </span>

                    <x-desktop-user-menu />
                </div>
            </div>
        </header>

        <!-- Encabezado móvil -->
        <header class="[grid-area:header] border-b border-slate-200 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04)] lg:hidden dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex h-[72px] items-center gap-2 px-3 sm:gap-3 sm:px-6">
                <flux:dropdown position="bottom" align="start">
                    <button
                        type="button"
                        aria-label="{{ __('Abrir menú') }}"
                        class="inline-flex size-11 shrink-0 items-center justify-center rounded-lg text-[#172554] hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-zinc-100 dark:hover:bg-zinc-800"
                    >
                        <flux:icon.bars-3 class="size-6" aria-hidden="true" />
                    </button>

                    <flux:menu>
                        <flux:menu.item :href="route('dashboard')" wire:navigate>
                            {{ __('Inicio') }}
                        </flux:menu.item>

                        <flux:menu.item
                            :href="route('community.experiences.index')"
                            :aria-current="$experiencesCurrent"
                            class="aria-[current=page]:font-semibold aria-[current=location]:font-semibold"
                            wire:navigate
                        >
                            {{ __('Experiencias') }}
                        </flux:menu.item>

                        {{-- SCRUM-244: el acceso lo decide la habilidad viewOwnList (SCRUM-242). --}}
                        @can('viewOwnList', \App\Models\Experience::class)
                            <flux:menu.item
                                :href="route('my-experiences.index')"
                                :aria-current="$myExperiencesCurrent"
                                class="aria-[current=page]:font-semibold aria-[current=location]:font-semibold"
                                wire:navigate
                            >
                                {{ __('Mis experiencias') }}
                            </flux:menu.item>
                        @else
                            <flux:menu.item disabled>
                                {{ __('Mis experiencias') }}
                            </flux:menu.item>
                        @endcan
                        {{-- Fin SCRUM-244 --}}

                        @can('create', \App\Models\Experience::class)
                            <flux:menu.item :href="route('my-experiences.create')" wire:navigate>
                                {{ __('Publicar experiencia') }}
                            </flux:menu.item>
                        @else
                            <flux:menu.item disabled>
                                {{ __('Publicar experiencia') }}
                            </flux:menu.item>
                        @endcan

                        @can('accessAdministration')
                            <flux:menu.item
                                :href="route('administration.index')"
                                :aria-current="$administrationCurrent"
                                class="aria-[current=page]:font-semibold aria-[current=location]:font-semibold"
                                wire:navigate
                            >
                                {{ __('administration.navigation') }}
                            </flux:menu.item>
                        @endcan

                        <flux:menu.item disabled>
                            {{ __('Notificaciones') }}
                        </flux:menu.item>

                        @if (! $verified)
                            <flux:menu.separator />

                            <div class="px-2 py-2 text-xs leading-relaxed text-[#92400e] dark:text-amber-300">
                                {{ __('Tu correo electrónico aún no está verificado. Algunas funcionalidades requieren verificación.') }}
                            </div>
                        @endif
                    </flux:menu>
                </flux:dropdown>

                <div class="min-w-0 [&_span]:hidden sm:[&_span]:block">
                    <x-app-logo href="{{ route('dashboard') }}" wire:navigate aria-label="{{ __('Comunidad Láser') }}" class="min-h-11 min-w-11" />
                </div>

                <div class="ms-auto shrink-0">
                    <x-desktop-user-menu />
                </div>
            </div>
        </header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts

        {{-- SCRUM-162: asistente de IA flotante, solo con el correo verificado (el componente también lo exige en boot()). @persist evita que se reinicie con wire:navigate. --}}
        @if (auth()->user()->hasVerifiedEmail())
            @persist('assistant')
                <livewire:assistant />
            @endpersist
        @endif
        {{-- Fin SCRUM-162 --}}
    </body>
</html>
