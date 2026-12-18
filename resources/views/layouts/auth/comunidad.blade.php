<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-svh bg-paper font-sans text-ink antialiased">
        {{-- Dos columnas en escritorio: a la izquierda la marca sobre tinta, a la derecha el formulario. --}}
        <div class="grid min-h-svh lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
            <aside class="relative hidden overflow-hidden bg-ink p-10 text-white lg:flex lg:flex-col lg:justify-between xl:p-14">
                <div aria-hidden="true" class="pointer-events-none absolute inset-0 bg-[linear-gradient(to_right,rgb(255_255_255/0.06)_1px,transparent_1px),linear-gradient(to_bottom,rgb(255_255_255/0.06)_1px,transparent_1px)] bg-[size:2rem_2rem]"></div>
                <div aria-hidden="true" class="pointer-events-none absolute inset-x-0 top-[38%] h-px bg-beam-200/70 shadow-[0_0_24px_2px_rgb(196_181_253/0.45)]"></div>

                <a href="{{ route('home') }}" class="relative inline-flex w-fit items-center gap-3 rounded-md focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-beam-200" wire:navigate>
                    <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="40" height="40" class="size-10 object-contain">
                    <span class="font-display text-xl font-bold">Comunidad Láser</span>
                </a>

                <div class="relative max-w-md">
                    <p class="font-display text-[2.5rem] leading-[1.02] font-bold [font-stretch:75%]">Parámetros probados por personas que trabajan con láser.</p>
                    <p class="mt-4 text-slate-300">Consultá experiencias revisadas, documentá las tuyas y guardá cada versión de tus ajustes.</p>
                </div>
            </aside>

            <div class="flex flex-col items-center justify-center gap-6 p-6 md:p-10">
                <div class="flex w-full max-w-md flex-col gap-6">
                    <a href="{{ route('home') }}" class="flex items-center justify-center gap-3 lg:hidden" wire:navigate>
                        <img
                            src="{{ asset('images/comunidad-laser-simbolo.png') }}"
                            alt="Logo Comunidad Láser"
                            width="40"
                            height="40"
                            class="size-10 object-contain">
                        <span class="font-display text-lg font-bold">Comunidad Láser</span>
                    </a>

                    <!-- Superficie del formulario -->
                    <div class="w-full rounded-[10px] border border-rule bg-white [--color-accent:#3156A3] [--color-accent-foreground:#FFFFFF]">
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
