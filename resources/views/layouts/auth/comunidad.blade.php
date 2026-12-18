<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-svh bg-white font-sans text-ink antialiased">
        {{-- Dos columnas en escritorio: a la izquierda la máquina sobre la noche de la marca, a la derecha el formulario. --}}
        <div class="grid min-h-svh lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
            <aside class="relative isolate hidden overflow-hidden bg-paper lg:flex lg:flex-col">
                <div aria-hidden="true" class="beam-line"></div>
                <div class="flex flex-1 flex-col justify-between gap-12 p-10 xl:p-14">
                    <a href="{{ route('home') }}" class="inline-flex w-fit items-center gap-2.5 rounded-md font-display text-lg font-semibold text-ink focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-beam" wire:navigate>
                        <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="40" height="40" class="size-9 object-contain">
                        <span>Comunidad Láser</span>
                    </a>

                    <div class="max-w-md">
                        <p class="font-display text-[clamp(2.25rem,3.4vw,3.25rem)] leading-[1] font-semibold tracking-[-0.03em] text-ink">Parámetros probados por personas que trabajan con láser.</p>
                        <p class="mt-5 text-lg leading-relaxed text-muted">Consultá experiencias revisadas, documentá las tuyas y guardá cada versión de tus ajustes.</p>
                    </div>

                    {{-- Una ficha en miniatura: lo mismo que la persona va a encontrar adentro. --}}
                    <figure class="max-w-md overflow-hidden rounded-[var(--radius-panel)] bg-night text-white">
                        <img src="{{ asset('images/maquina-laser-comunidad.png') }}" alt="" width="1536" height="1024" class="aspect-[2/1] w-full object-cover">
                        <dl class="grid grid-cols-3 divide-x divide-white/10">
                            @foreach (['Potencia' => ['65', '%'], 'Velocidad' => ['15', 'mm/s'], 'Pasadas' => ['1', '']] as $label => [$value, $unit])
                                <div class="px-5 py-4">
                                    <dt class="text-xs text-white/55">{{ $label }}</dt>
                                    <dd class="mt-1 font-display text-2xl leading-none whitespace-nowrap tabular-nums">{{ $value }}<span class="ms-1 text-xs text-white/55">{{ $unit }}</span></dd>
                                </div>
                            @endforeach
                        </dl>
                    </figure>
                </div>
            </aside>

            <div class="flex flex-col items-center justify-center gap-6 p-6 md:p-10">
                <div class="flex w-full max-w-sm flex-col gap-6">
                    <a href="{{ route('home') }}" class="flex items-center justify-center gap-3 lg:hidden" wire:navigate>
                        <img
                            src="{{ asset('images/comunidad-laser-simbolo.png') }}"
                            alt="Logo Comunidad Láser"
                            width="40"
                            height="40"
                            class="size-10 object-contain">
                        <span class="font-display text-lg font-semibold">Comunidad Láser</span>
                    </a>

                    <!-- Superficie del formulario -->
                    <div class="w-full bg-white [--color-accent:#131F4A] [--color-accent-foreground:#FFFFFF]">
                        <div class="flex flex-col gap-6 py-8 sm:px-4">
                            {{ $slot }}
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        <!--
            Tema claro obligatorio (SCRUM-190).

            Root cause: la directiva de apariencia de Flux (partials/head, del
            vendor de Flux) aplica
            el esquema "system": si el sistema operativo está en modo claro u
            oscuro, agrega o quita la clase `dark` en <html>. Con fondo blanco,
            esa clase produce componentes Flux con texto claro (invisible).

            El script siguiente elimina la clase `dark` al cargar y cada vez que
            reaparezca (incluido Livewire wire:navigate). Es local a este layout:
            no toca app.css, config ni el resto de las pantallas.

            Al salir de esta pantalla con wire:navigate (por ejemplo, de
            "Confirmar contraseña" a Seguridad), el documento no se recarga y el
            observador seguiría activo en el panel. Por eso se desconecta en
            `livewire:navigating` y se restaura la apariencia elegida por la
            persona (clave `flux.appearance`, la misma que usa la directiva de apariencia de Flux).
        -->
        <script>
            (function () {
                const forceLight = () => {
                    if (document.documentElement.classList.contains('dark')) {
                        document.documentElement.classList.remove('dark');
                    }
                };

                const restoreAppearance = () => {
                    const appearance = window.localStorage.getItem('flux.appearance') || 'system';
                    const dark = appearance === 'dark'
                        || (appearance === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);

                    document.documentElement.classList.toggle('dark', dark);
                };

                forceLight();

                const observer = new MutationObserver(forceLight);

                observer.observe(document.documentElement, {
                    attributes: true,
                    attributeFilter: ['class'],
                });

                document.addEventListener('livewire:navigating', () => {
                    observer.disconnect();
                    restoreAppearance();
                }, { once: true });
            })();
        </script>

        @fluxScripts
    </body>
</html>
