<x-layouts::app :title="__('Dashboard')">
    @php
        $verified = auth()->user()->hasVerifiedEmail();
        // SCRUM-78: el acceso a "Publicar experiencia" lo decide la política del backend.
        $canCreateExperience = auth()->user()->can('create', \App\Models\Experience::class);
    @endphp

    <div class="mx-auto w-full max-w-7xl lg:px-3">
        <!-- Bienvenida -->
        <div class="mb-8">
            <h1 class="text-4xl font-bold leading-tight tracking-tight text-[#172554] sm:text-[40px] dark:text-zinc-100">
                ¡Bienvenido,
                <span class="bg-linear-to-r from-[#3156A3] to-[#8050C7] bg-clip-text text-transparent">{{ auth()->user()->name }}</span>!
            </h1>

            <p class="mt-3 max-w-2xl text-lg leading-relaxed text-[#334155] dark:text-zinc-300">
                Explorá experiencias, compartí tus trabajos y aprendé junto a la comunidad.
            </p>
        </div>

        <!-- Aviso de verificación (solo usuarios no verificados) -->
        @if (! $verified)
            <div class="mb-8 rounded-xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm text-amber-800 dark:border-amber-700/60 dark:bg-amber-950/40 dark:text-amber-200" role="status">
                <p class="font-semibold">
                    Tu correo electrónico aún no está verificado.
                </p>

                <p class="mt-1">
                    Algunas funcionalidades comunitarias requieren verificar tu correo electrónico antes de poder usarlas.
                </p>

                <form method="POST" action="{{ route('verification.send') }}" class="mt-4">
                    @csrf

                    <button
                        type="submit"
                        class="rounded-lg bg-[#3156A3] px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-[#2a4a8c] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]"
                    >
                        Reenviar correo de verificación
                    </button>
                </form>

                @if (session('status') === 'verification-link-sent')
                    <p class="mt-3 text-xs font-medium text-emerald-700 dark:text-emerald-300">
                        Enviamos un nuevo enlace de verificación a tu correo electrónico.
                    </p>
                @endif
            </div>
        @endif

        <!-- Accesos rápidos -->
        <div class="mb-10 grid gap-6 md:grid-cols-3">
            <!-- Explorar experiencias -->
            <article class="relative flex min-w-0 items-start gap-5 rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-800 transition hover:border-[#8050C7] hover:shadow-md focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-[#8050C7]">
                <div class="flex size-14 shrink-0 items-center justify-center rounded-xl bg-[#E8F2FC] lg:size-16 dark:bg-[#3156A3]/20">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" class="size-8 text-[#2F5DA8] lg:size-9 dark:text-[#93c5fd]" aria-hidden="true">
                        <circle cx="10.5" cy="10.5" r="6.5" />
                        <path d="m15.5 15.5 5 5" />
                    </svg>
                </div>

                <div class="min-w-0 flex-1">
                    <h2 class="text-lg font-bold leading-snug text-[#172554] dark:text-zinc-100">
                        <a href="{{ route('community.experiences.index') }}" wire:navigate class="after:absolute after:inset-0 focus-visible:outline-none">
                            Explorar experiencias
                        </a>
                    </h2>

                    <p class="mt-1 min-h-12 text-sm leading-relaxed text-[#334155] dark:text-zinc-300">
                        Consultá las experiencias compartidas por la comunidad.
                    </p>
                </div>

                <flux:icon.arrow-right class="size-6 shrink-0 self-center text-[#172554] dark:text-zinc-100" aria-hidden="true" />
            </article>

            <!-- Mis experiencias -->
            {{-- SCRUM-244: con la habilidad viewOwnList (SCRUM-242) la tarjeta enlaza al listado propio; si no, queda como estaba. --}}
            @can('viewOwnList', \App\Models\Experience::class)
            <article class="relative flex min-w-0 items-start gap-5 rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-800 transition hover:border-[#8050C7] hover:shadow-md focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-[#8050C7]" data-dashboard-card="my-experiences">
                <div class="flex size-14 shrink-0 items-center justify-center rounded-xl bg-[#F0E9FA] lg:size-16 dark:bg-[#8050C7]/20">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-8 text-[#8050C7] lg:size-9 dark:text-[#c4b5fd]" aria-hidden="true">
                        <path d="M12 3 3 7.5 12 12l9-4.5L12 3Z" />
                        <path d="m3 12 9 4.5 9-4.5" />
                        <path d="m3 16.5 9 4.5 9-4.5" />
                    </svg>
                </div>

                <div class="min-w-0 flex-1">
                    <h2 class="text-lg font-bold leading-snug text-[#172554] dark:text-zinc-100">
                        <a href="{{ route('my-experiences.index') }}" wire:navigate class="after:absolute after:inset-0 focus-visible:outline-none">
                            Mis experiencias
                        </a>
                    </h2>

                    <p class="mt-1 min-h-12 text-sm leading-relaxed text-[#334155] dark:text-zinc-300">
                        Gestioná y revisá tus publicaciones.
                    </p>

                    <span class="mt-2 inline-block text-[11px] font-semibold uppercase tracking-wide text-[#8050C7] dark:text-[#c4b5fd]">
                        Disponible
                    </span>
                </div>

                <flux:icon.arrow-right class="size-6 shrink-0 self-center text-[#172554] dark:text-zinc-100" aria-hidden="true" />
            </article>
            @else
            <article class="flex min-w-0 items-start gap-5 rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-800">
                <div class="flex size-14 shrink-0 items-center justify-center rounded-xl bg-[#F0E9FA] lg:size-16 dark:bg-[#8050C7]/20">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-8 text-[#8050C7] lg:size-9 dark:text-[#c4b5fd]" aria-hidden="true">
                        <path d="M12 3 3 7.5 12 12l9-4.5L12 3Z" />
                        <path d="m3 12 9 4.5 9-4.5" />
                        <path d="m3 16.5 9 4.5 9-4.5" />
                    </svg>
                </div>

                <div class="min-w-0 flex-1">
                    <h2 class="text-lg font-bold leading-snug text-[#172554] dark:text-zinc-100">
                        Mis experiencias
                    </h2>

                    <p class="mt-1 min-h-12 text-sm leading-relaxed text-[#334155] dark:text-zinc-300">
                        Gestioná y revisá tus publicaciones.
                    </p>

                    <span class="mt-2 inline-block text-[11px] font-semibold uppercase tracking-wide {{ $verified ? 'text-[#64748b] dark:text-zinc-400' : 'text-amber-700 dark:text-amber-300' }}">
                        {{ $verified ? 'Próximamente' : 'Requiere verificación' }}
                    </span>
                </div>

                <flux:icon.arrow-right class="size-6 shrink-0 self-center text-[#172554] dark:text-zinc-100" aria-hidden="true" />
            </article>
            @endcan
            {{-- Fin SCRUM-244 --}}

            <!-- Publicar experiencia -->
            <article class="relative flex min-w-0 items-start gap-5 rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-800 {{ $canCreateExperience ? 'transition hover:border-[#8050C7] hover:shadow-md focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-[#8050C7]' : '' }}">
                <div class="flex size-14 shrink-0 items-center justify-center rounded-xl bg-[linear-gradient(135deg,#8050C7_0%,#3156A3_100%)] text-white lg:size-16">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" class="size-8 lg:size-9" aria-hidden="true">
                        <path d="M12 5v14M5 12h14" />
                    </svg>
                </div>

                <div class="min-w-0 flex-1">
                    <h2 class="text-lg font-bold leading-snug text-[#172554] dark:text-zinc-100">
                        @if ($canCreateExperience)
                            <a href="{{ route('my-experiences.create') }}" wire:navigate class="after:absolute after:inset-0 focus-visible:outline-none">
                                Publicar experiencia
                            </a>
                        @else
                            Publicar experiencia
                        @endif
                    </h2>

                    <p class="mt-1 min-h-12 text-sm leading-relaxed text-[#334155] dark:text-zinc-300">
                        Documentá un nuevo trabajo de grabado láser.
                    </p>

                    <span class="mt-2 inline-block text-[11px] font-semibold uppercase tracking-wide {{ $canCreateExperience ? 'text-[#8050C7] dark:text-[#c4b5fd]' : ($verified ? 'text-[#64748b] dark:text-zinc-400' : 'text-amber-700 dark:text-amber-300') }}">
                        {{ $canCreateExperience ? 'Disponible' : ($verified ? 'Próximamente' : 'Requiere verificación') }}
                    </span>
                </div>

                <flux:icon.arrow-right class="size-6 shrink-0 self-center text-[#172554] dark:text-zinc-100" aria-hidden="true" />
            </article>
        </div>

        <!-- Experiencias recientes -->
        <section aria-labelledby="recent-experiences-heading">
            <div class="mb-6 flex items-center justify-between gap-4">
                <h2 id="recent-experiences-heading" class="text-[28px] font-bold text-[#172554] dark:text-zinc-100">
                    Experiencias recientes
                </h2>

                <a
                    href="{{ route('community.experiences.index') }}"
                    wire:navigate
                    class="inline-flex shrink-0 items-center gap-1 whitespace-nowrap text-sm font-semibold text-[#8050C7] dark:text-[#c4b5fd]"
                >
                    Ver todas
                    <flux:icon.arrow-right class="size-4" aria-hidden="true" />
                </a>
            </div>

            <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                <x-experience-card placeholder />
                <x-experience-card placeholder />
                <x-experience-card placeholder />
            </div>

            <p class="mt-6 text-center text-sm text-[#64748b] dark:text-zinc-400">
                Todavía no hay experiencias para mostrar.
            </p>
        </section>
    </div>

    {{-- SCRUM-162: el botón "Asistente IA: próximamente" se reemplazó por el widget del asistente, que monta el layout (layouts/app/sidebar). --}}
</x-layouts::app>
