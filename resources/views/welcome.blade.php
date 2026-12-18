<!DOCTYPE html>
<html lang="es" class="scroll-pt-20">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Consultá y compartí experiencias documentadas sobre trabajos láser.">
    @include('partials.title', ['pageTitle' => null])
    @include('partials.icons')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-white font-sans text-slate-700 antialiased">
    @php
        $isAuthenticated = auth()->check();
        $accountUrl = $isAuthenticated ? route('dashboard') : route('register');
        $accountLabel = $isAuthenticated ? 'Ir al panel' : 'Crear una cuenta';
        $primaryAction = 'inline-flex min-h-11 items-center justify-center rounded-md bg-ink px-5 py-2.5 text-center font-semibold text-white hover:bg-brand';
    @endphp

    <div class="[&_a:focus-visible]:outline-2 [&_a:focus-visible]:outline-offset-4 [&_a:focus-visible]:outline-beam [&_summary:focus-visible]:outline-2 [&_summary:focus-visible]:outline-offset-4 [&_summary:focus-visible]:outline-beam">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:left-4 focus:z-[60] focus:bg-white focus:px-4 focus:py-3 focus:text-ink">
            Saltar al contenido principal
        </a>

        <header id="encabezado-publico" class="sticky top-0 z-50 border-b border-rule bg-white/90 backdrop-blur supports-[backdrop-filter]:bg-white/80">
            <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-x-3 gap-y-2 px-5 py-3 sm:px-8 lg:gap-x-6">
                <a href="#inicio" class="inline-flex min-h-11 min-w-0 items-center gap-3 font-bold text-ink">
                    <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="36" height="36" class="size-9 shrink-0 object-contain">
                    <span>Comunidad Láser</span>
                </a>

                <button type="button" hidden aria-label="Abrir menú" aria-expanded="false" aria-controls="navegacion-publica" class="group grid size-11 shrink-0 cursor-pointer place-items-center rounded-md border border-slate-200 text-ink hover:bg-paper focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-beam lg:hidden">
                    <svg aria-hidden="true" class="size-6 group-aria-expanded:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round">
                        <path d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                    <svg aria-hidden="true" class="hidden size-6 group-aria-expanded:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round">
                        <path d="m6 6 12 12M18 6 6 18" />
                    </svg>
                </button>

                <div id="navegacion-publica" class="w-full lg:contents">
                    <nav aria-label="Navegación principal" class="w-full max-lg:border-t max-lg:border-slate-200 max-lg:pt-2 lg:w-auto">
                        <ul class="flex flex-wrap gap-x-5 text-sm font-semibold max-lg:flex-col">
                            <li><a href="#plataforma" class="inline-flex min-h-11 items-center hover:text-brand max-lg:w-full">Plataforma</a></li>
                            <li><a href="#trabajos" class="inline-flex min-h-11 items-center hover:text-brand max-lg:w-full">Trabajos</a></li>
                            <li><a href="#materiales" class="inline-flex min-h-11 items-center hover:text-brand max-lg:w-full">Materiales</a></li>
                            <li><a href="#preguntas" class="inline-flex min-h-11 items-center hover:text-brand max-lg:w-full">Preguntas frecuentes</a></li>
                            <li><a href="{{ route('community.experiences.index') }}" class="inline-flex min-h-11 items-center text-brand hover:text-ink max-lg:w-full">Explorar experiencias</a></li>
                        </ul>
                    </nav>

                    <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm max-lg:mt-2 max-lg:border-t max-lg:border-slate-200 max-lg:pt-3">
                        @guest
                            <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center font-semibold hover:text-brand">Iniciar sesión</a>
                        @endguest
                        <a href="{{ $accountUrl }}" class="{{ $primaryAction }}">{{ $accountLabel }}</a>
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
                Portada: el título y, al lado, la foto de la máquina con una matriz de prueba superpuesta.
                La matriz es el gesto propio de la marca: es la grilla de potencia × velocidad con la que
                cualquier persona que usa un láser calibra un material nuevo.
            --}}
            <section id="inicio" aria-labelledby="titulo-principal" class="relative isolate overflow-hidden border-b border-rule bg-paper">
                <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10 bg-[linear-gradient(to_right,rgb(23_37_84/0.05)_1px,transparent_1px),linear-gradient(to_bottom,rgb(23_37_84/0.05)_1px,transparent_1px)] bg-[size:2rem_2rem] [mask-image:linear-gradient(to_bottom,black,transparent_85%)]"></div>
                <div class="mx-auto grid max-w-7xl items-center gap-10 px-5 pt-10 pb-14 sm:px-8 sm:pt-14 md:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] lg:gap-16 lg:pt-20 lg:pb-24">
                    <div>
                        <h1 id="titulo-principal" class="font-display max-w-xl text-[clamp(2.5rem,6vw,4.75rem)] leading-[0.98] font-bold text-ink [font-stretch:75%]!">
                            Experiencias que construyen conocimiento.
                        </h1>
                        <p class="mt-6 max-w-md text-lg leading-relaxed">
                            Un espacio colaborativo para descubrir, documentar y compartir experiencias de trabajos láser.
                        </p>
                        <div class="mt-8 flex flex-wrap items-center gap-3">
                            <a href="{{ $accountUrl }}" class="{{ $primaryAction }}">{{ $accountLabel }}</a>
                            <a href="{{ route('community.experiences.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-md border border-ink/20 bg-white px-5 py-2.5 text-center font-semibold text-ink hover:border-ink/40">Explorar experiencias</a>
                        </div>
                    </div>

                    <div class="relative md:pb-10 lg:pb-12">
                        <img src="{{ asset('images/maquina-laser-comunidad.png') }}" alt="Máquina láser grabando el símbolo de Comunidad Láser sobre madera" width="1536" height="1024" fetchpriority="high" class="h-auto w-full rounded-[10px] border border-rule">

                        @php
                            // Matriz de prueba ilustrativa: más potencia y menos velocidad queman más (tono 0 a 4).
                            $matrixSpeeds = [300, 200, 100, 50];
                            $matrixPowers = [20, 40, 60, 80];
                        @endphp
                        <figure class="mt-4 w-fit rounded-[10px] border border-rule bg-white p-4 md:absolute md:-bottom-2 md:-left-10 md:mt-0 md:w-auto lg:-left-16">
                            <div aria-hidden="true" class="grid grid-cols-[auto_repeat(4,1.75rem)] items-center gap-1.5 text-[0.6875rem] text-slate-500 tabular-nums sm:grid-cols-[auto_repeat(4,2rem)]">
                                <span></span>
                                @foreach ($matrixSpeeds as $speed)
                                    <span class="text-center">{{ $speed }}</span>
                                @endforeach
                                @foreach ($matrixPowers as $power)
                                    <span class="pe-1 text-end">{{ $power }}%</span>
                                    @foreach ($matrixSpeeds as $speed)
                                        <span class="aspect-square rounded-[3px] {{ ['bg-burn-0', 'bg-burn-1', 'bg-burn-2', 'bg-burn-3', 'bg-burn-4'][intdiv(($loop->parent->index + $loop->index) * 4 + 3, 6)] }}"></span>
                                    @endforeach
                                @endforeach
                            </div>
                            <figcaption class="mt-3 max-w-[13rem] text-xs leading-snug text-slate-600">
                                <span class="font-semibold text-ink">Matriz de prueba en MDF.</span>
                                Potencia en filas, velocidad en mm/s en columnas.
                            </figcaption>
                        </figure>
                    </div>
                </div>
            </section>

            <section id="plataforma" aria-labelledby="titulo-plataforma" class="border-b border-rule bg-white">
                <div class="mx-auto max-w-7xl px-5 py-12 sm:px-8 lg:py-20">
                    <div class="mb-8 max-w-2xl">
                        <h2 id="titulo-plataforma" class="font-display text-3xl leading-[1.05] font-bold text-ink sm:text-[2.625rem]">Aprendé con la comunidad</h2>
                        <p class="mt-3 leading-relaxed">Un espacio donde cada experiencia aporta nuevos conocimientos.</p>
                    </div>
                    <div>
                        <ul role="list" class="grid gap-4 md:grid-cols-3">
                            @foreach ([
                                ['Consultá experiencias documentadas', 'Explorá trabajos aprobados y conocé los resultados que comparte la comunidad.', 'M12 6v15m0-15C9 4 6 4 3 5v14c3-1 6-1 9 2 3-3 6-3 9-2V5c-3-1-6-1-9 1Z'],
                                ['Encontrá lo que necesitás', 'Buscá por título y filtrá por material base y tipo de trabajo.', 'M21 21l-4.5-4.5M18 11a7 7 0 1 1-14 0 7 7 0 0 1 14 0Z'],
                                ['Compartí tus experiencias', 'Documentá tus trabajos y aportá lo que aprendiste.', 'm12 3 9 5-9 5-9-5 9-5Zm-9 9 9 5 9-5M3 16l9 5 9-5'],
                            ] as [$title, $description, $icon])
                                <li class="rounded-[10px] border border-rule bg-white p-5 sm:p-6">
                                    <span aria-hidden="true" class="mb-4 grid size-11 place-items-center rounded-md border border-rule bg-paper text-brand">
                                        <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="{{ $icon }}" />
                                        </svg>
                                    </span>
                                    <h3 class="text-lg leading-tight font-bold text-ink">{{ $title }}</h3>
                                    <p class="mt-2 leading-relaxed">{{ $description }}</p>
                                </li>
                            @endforeach
                        </ul>
                        <aside aria-labelledby="titulo-revision" class="mt-4 flex items-start gap-3 rounded-[10px] border border-rule border-s-beam border-s-4 bg-white px-4 py-3">
                            <svg aria-hidden="true" class="mt-0.5 size-6 shrink-0 text-beam-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M7 3h8l4 4v14H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Zm8 0v5h4M9 12h6m-6 4h6" />
                            </svg>
                            <div>
                                <h3 id="titulo-revision" class="font-bold text-ink">Revisión antes de publicar</h3>
                                <p class="mt-1 text-sm leading-relaxed">Las experiencias se revisan antes de publicarse. Su aprobación no implica una certificación técnica ni garantiza resultados.</p>
                            </div>
                        </aside>
                    </div>
                </div>
            </section>

            <section id="como-funciona" aria-labelledby="titulo-recorrido" class="bg-white">
                <div class="mx-auto max-w-7xl px-5 py-12 sm:px-8 lg:py-20">
                    <div class="mb-8 max-w-2xl">
                        <h2 id="titulo-recorrido" class="font-display text-3xl leading-[1.05] font-bold text-ink sm:text-[2.625rem]">Cómo funciona</h2>
                        <p class="mt-3 leading-relaxed">Tres pasos para formar parte de Comunidad Láser.</p>
                    </div>
                    <div class="relative">
                        <div aria-hidden="true" class="absolute inset-x-0 top-8 hidden border-t border-rule md:block"></div>
                        <ol role="list" class="relative grid gap-5 md:grid-cols-3 md:gap-0">
                            @foreach ([
                                ['01', 'Registrate', 'Creá una cuenta e iniciá sesión.', 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m17-13v6m-3-3h6M13 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z'],
                                ['02', 'Explorá', 'Con la sesión iniciada podés consultar, buscar y filtrar experiencias aprobadas antes de verificar tu correo.', 'M21 21l-4.5-4.5M18 11a7 7 0 1 1-14 0 7 7 0 0 1 14 0Z'],
                                ['03', 'Participá', 'Verificá tu correo electrónico para publicar experiencias y acceder al asistente, sujeto a la disponibilidad del servicio.', 'M22 2 15 22l-4-9-9-4 20-7ZM11 13 22 2'],
                            ] as [$number, $title, $description, $icon])
                                <li class="relative grid grid-cols-[4rem_minmax(0,1fr)] items-start gap-4 md:block md:pe-8">
                                    <div class="relative grid size-16 place-items-center rounded-full border border-rule bg-white text-brand">
                                        <svg aria-hidden="true" class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="{{ $icon }}" />
                                        </svg>
                                        <span class="absolute -end-1 -top-1 grid size-7 place-items-center rounded-full bg-ink text-xs font-bold text-white tabular-nums">{{ $number }}</span>
                                    </div>
                                    <div class="md:mt-4">
                                        <h3 class="text-lg leading-tight font-bold text-ink">{{ $title }}</h3>
                                        <p class="mt-1 leading-relaxed">{{ $description }}</p>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </div>
            </section>

            <section id="asistente" aria-labelledby="titulo-asistente" class="border-b border-rule bg-paper px-5 py-10 sm:px-8 lg:py-16">
                @php
                    $needsEmailVerification = $isAuthenticated && ! auth()->user()->hasVerifiedEmail();
                    $assistantCtaUrl = $needsEmailVerification ? route('verification.notice') : $accountUrl;
                    $assistantCtaLabel = $needsEmailVerification ? 'Verificá tu correo electrónico' : ($isAuthenticated ? $accountLabel : 'Creá una cuenta para acceder');
                @endphp

                <div class="mx-auto max-w-7xl rounded-[10px] border border-rule bg-white px-4 py-6 sm:px-7 lg:px-9 lg:py-8">
                    <div class="grid items-center gap-6 lg:grid-cols-2 lg:gap-10">
                        <div class="min-w-0">
                            <p class="flex items-center gap-2 text-sm font-semibold text-brand">
                                <svg aria-hidden="true" class="size-6 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M10 4c1 4 2 5 6 6-4 1-5 2-6 6-1-4-2-5-6-6 4-1 5-2 6-6Zm9-2 1 2 2 1-2 1-1 2-1-2-2-1 2-1Zm0 13v5m-2.5-2.5h5" />
                                </svg>
                                Inteligencia Artificial
                            </p>
                            <h2 id="titulo-asistente" class="mt-4 max-w-xl font-display text-3xl leading-[1.05] font-bold text-ink sm:text-[2.625rem] xl:text-5xl">La comunidad comparte. La IA te guía.</h2>
                            <div aria-hidden="true" class="mt-3 h-1 w-14 rounded-full bg-beam"></div>
                            <p class="mt-4 text-lg font-semibold text-ink">Conocimiento conectado a tus consultas.</p>
                            <p class="mt-2 max-w-prose leading-relaxed">Conocé nuestro asistente inteligente, diseñado para relacionar tus consultas con experiencias aprobadas y pertinentes de la comunidad.</p>
                            <a href="{{ $assistantCtaUrl }}" class="mt-5 gap-2 {{ $primaryAction }}">
                                <svg aria-hidden="true" class="size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M13 4H6a3 3 0 0 0-3 3v5a3 3 0 0 0 3 3h1v3l4-3h2a3 3 0 0 0 3-3V7a3 3 0 0 0-3-3Zm6 5a3 3 0 0 1 2 3v4a3 3 0 0 1-3 3v2l-3-2h-2a3 3 0 0 1-2-1" />
                                </svg>
                                {{ $assistantCtaLabel }}
                            </a>
                        </div>

                        <svg aria-hidden="true" class="mx-auto block h-auto w-full max-w-lg" viewBox="0 0 560 400" fill="none">
                            <defs>
                                <linearGradient id="asistente-robot-fondo" x1="175" y1="85" x2="385" y2="295" gradientUnits="userSpaceOnUse">
                                    <stop stop-color="#3156A3" />
                                    <stop offset="1" stop-color="#6840A6" />
                                </linearGradient>
                                <g id="asistente-integrante">
                                    <circle r="34" fill="#FFFFFF" stroke="#BBB1E3" stroke-width="2.5" />
                                    <g fill="#3156A3">
                                        <circle cy="-8" r="8" />
                                        <path d="M-15 15a15 15 0 0 1 30 0Z" />
                                    </g>
                                </g>
                            </defs>
                            <circle cx="280" cy="193" r="166" fill="#F0ECFA" />
                            <circle cx="280" cy="193" r="139" stroke="#A89AD9" stroke-width="2" stroke-dasharray="7 9" />
                            <path d="m125 62 155 131L435 62M78 228l202-35 202 35M280 193v159" stroke="#5267B4" stroke-width="2.5" stroke-linecap="round" stroke-dasharray="6 8" />
                            <use href="#asistente-integrante" x="125" y="62" />
                            <use href="#asistente-integrante" x="435" y="62" />
                            <use href="#asistente-integrante" x="78" y="228" />
                            <use href="#asistente-integrante" x="482" y="228" />
                            <use href="#asistente-integrante" x="280" y="352" />

                            <circle cx="280" cy="193" r="101" fill="url(#asistente-robot-fondo)" stroke="#A68ADB" stroke-width="7" />
                            <path d="M280 148v-29" stroke="#EDE7FA" stroke-width="6" stroke-linecap="round" />
                            <circle cx="280" cy="115" r="10" fill="#EDE7FA" />
                            <rect x="207" y="144" width="146" height="101" rx="40" fill="#FFFFFF" />
                            <rect x="222" y="159" width="116" height="58" rx="26" fill="#172554" />
                            <circle cx="251" cy="188" r="10" fill="#67E8F9" />
                            <circle cx="309" cy="188" r="10" fill="#67E8F9" />
                            <path d="M265 226q15 12 30 0" stroke="#3156A3" stroke-width="3.5" stroke-linecap="round" />

                            <rect x="330" y="245" width="89" height="43" rx="14" fill="#FFFFFF" stroke="#BBB1E3" stroke-width="2" />
                            <text x="347" y="273" fill="#3156A3" class="font-sans text-2xl font-bold">IA</text>
                            <path d="M394 254q2 10 11 12-9 2-11 11-2-9-11-11 9-2 11-12Z" fill="#8050C7" />
                        </svg>
                    </div>

                    <ul role="list" class="mt-6 grid gap-4 border-t border-rule py-5 md:grid-cols-3 md:gap-0 md:divide-x md:divide-rule">
                        @foreach ([
                            ['Conocimiento colectivo', 'Aportes documentados por la comunidad.', 'M16 20v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2m15 0v-2a4 4 0 0 0-2-3.5M1 20v-2a4 4 0 0 1 2-3.5M14 7a3.5 3.5 0 1 1-7 0 3.5 3.5 0 0 1 7 0Zm2-3a3 3 0 0 1 0 6'],
                            ['Experiencias aprobadas', 'Experiencias revisadas antes de su publicación.', 'M12 6v15m0-15C9 4 6 4 3 5v14c3-1 6-1 9 2 3-3 6-3 9-2V5c-3-1-6-1-9 1Z'],
                            ['Consultas inteligentes', 'Respuestas con referencias cuando existe evidencia pertinente.', 'M13 4H6a3 3 0 0 0-3 3v5a3 3 0 0 0 3 3h1v3l4-3h2a3 3 0 0 0 3-3V7a3 3 0 0 0-3-3Zm6 5a3 3 0 0 1 2 3v4a3 3 0 0 1-3 3v2l-3-2h-2a3 3 0 0 1-2-1'],
                        ] as [$title, $description, $icon])
                            <li class="flex items-start gap-3 md:px-3 lg:px-5">
                                <svg aria-hidden="true" class="mt-0.5 size-7 shrink-0 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="{{ $icon }}" />
                                </svg>
                                <div>
                                    <h3 class="font-bold text-ink">{{ $title }}</h3>
                                    <p class="mt-1 text-sm leading-relaxed">{{ $description }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>

                    <div class="rounded-[10px] border border-rule bg-paper p-4 sm:p-5">
                        <h3 class="text-xl leading-tight font-bold text-ink sm:text-2xl">Respuestas respaldadas por conocimiento documentado</h3>
                        <div class="mt-4 grid gap-3 md:grid-cols-2">
                            <div class="flex items-start gap-3 rounded-lg border border-rule bg-white p-4">
                                <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-[#E7EFFC] text-brand">
                                    <svg aria-hidden="true" class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M12 6v15m0-15C9 4 6 4 3 5v14c3-1 6-1 9 2 3-3 6-3 9-2V5c-3-1-6-1-9 1Z" />
                                    </svg>
                                </span>
                                <div>
                                    <h4 class="font-bold text-ink">Evidencia disponible</h4>
                                    <p class="mt-1 leading-relaxed">Respuesta con referencias a experiencias aprobadas y pertinentes de la comunidad.</p>
                                </div>
                            </div>
                            <div class="flex items-start gap-3 rounded-lg border border-rule bg-white p-4">
                                <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-beam-100 text-beam-700">
                                    <svg aria-hidden="true" class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round">
                                        <circle cx="12" cy="12" r="9" />
                                        <path d="M12 11v6m0-10h.01" />
                                    </svg>
                                </span>
                                <div>
                                    <h4 class="font-bold text-ink">Evidencia insuficiente</h4>
                                    <p class="mt-1 leading-relaxed">Aviso de limitación cuando la evidencia disponible no resulta suficiente para respaldar una respuesta.</p>
                                </div>
                            </div>
                        </div>
                        <p class="mt-4 leading-relaxed">Cuando se encuentre habilitada la orientación adicional, esta se diferenciará claramente del conocimiento aportado por la comunidad.</p>
                        <div class="mt-4 grid gap-4 border-t border-rule pt-4 md:grid-cols-2">
                            <div class="flex items-start gap-3">
                                <svg aria-hidden="true" class="mt-0.5 size-5 shrink-0 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round">
                                    <rect x="5" y="10" width="14" height="11" rx="2" />
                                    <path d="M8 10V7a4 4 0 0 1 8 0v3m-4 4v3" />
                                </svg>
                                <p class="leading-relaxed">El acceso al asistente requiere una cuenta con correo electrónico verificado y está sujeto a la disponibilidad del servicio.</p>
                            </div>
                            <div class="flex items-start gap-3">
                                <svg aria-hidden="true" class="mt-0.5 size-5 shrink-0 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round">
                                    <circle cx="12" cy="12" r="9" />
                                    <path d="M12 11v6m0-10h.01" />
                                </svg>
                                <p class="leading-relaxed">Las respuestas tienen carácter orientativo y no constituyen una certificación técnica ni una garantía de resultados.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section id="trabajos" aria-labelledby="titulo-trabajos" class="border-b border-rule bg-paper">
                <div class="mx-auto max-w-7xl px-5 py-12 sm:px-8 lg:py-20">
                    <div class="mb-8 max-w-2xl">
                        <h2 id="titulo-trabajos" class="font-display text-3xl leading-[1.05] font-bold text-ink sm:text-[2.625rem]">Trabajos que inspiran</h2>
                        <p class="mt-3 leading-relaxed">Descubrí la diversidad de resultados que representan las tecnologías láser.</p>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ([
                            ['Grabado', 'grabado', 'Tabla de picar de madera clara con un paisaje de montañas, lago y pinos grabado con láser', 960, 720],
                            ['Marcado', 'marcado', 'Mate de cuero con la virola de metal marcada con láser con el nombre Sofía', 960, 720],
                            ['Corte', 'corte', 'Reloj de pared de madera calado con láser con un diseño de ramas y hojas', 960, 720],
                            ['Corte y grabado', 'corte-y-grabado', 'Posavasos hexagonal de MDF con una mandala grabada y dos llaveros cortados con iniciales grabadas', 960, 720],
                        ] as [$label, $image, $description, $width, $height])
                            <figure class="flex min-w-0 flex-col overflow-hidden rounded-[10px] border border-rule bg-white">
                                <div class="relative aspect-4/3 overflow-hidden bg-[#EEF0F5]">
                                    <img src="{{ asset('images/landing/trabajos/'.$image.'.webp') }}" alt="{{ $description }}" width="{{ $width }}" height="{{ $height }}" loading="lazy" decoding="async" @class([
                                        'absolute inset-0 size-full object-center',
                                        'object-cover',
                                    ])>
                                </div>
                                <figcaption class="flex min-h-12 flex-1 items-center gap-2 border-t border-[#E1E5F1] px-4 py-3 font-bold text-ink">
                                    <svg aria-hidden="true" class="size-5 shrink-0 text-beam-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="m12 3 9 5-9 5-9-5 9-5ZM3 12l9 5 9-5M3 16l9 5 9-5" />
                                    </svg>
                                    {{ $label }}
                                </figcaption>
                            </figure>
                        @endforeach
                    </div>
                    <p class="mt-4 max-w-prose text-sm leading-relaxed">Imágenes ilustrativas generadas con inteligencia artificial que representan trabajos realizados mediante tecnologías láser. No corresponden a experiencias registradas en Comunidad Láser.</p>
                </div>
            </section>

            <section id="materiales" aria-labelledby="titulo-materiales" class="border-b border-rule bg-white">
                <div class="mx-auto max-w-7xl px-5 py-12 sm:px-8 lg:py-20">
                    <div class="mb-8 max-w-2xl">
                        <h2 id="titulo-materiales" class="font-display text-3xl leading-[1.05] font-bold text-ink sm:text-[2.625rem]">Diversidad de materiales</h2>
                        <p class="mt-3 leading-relaxed">Conocé los trece materiales base contemplados en nuestro catálogo.</p>
                    </div>
                    <ul role="list" class="grid grid-cols-2 gap-x-4 gap-y-5 min-[420px]:grid-cols-3 sm:grid-cols-4 lg:grid-cols-7">
                        @foreach ([
                            ['Madera', 'madera', 'Muestra cuadrada de madera maciza clara con un pequeño diseño de montañas grabado con láser', 640, 480],
                            ['MDF', 'mdf', 'Placa cuadrada de MDF de canto liso sobre una mesa de taller', 640, 480],
                            ['Cartón', 'carton', 'Plancha cuadrada de cartón corrugado marrón con el canto ondulado visible', 640, 480],
                            ['Papel', 'papel', 'Hoja cuadrada de papel blanco grueso con textura', 640, 480],
                            ['Corcho', 'corcho', 'Plancha cuadrada de corcho natural granulado', 640, 480],
                            ['Acrílico', 'acrilico', 'Placa cuadrada de acrílico transparente con cantos pulidos', 640, 480],
                            ['Goma', 'goma', 'Lámina cuadrada de goma negra mate', 640, 480],
                            ['Metal', 'metal', 'Chapa cuadrada de acero inoxidable cepillado', 640, 480],
                            ['Vidrio', 'vidrio', 'Placa cuadrada de vidrio transparente con canto verdoso', 640, 480],
                            ['Cerámica', 'ceramica', 'Azulejo cuadrado de cerámica blanca esmaltada', 640, 480],
                            ['Piedra', 'piedra', 'Laja cuadrada de pizarra negra con bordes irregulares', 640, 480],
                            ['Cuero', 'cuero', 'Retazo cuadrado de cuero natural color suela', 640, 480],
                            ['Tela', 'tela', 'Retazo cuadrado de tela de jean con bordes deshilachados', 640, 480],
                        ] as [$label, $image, $description, $width, $height])
                            <li>
                                <figure>
                                    <img src="{{ asset('images/landing/materiales/'.$image.'.webp') }}" alt="{{ $description }}" width="{{ $width }}" height="{{ $height }}" loading="lazy" decoding="async" @class([
                                        'aspect-4/3 w-full rounded-lg bg-[#F0F0F7] object-cover',
                                    ])>
                                    <figcaption class="mt-1 text-sm font-semibold text-ink">{{ $label }}</figcaption>
                                </figure>
                            </li>
                        @endforeach
                    </ul>
                    <aside class="mt-6 flex items-start gap-3 rounded-[10px] border border-rule border-s-beam border-s-4 bg-white px-4 py-3 text-sm leading-relaxed">
                        <svg aria-hidden="true" class="size-5 shrink-0 text-beam-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round">
                            <circle cx="12" cy="12" r="9" />
                            <path d="M12 11v6m0-10h.01" />
                        </svg>
                        <p>La inclusión de un material no implica compatibilidad universal con todas las tecnologías láser.</p>
                    </aside>
                </div>
            </section>

            <section id="equipo" aria-labelledby="titulo-equipo" class="border-b border-rule bg-paper">
                <div class="mx-auto max-w-7xl px-5 py-12 sm:px-8 lg:py-20">
                    <div class="mb-8 max-w-2xl">
                        <h2 id="titulo-equipo" class="font-display text-3xl leading-[1.05] font-bold text-ink sm:text-[2.625rem]">Quiénes somos</h2>
                        <p class="mt-3 text-lg font-semibold text-ink">Las personas detrás del proyecto</p>
                        <p class="mt-2 leading-relaxed">Comunidad Láser nace como un proyecto de estudiantes de la Tecnicatura Universitaria en Programación.</p>
                    </div>
                    <ul role="list" class="grid gap-4 md:grid-cols-3">
                        @foreach ([
                            ['MLR', 'Maria Laura Riveros', 'Desarrollo backend', 'M4 6v12c0 2 3.6 3.5 8 3.5s8-1.5 8-3.5V6M4 12c0 2 3.6 3.5 8 3.5s8-1.5 8-3.5M20 6c0 2-3.6 3.5-8 3.5S4 8 4 6s3.6-3.5 8-3.5S20 4 20 6Z'],
                            ['AQ', 'Alejandro Quiroga', 'Desarrollo frontend', 'M3 5h18v14H3zM3 9h18m-11 3-2 2 2 2m4-4 2 2-2 2'],
                            ['FN', 'Fernando Nieva', 'Inteligencia Artificial', 'm12 7-5 8m5-8 5 8m-7 2h4m1-12a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM10 18a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm10 0a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z'],
                        ] as [$initials, $name, $role, $icon])
                            <li class="rounded-[10px] border border-rule bg-white px-5 py-6 text-center">
                                @php($teamPhoto = 'images/equipo/'.\Illuminate\Support\Str::slug($name).'.webp')
                                @if (file_exists(public_path($teamPhoto)))
                                    <img src="{{ asset($teamPhoto) }}" alt="" width="128" height="128" loading="lazy" decoding="async" class="mx-auto size-32 rounded-full border-4 border-white object-cover ring-1 ring-rule">
                                @else
                                    <span aria-hidden="true" class="mx-auto grid size-32 place-items-center rounded-full border-4 border-white bg-paper text-3xl font-bold text-ink ring-1 ring-rule">{{ $initials }}</span>
                                @endif
                                <h3 class="mt-3 text-lg leading-tight font-bold text-ink">{{ $name }}</h3>
                                <p class="mt-2 flex items-center justify-center gap-2 text-sm">
                                    <svg aria-hidden="true" class="size-5 shrink-0 text-beam-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="{{ $icon }}" />
                                    </svg>
                                    {{ $role }}
                                </p>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>

            <section id="preguntas" aria-labelledby="titulo-preguntas" class="border-b border-rule bg-white">
                <div class="mx-auto grid max-w-7xl gap-6 px-5 py-12 sm:px-8 lg:grid-cols-[18rem_minmax(0,1fr)] lg:gap-12 lg:py-20">
                    <div>
                        <h2 id="titulo-preguntas" class="font-display text-3xl leading-[1.05] font-bold text-ink sm:text-[2.625rem]">Preguntas frecuentes</h2>
                    </div>
                    <div class="grid border-t border-rule">
                        @foreach ([
                            '¿Para qué sirve Comunidad Láser?' => 'Para consultar y compartir experiencias documentadas sobre trabajos láser. Podés buscar experiencias aprobadas por título y filtrarlas por material base y tipo de trabajo.',
                            '¿Cómo empiezo a participar?' => 'Creá una cuenta o iniciá sesión si ya tenés una. Con la sesión iniciada podés consultar, buscar y filtrar experiencias aprobadas.',
                            '¿Para qué debo verificar mi correo?' => 'La verificación habilita la publicación de experiencias y el acceso al asistente, sujeto a la disponibilidad del servicio. Podés consultar experiencias aprobadas antes de verificarlo.',
                            '¿Qué significa que una experiencia esté aprobada?' => 'Que pasó la revisión previa requerida para su publicación. Esa revisión no certifica su exactitud técnica ni garantiza resultados.',
                            '¿Qué sucede si rechazan mi experiencia?' => 'Podés consultar el motivo del rechazo, preparar una revisión corregida y volver a enviarla para moderación.',
                            '¿Cómo funciona el asistente?' => 'Está diseñado para relacionar consultas con experiencias aprobadas pertinentes y presentar referencias cuando existe respaldo. Requiere una cuenta con correo electrónico verificado.',
                            '¿Qué sucede si no hay evidencia suficiente?' => 'El asistente debe informar esa limitación. Si ofrece orientación adicional, esta debe diferenciarse del conocimiento documentado por la comunidad. Sus respuestas son orientativas.',
                        ] as $question => $answer)
                            <details class="group border-b border-rule">
                                <summary class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-3 py-3 font-semibold text-ink hover:text-brand [&::-webkit-details-marker]:hidden">
                                    {{ $question }}
                                    <svg aria-hidden="true" class="size-4 shrink-0 text-slate-400 transition-transform group-open:rotate-45 motion-reduce:transition-none" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round">
                                        <path d="M8 3v10M3 8h10" />
                                    </svg>
                                </summary>
                                <p class="max-w-prose pb-4 leading-relaxed">{{ $answer }}</p>
                            </details>
                        @endforeach
                    </div>
                </div>
            </section>

            <section id="participar" aria-labelledby="titulo-participar" class="border-t-2 border-beam bg-ink">
                <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-6 px-5 py-12 sm:px-8 lg:py-16">
                    <h2 id="titulo-participar" class="max-w-xl font-display text-3xl leading-[1.05] font-bold text-white sm:text-[2.625rem]">Tu experiencia también puede aportar conocimiento.</h2>
                    <a href="{{ $accountUrl }}" class="inline-flex min-h-11 items-center justify-center rounded-md bg-white px-5 py-2.5 text-center font-bold text-ink hover:bg-brand-50 focus-visible:outline-white!">{{ $accountLabel }}</a>
                </div>
            </section>
        </main>

        <footer class="border-t border-rule bg-white">
            <div class="mx-auto max-w-7xl px-5 pt-8 pb-4 sm:px-8">
                <div class="grid gap-x-8 gap-y-6 sm:grid-cols-2 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)]">
                    <div>
                        <a href="#inicio" class="inline-flex min-h-11 items-center gap-2 font-bold text-ink">
                            <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="36" height="36" class="size-9 shrink-0 object-contain">
                            <span>Comunidad Láser</span>
                        </a>
                        <p class="mt-2 max-w-xs text-sm leading-relaxed">Conocimiento colaborativo, experiencias documentadas e Inteligencia Artificial.</p>
                    </div>
                    @foreach ([
                        'Plataforma' => [
                            ['Qué ofrecemos', '#plataforma'],
                            ['Cómo funciona', '#como-funciona'],
                            ['Asistente de IA', '#asistente'],
                            ['Trabajos', '#trabajos'],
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
                            <ul role="list" class="mt-1 text-sm">
                                @foreach ($links as [$label, $url])
                                    <li><a href="{{ $url }}" class="inline-flex min-h-8 items-center py-1 hover:text-beam-700 hover:underline">{{ $label }}</a></li>
                                @endforeach
                            </ul>
                        </nav>
                    @endforeach
                    <nav aria-label="Tu cuenta">
                        <h2 class="font-bold text-ink">Tu cuenta</h2>
                        @guest
                            <a href="{{ route('login') }}" class="mt-1 flex min-h-8 w-fit items-center py-1 text-sm hover:text-beam-700 hover:underline">Iniciar sesión</a>
                        @endguest
                        <a href="{{ $accountUrl }}" class="mt-2 {{ $primaryAction }}">{{ $accountLabel }}</a>
                    </nav>
                </div>
                <div class="mt-5 flex justify-end border-t border-rule pt-2">
                    <a href="#inicio" class="inline-flex min-h-8 items-center text-sm font-semibold text-brand hover:underline">Volver arriba</a>
                </div>
            </div>
        </footer>
    </div>
</body>
</html>
