<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-svh bg-paper font-sans text-ink antialiased">
        {{-- Dos columnas en escritorio: a la izquierda la marca sobre tinta, a la derecha el formulario. --}}
        <div class="grid min-h-svh lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
            <aside class="relative hidden overflow-hidden bg-ink p-10 text-white lg:flex lg:flex-col lg:justify-between xl:p-14">
                <a href="{{ route('home') }}" class="relative inline-flex w-fit items-center gap-2.5 rounded-sm focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-white" wire:navigate>
                    <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="40" height="40" class="size-8 object-contain brightness-0 invert">
                    <span class="font-display text-[1.625rem] leading-none">Comunidad Láser</span>
                </a>

                <div class="relative max-w-md">
                    <p class="font-display text-[3.5rem] leading-[0.92]">Parámetros probados por personas que trabajan con láser.</p>
                    <p class="mt-5 text-lg text-white/75">Consultá experiencias revisadas, documentá las tuyas y guardá cada versión de tus ajustes.</p>
                </div>

                {{-- Matriz de prueba quemada: el mismo motivo de la portada, sin interacción. --}}
                <div aria-hidden="true" class="grid w-48 grid-cols-5 gap-1">
                    @foreach (range(0, 24) as $cell)
                        <span class="aspect-square rounded-[2px] {{ ['bg-burn-0', 'bg-burn-1', 'bg-burn-2', 'bg-burn-3', 'bg-burn-4'][min(4, intdiv(intdiv($cell, 5) + $cell % 5, 2))] }}"></span>
                    @endforeach
                </div>
            </aside>

            <div class="flex flex-col items-center justify-center gap-6 p-6 md:p-10">
                <div class="flex w-full max-w-md flex-col gap-6">
                    <a href="{{ route('home') }}" class="flex items-center justify-center gap-2.5 lg:hidden" wire:navigate>
                        <img
                            src="{{ asset('images/comunidad-laser-simbolo.png') }}"
                            alt="Logo Comunidad Láser"
                            width="40"
                            height="40"
                            class="size-8 object-contain brightness-0">
                        <span class="font-display text-[1.625rem] leading-none">Comunidad Láser</span>
                    </a>

                    <!-- Superficie del formulario -->
                    <div class="w-full rounded-sheet border border-ink/15 bg-white [&_h1]:font-display [&_h1]:text-[2.75rem]! [&_h1]:font-[750]!">
                        <div class="flex flex-col gap-6 px-6 py-8 sm:px-8">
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
