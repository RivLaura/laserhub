<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-svh bg-white text-[#172554] antialiased">
        <div class="flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10">
            <div class="flex w-full max-w-md flex-col gap-6">

                <!-- Marca -->
                <a href="{{ route('home') }}" class="flex flex-col items-center gap-3" wire:navigate>
                    <img
                        src="{{ asset('images/comunidad-laser-simbolo.png') }}"
                        alt="Logo Comunidad Láser"
                        width="48"
                        height="48"
                        class="h-12 w-12 object-contain">

                    <span class="text-lg font-semibold">
                        Comunidad <span class="bg-linear-to-r from-[#3156A3] to-[#8050C7] bg-clip-text text-transparent">Láser</span>
                    </span>
                </a>

                <!-- Superficie del formulario -->
                <div
                    class="w-full overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-lg shadow-slate-200/60 [--color-accent:#3156A3] [--color-accent-foreground:#FFFFFF]">

                    <!-- Detalle decorativo azul-violeta -->
                    <div aria-hidden="true" class="h-1.5 bg-[linear-gradient(100deg,#3156A3_0%,#8050C7_100%)]"></div>

                    <div class="flex flex-col gap-6 px-6 py-8 sm:px-8">
                        {{ $slot }}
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
