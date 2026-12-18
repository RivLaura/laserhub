<!DOCTYPE html>
<html lang="es" class="scroll-pt-20">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Parámetros de corte, grabado y marcado láser probados por la comunidad: máquina, material, ajustes y foto del resultado.">
    <meta name="theme-color" content="#FFFFFF">
    @include('partials.title', ['pageTitle' => null])
    @include('partials.icons')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

@php
    $isAuthenticated = auth()->check();
    $accountUrl = $isAuthenticated ? route('dashboard') : route('register');
    $accountLabel = $isAuthenticated ? 'Ir al panel' : 'Crear una cuenta';
    $catalogUrl = route('community.experiences.index');

    // Botones: tinta sólida, contorno y versión clara sobre el visor oscuro.
    $buttonPrimary = 'inline-flex min-h-12 items-center justify-center rounded-[var(--radius-control)] bg-ink px-6 py-3 text-center font-semibold text-white transition-colors hover:bg-brand';
    $buttonSecondary = 'inline-flex min-h-12 items-center justify-center rounded-[var(--radius-control)] border border-ink/15 bg-white px-6 py-3 text-center font-semibold text-ink transition-colors hover:border-ink/40';
    $sectionTitle = 'font-display text-[clamp(2rem,4.2vw,3.25rem)] leading-[1.02] font-semibold text-ink';
    $lead = 'text-lg leading-relaxed text-muted';

    // Los materiales enlazan al catálogo ya filtrado. Si la base no responde, la portada sigue en pie.
    try {
        $materialIds = \App\Models\Material::query()->active()->pluck('id', 'name');
        $publishedCount = app(\App\Actions\Experiences\ListApprovedExperiences::class)->execute()->count();
    } catch (\Throwable) {
        $materialIds = collect();
        $publishedCount = 0;
    }
    $materialUrl = fn (string $name): string => $materialIds->has($name)
        ? $catalogUrl.'?material_id='.$materialIds->get($name)
        : $catalogUrl;

    // Experiencias de ejemplo para el visor. Son ilustrativas: así se leen los parámetros de una ficha.
    $samples = [
        ['MDF', 'mdf', 'Corte de MDF de 3 mm', 'CO₂ de 60 W', 'Corte', ['Potencia' => ['65', '%'], 'Velocidad' => ['15', 'mm/s'], 'Pasadas' => ['1', ''], 'Aire' => ['Sí', '']], 'Aire al máximo y foco sobre la superficie de la placa.'],
        ['Acrílico', 'acrilico', 'Corte de acrílico cristal de 3 mm', 'CO₂ de 60 W', 'Corte', ['Potencia' => ['70', '%'], 'Velocidad' => ['10', 'mm/s'], 'Pasadas' => ['1', ''], 'Aire' => ['Bajo', '']], 'Aire bajo para que el canto quede pulido y transparente.'],
        ['Cuero', 'cuero', 'Grabado de cuero curtido vegetal', 'Diodo de 10 W', 'Grabado', ['Potencia' => ['35', '%'], 'Velocidad' => ['80', 'mm/s'], 'Pasadas' => ['1', ''], 'Aire' => ['Sí', '']], 'Enmascarar con cinta de papel evita las marcas de humo.'],
        ['Metal', 'metal', 'Marcado de acero inoxidable', 'Fibra de 30 W', 'Marcado', ['Potencia' => ['80', '%'], 'Velocidad' => ['800', 'mm/s'], 'Pasadas' => ['2', ''], 'Aire' => ['No', '']], 'Frecuencia de 30 kHz e intervalo de líneas de 0,03 mm.'],
    ];
    [$firstName, $firstImage, $firstTitle, $firstMachine, $firstWork, $firstParams, $firstNote] = $samples[0];
    $visorSamples = array_map(fn (array $sample): array => [
        'name' => $sample[0],
        'image' => asset('images/landing/materiales/'.$sample[1].'.webp'),
        'title' => $sample[2],
        'machine' => $sample[3],
        'work' => $sample[4],
        'params' => array_values($sample[5]),
        'url' => $materialUrl($sample[0]),
        'note' => $sample[6],
    ], $samples);
@endphp

<body class="bg-white font-sans text-ink antialiased">
    <div class="[&_a:focus-visible]:outline-2 [&_a:focus-visible]:outline-offset-4 [&_a:focus-visible]:outline-beam [&_button:focus-visible]:outline-2 [&_button:focus-visible]:outline-offset-4 [&_button:focus-visible]:outline-beam [&_summary:focus-visible]:outline-2 [&_summary:focus-visible]:outline-offset-4 [&_summary:focus-visible]:outline-beam">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:left-4 focus:z-[60] focus:bg-white focus:px-4 focus:py-3 focus:text-ink">
            Saltar al contenido principal
        </a>

        <header id="encabezado-publico" class="sticky top-0 z-50 border-b border-rule bg-white/90 backdrop-blur-md">
            <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-x-3 gap-y-2 px-5 py-2.5 sm:px-8 lg:gap-x-8">
                <a href="#inicio" class="inline-flex min-h-11 min-w-0 items-center gap-2.5 font-display text-lg font-semibold">
                    <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="36" height="36" class="size-8 shrink-0 object-contain">
                    <span>Comunidad Láser</span>
                </a>

                <button type="button" hidden aria-label="Abrir menú" aria-expanded="false" aria-controls="navegacion-publica" class="group grid size-11 shrink-0 cursor-pointer place-items-center rounded-[var(--radius-control)] border border-rule text-ink hover:bg-paper lg:hidden">
                    <svg aria-hidden="true" class="size-6 group-aria-expanded:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round">
                        <path d="M4 8h16M4 16h16" />
                    </svg>
                    <svg aria-hidden="true" class="hidden size-6 group-aria-expanded:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round">
                        <path d="m6 6 12 12M18 6 6 18" />
                    </svg>
                </button>

                <div id="navegacion-publica" class="w-full lg:flex lg:w-auto lg:flex-1 lg:items-center lg:justify-between lg:gap-8">
                    <nav aria-label="Navegación principal" class="w-full max-lg:border-t max-lg:border-rule max-lg:pt-2 lg:w-auto">
                        <ul class="flex flex-wrap gap-x-7 text-sm text-muted max-lg:flex-col">
                            <li><a href="{{ $catalogUrl }}" class="inline-flex min-h-11 items-center font-semibold text-ink transition-colors hover:text-brand max-lg:w-full">Catálogo</a></li>
                            <li><a href="#ficha" class="inline-flex min-h-11 items-center transition-colors hover:text-ink max-lg:w-full">Qué trae cada ficha</a></li>
                            <li><a href="#como-funciona" class="inline-flex min-h-11 items-center transition-colors hover:text-ink max-lg:w-full">Cómo funciona</a></li>
                            <li><a href="#asistente" class="inline-flex min-h-11 items-center transition-colors hover:text-ink max-lg:w-full">Asistente</a></li>
                            <li><a href="#materiales" class="inline-flex min-h-11 items-center transition-colors hover:text-ink max-lg:w-full">Materiales</a></li>
                            <li><a href="#preguntas" class="inline-flex min-h-11 items-center transition-colors hover:text-ink max-lg:w-full">Preguntas</a></li>
                        </ul>
                    </nav>

                    <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm max-lg:mt-2 max-lg:border-t max-lg:border-rule max-lg:py-3">
                        @guest
                            <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center font-semibold text-ink transition-colors hover:text-brand">Iniciar sesión</a>
                        @endguest
                        <a href="{{ $accountUrl }}" class="inline-flex min-h-10 items-center justify-center rounded-[var(--radius-control)] bg-ink px-4 py-2 font-semibold text-white transition-colors hover:bg-brand">{{ $accountLabel }}</a>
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
                Portada: el título dice el problema que resuelve el producto y el visor lo demuestra.
                Elegís un material y el visor muestra cómo se lee una experiencia: máquina, tipo de trabajo
                y parámetros. Es el único elemento con movimiento propio de la página.
            --}}
            <section id="inicio" aria-labelledby="titulo-principal" class="relative overflow-hidden bg-paper">
                <div aria-hidden="true" class="beam-line beam-line-ignite"></div>

                <div class="mx-auto grid max-w-7xl gap-12 px-5 pt-14 pb-20 sm:px-8 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)] lg:items-center lg:gap-14 lg:pt-20 lg:pb-28">
                    <div>
                        <h1 id="titulo-principal" class="font-display text-[clamp(2.75rem,5.6vw,5.25rem)] leading-[0.98] font-semibold tracking-[-0.035em] text-ink">
                            Dejá de quemar material en pruebas.
                        </h1>
                        <p class="mt-7 max-w-[34rem] text-lg leading-relaxed text-muted sm:text-xl">
                            Buscá parámetros de corte, grabado y marcado que otros talleres ya probaron, con su máquina, su material y la foto del resultado.
                        </p>
                        <div class="mt-10 flex flex-wrap items-center gap-3">
                            <a href="{{ $catalogUrl }}" class="{{ $buttonPrimary }}">Buscar parámetros</a>
                            <a href="{{ $accountUrl }}" class="{{ $buttonSecondary }}">{{ $accountLabel }}</a>
                        </div>
                        @if ($publishedCount > 0)
                            <p class="mt-6 text-sm text-muted tabular-nums">
                                {{ $publishedCount === 1 ? 'Ya hay 1 experiencia publicada' : 'Ya hay '.number_format($publishedCount, 0, ',', '.').' experiencias publicadas' }} y no hace falta una cuenta para consultarlas.
                            </p>
                        @else
                            <p class="mt-6 text-sm text-muted">No hace falta una cuenta para consultar el catálogo.</p>
                        @endif
                    </div>

                    <figure class="min-w-0">
                        <div id="visor" class="visor overflow-hidden rounded-[var(--radius-panel)] bg-night text-white shadow-[0_40px_80px_-40px_rgb(13_23_51/0.55)]">
                            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/10 px-5 py-4 sm:px-6">
                                <p id="visor-titulo" class="text-sm text-white/60">Elegí un material</p>
                                <div role="group" aria-labelledby="visor-titulo" data-visor-chips hidden class="flex flex-wrap gap-1.5">
                                    @foreach ($samples as [$name])
                                        <button type="button" data-sample="{{ $loop->index }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" class="min-h-9 cursor-pointer rounded-full border border-white/15 px-3.5 text-sm font-semibold text-white/75 transition-colors hover:border-white/40 hover:text-white aria-pressed:border-white aria-pressed:bg-white aria-pressed:text-night">
                                            {{ $name }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>

                            <div class="grid gap-5 p-5 sm:grid-cols-[9.5rem_minmax(0,1fr)] sm:p-6">
                                <div class="relative overflow-hidden rounded-[var(--radius-control)] bg-night-800">
                                    <img data-visor="image" src="{{ asset('images/landing/materiales/'.$firstImage.'.webp') }}" alt="" width="640" height="480" class="aspect-[16/9] w-full object-cover sm:aspect-square">
                                    <span aria-hidden="true" class="visor-spot"></span>
                                </div>
                                <div class="min-w-0" aria-live="polite">
                                    <p class="text-sm text-beam-300"><span data-visor="work" class="visor-value">{{ $firstWork }}</span></p>
                                    <p class="mt-1 font-display text-2xl leading-tight font-semibold"><span data-visor="title" class="visor-value">{{ $firstTitle }}</span></p>
                                    <p class="mt-2 text-sm text-white/60">Máquina: <span data-visor="machine" class="visor-value text-white/85">{{ $firstMachine }}</span></p>
                                    <p class="mt-4 border-t border-white/10 pt-4 text-sm leading-relaxed text-white/75"><span data-visor="note" class="visor-value">{{ $firstNote }}</span></p>
                                </div>
                            </div>

                            <dl class="grid grid-cols-2 border-t border-white/10 sm:grid-cols-4">
                                @foreach ($firstParams as $label => [$value, $unit])
                                    <div @class(['px-5 py-5 sm:px-6', 'border-s border-white/10' => $loop->index % 2 === 1, 'sm:border-s sm:border-white/10' => $loop->index === 2, 'max-sm:border-t max-sm:border-white/10' => $loop->index >= 2])>
                                        <dt class="text-sm text-white/55">{{ $label }}</dt>
                                        <dd class="mt-1 font-display text-[clamp(1.75rem,2.6vw,2.25rem)] leading-none font-medium whitespace-nowrap tabular-nums">
                                            <span data-visor="param-{{ $loop->index }}" class="visor-value">{{ $value }}</span><span data-visor="unit-{{ $loop->index }}" class="ms-1 text-sm text-white/55">{{ $unit }}</span>
                                        </dd>
                                    </div>
                                @endforeach
                            </dl>

                            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-white/10 px-5 py-4 sm:px-6">
                                <a data-visor="link" href="{{ $materialUrl($firstName) }}" class="inline-flex min-h-11 items-center font-semibold text-white underline decoration-white/30 underline-offset-4 transition-colors hover:decoration-white">
                                    Ver experiencias en <span data-visor="link-name" class="ms-1">{{ $firstName }}</span>
                                </a>
                            </div>
                        </div>
                        <figcaption class="mt-3 text-xs leading-relaxed text-muted">Valores de ejemplo. Cada experiencia publicada indica su máquina, su material y sus propios parámetros.</figcaption>
                    </figure>
                </div>

                <script>
                    (() => {
                        const samples = @json($visorSamples);
                        const visor = document.getElementById('visor');
                        const chips = visor.querySelector('[data-visor-chips]');
                        const part = (name) => visor.querySelector(`[data-visor="${name}"]`);

                        const show = (index) => {
                            const sample = samples[index];
                            part('image').src = sample.image;
                            part('work').textContent = sample.work;
                            part('title').textContent = sample.title;
                            part('machine').textContent = sample.machine;
                            part('note').textContent = sample.note;
                            sample.params.forEach(([value, unit], i) => {
                                part(`param-${i}`).textContent = value;
                                part(`unit-${i}`).textContent = unit;
                            });
                            part('link').href = sample.url;
                            part('link-name').textContent = sample.name;

                            chips.querySelectorAll('button').forEach((chip) => {
                                chip.setAttribute('aria-pressed', String(Number(chip.dataset.sample) === index));
                            });

                            visor.removeAttribute('data-changing');
                            void visor.offsetWidth;
                            visor.setAttribute('data-changing', '');
                        };

                        chips.addEventListener('click', (event) => {
                            const chip = event.target.closest('button[data-sample]');
                            if (chip) {
                                show(Number(chip.dataset.sample));
                            }
                        });
                        visor.addEventListener('animationend', (event) => {
                            if (event.target.classList.contains('visor-spot')) {
                                visor.removeAttribute('data-changing');
                            }
                        });

                        chips.hidden = false;
                    })();
                </script>
            </section>

            {{-- La ficha: lo que trae cada experiencia, presentado como una hoja de especificaciones. --}}
            <section id="ficha" aria-labelledby="titulo-ficha" class="bg-white">
                <div class="mx-auto grid max-w-7xl gap-14 px-5 py-24 sm:px-8 lg:grid-cols-[minmax(0,0.85fr)_minmax(0,1.15fr)] lg:gap-20 lg:py-32">
                    <div class="lg:sticky lg:top-28 lg:self-start">
                        <h2 id="titulo-ficha" class="{{ $sectionTitle }}">Todo lo que necesitás para repetir un trabajo</h2>
                        <p class="mt-6 max-w-md {{ $lead }}">Cada experiencia documenta un trabajo real de principio a fin. Si tu máquina se parece, tenés un punto de partida en lugar de una prueba a ciegas.</p>
                        <p class="mt-8 max-w-md border-s-2 border-beam ps-4 text-sm leading-relaxed text-muted">
                            <strong class="font-semibold text-ink">Revisión antes de publicar.</strong> Las experiencias se revisan antes de publicarse. Su aprobación no implica una certificación técnica ni garantiza resultados.
                        </p>
                    </div>

                    <dl class="divide-y divide-rule border-y border-rule">
                        @foreach ([
                            ['Máquina y tecnología', 'Fabricante, modelo, tipo de láser (CO₂, diodo o fibra), potencia nominal y software con el que se trabajó.', 'Láser CO₂ de 60 W con LightBurn'],
                            ['Material', 'Material base, espesor y terminación, para saber si tu placa se comporta igual.', 'MDF de 3 mm'],
                            ['Parámetros', 'Potencia, velocidad, pasadas, intervalo de líneas y frecuencia, en unidades comparables entre experiencias.', '65 % a 15 mm/s, una pasada'],
                            ['Relleno', 'Ángulo, separación y orden de las líneas de grabado cuando el trabajo lo usa.', '0,08 mm a 45°'],
                            ['Fotos del resultado', 'Cómo quedó la pieza, para comparar quemado, profundidad y bordes.', 'Varias fotos por experiencia'],
                            ['Versiones', 'Cada ajuste queda guardado. Si alguien mejora sus parámetros, se ve qué cambió.', 'Historial completo'],
                        ] as [$term, $description, $example])
                            <div class="grid gap-x-8 gap-y-2 py-6 sm:grid-cols-[minmax(0,1fr)_12rem]">
                                <div>
                                    <dt class="font-display text-xl font-semibold text-ink">{{ $term }}</dt>
                                    <dd class="mt-2 max-w-md leading-relaxed text-muted">{{ $description }}</dd>
                                </div>
                                <dd class="text-sm font-semibold text-beam-700 tabular-nums sm:pt-1.5 sm:text-end">{{ $example }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            </section>

            <section id="como-funciona" aria-labelledby="titulo-recorrido" class="bg-paper">
                <div class="mx-auto max-w-7xl px-5 py-24 sm:px-8 lg:py-32">
                    <h2 id="titulo-recorrido" class="{{ $sectionTitle }}">Cómo funciona</h2>
                    <ol role="list" class="mt-14 grid gap-px overflow-hidden rounded-[var(--radius-panel)] border border-rule bg-rule md:grid-cols-3">
                        @foreach ([
                            ['Buscá', 'Explorá el catálogo sin cuenta. Filtrá por material, tipo de trabajo y rangos de potencia o velocidad.'],
                            ['Registrate', 'Creá una cuenta en un minuto. Podés seguir consultando experiencias antes de verificar tu correo.'],
                            ['Compartí', 'Verificá tu correo electrónico para publicar experiencias y acceder al asistente, sujeto a la disponibilidad del servicio.'],
                        ] as [$title, $description])
                            <li class="bg-white p-7 sm:p-9">
                                <span class="font-display text-sm font-semibold text-beam-700 tabular-nums">Paso {{ $loop->iteration }}</span>
                                <h3 class="mt-3 font-display text-2xl font-semibold text-ink">{{ $title }}</h3>
                                <p class="mt-3 max-w-xs leading-relaxed text-muted">{{ $description }}</p>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </section>

            <section id="asistente" aria-labelledby="titulo-asistente" class="bg-white">
                @php
                    $needsEmailVerification = $isAuthenticated && ! auth()->user()->hasVerifiedEmail();
                    $assistantCtaUrl = $needsEmailVerification ? route('verification.notice') : $accountUrl;
                    $assistantCtaLabel = $needsEmailVerification ? 'Verificá tu correo electrónico' : ($isAuthenticated ? $accountLabel : 'Creá una cuenta para usarlo');
                @endphp
                <div class="mx-auto grid max-w-7xl gap-14 px-5 py-24 sm:px-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:items-center lg:gap-20 lg:py-32">
                    <div class="min-w-0">
                        <h2 id="titulo-asistente" class="{{ $sectionTitle }}">Preguntale al asistente</h2>
                        <p class="mt-6 text-lg font-semibold text-ink">Conocimiento conectado a tus consultas.</p>
                        <p class="mt-3 max-w-md leading-relaxed text-muted">Escribí qué querés hacer con tus palabras. El asistente busca entre las experiencias aprobadas y te responde con las que lo respaldan.</p>

                        <dl class="mt-10 grid gap-6 text-sm sm:grid-cols-2">
                            <div class="border-t-2 border-emerald-500 pt-4">
                                <dt class="font-semibold text-ink">Con evidencia</dt>
                                <dd class="mt-2 leading-relaxed text-muted">Responde citando las experiencias aprobadas que usó.</dd>
                            </div>
                            <div class="border-t-2 border-amber-400 pt-4">
                                <dt class="font-semibold text-ink">Sin evidencia suficiente</dt>
                                <dd class="mt-2 leading-relaxed text-muted">Te avisa que no encontró respaldo en lugar de inventar parámetros.</dd>
                            </div>
                        </dl>

                        <a href="{{ $assistantCtaUrl }}" class="mt-10 {{ $buttonPrimary }}">{{ $assistantCtaLabel }}</a>
                        <p class="mt-4 max-w-md text-xs leading-relaxed text-muted">El asistente requiere una cuenta con correo electrónico verificado y está sujeto a la disponibilidad del servicio. Si ofrece orientación adicional, la diferencia del conocimiento aportado por la comunidad.</p>
                    </div>

                    {{-- Conversación de ejemplo: muestra cómo responde el asistente, con las experiencias que lo respaldan. --}}
                    <figure class="min-w-0">
                        <div class="rounded-[var(--radius-panel)] border border-rule bg-paper p-5 sm:p-7">
                            <div class="ms-auto w-fit max-w-[85%] rounded-2xl rounded-br-md bg-ink px-4 py-3 text-sm leading-relaxed text-white">
                                ¿Con qué parámetros corto MDF de 3 mm en un láser de CO₂ de 60 W?
                            </div>
                            <div class="mt-5 flex items-start gap-3">
                                <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="36" height="36" class="mt-1 size-8 shrink-0 rounded-full bg-white object-contain p-1 ring-1 ring-rule">
                                <div class="min-w-0 rounded-2xl rounded-tl-md bg-white px-4 py-3 text-sm leading-relaxed text-ink ring-1 ring-rule">
                                    <p>Dos experiencias aprobadas cortaron en una pasada con <strong class="font-semibold">65 % de potencia a 15 mm/s</strong>, con asistencia de aire.</p>
                                    <ul role="list" class="mt-3 grid gap-2">
                                        @foreach (['Corte de cajas en MDF 3 mm', 'Llaveros calados en MDF'] as $reference)
                                            <li class="flex items-center gap-2 rounded-lg border border-rule px-3 py-2 text-xs text-muted">
                                                <svg aria-hidden="true" class="size-4 shrink-0 text-beam" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 6v15m0-15C9 4 6 4 3 5v14c3-1 6-1 9 2 3-3 6-3 9-2V5c-3-1-6-1-9 1Z" /></svg>
                                                {{ $reference }}
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                        </div>
                        <figcaption class="mt-3 text-xs leading-relaxed text-muted">Conversación de ejemplo. Las respuestas son orientativas y no constituyen una certificación técnica ni una garantía de resultados.</figcaption>
                    </figure>
                </div>
            </section>

            <section id="trabajos" aria-labelledby="titulo-trabajos" class="bg-paper">
                <div class="mx-auto max-w-7xl px-5 py-24 sm:px-8 lg:py-32">
                    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:items-end">
                        <h2 id="titulo-trabajos" class="{{ $sectionTitle }}">Lo que se hace con un láser</h2>
                        <p class="max-w-md {{ $lead }} lg:justify-self-end">Cuatro tipos de trabajo, cuatro formas de leer los parámetros.</p>
                    </div>
                    <div class="mt-14 grid gap-4 sm:grid-cols-2 lg:grid-cols-[1.4fr_1fr_1fr] lg:grid-rows-[19rem_19rem]">
                        @foreach ([
                            ['Grabado', 'grabado', 'Tabla de picar de madera clara con un paisaje de montañas, lago y pinos grabado con láser', 'Quita material en superficie. Importan la potencia, la velocidad y el intervalo de líneas.'],
                            ['Marcado', 'marcado', 'Mate de cuero con la virola de metal marcada con láser con el nombre Sofía', 'Cambia el color sin quitar material, típico en metales con láser de fibra.'],
                            ['Corte', 'corte', 'Reloj de pared de madera calado con láser con un diseño de ramas y hojas', 'Atraviesa la placa. Mandan la velocidad, las pasadas y el aire.'],
                            ['Corte y grabado', 'corte-y-grabado', 'Posavasos hexagonal de MDF con una mandala grabada y dos llaveros cortados con iniciales grabadas', 'Dos capas en la misma pieza, cada una con sus parámetros.'],
                        ] as [$label, $image, $description, $note])
                            <figure @class(['group relative min-w-0 overflow-hidden rounded-[var(--radius-panel)] bg-night', 'lg:row-span-2' => $loop->first, 'lg:col-span-2' => $loop->last])>
                                <img src="{{ asset('images/landing/trabajos/'.$image.'.webp') }}" alt="{{ $description }}" width="960" height="720" loading="lazy" decoding="async" class="aspect-4/3 w-full object-cover lg:aspect-auto lg:h-full">
                                <figcaption class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-night/90 via-night/60 to-transparent p-5 pt-16 text-white">
                                    <span class="font-display text-xl font-semibold">{{ $label }}</span>
                                    <span class="mt-1 block max-w-sm text-sm leading-snug text-white/75">{{ $note }}</span>
                                </figcaption>
                            </figure>
                        @endforeach
                    </div>
                    <p class="mt-8 max-w-prose text-sm leading-relaxed text-muted">Imágenes ilustrativas generadas con inteligencia artificial que representan trabajos realizados mediante tecnologías láser. No corresponden a experiencias registradas en Comunidad Láser.</p>
                </div>
            </section>

            <section id="materiales" aria-labelledby="titulo-materiales" class="bg-white">
                <div class="mx-auto max-w-7xl px-5 py-24 sm:px-8 lg:py-32">
                    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:items-end">
                        <h2 id="titulo-materiales" class="{{ $sectionTitle }}">Trece materiales base</h2>
                        <p class="max-w-md {{ $lead }} lg:justify-self-end">Elegí uno para ver sus experiencias publicadas.</p>
                    </div>

                    <ul role="list" class="mt-14 grid grid-cols-3 gap-x-3 gap-y-6 sm:gap-x-4 sm:gap-y-8 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-7">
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
                            <li>
                                <a href="{{ $materialUrl($label) }}" class="group block rounded-[var(--radius-control)]">
                                    <img src="{{ asset('images/landing/materiales/'.$image.'.webp') }}" alt="{{ $description }}" width="640" height="480" loading="lazy" decoding="async" class="aspect-square w-full rounded-[var(--radius-control)] bg-paper object-cover ring-1 ring-rule transition-shadow group-hover:ring-2 group-hover:ring-ink">
                                    <span class="mt-2.5 block text-sm font-semibold text-ink group-hover:text-brand">{{ $label }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-10 max-w-xl text-sm leading-relaxed text-muted">La inclusión de un material no implica compatibilidad universal con todas las tecnologías láser.</p>
                </div>
            </section>

            <section id="equipo" aria-labelledby="titulo-equipo" class="border-t border-rule bg-white">
                <div class="mx-auto grid max-w-7xl gap-12 px-5 py-24 sm:px-8 lg:grid-cols-[minmax(0,0.85fr)_minmax(0,1.15fr)] lg:gap-20 lg:py-28">
                    <div>
                        <h2 id="titulo-equipo" class="{{ $sectionTitle }}">Quiénes somos</h2>
                        <p class="mt-6 max-w-md {{ $lead }}">Comunidad Láser nace como un proyecto de estudiantes de la Tecnicatura Universitaria en Programación.</p>
                    </div>
                    <ul role="list" class="grid gap-8 sm:grid-cols-3 lg:self-center">
                        @foreach ([
                            ['MLR', 'Maria Laura Riveros', 'Desarrollo backend'],
                            ['AQ', 'Alejandro Quiroga', 'Desarrollo frontend'],
                            ['FN', 'Fernando Nieva', 'Inteligencia Artificial'],
                        ] as [$initials, $name, $role])
                            <li>
                                @php($teamPhoto = 'images/equipo/'.\Illuminate\Support\Str::slug($name).'.webp')
                                @if (file_exists(public_path($teamPhoto)))
                                    <img src="{{ asset($teamPhoto) }}" alt="" width="128" height="128" loading="lazy" decoding="async" class="size-16 rounded-full object-cover">
                                @else
                                    <span aria-hidden="true" class="grid size-16 place-items-center rounded-full bg-ink text-lg font-bold text-white">{{ $initials }}</span>
                                @endif
                                <h3 class="mt-4 font-display text-lg leading-tight font-semibold text-ink">{{ $name }}</h3>
                                <p class="mt-1 text-sm text-muted">{{ $role }}</p>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>

            <section id="preguntas" aria-labelledby="titulo-preguntas" class="bg-paper">
                <div class="mx-auto grid max-w-7xl gap-10 px-5 py-24 sm:px-8 lg:grid-cols-[minmax(0,0.85fr)_minmax(0,1.15fr)] lg:gap-20 lg:py-32">
                    <h2 id="titulo-preguntas" class="{{ $sectionTitle }}">Preguntas frecuentes</h2>
                    <div class="border-t border-ink/10">
                        @foreach ([
                            '¿Necesito una cuenta para ver los parámetros?' => 'No. El catálogo de experiencias aprobadas es público: podés buscar por título y filtrar por material, tipo de trabajo y rangos de parámetros sin registrarte.',
                            '¿Para qué me sirve crear una cuenta?' => 'Para publicar tus propias experiencias, guardar cada versión de tus ajustes y usar el asistente. Podés consultar experiencias antes de verificar tu correo.',
                            '¿Para qué debo verificar mi correo?' => 'La verificación habilita la publicación de experiencias y el acceso al asistente, sujeto a la disponibilidad del servicio.',
                            '¿Qué significa que una experiencia esté aprobada?' => 'Que pasó la revisión previa requerida para su publicación. Esa revisión no certifica su exactitud técnica ni garantiza resultados.',
                            '¿Sirven los parámetros si mi máquina es distinta?' => 'Son un punto de partida. Cada experiencia indica la máquina, la potencia y el material usados; compará con tu equipo y hacé una prueba corta antes del trabajo final.',
                            '¿Qué sucede si rechazan mi experiencia?' => 'Podés consultar el motivo del rechazo, preparar una revisión corregida y volver a enviarla para moderación.',
                            '¿Qué sucede si el asistente no tiene evidencia suficiente?' => 'Te informa esa limitación. Si ofrece orientación adicional, la diferencia del conocimiento documentado por la comunidad. Sus respuestas son orientativas.',
                        ] as $question => $answer)
                            <details class="faq group border-b border-ink/10">
                                <summary class="flex min-h-16 cursor-pointer list-none items-center justify-between gap-6 py-4 text-lg font-semibold text-ink transition-colors hover:text-brand [&::-webkit-details-marker]:hidden">
                                    {{ $question }}
                                    <svg aria-hidden="true" class="size-4 shrink-0 text-muted transition-transform duration-300 group-open:rotate-45 motion-reduce:transition-none" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"><path d="M8 2v12M2 8h12" /></svg>
                                </summary>
                                <p class="max-w-prose pe-10 pb-6 leading-relaxed text-muted">{{ $answer }}</p>
                            </details>
                        @endforeach
                    </div>
                </div>
            </section>

            <section id="participar" aria-labelledby="titulo-participar" class="bg-white">
                <div class="mx-auto grid max-w-7xl items-center gap-12 px-5 py-24 sm:px-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:gap-16 lg:py-32">
                    <div>
                        <h2 id="titulo-participar" class="font-display text-[clamp(2.25rem,5vw,4rem)] leading-[1] font-semibold tracking-[-0.03em] text-ink">Tu próxima prueba puede ahorrarle material a otro taller.</h2>
                        <p class="mt-6 max-w-md {{ $lead }}">Documentá lo que te funcionó y sumalo al catálogo. Cada experiencia publicada hace que la siguiente búsqueda tenga mejores respuestas.</p>
                        <div class="mt-10 flex flex-wrap gap-3">
                            <a href="{{ $accountUrl }}" class="{{ $buttonPrimary }}">{{ $accountLabel }}</a>
                            <a href="{{ $catalogUrl }}" class="{{ $buttonSecondary }}">Buscar parámetros</a>
                        </div>
                    </div>
                    <div class="overflow-hidden rounded-[var(--radius-panel)] bg-night">
                        <img src="{{ asset('images/maquina-laser-comunidad.png') }}" alt="Máquina láser grabando el símbolo de Comunidad Láser sobre madera" width="1536" height="1024" loading="lazy" decoding="async" class="aspect-3/2 w-full object-cover">
                    </div>
                </div>
            </section>
        </main>

        <footer class="bg-night text-sm text-white/60">
            <div aria-hidden="true" class="beam-line"></div>
            <div class="mx-auto max-w-7xl px-5 pt-14 pb-8 sm:px-8">
                <div class="grid gap-x-8 gap-y-10 sm:grid-cols-2 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)]">
                    <div>
                        <a href="#inicio" class="inline-flex min-h-11 items-center gap-2.5 font-display text-lg font-semibold text-white">
                            <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="36" height="36" class="size-8 shrink-0 object-contain">
                            <span>Comunidad Láser</span>
                        </a>
                        <p class="mt-3 max-w-xs leading-relaxed">Parámetros de corte, grabado y marcado láser probados por la comunidad.</p>
                    </div>
                    @foreach ([
                        'Producto' => [
                            ['Catálogo de experiencias', $catalogUrl],
                            ['Qué trae cada ficha', '#ficha'],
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
                        <a href="{{ $accountUrl }}" class="mt-3 inline-flex min-h-10 items-center justify-center rounded-[var(--radius-control)] bg-white px-4 py-2 font-semibold text-night transition-colors hover:bg-beam-100">{{ $accountLabel }}</a>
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
