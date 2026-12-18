<!DOCTYPE html>
<html lang="es" class="scroll-pt-20 bg-night">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Consultá y compartí experiencias documentadas sobre trabajos láser.">
    <meta name="theme-color" content="#0C1430">
    @include('partials.title', ['pageTitle' => null])
    @include('partials.icons')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-white font-sans text-slate-600 antialiased">
    @php
        $isAuthenticated = auth()->check();
        $accountUrl = $isAuthenticated ? route('dashboard') : route('register');
        $accountLabel = $isAuthenticated ? 'Ir al panel' : 'Crear una cuenta';
        // Botones: sólido sobre fondo oscuro, sólido sobre fondo claro y contorno sobre fondo oscuro.
        $buttonOnDark = 'inline-flex min-h-12 items-center justify-center rounded-full bg-white px-6 py-3 text-center font-semibold text-night transition-colors hover:bg-beam-100';
        $buttonOnLight = 'inline-flex min-h-12 items-center justify-center rounded-full bg-night px-6 py-3 text-center font-semibold text-white transition-colors hover:bg-brand';
        $ghostOnDark = 'inline-flex min-h-12 items-center justify-center rounded-full border border-white/25 px-6 py-3 text-center font-semibold text-white transition-colors hover:border-white/60 hover:bg-white/5';
        $sectionTitle = 'font-display text-[clamp(2.25rem,4.5vw,3.5rem)] leading-[1] font-bold tracking-[-0.025em] text-night [font-stretch:80%]!';
    @endphp

    <div class="[&_a:focus-visible]:outline-2 [&_a:focus-visible]:outline-offset-4 [&_a:focus-visible]:outline-beam [&_button:focus-visible]:outline-2 [&_button:focus-visible]:outline-offset-4 [&_button:focus-visible]:outline-beam [&_summary:focus-visible]:outline-2 [&_summary:focus-visible]:outline-offset-4 [&_summary:focus-visible]:outline-beam">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:left-4 focus:z-[60] focus:bg-white focus:px-4 focus:py-3 focus:text-ink">
            Saltar al contenido principal
        </a>

        <header id="encabezado-publico" class="sticky top-0 z-50 border-b border-white/10 bg-night/95 text-white/75 backdrop-blur-md">
            <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-x-3 gap-y-2 px-5 py-3 sm:px-8 lg:gap-x-6">
                <a href="#inicio" class="inline-flex min-h-11 min-w-0 items-center gap-3 font-semibold text-white">
                    <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="36" height="36" class="size-8 shrink-0 object-contain">
                    <span>Comunidad Láser</span>
                </a>

                <button type="button" hidden aria-label="Abrir menú" aria-expanded="false" aria-controls="navegacion-publica" class="group grid size-11 shrink-0 cursor-pointer place-items-center rounded-full border border-white/20 text-white hover:bg-white/10 lg:hidden">
                    <svg aria-hidden="true" class="size-6 group-aria-expanded:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round">
                        <path d="M4 8h16M4 16h16" />
                    </svg>
                    <svg aria-hidden="true" class="hidden size-6 group-aria-expanded:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round">
                        <path d="m6 6 12 12M18 6 6 18" />
                    </svg>
                </button>

                <div id="navegacion-publica" class="w-full lg:contents">
                    <nav aria-label="Navegación principal" class="w-full max-lg:border-t max-lg:border-white/10 max-lg:pt-2 lg:w-auto">
                        <ul class="flex flex-wrap gap-x-7 text-sm max-lg:flex-col">
                            <li><a href="#plataforma" class="inline-flex min-h-11 items-center transition-colors hover:text-white max-lg:w-full">Plataforma</a></li>
                            <li><a href="#trabajos" class="inline-flex min-h-11 items-center transition-colors hover:text-white max-lg:w-full">Trabajos</a></li>
                            <li><a href="#materiales" class="inline-flex min-h-11 items-center transition-colors hover:text-white max-lg:w-full">Materiales</a></li>
                            <li><a href="#preguntas" class="inline-flex min-h-11 items-center transition-colors hover:text-white max-lg:w-full">Preguntas frecuentes</a></li>
                            <li><a href="{{ route('community.experiences.index') }}" class="inline-flex min-h-11 items-center text-white transition-colors hover:text-beam-300 max-lg:w-full">Explorar experiencias</a></li>
                        </ul>
                    </nav>

                    <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm max-lg:mt-2 max-lg:border-t max-lg:border-white/10 max-lg:py-3">
                        @guest
                            <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center font-semibold text-white transition-colors hover:text-beam-300">Iniciar sesión</a>
                        @endguest
                        <a href="{{ $accountUrl }}" class="inline-flex min-h-10 items-center justify-center rounded-full bg-white px-5 py-2 font-semibold text-night transition-colors hover:bg-beam-100">{{ $accountLabel }}</a>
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
                Portada: el título se graba con un haz láser al cargar y la matriz de prueba potencia ×
                velocidad (la grilla con la que se calibra cualquier material nuevo) se quema celda por celda.
                El texto completo del título queda para lectores de pantalla; las líneas animadas se ocultan.
            --}}
            <section id="inicio" aria-labelledby="titulo-principal" class="relative isolate overflow-hidden bg-night text-white">
                <div aria-hidden="true" class="pointer-events-none absolute -top-40 -left-40 -z-10 size-[40rem] rounded-full bg-brand/25 blur-[120px]"></div>

                <div class="relative mx-auto grid max-w-7xl gap-12 px-5 pt-14 pb-16 sm:px-8 lg:min-h-[calc(100svh-4.25rem)] lg:grid-cols-[minmax(0,1.1fr)_minmax(0,0.9fr)] lg:items-center lg:pt-10 lg:pb-20">
                    <div class="relative z-10">
                        <h1 id="titulo-principal" class="font-display text-[clamp(2.75rem,6.1vw,5.75rem)] leading-[0.92] font-extrabold tracking-[-0.035em] [font-stretch:75%]!">
                            <span class="sr-only">Experiencias que construyen conocimiento.</span>
                            <span aria-hidden="true">
                                @foreach (['Experiencias que', 'construyen', 'conocimiento.'] as $line)
                                    <span class="engrave-line whitespace-nowrap" style="--i: {{ $loop->index }}"><span class="engrave-text">{{ $line }}</span></span>
                                @endforeach
                            </span>
                        </h1>
                        <p class="hero-rise mt-8 max-w-md text-lg leading-relaxed text-white/70">
                            Parámetros reales de corte, grabado y marcado, documentados por la comunidad y revisados antes de publicarse.
                        </p>
                        <div class="hero-rise mt-10 flex flex-wrap items-center gap-3" style="--delay: 2.05s">
                            <a href="{{ $accountUrl }}" class="{{ $buttonOnDark }}">{{ $accountLabel }}</a>
                            <a href="{{ route('community.experiences.index') }}" class="{{ $ghostOnDark }}">Explorar experiencias</a>
                        </div>
                    </div>

                    <div class="relative lg:h-full lg:min-h-[34rem]">
                        <div class="relative overflow-hidden rounded-3xl lg:absolute lg:inset-y-6 lg:-right-[max(2rem,calc((100vw-80rem)/2+2rem))] lg:left-0 lg:rounded-e-none">
                            <img src="{{ asset('images/maquina-laser-comunidad.png') }}" alt="Máquina láser grabando el símbolo de Comunidad Láser sobre madera" width="1536" height="1024" fetchpriority="high" class="hero-rise aspect-3/2 size-full object-cover lg:aspect-auto" style="--delay: 0.1s">
                            <div aria-hidden="true" class="absolute inset-0 bg-gradient-to-r from-night via-night/10 to-transparent max-lg:hidden"></div>
                        </div>

                        @php
                            // Matriz de prueba ilustrativa: más potencia y menos velocidad queman más (tono 0 a 4).
                            $matrixSpeeds = [300, 200, 100, 50];
                            $matrixPowers = [20, 40, 60, 80];
                        @endphp
                        <figure class="hero-rise relative mt-4 w-fit rounded-2xl border border-white/10 bg-night/75 p-5 backdrop-blur-md sm:absolute sm:bottom-4 sm:left-4 sm:mt-0 lg:bottom-0 lg:-left-10" style="--delay: 2s">
                            <div aria-hidden="true" class="grid grid-cols-[auto_repeat(4,1.75rem)] items-center gap-1.5 text-[0.6875rem] text-white/50 tabular-nums sm:grid-cols-[auto_repeat(4,2.125rem)]">
                                <span></span>
                                @foreach ($matrixSpeeds as $speed)
                                    <span class="text-center">{{ $speed }}</span>
                                @endforeach
                                @foreach ($matrixPowers as $power)
                                    <span class="pe-1 text-end">{{ $power }}%</span>
                                    @foreach ($matrixSpeeds as $speed)
                                        <span class="burn-cell aspect-square rounded-[4px] {{ ['bg-burn-0', 'bg-burn-1', 'bg-burn-2', 'bg-burn-3', 'bg-burn-4'][intdiv(($loop->parent->index + $loop->index) * 4 + 3, 6)] }}" style="--d: {{ $loop->parent->index * 4 + $loop->index }}"></span>
                                    @endforeach
                                @endforeach
                            </div>
                            <figcaption class="mt-4 max-w-[13.5rem] text-xs leading-snug text-white/60">
                                <span class="font-semibold text-white">Matriz de prueba en MDF.</span>
                                Potencia en filas, velocidad en mm/s en columnas.
                            </figcaption>
                        </figure>
                    </div>
                </div>
            </section>

            <section id="plataforma" aria-labelledby="titulo-plataforma" class="bg-white">
                <div class="mx-auto max-w-7xl px-5 py-24 sm:px-8 lg:py-36">
                    <div class="reveal grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:items-end">
                        <h2 id="titulo-plataforma" class="{{ $sectionTitle }}">Aprendé con la comunidad</h2>
                        <p class="max-w-md text-lg leading-relaxed lg:justify-self-end">Un espacio donde cada experiencia aporta nuevos conocimientos.</p>
                    </div>
                    <ul role="list" class="mt-16 grid gap-x-10 gap-y-12 md:grid-cols-3">
                        @foreach ([
                            ['Consultá experiencias documentadas', 'Explorá trabajos aprobados y conocé los resultados que comparte la comunidad.', 'M12 6v15m0-15C9 4 6 4 3 5v14c3-1 6-1 9 2 3-3 6-3 9-2V5c-3-1-6-1-9 1Z'],
                            ['Encontrá lo que necesitás', 'Buscá por título y filtrá por material base y tipo de trabajo.', 'M21 21l-4.5-4.5M18 11a7 7 0 1 1-14 0 7 7 0 0 1 14 0Z'],
                            ['Compartí tus experiencias', 'Documentá tus trabajos y aportá lo que aprendiste.', 'm12 3 9 5-9 5-9-5 9-5Zm-9 9 9 5 9-5M3 16l9 5 9-5'],
                        ] as [$title, $description, $icon])
                            <li class="reveal">
                                <div aria-hidden="true" class="draw-rule h-px bg-night/15"></div>
                                <svg aria-hidden="true" class="mt-8 size-7 text-beam" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="{{ $icon }}" />
                                </svg>
                                <h3 class="mt-5 text-xl leading-tight font-semibold text-night">{{ $title }}</h3>
                                <p class="mt-3 max-w-xs leading-relaxed">{{ $description }}</p>
                            </li>
                        @endforeach
                    </ul>
                    <p class="reveal mt-16 flex max-w-2xl items-start gap-3 text-sm leading-relaxed">
                        <svg aria-hidden="true" class="mt-0.5 size-5 shrink-0 text-beam" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 6 9 17l-5-5" />
                        </svg>
                        <span><strong class="font-semibold text-night">Revisión antes de publicar.</strong> Las experiencias se revisan antes de publicarse. Su aprobación no implica una certificación técnica ni garantiza resultados.</span>
                    </p>
                </div>
            </section>

            <section id="como-funciona" aria-labelledby="titulo-recorrido" class="bg-paper">
                <div class="mx-auto max-w-7xl px-5 py-24 sm:px-8 lg:py-36">
                    <div class="reveal grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:items-end">
                        <h2 id="titulo-recorrido" class="{{ $sectionTitle }}">Cómo funciona</h2>
                        <p class="max-w-md text-lg leading-relaxed lg:justify-self-end">Tres pasos para formar parte de Comunidad Láser.</p>
                    </div>
                    <ol role="list" class="mt-16 grid gap-y-12 md:grid-cols-3">
                        @foreach ([
                            ['Registrate', 'Creá una cuenta e iniciá sesión.'],
                            ['Explorá', 'Con la sesión iniciada podés consultar, buscar y filtrar experiencias aprobadas antes de verificar tu correo.'],
                            ['Participá', 'Verificá tu correo electrónico para publicar experiencias y acceder al asistente, sujeto a la disponibilidad del servicio.'],
                        ] as [$title, $description])
                            <li class="reveal relative md:pe-10">
                                <div class="flex items-center gap-4">
                                    <span class="font-display text-6xl leading-none font-extrabold text-beam tabular-nums [font-stretch:75%]!">{{ $loop->iteration }}</span>
                                    <div aria-hidden="true" class="draw-rule h-px flex-1 bg-gradient-to-r from-beam/60 to-transparent"></div>
                                </div>
                                <h3 class="mt-6 text-xl leading-tight font-semibold text-night">{{ $title }}</h3>
                                <p class="mt-3 max-w-xs leading-relaxed">{{ $description }}</p>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </section>

            <section id="asistente" aria-labelledby="titulo-asistente" class="relative isolate overflow-hidden bg-night text-white/70">
                @php
                    $needsEmailVerification = $isAuthenticated && ! auth()->user()->hasVerifiedEmail();
                    $assistantCtaUrl = $needsEmailVerification ? route('verification.notice') : $accountUrl;
                    $assistantCtaLabel = $needsEmailVerification ? 'Verificá tu correo electrónico' : ($isAuthenticated ? $accountLabel : 'Creá una cuenta para acceder');
                @endphp
                <div aria-hidden="true" class="pointer-events-none absolute right-0 bottom-0 -z-10 size-[36rem] translate-x-1/3 translate-y-1/3 rounded-full bg-beam/30 blur-[140px]"></div>

                <div class="mx-auto grid max-w-7xl gap-16 px-5 py-24 sm:px-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:items-center lg:py-36">
                    <div class="reveal min-w-0">
                        <h2 id="titulo-asistente" class="font-display text-[clamp(2.25rem,4.5vw,3.5rem)] leading-[1] font-bold tracking-[-0.025em] text-white [font-stretch:80%]!">La comunidad comparte. La IA te guía.</h2>
                        <p class="mt-6 text-lg font-semibold text-white">Conocimiento conectado a tus consultas.</p>
                        <p class="mt-3 max-w-md leading-relaxed">Conocé nuestro asistente inteligente, diseñado para relacionar tus consultas con experiencias aprobadas y pertinentes de la comunidad.</p>
                        <a href="{{ $assistantCtaUrl }}" class="mt-10 {{ $buttonOnDark }}">{{ $assistantCtaLabel }}</a>

                        <dl class="mt-14 grid gap-6 border-t border-white/10 pt-8 text-sm sm:grid-cols-2">
                            <div>
                                <dt class="flex items-center gap-2 font-semibold text-white"><span aria-hidden="true" class="size-2 rounded-full bg-emerald-400"></span>Evidencia disponible</dt>
                                <dd class="mt-2 leading-relaxed">Respuesta con referencias a experiencias aprobadas y pertinentes de la comunidad.</dd>
                            </div>
                            <div>
                                <dt class="flex items-center gap-2 font-semibold text-white"><span aria-hidden="true" class="size-2 rounded-full bg-amber-300"></span>Evidencia insuficiente</dt>
                                <dd class="mt-2 leading-relaxed">Aviso de limitación cuando la evidencia disponible no resulta suficiente para respaldar una respuesta.</dd>
                            </div>
                        </dl>
                    </div>

                    {{-- Conversación de ejemplo: muestra cómo responde el asistente, con la experiencia que lo respalda. --}}
                    <figure class="reveal min-w-0">
                        <div class="rounded-3xl border border-white/10 bg-white/[0.04] p-5 shadow-[0_40px_120px_-40px_rgb(128_80_199/0.6)] backdrop-blur sm:p-7">
                            <div class="ms-auto w-fit max-w-[85%] rounded-2xl rounded-br-md bg-white px-4 py-3 text-sm leading-relaxed text-night">
                                ¿Con qué parámetros corto MDF de 3 mm en un láser de CO₂ de 60 W?
                            </div>
                            <div class="mt-5 flex items-start gap-3">
                                <span aria-hidden="true" class="mt-1 grid size-8 shrink-0 place-items-center rounded-full bg-gradient-to-br from-brand to-beam">
                                    <svg class="size-4 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3c.7 4.2 2.1 5.6 6.3 6.3-4.2.7-5.6 2.1-6.3 6.3-.7-4.2-2.1-5.6-6.3-6.3C9.9 8.6 11.3 7.2 12 3Z" /></svg>
                                </span>
                                <div class="min-w-0 rounded-2xl rounded-tl-md border border-white/10 bg-night-800 px-4 py-3 text-sm leading-relaxed text-white/80">
                                    <p>Dos experiencias aprobadas cortaron en una pasada con <strong class="font-semibold text-white">65 % de potencia a 15 mm/s</strong>, con asistencia de aire.</p>
                                    <ul role="list" class="mt-3 grid gap-2">
                                        @foreach (['Corte de cajas en MDF 3 mm', 'Llaveros calados en MDF'] as $reference)
                                            <li class="flex items-center gap-2 rounded-lg border border-white/10 px-3 py-2 text-xs text-white/70">
                                                <svg aria-hidden="true" class="size-4 shrink-0 text-beam-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 6v15m0-15C9 4 6 4 3 5v14c3-1 6-1 9 2 3-3 6-3 9-2V5c-3-1-6-1-9 1Z" /></svg>
                                                {{ $reference }}
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                        </div>
                        <figcaption class="mt-4 text-xs leading-relaxed text-white/50">Conversación de ejemplo. Las respuestas tienen carácter orientativo y no constituyen una certificación técnica ni una garantía de resultados.</figcaption>
                    </figure>
                </div>

                <div class="mx-auto max-w-7xl px-5 pb-20 sm:px-8">
                    <ul role="list" class="grid gap-6 border-t border-white/10 pt-8 text-sm md:grid-cols-3">
                        @foreach ([
                            ['Conocimiento colectivo', 'Aportes documentados por la comunidad.'],
                            ['Experiencias aprobadas', 'Experiencias revisadas antes de su publicación.'],
                            ['Consultas inteligentes', 'Respuestas con referencias cuando existe evidencia pertinente.'],
                        ] as [$title, $description])
                            <li>
                                <h3 class="font-semibold text-white">{{ $title }}</h3>
                                <p class="mt-1 leading-relaxed">{{ $description }}</p>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-8 max-w-3xl text-xs leading-relaxed text-white/50">
                        Cuando se encuentre habilitada la orientación adicional, esta se diferenciará claramente del conocimiento aportado por la comunidad. El acceso al asistente requiere una cuenta con correo electrónico verificado y está sujeto a la disponibilidad del servicio.
                    </p>
                </div>
            </section>

            <section id="trabajos" aria-labelledby="titulo-trabajos" class="bg-white">
                <div class="mx-auto max-w-7xl px-5 py-24 sm:px-8 lg:py-36">
                    <div class="reveal grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:items-end">
                        <h2 id="titulo-trabajos" class="{{ $sectionTitle }}">Trabajos que inspiran</h2>
                        <p class="max-w-md text-lg leading-relaxed lg:justify-self-end">Descubrí la diversidad de resultados que representan las tecnologías láser.</p>
                    </div>
                    <div class="mt-16 grid gap-x-6 gap-y-10 sm:grid-cols-2">
                        @foreach ([
                            ['Grabado', 'grabado', 'Tabla de picar de madera clara con un paisaje de montañas, lago y pinos grabado con láser', 960, 720],
                            ['Marcado', 'marcado', 'Mate de cuero con la virola de metal marcada con láser con el nombre Sofía', 960, 720],
                            ['Corte', 'corte', 'Reloj de pared de madera calado con láser con un diseño de ramas y hojas', 960, 720],
                            ['Corte y grabado', 'corte-y-grabado', 'Posavasos hexagonal de MDF con una mandala grabada y dos llaveros cortados con iniciales grabadas', 960, 720],
                        ] as [$label, $image, $description, $width, $height])
                            <figure class="reveal group min-w-0">
                                <div class="overflow-hidden rounded-3xl bg-paper">
                                    <img src="{{ asset('images/landing/trabajos/'.$image.'.webp') }}" alt="{{ $description }}" width="{{ $width }}" height="{{ $height }}" loading="lazy" decoding="async" class="aspect-4/3 w-full object-cover transition-transform duration-700 ease-[cubic-bezier(0.16,1,0.3,1)] group-hover:scale-[1.04] motion-reduce:transition-none">
                                </div>
                                <figcaption class="mt-4 text-lg font-semibold text-night">{{ $label }}</figcaption>
                            </figure>
                        @endforeach
                    </div>
                    <p class="mt-10 max-w-prose text-sm leading-relaxed text-slate-500">Imágenes ilustrativas generadas con inteligencia artificial que representan trabajos realizados mediante tecnologías láser. No corresponden a experiencias registradas en Comunidad Láser.</p>
                </div>
            </section>

            <section id="materiales" aria-labelledby="titulo-materiales" class="overflow-hidden bg-paper">
                <div class="mx-auto max-w-7xl px-5 pt-24 sm:px-8 lg:pt-36">
                    <div class="reveal grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:items-end">
                        <h2 id="titulo-materiales" class="{{ $sectionTitle }}">Diversidad de materiales</h2>
                        <p class="max-w-md text-lg leading-relaxed lg:justify-self-end">Conocé los trece materiales base contemplados en nuestro catálogo.</p>
                    </div>
                </div>

                @php
                    $materials = [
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
                    ];
                @endphp

                {{-- Cinta continua: la segunda copia es decorativa y se oculta a lectores de pantalla. --}}
                <div id="cinta-materiales" class="marquee-host relative mt-16 [mask-image:linear-gradient(to_right,transparent,black_6%,black_94%,transparent)] max-sm:[mask-image:none]">
                    <div class="marquee">
                        @foreach ([false, true] as $isCopy)
                            <ul role="list" @if ($isCopy) aria-hidden="true" @endif @class(['flex shrink-0 gap-5 pe-5 max-sm:flex-wrap max-sm:px-5', 'marquee-copy max-sm:hidden' => $isCopy])>
                                @foreach ($materials as [$label, $image, $description])
                                    <li class="w-44 shrink-0 sm:w-52">
                                        <figure>
                                            <img src="{{ asset('images/landing/materiales/'.$image.'.webp') }}" alt="{{ $isCopy ? '' : $description }}" width="640" height="480" decoding="async" class="aspect-4/3 w-full rounded-2xl bg-white object-cover">
                                            <figcaption class="mt-3 text-sm font-semibold text-night">{{ $label }}</figcaption>
                                        </figure>
                                    </li>
                                @endforeach
                            </ul>
                        @endforeach
                    </div>
                </div>

                <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-5 pt-10 pb-24 sm:px-8 lg:pb-36">
                    <p class="max-w-xl text-sm leading-relaxed">La inclusión de un material no implica compatibilidad universal con todas las tecnologías láser.</p>
                    <button type="button" aria-controls="cinta-materiales" aria-pressed="false" class="marquee-control inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-full border border-night/15 px-4 text-sm font-semibold text-night transition-colors hover:border-night/40 max-sm:hidden">
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="currentColor"><path d="M5 3h2v10H5zM9 3h2v10H9z" /></svg>
                        <span>Pausar la cinta</span>
                    </button>
                </div>
                <script>
                    (() => {
                        const host = document.getElementById('cinta-materiales');
                        const button = document.querySelector('[aria-controls="cinta-materiales"]');
                        const label = button.querySelector('span');

                        button.addEventListener('click', () => {
                            const paused = button.getAttribute('aria-pressed') !== 'true';
                            button.setAttribute('aria-pressed', String(paused));
                            host.toggleAttribute('data-paused', paused);
                            label.textContent = paused ? 'Reanudar la cinta' : 'Pausar la cinta';
                        });
                    })();
                </script>
            </section>

            <section id="equipo" aria-labelledby="titulo-equipo" class="bg-white">
                <div class="mx-auto max-w-7xl px-5 py-24 sm:px-8 lg:py-36">
                    <div class="reveal grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:items-end">
                        <h2 id="titulo-equipo" class="{{ $sectionTitle }}">Quiénes somos</h2>
                        <div class="max-w-md lg:justify-self-end">
                            <p class="text-lg font-semibold text-night">Las personas detrás del proyecto</p>
                            <p class="mt-2 leading-relaxed">Comunidad Láser nace como un proyecto de estudiantes de la Tecnicatura Universitaria en Programación.</p>
                        </div>
                    </div>
                    <ul role="list" class="mt-16 grid gap-10 sm:grid-cols-3">
                        @foreach ([
                            ['MLR', 'Maria Laura Riveros', 'Desarrollo backend'],
                            ['AQ', 'Alejandro Quiroga', 'Desarrollo frontend'],
                            ['FN', 'Fernando Nieva', 'Inteligencia Artificial'],
                        ] as [$initials, $name, $role])
                            <li class="reveal flex items-center gap-5">
                                @php($teamPhoto = 'images/equipo/'.\Illuminate\Support\Str::slug($name).'.webp')
                                @if (file_exists(public_path($teamPhoto)))
                                    <img src="{{ asset($teamPhoto) }}" alt="" width="128" height="128" loading="lazy" decoding="async" class="size-20 shrink-0 rounded-full object-cover grayscale transition duration-500 hover:grayscale-0 motion-reduce:transition-none">
                                @else
                                    <span aria-hidden="true" class="grid size-20 shrink-0 place-items-center rounded-full bg-night text-xl font-bold text-white">{{ $initials }}</span>
                                @endif
                                <div>
                                    <h3 class="text-lg leading-tight font-semibold text-night">{{ $name }}</h3>
                                    <p class="mt-1 text-sm">{{ $role }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>

            <section id="preguntas" aria-labelledby="titulo-preguntas" class="bg-paper">
                <div class="mx-auto grid max-w-7xl gap-10 px-5 py-24 sm:px-8 lg:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)] lg:gap-16 lg:py-36">
                    <h2 id="titulo-preguntas" class="reveal {{ $sectionTitle }}">Preguntas frecuentes</h2>
                    <div class="reveal border-t border-night/10">
                        @foreach ([
                            '¿Para qué sirve Comunidad Láser?' => 'Para consultar y compartir experiencias documentadas sobre trabajos láser. Podés buscar experiencias aprobadas por título y filtrarlas por material base y tipo de trabajo.',
                            '¿Cómo empiezo a participar?' => 'Creá una cuenta o iniciá sesión si ya tenés una. Con la sesión iniciada podés consultar, buscar y filtrar experiencias aprobadas.',
                            '¿Para qué debo verificar mi correo?' => 'La verificación habilita la publicación de experiencias y el acceso al asistente, sujeto a la disponibilidad del servicio. Podés consultar experiencias aprobadas antes de verificarlo.',
                            '¿Qué significa que una experiencia esté aprobada?' => 'Que pasó la revisión previa requerida para su publicación. Esa revisión no certifica su exactitud técnica ni garantiza resultados.',
                            '¿Qué sucede si rechazan mi experiencia?' => 'Podés consultar el motivo del rechazo, preparar una revisión corregida y volver a enviarla para moderación.',
                            '¿Cómo funciona el asistente?' => 'Está diseñado para relacionar consultas con experiencias aprobadas pertinentes y presentar referencias cuando existe respaldo. Requiere una cuenta con correo electrónico verificado.',
                            '¿Qué sucede si no hay evidencia suficiente?' => 'El asistente debe informar esa limitación. Si ofrece orientación adicional, esta debe diferenciarse del conocimiento documentado por la comunidad. Sus respuestas son orientativas.',
                        ] as $question => $answer)
                            <details class="faq group border-b border-night/10">
                                <summary class="flex min-h-16 cursor-pointer list-none items-center justify-between gap-6 py-4 text-lg font-semibold text-night transition-colors hover:text-brand [&::-webkit-details-marker]:hidden">
                                    {{ $question }}
                                    <span aria-hidden="true" class="grid size-9 shrink-0 place-items-center rounded-full border border-night/15 transition-[transform,background-color,color] duration-300 group-open:rotate-45 group-open:bg-night group-open:text-white motion-reduce:transition-none">
                                        <svg class="size-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"><path d="M8 2v12M2 8h12" /></svg>
                                    </span>
                                </summary>
                                <p class="max-w-prose pe-14 pb-6 leading-relaxed">{{ $answer }}</p>
                            </details>
                        @endforeach
                    </div>
                </div>
            </section>

            <section id="participar" aria-labelledby="titulo-participar" class="relative isolate overflow-hidden bg-night">
                <div aria-hidden="true" class="pointer-events-none absolute top-1/2 left-1/2 -z-10 h-64 w-[48rem] -translate-1/2 rounded-full bg-beam/25 blur-[120px]"></div>
                <div aria-hidden="true" class="beam-rule"></div>
                <div class="mx-auto flex max-w-7xl flex-col items-start gap-10 px-5 py-24 sm:px-8 lg:py-32">
                    <h2 id="titulo-participar" class="reveal max-w-4xl font-display text-[clamp(2.5rem,6vw,5rem)] leading-[0.95] font-extrabold tracking-[-0.035em] text-white [font-stretch:75%]!">Tu experiencia también puede aportar conocimiento.</h2>
                    <a href="{{ $accountUrl }}" class="{{ $buttonOnDark }}">{{ $accountLabel }}</a>
                </div>
            </section>
        </main>

        <footer class="bg-night text-sm text-white/60">
            <div class="mx-auto max-w-7xl border-t border-white/10 px-5 pt-14 pb-8 sm:px-8">
                <div class="grid gap-x-8 gap-y-10 sm:grid-cols-2 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)]">
                    <div>
                        <a href="#inicio" class="inline-flex min-h-11 items-center gap-2 font-semibold text-white">
                            <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="36" height="36" class="size-8 shrink-0 object-contain">
                            <span>Comunidad Láser</span>
                        </a>
                        <p class="mt-3 max-w-xs leading-relaxed">Conocimiento colaborativo, experiencias documentadas e Inteligencia Artificial.</p>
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
                            <h2 class="font-semibold text-white">{{ $group }}</h2>
                            <ul role="list" class="mt-3">
                                @foreach ($links as [$label, $url])
                                    <li><a href="{{ $url }}" class="inline-flex min-h-8 items-center py-1 transition-colors hover:text-white">{{ $label }}</a></li>
                                @endforeach
                            </ul>
                        </nav>
                    @endforeach
                    <nav aria-label="Tu cuenta">
                        <h2 class="font-semibold text-white">Tu cuenta</h2>
                        @guest
                            <a href="{{ route('login') }}" class="mt-3 flex min-h-8 w-fit items-center py-1 transition-colors hover:text-white">Iniciar sesión</a>
                        @endguest
                        <a href="{{ $accountUrl }}" class="mt-3 inline-flex min-h-10 items-center justify-center rounded-full bg-white px-5 py-2 font-semibold text-night transition-colors hover:bg-beam-100">{{ $accountLabel }}</a>
                    </nav>
                </div>
                <div class="mt-12 flex justify-end border-t border-white/10 pt-4">
                    <a href="#inicio" class="inline-flex min-h-8 items-center font-semibold text-white transition-colors hover:text-beam-300">Volver arriba</a>
                </div>
            </div>
        </footer>
    </div>
</body>
</html>
