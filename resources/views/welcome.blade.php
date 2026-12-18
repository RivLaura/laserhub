<!DOCTYPE html>
<html lang="es" class="scroll-pt-20">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Parámetros reales de corte, grabado y marcado láser, compartidos por la comunidad y revisados antes de publicarse.">
    @include('partials.title', ['pageTitle' => null])
    @include('partials.icons')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-paper font-sans text-[1.0625rem] leading-relaxed text-ink-soft antialiased">
    @php
        $isAuthenticated = auth()->check();
        $accountUrl = $isAuthenticated ? route('dashboard') : route('register');
        $accountLabel = $isAuthenticated ? 'Ir al panel' : 'Crear una cuenta';
        $primaryAction = 'inline-flex min-h-12 items-center justify-center rounded-sm bg-ink px-5 py-2.5 text-center font-bold text-white hover:bg-brand';
        $secondaryAction = 'inline-flex min-h-12 items-center justify-center rounded-sm border-2 border-ink px-5 py-2 text-center font-bold text-ink hover:bg-white';
        $container = 'mx-auto max-w-[84rem] px-5 sm:px-8';
    @endphp

    <div class="[&_a:focus-visible]:outline-2 [&_a:focus-visible]:outline-offset-4 [&_a:focus-visible]:outline-beam [&_button:focus-visible]:outline-2 [&_button:focus-visible]:outline-offset-2 [&_button:focus-visible]:outline-beam [&_summary:focus-visible]:outline-2 [&_summary:focus-visible]:outline-offset-4 [&_summary:focus-visible]:outline-beam">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:left-4 focus:z-[60] focus:bg-white focus:px-4 focus:py-3 focus:text-ink">
            Saltar al contenido principal
        </a>

        <header id="encabezado-publico" class="sticky top-0 z-50 border-b border-ink/15 bg-paper/95 backdrop-blur supports-[backdrop-filter]:bg-paper/85">
            <div class="{{ $container }} flex flex-wrap items-center justify-between gap-x-3 gap-y-2 py-2.5 lg:gap-x-8">
                <a href="#inicio" class="inline-flex min-h-11 min-w-0 items-center gap-2.5 text-ink">
                    <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="36" height="36" class="size-8 shrink-0 object-contain brightness-0">
                    <span class="font-display text-[1.625rem] leading-none">Comunidad Láser</span>
                </a>

                <button type="button" hidden aria-label="Abrir menú" aria-expanded="false" aria-controls="navegacion-publica" class="group grid size-11 shrink-0 cursor-pointer place-items-center rounded-sm border border-ink/25 text-ink hover:bg-white lg:hidden">
                    <svg aria-hidden="true" class="size-6 group-aria-expanded:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round">
                        <path d="M4 7h16M4 12h16M4 17h10" />
                    </svg>
                    <svg aria-hidden="true" class="hidden size-6 group-aria-expanded:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round">
                        <path d="m6 6 12 12M18 6 6 18" />
                    </svg>
                </button>

                <div id="navegacion-publica" class="w-full lg:contents">
                    <nav aria-label="Navegación principal" class="w-full max-lg:border-t max-lg:border-ink/15 max-lg:pt-2 lg:me-auto lg:w-auto">
                        <ul class="flex flex-wrap gap-x-6 text-[0.9375rem] font-bold text-ink max-lg:flex-col">
                            <li><a href="{{ route('community.experiences.index') }}" class="inline-flex min-h-11 items-center underline-offset-4 hover:underline max-lg:w-full">Catálogo</a></li>
                            <li><a href="#como-funciona" class="inline-flex min-h-11 items-center underline-offset-4 hover:underline max-lg:w-full">Cómo funciona</a></li>
                            <li><a href="#materiales" class="inline-flex min-h-11 items-center underline-offset-4 hover:underline max-lg:w-full">Materiales</a></li>
                            <li><a href="#asistente" class="inline-flex min-h-11 items-center underline-offset-4 hover:underline max-lg:w-full">Asistente</a></li>
                            <li><a href="#preguntas" class="inline-flex min-h-11 items-center underline-offset-4 hover:underline max-lg:w-full">Preguntas</a></li>
                        </ul>
                    </nav>

                    <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-[0.9375rem] max-lg:mt-2 max-lg:border-t max-lg:border-ink/15 max-lg:py-3">
                        @guest
                            <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center font-bold text-ink underline-offset-4 hover:underline">Iniciar sesión</a>
                        @endguest
                        <a href="{{ $accountUrl }}" class="inline-flex min-h-10 items-center justify-center rounded-sm bg-ink px-4 font-bold text-white hover:bg-brand">{{ $accountLabel }}</a>
                    </div>
                </div>
            </div>

            <script>
                (() => {
                    const header = document.getElementById('encabezado-publico');
                    const panel = document.getElementById('navegacion-publica');
                    const button = header.querySelector('button[aria-controls="navegacion-publica"]');
                    const desktop = window.matchMedia('(min-width: 64rem)');

                    const setMenuOpen = (open) => {
                        panel.hidden = !desktop.matches && !open;
                        button.setAttribute('aria-expanded', String(open));
                        button.setAttribute('aria-label', open ? 'Cerrar menú' : 'Abrir menú');
                    };

                    button.addEventListener('click', () => {
                        setMenuOpen(button.getAttribute('aria-expanded') === 'false');
                    });

                    document.addEventListener('keydown', (event) => {
                        if (event.defaultPrevented || event.key !== 'Escape' || desktop.matches || panel.hidden) {
                            return;
                        }

                        event.preventDefault();
                        button.focus();
                        setMenuOpen(false);
                    });

                    panel.querySelector('nav').addEventListener('click', (event) => {
                        const link = event.target.closest('a[href^="#"]');

                        if (!link || desktop.matches || event.defaultPrevented || event.button !== 0
                            || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                            return;
                        }

                        const destination = document.getElementById(link.hash.slice(1));

                        if (destination) {
                            if (!destination.hasAttribute('tabindex')) {
                                destination.setAttribute('tabindex', '-1');
                                destination.addEventListener('blur', () => destination.removeAttribute('tabindex'), { once: true });
                            }

                            destination.focus({ preventScroll: true });
                        } else {
                            button.focus();
                        }

                        setMenuOpen(false);
                    });

                    desktop.addEventListener('change', () => {
                        if (!desktop.matches && panel.contains(document.activeElement)) {
                            button.focus();
                        }

                        setMenuOpen(false);
                    });

                    setMenuOpen(false);
                    button.hidden = false;
                })();
            </script>
        </header>

        <main id="contenido" tabindex="-1">
            {{--
                Portada. El gesto de la marca es la matriz de prueba: la grilla de potencia × velocidad
                que cualquiera que usa un láser quema para calibrar un material nuevo. Acá se puede
                recorrer: cada celda dice cómo quedó.
            --}}
            @php
                $matrixPowers = [20, 35, 50, 65, 80];
                $matrixSpeeds = [400, 300, 200, 100, 50];
                $burnResults = [
                    'Apenas tostado. No alcanza para un grabado que se lea.',
                    'Tostado claro y parejo. Sirve para grabados suaves.',
                    'Marrón medio con buen contraste. Es el punto para grabar MDF.',
                    'Quemado oscuro y hundido. Aparece resina en los bordes.',
                    'Carbonizado. Con una segunda pasada llega a cortar la placa.',
                ];
                $burnLevel = static function (int $power, int $speed): int {
                    $energy = $power / $speed;

                    return match (true) {
                        $energy < 0.1 => 0,
                        $energy < 0.2 => 1,
                        $energy < 0.4 => 2,
                        $energy < 0.9 => 3,
                        default => 4,
                    };
                };
                $defaultCell = [50, 200];
            @endphp
            <section id="inicio" aria-labelledby="titulo-principal" class="border-b border-ink/15">
                <div class="{{ $container }} grid gap-x-16 gap-y-12 pt-10 pb-14 sm:pt-16 lg:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)] lg:pt-24 lg:pb-24">
                    <div class="self-center">
                        <h1 id="titulo-principal" class="font-display text-[clamp(2.75rem,7vw,6rem)] leading-[0.9] text-ink">
                            Antes de quemar material, fijate qué le funcionó a otro.
                        </h1>
                        <p class="mt-7 max-w-[34rem] text-lg">
                            Trabajos de corte, grabado y marcado con los parámetros que se usaron de verdad: máquina, material, potencia, velocidad y cómo quedó. Cada experiencia se revisa antes de publicarse.
                        </p>
                        <div class="mt-8 flex flex-wrap items-center gap-3">
                            <a href="{{ route('community.experiences.index') }}" class="{{ $primaryAction }}">Ver el catálogo</a>
                            <a href="{{ $accountUrl }}" class="{{ $secondaryAction }}">{{ $accountLabel }}</a>
                        </div>
                    </div>

                    <figure id="matriz-prueba" class="self-center rounded-sheet border border-ink/15 bg-white p-5 sm:p-7">
                        <div class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-3">
                            <p class="col-start-2 mb-2 text-sm text-ink-soft">Velocidad en mm/s</p>
                            <p class="row-start-2 self-center text-sm text-ink-soft [writing-mode:vertical-rl] rotate-180">Potencia</p>
                            <div class="row-start-2 grid grid-cols-[2.75rem_repeat(5,minmax(0,1fr))] gap-1.5 text-sm tabular-nums text-ink-soft">
                                <span></span>
                                @foreach ($matrixSpeeds as $speed)
                                    <span class="pb-1 text-center">{{ $speed }}</span>
                                @endforeach
                                @foreach ($matrixPowers as $power)
                                    <span class="self-center pe-1 text-end">{{ $power }} %</span>
                                    @foreach ($matrixSpeeds as $speed)
                                        <button
                                            type="button"
                                            data-power="{{ $power }}"
                                            data-speed="{{ $speed }}"
                                            data-result="{{ $burnResults[$burnLevel($power, $speed)] }}"
                                            aria-pressed="{{ [$power, $speed] === $defaultCell ? 'true' : 'false' }}"
                                            aria-label="{{ $power }} % de potencia a {{ $speed }} mm/s"
                                            class="aspect-square cursor-pointer rounded-[2px] ring-ink ring-offset-2 hover:ring-2 aria-pressed:ring-2 {{ ['bg-burn-0', 'bg-burn-1', 'bg-burn-2', 'bg-burn-3', 'bg-burn-4'][$burnLevel($power, $speed)] }}"
                                        ></button>
                                    @endforeach
                                @endforeach
                            </div>
                        </div>

                        <dl aria-live="polite" class="mt-6 grid grid-cols-[auto_minmax(0,1fr)] gap-x-5 gap-y-1 border-t border-ink/15 pt-4">
                            <dt class="text-sm text-ink-soft">Potencia</dt>
                            <dd class="font-bold text-ink tabular-nums" data-readout="power">{{ $defaultCell[0] }} %</dd>
                            <dt class="text-sm text-ink-soft">Velocidad</dt>
                            <dd class="font-bold text-ink tabular-nums" data-readout="speed">{{ $defaultCell[1] }} mm/s</dd>
                            <dt class="text-sm text-ink-soft">Resultado</dt>
                            <dd class="text-ink" data-readout="result">{{ $burnResults[$burnLevel($defaultCell[0], $defaultCell[1])] }}</dd>
                        </dl>
                        <figcaption class="mt-4 text-sm text-ink-soft">Matriz de prueba ilustrativa sobre MDF de 3 mm con un láser CO₂ de 40&nbsp;W. Tocá una celda para ver cómo quedó.</figcaption>
                    </figure>
                    <script>
                        (() => {
                            const matrix = document.getElementById('matriz-prueba');
                            const cells = matrix.querySelectorAll('button[data-power]');
                            const readout = (key) => matrix.querySelector(`[data-readout="${key}"]`);

                            const select = (cell) => {
                                cells.forEach((other) => other.setAttribute('aria-pressed', String(other === cell)));
                                readout('power').textContent = `${cell.dataset.power} %`;
                                readout('speed').textContent = `${cell.dataset.speed} mm/s`;
                                readout('result').textContent = cell.dataset.result;
                            };

                            cells.forEach((cell) => {
                                cell.addEventListener('click', () => select(cell));
                                cell.addEventListener('pointerenter', (event) => {
                                    if (event.pointerType === 'mouse') {
                                        select(cell);
                                    }
                                });
                            });
                        })();
                    </script>
                </div>
            </section>

            <section id="plataforma" aria-labelledby="titulo-plataforma" class="border-b border-ink/15 bg-white">
                <div class="{{ $container }} grid gap-x-16 gap-y-10 py-16 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)] lg:py-24">
                    <div>
                        <h2 id="titulo-plataforma" class="font-display text-[clamp(2.5rem,5vw,4rem)] text-ink">Qué tiene cada experiencia</h2>
                        <p class="mt-5 max-w-md">Lo mismo que anotarías en la pieza de prueba con un marcador, pero ordenado y con fotos. Se puede buscar por título y filtrar por material, tipo de trabajo y rango de parámetros.</p>
                        <p class="mt-5 max-w-md border-s-4 border-ink ps-4 text-[0.9375rem]">Las experiencias se revisan antes de publicarse. Que estén aprobadas no es una certificación técnica ni garantiza el mismo resultado en tu máquina.</p>
                    </div>

                    {{-- Ficha de ejemplo: muestra la estructura real de una experiencia publicada. --}}
                    <div class="rounded-sheet border border-ink/20 bg-paper/60 p-2 sm:p-3">
                        <article aria-label="Ficha de ejemplo" class="rounded-[2px] border border-ink/15 bg-white">
                            <header class="flex flex-wrap items-start justify-between gap-x-6 gap-y-2 border-b border-ink/15 px-5 py-4">
                                <div>
                                    <p class="text-sm text-ink-soft">Ficha de ejemplo</p>
                                    <h3 class="mt-0.5 text-xl font-bold text-ink">Posavasos de pizarra con una brújula grabada</h3>
                                </div>
                                <p class="inline-flex items-center gap-2 text-sm font-bold text-ink"><x-operation-swatch name="Grabado" /> Grabado</p>
                            </header>
                            <dl class="grid grid-cols-2 border-b border-ink/15 text-[0.9375rem] sm:grid-cols-4">
                                @foreach ([
                                    ['Material', 'Pizarra natural'],
                                    ['Espesor', '5 mm'],
                                    ['Máquina', 'Diodo 10 W'],
                                    ['Software', 'LightBurn 1.7'],
                                ] as [$label, $value])
                                    <div @class(['px-5 py-3', 'border-s border-ink/15' => $loop->index % 2 === 1, 'sm:border-s sm:border-ink/15' => $loop->index === 2, 'max-sm:border-t max-sm:border-ink/15' => $loop->index > 1])>
                                        <dt class="text-sm text-ink-soft">{{ $label }}</dt>
                                        <dd class="font-bold text-ink">{{ $value }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                            <dl class="grid grid-cols-3 border-b border-ink/15">
                                @foreach ([
                                    ['Potencia', '80', '%'],
                                    ['Velocidad', '1500', 'mm/min'],
                                    ['Intervalo', '0,1', 'mm'],
                                ] as [$label, $value, $unit])
                                    <div @class(['px-5 py-4', 'border-s border-ink/15' => ! $loop->first])>
                                        <dt class="text-sm text-ink-soft">{{ $label }}</dt>
                                        <dd class="mt-0.5 text-[1.75rem] leading-none font-bold text-ink tabular-nums">{{ $value }} <span class="text-base font-normal text-ink-soft">{{ $unit }}</span></dd>
                                    </div>
                                @endforeach
                            </dl>
                            <div class="px-5 py-4 text-[0.9375rem]">
                                <h4 class="font-bold text-ink">Resultado</h4>
                                <p class="mt-1">Gris claro sobre fondo oscuro, sin astillar. Conviene limpiar el polvo con un trapo húmedo antes de sellar.</p>
                            </div>
                        </article>
                    </div>
                </div>
            </section>

            <section id="como-funciona" aria-labelledby="titulo-recorrido" class="border-b border-ink/15">
                <div class="{{ $container }} py-16 lg:py-24">
                    <h2 id="titulo-recorrido" class="font-display text-[clamp(2.5rem,5vw,4rem)] text-ink">Cómo funciona</h2>
                    <ol role="list" class="mt-10 grid border-t-2 border-ink md:grid-cols-3">
                        @foreach ([
                            ['Registrate', 'Creá una cuenta e iniciá sesión. El catálogo se puede consultar sin cuenta.'],
                            ['Explorá', 'Con la sesión iniciada podés consultar, buscar y filtrar experiencias aprobadas antes de verificar tu correo.'],
                            ['Participá', 'Verificá tu correo electrónico para publicar experiencias y acceder al asistente, sujeto a la disponibilidad del servicio.'],
                        ] as [$title, $description])
                            <li @class(['grid grid-cols-[4.5rem_minmax(0,1fr)] gap-x-4 py-6 md:block md:px-6 md:py-8', 'border-t border-ink/15 md:border-t-0 md:border-s' => ! $loop->first, 'md:ps-0' => $loop->first])>
                                <span aria-hidden="true" class="font-display block text-[4.5rem] leading-[0.8] text-ink">{{ $loop->iteration }}</span>
                                <div class="md:mt-6">
                                    <h3 class="text-xl font-bold text-ink">{{ $title }}</h3>
                                    <p class="mt-1.5 max-w-sm">{{ $description }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </section>

            <section id="trabajos" aria-labelledby="titulo-trabajos" class="border-b border-ink/15 bg-white">
                <div class="{{ $container }} py-16 lg:py-24">
                    <div class="grid gap-x-16 gap-y-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:items-end">
                        <h2 id="titulo-trabajos" class="font-display text-[clamp(2.5rem,5vw,4rem)] text-ink">Corte, grabado y marcado</h2>
                        <p class="max-w-lg">Cada tipo de trabajo lleva el color de su capa, como en el software de la máquina: rojo para cortar, tinta para grabar y azul para marcar. Vas a ver los mismos colores en el catálogo.</p>
                    </div>
                    <div class="mt-10 grid gap-x-5 gap-y-8 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ([
                            ['Grabado', 'grabado', 'Tabla de picar de madera clara con un paisaje de montañas, lago y pinos grabado con láser'],
                            ['Marcado', 'marcado', 'Mate de cuero con la virola de metal marcada con láser con el nombre Sofía'],
                            ['Corte', 'corte', 'Reloj de pared de madera calado con láser con un diseño de ramas y hojas'],
                            ['Corte y grabado', 'corte-y-grabado', 'Posavasos hexagonal de MDF con una mandala grabada y dos llaveros cortados con iniciales grabadas'],
                        ] as [$label, $image, $description])
                            <figure class="min-w-0">
                                <img src="{{ asset('images/landing/trabajos/'.$image.'.webp') }}" alt="{{ $description }}" width="960" height="720" loading="lazy" decoding="async" class="aspect-4/3 w-full rounded-sheet bg-paper object-cover">
                                <figcaption class="mt-3 flex items-center gap-2.5 font-bold text-ink">
                                    <x-operation-swatch :name="$label" class="size-3.5!" />
                                    {{ $label }}
                                </figcaption>
                            </figure>
                        @endforeach
                    </div>
                    <p class="mt-8 max-w-2xl text-sm">Imágenes ilustrativas generadas con inteligencia artificial que representan trabajos realizados mediante tecnologías láser. No corresponden a experiencias registradas en Comunidad Láser.</p>
                </div>
            </section>

            <section id="materiales" aria-labelledby="titulo-materiales" class="border-b border-ink/15">
                <div class="{{ $container }} py-16 lg:py-24">
                    <div class="grid gap-x-16 gap-y-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:items-end">
                        <h2 id="titulo-materiales" class="font-display text-[clamp(2.5rem,5vw,4rem)] text-ink">Trece materiales base</h2>
                        <p class="max-w-lg">Cada experiencia se clasifica por el material que se trabajó, así podés filtrar el catálogo por lo que tenés sobre la mesa.</p>
                    </div>
                    {{-- Muestrario: las placas se tocan, como en un tablero de muestras. --}}
                    <ul role="list" class="mt-10 grid grid-cols-2 border-t border-s border-ink/20 bg-[repeating-linear-gradient(-45deg,transparent_0_7px,rgb(27_42_74/0.14)_7px_8px)] min-[420px]:grid-cols-3 sm:grid-cols-4 lg:grid-cols-7">
                        @foreach ([
                            ['Madera', 'madera', 'Muestra cuadrada de madera maciza clara con un pequeño diseño de montañas grabado con láser'],
                            ['MDF', 'mdf', 'Placa cuadrada de MDF de canto liso sobre una mesa de taller'],
                            ['Cartón', 'carton', 'Plancha cuadrada de cartón corrugado marrón con el canto ondulado visible'],
                            ['Papel', 'papel', 'Hoja cuadrada de papel blanco grueso con textura'],
                            ['Corcho', 'corcho', 'Plancha cuadrada de corcho natural granulado'],
                            ['Acrílico', 'acrilico', 'Placa cuadrada de acrílico transparente con cantos pulidos'],
                            ['Goma', 'goma', 'Lámina cuadrada de goma negra mate'],
                            ['Metal', 'metal', 'Chapa cuadrada de acero inoxidable cepillado'],
                            ['Vidrio', 'vidrio', 'Placa cuadrada de vidrio transparente con canto verdoso'],
                            ['Cerámica', 'ceramica', 'Azulejo cuadrado de cerámica blanca esmaltada'],
                            ['Piedra', 'piedra', 'Laja cuadrada de pizarra negra con bordes irregulares'],
                            ['Cuero', 'cuero', 'Retazo cuadrado de cuero natural color suela'],
                            ['Tela', 'tela', 'Retazo cuadrado de tela de jean con bordes deshilachados'],
                        ] as [$label, $image, $description])
                            <li class="border-e border-b border-ink/20 bg-white">
                                <figure>
                                    <img src="{{ asset('images/landing/materiales/'.$image.'.webp') }}" alt="{{ $description }}" width="640" height="480" loading="lazy" decoding="async" class="aspect-square w-full object-cover">
                                    <figcaption class="px-3 py-2 text-[0.9375rem] font-bold text-ink">{{ $label }}</figcaption>
                                </figure>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-5 text-sm">La inclusión de un material no implica compatibilidad universal con todas las tecnologías láser.</p>
                </div>
            </section>

            <section id="asistente" aria-labelledby="titulo-asistente" class="border-b border-ink/15 bg-white">
                @php
                    $needsEmailVerification = $isAuthenticated && ! auth()->user()->hasVerifiedEmail();
                    $assistantCtaUrl = $needsEmailVerification ? route('verification.notice') : $accountUrl;
                    $assistantCtaLabel = $needsEmailVerification ? 'Verificá tu correo electrónico' : ($isAuthenticated ? $accountLabel : 'Creá una cuenta para usarlo');
                @endphp
                <div class="{{ $container }} grid gap-x-16 gap-y-10 py-16 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] lg:py-24">
                    <div>
                        <h2 id="titulo-asistente" class="font-display text-[clamp(2.5rem,5vw,4rem)] text-ink">Preguntale al catálogo</h2>
                        <p class="mt-5 max-w-md">El asistente busca entre las experiencias aprobadas y te responde con referencias a las que usó. Si no encuentra evidencia suficiente, te lo dice en lugar de inventar un número.</p>
                        <ul role="list" class="mt-6 max-w-md space-y-3 text-[0.9375rem]">
                            <li class="border-s-4 border-rule ps-4">Si ofrece una orientación general, la separa de lo que documentó la comunidad.</li>
                            <li class="border-s-4 border-rule ps-4">Necesita una cuenta con correo electrónico verificado y está sujeto a la disponibilidad del servicio.</li>
                            <li class="border-s-4 border-rule ps-4">Las respuestas son orientativas: no son una certificación técnica ni garantizan resultados.</li>
                        </ul>
                        <a href="{{ $assistantCtaUrl }}" class="mt-8 {{ $primaryAction }}">{{ $assistantCtaLabel }}</a>
                    </div>

                    {{-- Conversación de ejemplo, con el formato real de las respuestas. --}}
                    <figure class="self-start rounded-sheet border border-ink/15 bg-paper/60 p-4 sm:p-6">
                        <figcaption class="text-sm text-ink-soft">Conversación de ejemplo</figcaption>
                        <div class="mt-4 space-y-4">
                            <p class="ms-auto max-w-[85%] rounded-sheet bg-ink px-4 py-3 text-white">¿Qué velocidad uso para cortar MDF de 3 mm con un CO₂ de 60 W?</p>
                            <div class="max-w-[92%] rounded-sheet border border-ink/15 bg-white px-4 py-3 text-ink">
                                <p>En dos experiencias aprobadas con MDF de 3 mm cortaron entre 18 y 22 mm/s al 60 % de potencia, en una sola pasada. Una de ellas recomienda bajar a 15 mm/s si la placa viene húmeda.</p>
                                <p class="mt-3 border-t border-ink/15 pt-2 text-sm text-ink-soft">Basado en: <span class="font-bold text-ink">Maqueta de vivienda en MDF</span> y <span class="font-bold text-ink">Caja con encastres para un emprendimiento</span></p>
                            </div>
                            <p class="ms-auto max-w-[85%] rounded-sheet bg-ink px-4 py-3 text-white">¿Y para grabar vidrio con un diodo?</p>
                            <div class="max-w-[92%] rounded-sheet border border-dashed border-ink/30 bg-white px-4 py-3 text-ink">
                                <p>No encontré experiencias aprobadas de vidrio con láser de diodo, así que no tengo parámetros de la comunidad para darte.</p>
                            </div>
                        </div>
                    </figure>
                </div>
            </section>

            <section id="equipo" aria-labelledby="titulo-equipo" class="border-b border-ink/15">
                <div class="{{ $container }} grid gap-x-16 gap-y-8 py-16 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)] lg:py-24">
                    <div>
                        <h2 id="titulo-equipo" class="font-display text-[clamp(2.5rem,5vw,4rem)] text-ink">Quiénes somos</h2>
                        <p class="mt-5 max-w-md">Comunidad Láser nació como proyecto final de la Tecnicatura Universitaria en Programación.</p>
                    </div>
                    <ul role="list" class="border-t-2 border-ink">
                        @foreach ([
                            ['MLR', 'Maria Laura Riveros', 'Desarrollo backend'],
                            ['AQ', 'Alejandro Quiroga', 'Desarrollo frontend'],
                            ['FN', 'Fernando Nieva', 'Inteligencia artificial'],
                        ] as [$initials, $name, $role])
                            <li class="flex items-center gap-4 border-b border-ink/15 py-4">
                                @if (file_exists(public_path($teamPhoto = 'images/equipo/'.\Illuminate\Support\Str::slug($name).'.webp')))
                                    <img src="{{ asset($teamPhoto) }}" alt="" width="128" height="128" loading="lazy" decoding="async" class="size-14 shrink-0 rounded-full object-cover grayscale">
                                @else
                                    <span aria-hidden="true" class="grid size-14 shrink-0 place-items-center rounded-full bg-white font-bold text-ink ring-1 ring-ink/20">{{ $initials }}</span>
                                @endif
                                <div class="min-w-0 flex-1 sm:flex sm:items-baseline sm:justify-between sm:gap-6">
                                    <h3 class="text-lg font-bold text-ink">{{ $name }}</h3>
                                    <p>{{ $role }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>

            <section id="preguntas" aria-labelledby="titulo-preguntas" class="border-b border-ink/15 bg-white">
                <div class="{{ $container }} grid gap-x-16 gap-y-8 py-16 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)] lg:py-24">
                    <h2 id="titulo-preguntas" class="font-display text-[clamp(2.5rem,5vw,4rem)] text-ink">Preguntas frecuentes</h2>
                    <div class="border-t-2 border-ink">
                        @foreach ([
                            '¿Para qué sirve Comunidad Láser?' => 'Para consultar y compartir experiencias documentadas sobre trabajos láser. Podés buscar experiencias aprobadas por título y filtrarlas por material base, tipo de trabajo y rango de parámetros.',
                            '¿Cómo empiezo a participar?' => 'Creá una cuenta o iniciá sesión si ya tenés una. Con la sesión iniciada podés consultar, buscar y filtrar experiencias aprobadas.',
                            '¿Para qué debo verificar mi correo?' => 'La verificación habilita la publicación de experiencias y el acceso al asistente, sujeto a la disponibilidad del servicio. Podés consultar experiencias aprobadas antes de verificarlo.',
                            '¿Qué significa que una experiencia esté aprobada?' => 'Que pasó la revisión previa requerida para su publicación. Esa revisión no certifica su exactitud técnica ni garantiza resultados.',
                            '¿Qué sucede si rechazan mi experiencia?' => 'Podés consultar el motivo del rechazo, preparar una revisión corregida y volver a enviarla para moderación.',
                            '¿Cómo funciona el asistente?' => 'Relaciona tu consulta con experiencias aprobadas pertinentes y muestra referencias cuando hay respaldo. Requiere una cuenta con correo electrónico verificado.',
                            '¿Qué sucede si no hay evidencia suficiente?' => 'El asistente informa esa limitación. Si ofrece orientación adicional, la diferencia del conocimiento documentado por la comunidad. Sus respuestas son orientativas.',
                        ] as $question => $answer)
                            <details class="group border-b border-ink/15">
                                <summary class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-4 py-3 text-lg font-bold text-ink [&::-webkit-details-marker]:hidden">
                                    {{ $question }}
                                    <svg aria-hidden="true" class="size-5 shrink-0 transition-transform group-open:rotate-45 motion-reduce:transition-none" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="square">
                                        <path d="M8 2.5v11M2.5 8h11" />
                                    </svg>
                                </summary>
                                <p class="max-w-prose pb-5">{{ $answer }}</p>
                            </details>
                        @endforeach
                    </div>
                </div>
            </section>

            <section id="participar" aria-labelledby="titulo-participar" class="relative isolate overflow-hidden bg-ink">
                <img src="{{ asset('images/maquina-laser-comunidad.png') }}" alt="" width="1536" height="1024" loading="lazy" decoding="async" class="absolute inset-y-0 right-0 -z-10 hidden h-full w-3/5 object-cover opacity-30 mix-blend-luminosity grayscale md:block [mask-image:linear-gradient(to_right,transparent,black_45%)]">
                <div class="{{ $container }} py-16 lg:py-24">
                    <h2 id="titulo-participar" class="font-display max-w-3xl text-[clamp(2.5rem,6vw,5rem)] text-white">¿Ya diste con los parámetros de algo? Compartilos.</h2>
                    <p class="mt-5 max-w-lg text-lg text-white/80">Tu prueba le ahorra placas y horas a la próxima persona que trabaje ese material.</p>
                    <a href="{{ $accountUrl }}" class="mt-8 inline-flex min-h-12 items-center justify-center rounded-sm bg-white px-5 py-2.5 text-center font-bold text-ink hover:bg-paper focus-visible:outline-white!">{{ $accountLabel }}</a>
                </div>
            </section>
        </main>

        <footer class="bg-paper">
            <div class="{{ $container }} flex flex-wrap items-start justify-between gap-x-12 gap-y-8 py-10">
                <div class="max-w-xs">
                    <a href="#inicio" class="inline-flex min-h-11 items-center gap-2.5 text-ink">
                        <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="36" height="36" class="size-7 shrink-0 object-contain brightness-0">
                        <span class="font-display text-[1.375rem] leading-none">Comunidad Láser</span>
                    </a>
                    <p class="mt-2 text-[0.9375rem]">Parámetros de trabajos láser documentados por la comunidad.</p>
                </div>
                <div class="flex flex-wrap gap-x-16 gap-y-6 text-[0.9375rem]">
                    @foreach ([
                        'Plataforma' => [
                            ['Catálogo', route('community.experiences.index')],
                            ['Cómo funciona', '#como-funciona'],
                            ['Asistente', '#asistente'],
                            ['Materiales', '#materiales'],
                        ],
                        'Comunidad' => [
                            ['Quiénes somos', '#equipo'],
                            ['Preguntas frecuentes', '#preguntas'],
                            ['Créditos de imágenes', route('creditos')],
                        ],
                    ] as $group => $links)
                        <nav aria-label="{{ $group }}">
                            <h2 class="font-bold text-ink">{{ $group }}</h2>
                            <ul role="list" class="mt-1">
                                @foreach ($links as [$label, $url])
                                    <li><a href="{{ $url }}" class="inline-flex min-h-9 items-center underline-offset-4 hover:text-ink hover:underline">{{ $label }}</a></li>
                                @endforeach
                            </ul>
                        </nav>
                    @endforeach
                    <nav aria-label="Tu cuenta">
                        <h2 class="font-bold text-ink">Tu cuenta</h2>
                        <ul role="list" class="mt-1">
                            @guest
                                <li><a href="{{ route('login') }}" class="inline-flex min-h-9 items-center underline-offset-4 hover:text-ink hover:underline">Iniciar sesión</a></li>
                            @endguest
                            <li><a href="{{ $accountUrl }}" class="inline-flex min-h-9 items-center underline-offset-4 hover:text-ink hover:underline">{{ $accountLabel }}</a></li>
                        </ul>
                    </nav>
                </div>
            </div>
        </footer>
    </div>
</body>
</html>
