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

<body class="bg-white font-sans text-[#334155] antialiased">
    @php
        $isAuthenticated = auth()->check();
        $accountUrl = $isAuthenticated ? route('dashboard') : route('register');
        $accountLabel = $isAuthenticated ? 'Ir al panel' : 'Crear una cuenta';
        $primaryAction = 'inline-flex min-h-11 items-center justify-center rounded-md bg-[#3156A3] px-5 py-2.5 text-center font-semibold text-white hover:bg-[#172554]';
    @endphp

    <div class="[&_a:focus-visible]:outline-2 [&_a:focus-visible]:outline-offset-4 [&_a:focus-visible]:outline-[#8050C7] [&_summary:focus-visible]:outline-2 [&_summary:focus-visible]:outline-offset-4 [&_summary:focus-visible]:outline-[#8050C7]">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:left-4 focus:z-[60] focus:bg-white focus:px-4 focus:py-3 focus:text-[#172554]">
            Saltar al contenido principal
        </a>

        <header id="encabezado-publico" class="sticky top-0 z-50 border-b border-slate-200 bg-white shadow-[0_1px_8px_rgba(23,37,84,0.08)]">
            <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-x-3 gap-y-2 px-5 py-3 sm:px-8 lg:gap-x-6">
                <a href="#inicio" class="inline-flex min-h-11 min-w-0 items-center gap-3 font-bold text-[#172554]">
                    <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="36" height="36" class="size-9 shrink-0 object-contain">
                    <span>Comunidad Láser</span>
                </a>

                <button type="button" hidden aria-label="Abrir menú" aria-expanded="false" aria-controls="navegacion-publica" class="group grid size-11 shrink-0 cursor-pointer place-items-center rounded-md border border-slate-200 text-[#172554] hover:bg-[#F5F7FB] focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#8050C7] lg:hidden">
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
                            <li><a href="#plataforma" class="inline-flex min-h-11 items-center hover:text-[#3156A3] max-lg:w-full">Plataforma</a></li>
                            <li><a href="#trabajos" class="inline-flex min-h-11 items-center hover:text-[#3156A3] max-lg:w-full">Trabajos</a></li>
                            <li><a href="#materiales" class="inline-flex min-h-11 items-center hover:text-[#3156A3] max-lg:w-full">Materiales</a></li>
                            <li><a href="#preguntas" class="inline-flex min-h-11 items-center hover:text-[#3156A3] max-lg:w-full">Preguntas frecuentes</a></li>
                            <li><a href="{{ route('community.experiences.index') }}" class="inline-flex min-h-11 items-center text-[#3156A3] hover:text-[#172554] max-lg:w-full">Explorar experiencias</a></li>
                        </ul>
                    </nav>

                    <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm max-lg:mt-2 max-lg:border-t max-lg:border-slate-200 max-lg:pt-3">
                        @guest
                            <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center font-semibold hover:text-[#3156A3]">Iniciar sesión</a>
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
            <section id="inicio" aria-labelledby="titulo-principal" class="relative isolate overflow-hidden bg-linear-to-br from-[#F5F7FB] via-[#F3F2FC] to-[#E6D9FA]">
                <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10">
                    <div class="absolute inset-y-0 left-0 w-2/3 bg-linear-to-r from-[#D8C3FA] to-transparent [clip-path:polygon(0_38%,28%_100%,0_100%)]"></div>
                    <div class="absolute inset-0 bg-linear-to-r from-[#C9D6FA]/70 via-[#DACAF7]/65 to-[#CBB2F1]/45 [clip-path:polygon(42%_100%,68%_0,100%_0,81%_100%)]"></div>
                    <div class="absolute inset-0 bg-white/35 [clip-path:polygon(56%_100%,95%_0,100%_0,100%_100%)]"></div>
                </div>
                <div class="mx-auto grid max-w-7xl items-center gap-8 px-5 py-9 sm:px-8 sm:py-12 md:grid-cols-[minmax(0,0.95fr)_minmax(0,1.05fr)] lg:gap-12 lg:py-14">
                    <div>
                        <h1 id="titulo-principal" class="max-w-lg text-[clamp(2rem,5vw,4rem)] leading-[1.02] font-extrabold tracking-tight text-[#172554]">
                            Experiencias que construyen conocimiento.
                        </h1>
                        <div aria-hidden="true" class="mt-3 h-1 w-14 rounded-full bg-linear-to-r from-[#8050C7] to-[#C4B5FD]"></div>
                        <p class="mt-4 max-w-md text-lg leading-relaxed">
                            Un espacio colaborativo para descubrir, documentar y compartir experiencias de trabajos láser.
                        </p>
                        <div class="mt-5 flex flex-wrap items-center gap-3">
                            <a href="{{ $accountUrl }}" class="{{ $primaryAction }}">{{ $accountLabel }}</a>
                            <a href="{{ route('community.experiences.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-md border border-[#3156A3] px-5 py-2.5 text-center font-semibold text-[#3156A3] hover:bg-white">Explorar experiencias</a>
                        </div>
                    </div>

                    <img src="{{ asset('images/maquina-laser-comunidad.png') }}" alt="Máquina láser grabando el símbolo de Comunidad Láser sobre madera" width="1536" height="1024" fetchpriority="high" class="h-auto w-full rounded-2xl lg:rounded-[1.75rem]">
                </div>
            </section>

            <section id="plataforma" aria-labelledby="titulo-plataforma" class="border-b border-[#E3E6F0] bg-[#F8F8FC]">
                <div class="mx-auto max-w-7xl px-5 py-10 sm:px-8 lg:py-14">
                    <div class="mx-auto mb-7 max-w-2xl text-center">
                        <p class="text-sm font-bold tracking-wide text-[#6838AA] uppercase">Conocimiento colaborativo</p>
                        <h2 id="titulo-plataforma" class="mt-2 text-3xl leading-tight font-extrabold tracking-tight text-[#172554] sm:text-4xl">Aprendé con la comunidad</h2>
                        <p class="mt-3 leading-relaxed">Un espacio donde cada experiencia aporta nuevos conocimientos.</p>
                    </div>
                    <div>
                        <ul role="list" class="grid gap-4 md:grid-cols-3">
                            @foreach ([
                                ['Consultá experiencias documentadas', 'Explorá trabajos aprobados y conocé los resultados que comparte la comunidad.', 'M12 6v15m0-15C9 4 6 4 3 5v14c3-1 6-1 9 2 3-3 6-3 9-2V5c-3-1-6-1-9 1Z'],
                                ['Encontrá lo que necesitás', 'Buscá por título y filtrá por material base y tipo de trabajo.', 'M21 21l-4.5-4.5M18 11a7 7 0 1 1-14 0 7 7 0 0 1 14 0Z'],
                                ['Compartí tus experiencias', 'Documentá tus trabajos y aportá lo que aprendiste.', 'm12 3 9 5-9 5-9-5 9-5Zm-9 9 9 5 9-5M3 16l9 5 9-5'],
                            ] as [$title, $description, $icon])
                                <li class="rounded-xl border border-[#E1E5F1] bg-white p-5 sm:p-6">
                                    <span aria-hidden="true" class="mb-4 grid size-12 place-items-center rounded-lg bg-[#EDE7FA] text-[#7140BD]">
                                        <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="{{ $icon }}" />
                                        </svg>
                                    </span>
                                    <h3 class="text-lg leading-tight font-bold text-[#172554]">{{ $title }}</h3>
                                    <p class="mt-2 leading-relaxed">{{ $description }}</p>
                                </li>
                            @endforeach
                        </ul>
                        <aside aria-labelledby="titulo-revision" class="mt-4 flex items-start gap-3 rounded-lg border-s-4 border-[#8050C7] bg-[#EDE7FA] px-4 py-3">
                            <svg aria-hidden="true" class="mt-0.5 size-6 shrink-0 text-[#7140BD]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M7 3h8l4 4v14H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Zm8 0v5h4M9 12h6m-6 4h6" />
                            </svg>
                            <div>
                                <h3 id="titulo-revision" class="font-bold text-[#172554]">Revisión antes de publicar</h3>
                                <p class="mt-1 text-sm leading-relaxed">Las experiencias se revisan antes de publicarse. Su aprobación no implica una certificación técnica ni garantiza resultados.</p>
                            </div>
                        </aside>
                    </div>
                </div>
            </section>

            <section id="como-funciona" aria-labelledby="titulo-recorrido" class="bg-white">
                <div class="mx-auto max-w-7xl px-5 py-10 sm:px-8 lg:py-14">
                    <div class="mb-7 text-center">
                        <h2 id="titulo-recorrido" class="text-3xl leading-tight font-extrabold tracking-tight text-[#172554] sm:text-4xl">Cómo funciona</h2>
                        <p class="mt-3 leading-relaxed">Tres pasos para formar parte de Comunidad Láser.</p>
                    </div>
                    <div class="relative mx-auto max-w-5xl">
                        <div aria-hidden="true" class="absolute inset-x-[16.67%] top-8 hidden border-t-2 border-dashed border-[#B995EE] md:block"></div>
                        <ol role="list" class="relative grid gap-5 md:grid-cols-3 md:gap-0">
                            @foreach ([
                                ['01', 'Registrate', 'Creá una cuenta e iniciá sesión.', 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m17-13v6m-3-3h6M13 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z'],
                                ['02', 'Explorá', 'Con la sesión iniciada podés consultar, buscar y filtrar experiencias aprobadas antes de verificar tu correo.', 'M21 21l-4.5-4.5M18 11a7 7 0 1 1-14 0 7 7 0 0 1 14 0Z'],
                                ['03', 'Participá', 'Verificá tu correo electrónico para publicar experiencias y acceder al asistente, sujeto a la disponibilidad del servicio.', 'M22 2 15 22l-4-9-9-4 20-7ZM11 13 22 2'],
                            ] as [$number, $title, $description, $icon])
                                <li class="relative grid grid-cols-[4rem_minmax(0,1fr)] items-start gap-4 md:block md:px-4 md:text-center">
                                    <div class="relative grid size-16 place-items-center rounded-full border border-[#DDD0F4] bg-[#F1E9FB] text-[#7140BD] md:mx-auto">
                                        <svg aria-hidden="true" class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="{{ $icon }}" />
                                        </svg>
                                        <span class="absolute -end-1 -top-1 grid size-7 place-items-center rounded-full bg-[#6838AA] text-xs font-bold text-white">{{ $number }}</span>
                                    </div>
                                    <div class="md:mt-4">
                                        <h3 class="text-lg leading-tight font-bold text-[#172554]">{{ $title }}</h3>
                                        <p class="mt-1 leading-relaxed">{{ $description }}</p>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </div>
            </section>

            <section id="asistente" aria-labelledby="titulo-asistente" class="border-y border-[#E8E4F4] bg-[#F5F3FC] px-5 py-10 sm:px-8 lg:py-14">
                @php
                    $needsEmailVerification = $isAuthenticated && ! auth()->user()->hasVerifiedEmail();
                    $assistantCtaUrl = $needsEmailVerification ? route('verification.notice') : $accountUrl;
                    $assistantCtaLabel = $needsEmailVerification ? 'Verificá tu correo electrónico' : ($isAuthenticated ? $accountLabel : 'Creá una cuenta para acceder');
                @endphp

                <div class="mx-auto max-w-7xl rounded-2xl border border-[#E5E0F2] bg-white px-4 py-6 sm:px-7 lg:px-9 lg:py-8">
                    <div class="grid items-center gap-6 lg:grid-cols-2 lg:gap-10">
                        <div class="min-w-0">
                            <p class="flex items-center gap-2 text-sm font-bold tracking-wide text-[#3156A3] uppercase">
                                <svg aria-hidden="true" class="size-6 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M10 4c1 4 2 5 6 6-4 1-5 2-6 6-1-4-2-5-6-6 4-1 5-2 6-6Zm9-2 1 2 2 1-2 1-1 2-1-2-2-1 2-1Zm0 13v5m-2.5-2.5h5" />
                                </svg>
                                Inteligencia Artificial
                            </p>
                            <h2 id="titulo-asistente" class="mt-4 max-w-xl text-3xl leading-tight font-extrabold tracking-tight text-[#172554] sm:text-4xl xl:text-5xl">La comunidad comparte. La IA te guía.</h2>
                            <div aria-hidden="true" class="mt-3 h-1 w-14 rounded-full bg-[#8050C7]"></div>
                            <p class="mt-4 text-lg font-semibold text-[#172554]">Conocimiento conectado a tus consultas.</p>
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

                    <ul role="list" class="mt-6 grid gap-4 border-t border-[#E5E0F2] py-5 md:grid-cols-3 md:gap-0 md:divide-x md:divide-[#E5E0F2]">
                        @foreach ([
                            ['Conocimiento colectivo', 'Aportes documentados por la comunidad.', 'M16 20v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2m15 0v-2a4 4 0 0 0-2-3.5M1 20v-2a4 4 0 0 1 2-3.5M14 7a3.5 3.5 0 1 1-7 0 3.5 3.5 0 0 1 7 0Zm2-3a3 3 0 0 1 0 6'],
                            ['Experiencias aprobadas', 'Experiencias revisadas antes de su publicación.', 'M12 6v15m0-15C9 4 6 4 3 5v14c3-1 6-1 9 2 3-3 6-3 9-2V5c-3-1-6-1-9 1Z'],
                            ['Consultas inteligentes', 'Respuestas con referencias cuando existe evidencia pertinente.', 'M13 4H6a3 3 0 0 0-3 3v5a3 3 0 0 0 3 3h1v3l4-3h2a3 3 0 0 0 3-3V7a3 3 0 0 0-3-3Zm6 5a3 3 0 0 1 2 3v4a3 3 0 0 1-3 3v2l-3-2h-2a3 3 0 0 1-2-1'],
                        ] as [$title, $description, $icon])
                            <li class="flex items-start gap-3 md:px-3 lg:px-5">
                                <svg aria-hidden="true" class="mt-0.5 size-7 shrink-0 text-[#3156A3]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="{{ $icon }}" />
                                </svg>
                                <div>
                                    <h3 class="font-bold text-[#172554]">{{ $title }}</h3>
                                    <p class="mt-1 text-sm leading-relaxed">{{ $description }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>

                    <div class="rounded-xl border border-[#E1D9F4] bg-[#F0EBFA] p-4 sm:p-5">
                        <h3 class="text-xl leading-tight font-bold text-[#172554] sm:text-2xl">Respuestas respaldadas por conocimiento documentado</h3>
                        <div class="mt-4 grid gap-3 md:grid-cols-2">
                            <div class="flex items-start gap-3 rounded-lg border border-[#E1D9F4] bg-white p-4">
                                <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-[#E7EFFC] text-[#3156A3]">
                                    <svg aria-hidden="true" class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M12 6v15m0-15C9 4 6 4 3 5v14c3-1 6-1 9 2 3-3 6-3 9-2V5c-3-1-6-1-9 1Z" />
                                    </svg>
                                </span>
                                <div>
                                    <h4 class="font-bold text-[#172554]">Evidencia disponible</h4>
                                    <p class="mt-1 leading-relaxed">Respuesta con referencias a experiencias aprobadas y pertinentes de la comunidad.</p>
                                </div>
                            </div>
                            <div class="flex items-start gap-3 rounded-lg border border-[#E1D9F4] bg-white p-4">
                                <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-[#EDE7FA] text-[#6838AA]">
                                    <svg aria-hidden="true" class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round">
                                        <circle cx="12" cy="12" r="9" />
                                        <path d="M12 11v6m0-10h.01" />
                                    </svg>
                                </span>
                                <div>
                                    <h4 class="font-bold text-[#172554]">Evidencia insuficiente</h4>
                                    <p class="mt-1 leading-relaxed">Aviso de limitación cuando la evidencia disponible no resulta suficiente para respaldar una respuesta.</p>
                                </div>
                            </div>
                        </div>
                        <p class="mt-4 leading-relaxed">Cuando se encuentre habilitada la orientación adicional, esta se diferenciará claramente del conocimiento aportado por la comunidad.</p>
                        <div class="mt-4 grid gap-4 border-t border-[#DCD2F0] pt-4 md:grid-cols-2">
                            <div class="flex items-start gap-3">
                                <svg aria-hidden="true" class="mt-0.5 size-5 shrink-0 text-[#3156A3]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round">
                                    <rect x="5" y="10" width="14" height="11" rx="2" />
                                    <path d="M8 10V7a4 4 0 0 1 8 0v3m-4 4v3" />
                                </svg>
                                <p class="leading-relaxed">El acceso al asistente requiere una cuenta con correo electrónico verificado y está sujeto a la disponibilidad del servicio.</p>
                            </div>
                            <div class="flex items-start gap-3">
                                <svg aria-hidden="true" class="mt-0.5 size-5 shrink-0 text-[#3156A3]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round">
                                    <circle cx="12" cy="12" r="9" />
                                    <path d="M12 11v6m0-10h.01" />
                                </svg>
                                <p class="leading-relaxed">Las respuestas tienen carácter orientativo y no constituyen una certificación técnica ni una garantía de resultados.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section id="trabajos" aria-labelledby="titulo-trabajos" class="border-y border-[#E3E6F0] bg-[#F8F8FC]">
                <div class="mx-auto max-w-7xl px-5 py-10 sm:px-8 lg:py-14">
                    <div class="mb-6 max-w-2xl">
                        <p class="text-sm font-bold tracking-wide text-[#6838AA] uppercase">Inspiración y experiencias</p>
                        <h2 id="titulo-trabajos" class="mt-2 text-3xl leading-tight font-extrabold tracking-tight text-[#172554] sm:text-4xl">Trabajos que inspiran</h2>
                        <p class="mt-3 leading-relaxed">Descubrí la diversidad de resultados que representan las tecnologías láser.</p>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ([
                            ['Grabado', 'grabado', 'Tabla de picar de madera clara con un paisaje de montañas, lago y pinos grabado con láser', 960, 720],
                            ['Marcado', 'marcado', 'Mate de cuero con la virola de metal marcada con láser con el nombre Sofía', 960, 720],
                            ['Corte', 'corte', 'Reloj de pared de madera calado con láser con un diseño de ramas y hojas', 960, 720],
                            ['Corte y grabado', 'corte-y-grabado', 'Posavasos hexagonal de MDF con una mandala grabada y dos llaveros cortados con iniciales grabadas', 960, 720],
                        ] as [$label, $image, $description, $width, $height])
                            <figure class="flex min-w-0 flex-col overflow-hidden rounded-xl border border-[#E1E5F1] bg-white">
                                <div class="relative aspect-4/3 overflow-hidden bg-[#EEF0F5]">
                                    <img src="{{ asset('images/landing/trabajos/'.$image.'.webp') }}" alt="{{ $description }}" width="{{ $width }}" height="{{ $height }}" loading="lazy" decoding="async" @class([
                                        'absolute inset-0 size-full object-center',
                                        'object-cover',
                                    ])>
                                </div>
                                <figcaption class="flex min-h-12 flex-1 items-center gap-2 border-t border-[#E1E5F1] px-4 py-3 font-bold text-[#172554]">
                                    <svg aria-hidden="true" class="size-5 shrink-0 text-[#7140BD]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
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

            <section id="materiales" aria-labelledby="titulo-materiales" class="border-b border-[#E3E6F0] bg-white">
                <div class="mx-auto max-w-7xl px-5 py-10 sm:px-8 lg:py-14">
                    <div class="mb-6 max-w-2xl">
                        <p class="text-sm font-bold tracking-wide text-[#6838AA] uppercase">Catálogo de materiales</p>
                        <h2 id="titulo-materiales" class="mt-2 text-3xl leading-tight font-extrabold tracking-tight text-[#172554] sm:text-4xl">Diversidad de materiales</h2>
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
                                    <figcaption class="mt-1 text-sm font-semibold text-[#172554]">{{ $label }}</figcaption>
                                </figure>
                            </li>
                        @endforeach
                    </ul>
                    <aside class="mt-6 flex items-start gap-3 rounded-lg border-s-2 border-[#8050C7] bg-[#EDE7FA] px-4 py-3 text-sm leading-relaxed">
                        <svg aria-hidden="true" class="size-5 shrink-0 text-[#7140BD]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round">
                            <circle cx="12" cy="12" r="9" />
                            <path d="M12 11v6m0-10h.01" />
                        </svg>
                        <p>La inclusión de un material no implica compatibilidad universal con todas las tecnologías láser.</p>
                    </aside>
                </div>
            </section>

            <section id="equipo" aria-labelledby="titulo-equipo" class="border-b border-[#E3E6F0] bg-[#F5F5FC]">
                <div class="mx-auto max-w-7xl px-5 py-10 sm:px-8 lg:py-14">
                    <div class="mx-auto mb-7 max-w-2xl text-center">
                        <p class="text-sm font-bold tracking-wide text-[#6838AA] uppercase">Nuestro equipo</p>
                        <h2 id="titulo-equipo" class="mt-2 text-3xl leading-tight font-extrabold tracking-tight text-[#172554] sm:text-4xl">Quiénes somos</h2>
                        <p class="mt-3 text-lg font-semibold text-[#172554]">Las personas detrás del proyecto</p>
                        <p class="mt-2 leading-relaxed">Comunidad Láser nace como un proyecto de estudiantes de la Tecnicatura Universitaria en Programación.</p>
                    </div>
                    <ul role="list" class="mx-auto grid max-w-5xl gap-4 md:grid-cols-3">
                        @foreach ([
                            ['MLR', 'Maria Laura Riveros', 'Desarrollo backend', 'M4 6v12c0 2 3.6 3.5 8 3.5s8-1.5 8-3.5V6M4 12c0 2 3.6 3.5 8 3.5s8-1.5 8-3.5M20 6c0 2-3.6 3.5-8 3.5S4 8 4 6s3.6-3.5 8-3.5S20 4 20 6Z'],
                            ['AQ', 'Alejandro Quiroga', 'Desarrollo frontend', 'M3 5h18v14H3zM3 9h18m-11 3-2 2 2 2m4-4 2 2-2 2'],
                            ['FN', 'Fernando Nieva', 'Inteligencia Artificial', 'm12 7-5 8m5-8 5 8m-7 2h4m1-12a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM10 18a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm10 0a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z'],
                        ] as [$initials, $name, $role, $icon])
                            <li class="rounded-xl border border-[#E0E4F0] border-t-4 border-t-[#C4B5FD] bg-white px-5 py-5 text-center">
                                @php($teamPhoto = 'images/equipo/'.\Illuminate\Support\Str::slug($name).'.webp')
                                @if (file_exists(public_path($teamPhoto)))
                                    <img src="{{ asset($teamPhoto) }}" alt="" width="128" height="128" loading="lazy" decoding="async" class="mx-auto size-32 rounded-full border-4 border-white object-cover ring-1 ring-[#C4B5FD]">
                                @else
                                    <span aria-hidden="true" class="mx-auto grid size-32 place-items-center rounded-full border-4 border-white bg-[#EDE7FA] text-3xl font-bold text-[#6838AA] ring-1 ring-[#C4B5FD]">{{ $initials }}</span>
                                @endif
                                <h3 class="mt-3 text-lg leading-tight font-bold text-[#172554]">{{ $name }}</h3>
                                <p class="mt-2 flex items-center justify-center gap-2 text-sm">
                                    <svg aria-hidden="true" class="size-5 shrink-0 text-[#7140BD]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="{{ $icon }}" />
                                    </svg>
                                    {{ $role }}
                                </p>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>

            <section id="preguntas" aria-labelledby="titulo-preguntas" class="relative isolate bg-linear-to-br from-white to-[#F1EFFB]">
                <div aria-hidden="true" class="pointer-events-none absolute inset-y-0 left-0 -z-10 w-3/4 bg-linear-to-tr from-[#E4D5FA] to-transparent [clip-path:polygon(0_28%,18%_60%,42%_88%,72%_100%,0_100%)]"></div>
                <div class="mx-auto grid max-w-7xl gap-6 px-5 py-9 sm:px-8 lg:grid-cols-[13rem_minmax(0,1fr)] lg:gap-8">
                    <div>
                        <h2 id="titulo-preguntas" class="text-3xl leading-tight font-extrabold tracking-tight text-[#172554] sm:text-4xl">Preguntas frecuentes</h2>
                        <div aria-hidden="true" class="mt-3 h-0.5 w-11 bg-linear-to-r from-[#8050C7] to-[#C4B5FD]"></div>
                    </div>
                    <div class="grid gap-1.5">
                        @foreach ([
                            '¿Para qué sirve Comunidad Láser?' => 'Para consultar y compartir experiencias documentadas sobre trabajos láser. Podés buscar experiencias aprobadas por título y filtrarlas por material base y tipo de trabajo.',
                            '¿Cómo empiezo a participar?' => 'Creá una cuenta o iniciá sesión si ya tenés una. Con la sesión iniciada podés consultar, buscar y filtrar experiencias aprobadas.',
                            '¿Para qué debo verificar mi correo?' => 'La verificación habilita la publicación de experiencias y el acceso al asistente, sujeto a la disponibilidad del servicio. Podés consultar experiencias aprobadas antes de verificarlo.',
                            '¿Qué significa que una experiencia esté aprobada?' => 'Que pasó la revisión previa requerida para su publicación. Esa revisión no certifica su exactitud técnica ni garantiza resultados.',
                            '¿Qué sucede si rechazan mi experiencia?' => 'Podés consultar el motivo del rechazo, preparar una revisión corregida y volver a enviarla para moderación.',
                            '¿Cómo funciona el asistente?' => 'Está diseñado para relacionar consultas con experiencias aprobadas pertinentes y presentar referencias cuando existe respaldo. Requiere una cuenta con correo electrónico verificado.',
                            '¿Qué sucede si no hay evidencia suficiente?' => 'El asistente debe informar esa limitación. Si ofrece orientación adicional, esta debe diferenciarse del conocimiento documentado por la comunidad. Sus respuestas son orientativas.',
                        ] as $question => $answer)
                            <details class="group rounded-lg border border-[#DDE0EE] bg-[#F5F3FC] open:bg-white">
                                <summary class="flex min-h-11 cursor-pointer list-none items-center gap-3 rounded-lg px-4 py-2 text-sm font-semibold text-[#172554] hover:text-[#3156A3] [&::-webkit-details-marker]:hidden">
                                    <svg aria-hidden="true" class="size-3 shrink-0 text-[#7140BD] group-open:rotate-90" viewBox="0 0 12 12" fill="currentColor">
                                        <path d="M3 1.5 10 6 3 10.5Z" />
                                    </svg>
                                    {{ $question }}
                                </summary>
                                <p class="max-w-prose px-4 pb-3 text-sm leading-relaxed sm:ps-10">{{ $answer }}</p>
                            </details>
                        @endforeach
                    </div>
                </div>
            </section>

            <section id="participar" aria-labelledby="titulo-participar" class="bg-[#F1EFFB] px-5 pb-6 sm:px-8">
                <div class="relative isolate mx-auto flex max-w-[76rem] flex-wrap items-center justify-between gap-5 overflow-hidden rounded-2xl bg-[#172554] bg-linear-to-br from-[#172554] via-[#234796] to-[#542D8D] px-5 py-7 sm:px-9">
                    <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10 bg-linear-to-br from-[#3156A3]/55 to-[#8050C7]/60 [clip-path:polygon(68%_0,100%_0,100%_100%,58%_100%)]"></div>
                    <h2 id="titulo-participar" class="max-w-xl text-3xl leading-tight font-extrabold tracking-tight text-white sm:text-4xl">Tu experiencia también puede aportar conocimiento.</h2>
                    <a href="{{ $accountUrl }}" class="inline-flex min-h-11 items-center justify-center rounded-md bg-white px-5 py-2.5 text-center font-bold text-[#172554] hover:bg-[#F3EDFC] focus-visible:outline-white!">{{ $accountLabel }}</a>
                </div>
            </section>
        </main>

        <footer class="border-t border-[#E3E6F0] bg-white">
            <div class="mx-auto max-w-7xl px-5 pt-8 pb-4 sm:px-8">
                <div class="grid gap-x-8 gap-y-6 sm:grid-cols-2 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)]">
                    <div>
                        <a href="#inicio" class="inline-flex min-h-11 items-center gap-2 font-bold text-[#172554]">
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
                            <h2 class="font-bold text-[#172554]">{{ $group }}</h2>
                            <ul role="list" class="mt-1 text-sm">
                                @foreach ($links as [$label, $url])
                                    <li><a href="{{ $url }}" class="inline-flex min-h-8 items-center py-1 hover:text-[#6838AA] hover:underline">{{ $label }}</a></li>
                                @endforeach
                            </ul>
                        </nav>
                    @endforeach
                    <nav aria-label="Tu cuenta">
                        <h2 class="font-bold text-[#172554]">Tu cuenta</h2>
                        @guest
                            <a href="{{ route('login') }}" class="mt-1 flex min-h-8 w-fit items-center py-1 text-sm hover:text-[#6838AA] hover:underline">Iniciar sesión</a>
                        @endguest
                        <a href="{{ $accountUrl }}" class="mt-2 {{ $primaryAction }}">{{ $accountLabel }}</a>
                    </nav>
                </div>
                <div class="mt-5 flex justify-end border-t border-[#E3E6F0] pt-2">
                    <a href="#inicio" class="inline-flex min-h-8 items-center text-sm font-semibold text-[#3156A3] hover:underline">Volver arriba</a>
                </div>
            </div>
        </footer>
    </div>
</body>
</html>
