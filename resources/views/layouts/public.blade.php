{{--
    Layout para visitantes sin sesión (catálogo público v1.1): encabezado con acceso a la cuenta,
    contenido y pie. No muestra el asistente ni datos de cuentas.
--}}
<!DOCTYPE html>
<html lang="es">
    <head>
        @include('partials.head')
    </head>
    <body class="flex min-h-screen flex-col bg-chapa font-sans text-grafito antialiased dark:bg-zinc-900 dark:text-zinc-100">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:left-4 focus:z-[60] focus:bg-white focus:px-4 focus:py-3 focus:text-ink">
            Saltar al contenido principal
        </a>

        <header class="border-b border-grafito/10 bg-chapa dark:border-zinc-700 dark:bg-zinc-900">
            <div class="mx-auto flex max-w-[88rem] flex-wrap items-center justify-between gap-x-6 gap-y-2 px-5 py-3 sm:px-8">
                <a href="{{ route('home') }}" class="inline-flex min-h-11 min-w-0 items-center gap-3 text-[1.0625rem] font-semibold tracking-[-0.01em] focus-visible:outline-3 focus-visible:outline-offset-3 focus-visible:outline-ventana">
                    <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="36" height="36" class="size-9 shrink-0 object-contain">
                    <span>Comunidad Láser</span>
                </a>

                <nav aria-label="Navegación principal" class="flex flex-wrap items-center gap-x-6 gap-y-1 text-[0.9375rem]">
                    <a href="{{ route('community.experiences.index') }}" wire:navigate @class([
                        'inline-flex min-h-11 items-center font-medium underline-offset-[6px] hover:underline hover:decoration-ventana hover:decoration-2 focus-visible:outline-3 focus-visible:outline-offset-3 focus-visible:outline-ventana',
                        'underline decoration-ventana! decoration-2' => request()->routeIs('community.experiences.*'),
                    ]) @if (request()->routeIs('community.experiences.index')) aria-current="page" @endif>
                        Experiencias
                    </a>
                    <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center font-semibold underline-offset-[6px] hover:underline hover:decoration-ventana hover:decoration-2 focus-visible:outline-3 focus-visible:outline-offset-3 focus-visible:outline-ventana">
                        Iniciar sesión
                    </a>
                    @if (Route::has('register'))
                        <a href="{{ route('register') }}" class="key key-dark min-h-11! py-2! focus-visible:outline-3 focus-visible:outline-offset-3 focus-visible:outline-ventana">
                            Crear una cuenta
                        </a>
                    @endif
                </nav>
            </div>
        </header>

        <main id="contenido" class="min-w-0 flex-1">
            {{ $slot }}
        </main>

        <footer class="honeycomb-dark mt-24 text-sm text-white/60">
            <div class="mx-auto flex max-w-[88rem] flex-wrap items-center justify-between gap-x-10 gap-y-4 px-5 py-10 sm:px-8">
                <div class="space-y-1">
                    <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center gap-3 font-semibold text-white focus-visible:outline-3 focus-visible:outline-offset-3 focus-visible:outline-ventana">
                        <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="36" height="36" class="size-8 shrink-0 object-contain">
                        <span>Comunidad Láser</span>
                    </a>
                    <p class="max-w-md">Parámetros y resultados de trabajos láser compartidos por la comunidad y revisados antes de publicarse.</p>
                </div>
                <nav aria-label="Pie de página" class="flex flex-wrap gap-x-6 gap-y-1">
                    <a href="{{ route('community.experiences.index') }}" class="inline-flex min-h-11 items-center text-white hover:underline hover:decoration-ventana">Experiencias</a>
                    <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center hover:text-white">Conocer la plataforma</a>
                </nav>
            </div>
        </footer>

        @fluxScripts
    </body>
</html>
