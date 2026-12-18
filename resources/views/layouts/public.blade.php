{{--
    Layout para visitantes sin sesión (catálogo público v1.1): encabezado con acceso a la cuenta,
    contenido y pie. No muestra el asistente ni datos de cuentas.
--}}
<!DOCTYPE html>
<html lang="es">
    <head>
        @include('partials.head')
    </head>
    <body class="flex min-h-screen flex-col bg-[#F5F7FB] text-[#172554] antialiased dark:bg-zinc-900 dark:text-zinc-100">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:left-4 focus:z-[60] focus:bg-white focus:px-4 focus:py-3 focus:text-[#172554]">
            Saltar al contenido principal
        </a>

        <header class="sticky top-0 z-40 border-b border-slate-200 bg-white shadow-[0_1px_8px_rgba(23,37,84,0.08)] dark:border-zinc-700 dark:bg-zinc-950">
            <div class="mx-auto flex max-w-[100rem] flex-wrap items-center justify-between gap-x-4 gap-y-2 px-3 py-2 sm:px-6">
                <x-app-logo :sidebar="true" :href="route('home')" class="min-h-11" />

                <nav aria-label="Navegación principal" class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm font-semibold">
                    <a href="{{ route('community.experiences.index') }}" wire:navigate @class([
                        'inline-flex min-h-11 items-center rounded-sm hover:text-[#3156A3] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:hover:text-[#93c5fd]',
                        'text-[#3156A3] dark:text-[#93c5fd]' => request()->routeIs('community.experiences.*'),
                    ]) @if (request()->routeIs('community.experiences.index')) aria-current="page" @endif>
                        Experiencias
                    </a>
                    <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center rounded-sm hover:text-[#3156A3] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:hover:text-[#93c5fd]">
                        Iniciar sesión
                    </a>
                    @if (Route::has('register'))
                        <a href="{{ route('register') }}" class="inline-flex min-h-11 items-center justify-center rounded-md bg-[#3156A3] px-4 py-2 text-white hover:bg-[#172554] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]">
                            Crear una cuenta
                        </a>
                    @endif
                </nav>
            </div>
        </header>

        <main id="contenido" class="min-w-0 flex-1">
            {{ $slot }}
        </main>

        <footer class="border-t border-slate-200 bg-white px-3 py-6 text-sm text-[#475569] sm:px-6 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-300">
            <div class="mx-auto flex max-w-[100rem] flex-wrap items-center justify-between gap-3">
                <p>Comunidad Láser · experiencias compartidas por la comunidad, revisadas antes de publicarse.</p>
                <a href="{{ route('home') }}" class="font-semibold text-[#3156A3] hover:underline dark:text-[#93c5fd]">Conocer la plataforma</a>
            </div>
        </footer>

        @fluxScripts
    </body>
</html>
