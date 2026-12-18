{{--
    Layout para visitantes sin sesión (catálogo público v1.1): encabezado con acceso a la cuenta,
    contenido y pie. No muestra el asistente ni datos de cuentas.
--}}
<!DOCTYPE html>
<html lang="es">
    <head>
        @include('partials.head')
    </head>
    <body class="flex min-h-screen flex-col bg-paper font-sans text-ink antialiased dark:bg-zinc-900 dark:text-zinc-100">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:left-4 focus:z-[60] focus:bg-white focus:px-4 focus:py-3 focus:text-ink">
            Saltar al contenido principal
        </a>

        <header class="sticky top-0 z-40 border-b border-ink/15 bg-paper/95 backdrop-blur supports-[backdrop-filter]:bg-paper/85 dark:border-zinc-700 dark:bg-zinc-950/90">
            <div class="mx-auto flex max-w-[100rem] flex-wrap items-center justify-between gap-x-4 gap-y-2 px-3 py-2 sm:px-6">
                <x-app-logo :sidebar="true" :href="route('home')" class="min-h-11" />

                <nav aria-label="Navegación principal" class="flex flex-wrap items-center gap-x-5 gap-y-1 text-[0.9375rem] font-bold">
                    <a href="{{ route('community.experiences.index') }}" wire:navigate @class([
                        'inline-flex min-h-11 items-center rounded-sm border-b-2 border-transparent hover:border-ink/30 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:hover:text-brand-300',
                        'border-b-ink! text-ink dark:border-b-zinc-100! dark:text-zinc-100' => request()->routeIs('community.experiences.*'),
                    ]) @if (request()->routeIs('community.experiences.index')) aria-current="page" @endif>
                        Experiencias
                    </a>
                    <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center rounded-sm underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:hover:text-brand-300">
                        Iniciar sesión
                    </a>
                    @if (Route::has('register'))
                        <a href="{{ route('register') }}" class="inline-flex min-h-10 items-center justify-center rounded-sm bg-ink px-4 py-2 text-white hover:bg-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam">
                            Crear una cuenta
                        </a>
                    @endif
                </nav>
            </div>
        </header>

        <main id="contenido" class="min-w-0 flex-1">
            {{ $slot }}
        </main>

        <footer class="border-t border-ink/15 bg-paper px-3 py-8 text-[0.9375rem] text-ink-soft sm:px-6 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-300">
            <div class="mx-auto flex max-w-[100rem] flex-wrap items-start justify-between gap-x-10 gap-y-4">
                <div class="max-w-md space-y-2">
                    <x-app-logo :sidebar="true" :href="route('home')" />
                    <p>Parámetros y resultados de trabajos láser compartidos por la comunidad y revisados antes de publicarse.</p>
                </div>
                <nav aria-label="Pie de página" class="flex flex-wrap gap-x-6 gap-y-1 font-semibold">
                    <a href="{{ route('community.experiences.index') }}" class="inline-flex min-h-11 items-center text-ink hover:text-brand dark:text-zinc-100 dark:hover:text-brand-300">Experiencias</a>
                    <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center text-ink hover:underline dark:text-zinc-100">Cómo funciona la plataforma</a>
                </nav>
            </div>
        </footer>

        @fluxScripts
    </body>
</html>
