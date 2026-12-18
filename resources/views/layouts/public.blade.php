{{--
    Layout para visitantes sin sesión (catálogo público v1.1): encabezado con acceso a la cuenta,
    contenido y pie. No muestra el asistente ni datos de cuentas.
--}}
<!DOCTYPE html>
<html lang="es">
    <head>
        @include('partials.head')
    </head>
    <body class="flex min-h-screen flex-col bg-white font-sans text-ink antialiased dark:bg-zinc-900 dark:text-zinc-100">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:left-4 focus:z-[60] focus:bg-white focus:px-4 focus:py-3 focus:text-ink">
            Saltar al contenido principal
        </a>

        <header class="sticky top-0 z-40 border-b border-rule bg-white/90 backdrop-blur-md">
            <div class="mx-auto flex max-w-[100rem] flex-wrap items-center justify-between gap-x-4 gap-y-2 px-3 py-2 sm:px-6">
                <x-app-logo :sidebar="true" :href="route('home')" class="min-h-11" />

                <nav aria-label="Navegación principal" class="flex flex-wrap items-center gap-x-6 gap-y-1 text-sm">
                    <a href="{{ route('community.experiences.index') }}" wire:navigate @class([
                        'inline-flex min-h-11 items-center rounded-sm border-b-2 border-transparent text-muted transition-colors hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam',
                        'border-b-beam! font-semibold text-ink' => request()->routeIs('community.experiences.*'),
                    ]) @if (request()->routeIs('community.experiences.index')) aria-current="page" @endif>
                        Catálogo
                    </a>
                    <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center rounded-sm font-semibold text-ink transition-colors hover:text-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam">
                        Iniciar sesión
                    </a>
                    @if (Route::has('register'))
                        <a href="{{ route('register') }}" class="inline-flex min-h-10 items-center justify-center rounded-[var(--radius-control)] bg-ink px-4 py-2 font-semibold text-white transition-colors hover:bg-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam">
                            Crear una cuenta
                        </a>
                    @endif
                </nav>
            </div>
        </header>

        <main id="contenido" class="min-w-0 flex-1">
            {{ $slot }}
        </main>

        <footer class="mt-20 bg-night text-sm text-white/60">
            <div aria-hidden="true" class="beam-line"></div>
            <div class="mx-auto flex max-w-[100rem] flex-wrap items-start justify-between gap-x-10 gap-y-4 px-3 py-12 sm:px-6">
                <div class="max-w-md space-y-2">
                    <x-app-logo :sidebar="true" :inverse="true" :href="route('home')" />
                    <p>Parámetros de corte, grabado y marcado láser probados por la comunidad y revisados antes de publicarse.</p>
                </div>
                <nav aria-label="Pie de página" class="flex flex-wrap gap-x-6 gap-y-1 font-semibold">
                    <a href="{{ route('community.experiences.index') }}" class="inline-flex min-h-11 items-center text-white transition-colors hover:text-beam-300">Catálogo</a>
                    <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center text-white/70 transition-colors hover:text-white">Conocer la plataforma</a>
                </nav>
            </div>
        </footer>

        @fluxScripts
    </body>
</html>
