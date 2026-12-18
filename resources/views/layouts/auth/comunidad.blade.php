<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-svh bg-chapa font-sans text-grafito antialiased">
        {{-- Dos columnas en escritorio: a la izquierda la cama de la máquina con muestras de material, a la derecha el formulario. --}}
        <div class="grid min-h-svh lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
            <aside class="honeycomb relative isolate hidden overflow-hidden p-8 lg:flex lg:flex-col lg:justify-between xl:p-12">
                <a href="{{ route('home') }}" class="relative inline-flex w-fit items-center gap-3 rounded-md font-semibold text-grafito focus-visible:outline-3 focus-visible:outline-offset-4 focus-visible:outline-ventana" wire:navigate>
                    <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="40" height="40" class="size-9 object-contain">
                    <span class="text-lg">Comunidad Láser</span>
                </a>

                <ul aria-hidden="true" class="my-10 grid grid-cols-3 gap-3 xl:gap-4">
                    @foreach (['madera', 'acrilico', 'cuero', 'piedra', 'mdf', 'metal'] as $sample)
                        <li class="sample aspect-square">
                            <img src="{{ asset('images/landing/materiales/'.$sample.'.webp') }}" alt="" width="640" height="480" class="size-full object-cover">
                        </li>
                    @endforeach
                </ul>

                <div class="rounded-[10px] bg-grafito p-6 text-white xl:p-8">
                    <p class="font-display text-[clamp(1.75rem,2.6vw,2.375rem)] leading-[1.02] font-bold">Parámetros probados por personas que trabajan con láser.</p>
                    <p class="mt-4 text-white/70">Consultá experiencias revisadas, documentá las tuyas y guardá cada versión de tus ajustes.</p>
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
                        <span class="text-lg font-semibold">Comunidad Láser</span>
                    </a>

                    <!-- Superficie del formulario -->
                    <div class="w-full [--color-accent:#1C2126] [--color-accent-foreground:#FFFFFF]">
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
