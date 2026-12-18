<!DOCTYPE html>
<html lang="es" class="scroll-pt-20 bg-chapa">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Parámetros de corte, grabado y marcado láser que ya le funcionaron a la comunidad, material por material.">
    <meta name="theme-color" content="#F4F5F5">
    @include('partials.title', ['pageTitle' => null])
    @include('partials.icons')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-chapa font-sans text-grafito-700 antialiased">
    @php
        $isAuthenticated = auth()->check();
        $accountUrl = $isAuthenticated ? route('dashboard') : route('register');
        $accountLabel = $isAuthenticated ? 'Ir al panel' : 'Crear una cuenta';
        $catalogUrl = route('community.experiences.index');
        $sectionTitle = 'font-display text-[clamp(1.875rem,3.4vw,2.75rem)] leading-[1.04] font-bold text-grafito';

        // Muestrario: el orden y las fotos son fijos; las cifras y los enlaces salen del catálogo real.
        $materialSamples = [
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
        $catalogMaterials = collect($catalog['materials'] ?? [])->keyBy('slug');
        $catalogWorkTypes = collect($catalog['work_types'] ?? [])->keyBy('slug');
        $countLabel = static fn (?int $count): string => match (true) {
            $count === null => 'Ver en el catálogo',
            $count === 0 => 'Sin experiencias todavía',
            $count === 1 => '1 experiencia',
            default => $count.' experiencias',
        };
        $filterUrl = static fn (string $key, ?array $entry): string => $entry === null
            ? route('community.experiences.index')
            : route('community.experiences.index', [$key => $entry['id']]);
    @endphp

    <div class="[&_a:focus-visible]:outline-3 [&_a:focus-visible]:outline-offset-3 [&_a:focus-visible]:outline-ventana [&_button:focus-visible]:outline-3 [&_button:focus-visible]:outline-offset-3 [&_button:focus-visible]:outline-ventana [&_summary:focus-visible]:outline-3 [&_summary:focus-visible]:outline-offset-3 [&_summary:focus-visible]:outline-ventana">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:left-4 focus:z-[60] focus:bg-white focus:px-4 focus:py-3 focus:text-grafito">
            Saltar al contenido principal
        </a>

        <header id="encabezado-publico" class="relative z-50 text-grafito">
            <div class="mx-auto flex max-w-[88rem] flex-wrap items-center justify-between gap-x-3 gap-y-2 px-5 py-4 sm:px-8 lg:gap-x-10">
                <a href="#inicio" class="inline-flex min-h-11 min-w-0 items-center gap-3 text-[1.0625rem] font-semibold tracking-[-0.01em]">
                    <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="36" height="36" class="size-9 shrink-0 object-contain">
                    <span>Comunidad Láser</span>
                </a>

                <button type="button" hidden aria-label="Abrir menú" aria-expanded="false" aria-controls="navegacion-publica" class="group grid size-11 shrink-0 cursor-pointer place-items-center rounded-md bg-white text-grafito shadow-[0_0_0_1px_rgb(28_33_38/0.14)] lg:hidden">
                    <svg aria-hidden="true" class="size-6 group-aria-expanded:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round">
                        <path d="M4 8h16M4 16h16" />
                    </svg>
                    <svg aria-hidden="true" class="hidden size-6 group-aria-expanded:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round">
                        <path d="m6 6 12 12M18 6 6 18" />
                    </svg>
                </button>

                <div id="navegacion-publica" class="w-full lg:flex lg:w-auto lg:flex-1 lg:items-center lg:justify-between lg:gap-10">
                    <nav aria-label="Navegación principal" class="w-full max-lg:border-t max-lg:border-grafito/10 max-lg:pt-2 lg:w-auto">
                        <ul class="flex flex-wrap gap-x-7 text-[0.9375rem] font-medium max-lg:flex-col">
                            <li><a href="{{ $catalogUrl }}" class="inline-flex min-h-11 items-center underline-offset-[6px] hover:underline hover:decoration-ventana hover:decoration-2 max-lg:w-full">Catálogo</a></li>
                            <li><a href="#publicar" class="inline-flex min-h-11 items-center underline-offset-[6px] hover:underline hover:decoration-ventana hover:decoration-2 max-lg:w-full">Cómo se publica</a></li>
                            <li><a href="#asistente" class="inline-flex min-h-11 items-center underline-offset-[6px] hover:underline hover:decoration-ventana hover:decoration-2 max-lg:w-full">Asistente</a></li>
                            <li><a href="#preguntas" class="inline-flex min-h-11 items-center underline-offset-[6px] hover:underline hover:decoration-ventana hover:decoration-2 max-lg:w-full">Preguntas frecuentes</a></li>
                        </ul>
                    </nav>

                    <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-[0.9375rem] max-lg:mt-2 max-lg:border-t max-lg:border-grafito/10 max-lg:py-3">
                        @guest
                            <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center font-semibold underline-offset-[6px] hover:underline hover:decoration-ventana hover:decoration-2">Iniciar sesión</a>
                        @endguest
                        <a href="{{ $accountUrl }}" class="key key-dark min-h-11! py-2!">{{ $accountLabel }}</a>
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
                Portada: la pregunta que se hace cualquiera frente a un material nuevo y, debajo, el muestrario.
                Cada muestra lleva a las experiencias de ese material; al cargar, el haz graba sus nombres.
            --}}
            <section id="inicio" aria-labelledby="titulo-principal" class="pb-6">
                <div class="mx-auto grid max-w-[88rem] gap-x-12 gap-y-8 px-5 pt-8 pb-10 sm:px-8 lg:grid-cols-[minmax(0,1fr)_25rem] lg:items-end lg:pt-14 lg:pb-14">
                    {{--
                        Área de trabajo de la máquina: un riel con regla en milímetros y, al cargar, el cabezal
                        graba el título línea por línea. Las letras salen naranjas y se enfrían a grafito.
                        El texto completo queda para lectores de pantalla; las líneas animadas se ocultan.
                    --}}
                    <div id="area-de-grabado" class="laser-stage relative min-w-0 pt-14 sm:pt-16">
                        <div aria-hidden="true" class="laser-rail absolute inset-x-0 top-0">
                            <span class="laser-parked"></span>
                        </div>
                        <h1 id="titulo-principal" class="font-display text-[clamp(2.5rem,6.4vw,5.75rem)] leading-[0.95] font-extrabold text-grafito [font-stretch:112%]!">
                            <span class="sr-only">¿Con qué potencia y velocidad lo hago?</span>
                            <span aria-hidden="true">
                                @foreach (['¿Con qué', 'potencia y', 'velocidad', 'lo hago?'] as $line)
                                    <span @class(['burn-line', 'is-last' => $loop->last]) style="--i: {{ $loop->index }}"><span class="burn-text">{{ $line }}</span><span class="laser-head"><i></i></span></span>
                                @endforeach
                            </span>
                        </h1>
                    </div>
                    <script>
                        (() => {
                            // Distancia de cada línea al riel, para que el haz baje desde el cabezal hasta la letra.
                            const stage = document.getElementById('area-de-grabado');
                            const rail = stage.querySelector('.laser-rail');
                            const place = () => {
                                const railBottom = rail.getBoundingClientRect().bottom;
                                stage.querySelectorAll('.burn-line').forEach((line) => {
                                    line.style.setProperty('--to-rail', (line.getBoundingClientRect().top - railBottom) + 'px');
                                });
                            };
                            place();
                            document.fonts?.ready.then(place);
                            window.addEventListener('resize', place);
                        })();
                    </script>
                    <div class="max-w-md lg:pb-2">
                        <p class="text-lg leading-relaxed">
                            Elegí el material. Vas a ver lo que le funcionó a otras personas de la comunidad: con qué máquina, a qué potencia, a qué velocidad y cómo quedó.
                        </p>
                        <div class="mt-7 flex flex-wrap items-center gap-3">
                            <a href="{{ $catalogUrl }}" class="key key-dark">Buscar en el catálogo</a>
                            <a href="{{ $accountUrl }}" class="key key-light">{{ $accountLabel }}</a>
                        </div>
                    </div>
                </div>

                <div class="mx-auto max-w-[88rem] sm:px-8">
                    <div class="honeycomb is-engraving rounded-none p-3 shadow-[inset_0_2px_10px_rgb(28_33_38/0.18)] sm:rounded-[14px] sm:p-5 lg:p-6">
                        <h2 class="sr-only">Experiencias por material</h2>
                        <ul role="list" class="grid grid-cols-3 gap-2 sm:gap-4 md:grid-cols-5 lg:grid-cols-7">
                            @foreach ($materialSamples as [$label, $slug, $description])
                                @php $entry = $catalogMaterials->get(\Illuminate\Support\Str::slug($label)); @endphp
                                <li>
                                    <a href="{{ $filterUrl('material_id', $entry) }}" class="sample group aspect-square bg-grafito text-white">
                                        <img src="{{ asset('images/landing/materiales/'.$slug.'.webp') }}" alt="{{ $description }}" width="640" height="480" decoding="async" @if ($loop->index >= 7) loading="lazy" @endif class="absolute inset-0 -z-10 size-full object-cover">
                                        <span aria-hidden="true" class="absolute inset-x-0 bottom-0 -z-10 h-2/3 bg-gradient-to-t from-grafito/85 via-grafito/35 to-transparent"></span>
                                        <span class="absolute inset-x-0 bottom-0 z-10 p-2 sm:p-3.5">
                                            <span class="engrave font-display text-[0.9375rem] leading-none font-extrabold [font-stretch:118%] sm:text-xl" style="--i: {{ $loop->index }}"><span>{{ $label }}</span></span>
                                            <span class="mt-1 block text-[0.6875rem] leading-tight text-white/80 tabular-nums group-hover:text-white sm:mt-1.5 sm:text-[0.8125rem]">{{ $countLabel($entry['count'] ?? null) }}</span>
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                            <li>
                                <a href="{{ $catalogUrl }}" class="sample flex aspect-square flex-col justify-between bg-grafito p-2 text-white sm:p-3.5">
                                    <svg aria-hidden="true" class="size-7 text-ventana" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M21 21l-4.5-4.5M18 11a7 7 0 1 1-14 0 7 7 0 0 1 14 0Z" /></svg>
                                    <span>
                                        <span class="engrave font-display text-[0.9375rem] leading-none font-extrabold [font-stretch:118%] sm:text-xl" style="--i: 13"><span>Todo el catálogo</span></span>
                                        @if (isset($catalog['total']))
                                            <span class="mt-1 block text-[0.6875rem] leading-tight text-white/70 tabular-nums sm:mt-1.5 sm:text-[0.8125rem]">{{ $countLabel($catalog['total']) }} en total</span>
                                        @endif
                                    </span>
                                </a>
                            </li>
                        </ul>
                    </div>
                    <p class="mt-4 px-5 text-sm leading-relaxed text-grafito-500 sm:px-0">La inclusión de un material no implica compatibilidad universal con todas las tecnologías láser.</p>
                </div>
            </section>

            {{-- Tipos de trabajo: las cuatro operaciones, con qué hace cada una y cuántas experiencias hay. --}}
            <section id="trabajos" aria-labelledby="titulo-trabajos" class="border-t border-grafito/10">
                <div class="mx-auto max-w-[88rem] px-5 py-20 sm:px-8 lg:py-28">
                    <h2 id="titulo-trabajos" class="{{ $sectionTitle }}">Qué le vas a hacer al material</h2>
                    <ul role="list" class="mt-10 grid gap-x-5 gap-y-10 sm:grid-cols-2 lg:grid-cols-[1.25fr_1fr_1fr_1.25fr]">
                        @foreach ([
                            ['Grabado', 'grabado', 'El haz quema o vaporiza la superficie sin atravesarla.', 'Tabla de picar de madera clara con un paisaje de montañas, lago y pinos grabado con láser'],
                            ['Marcado', 'marcado', 'Cambia el color de la superficie sin quitar material. Es lo habitual en metal.', 'Mate de cuero con la virola de metal marcada con láser con el nombre Sofía'],
                            ['Corte', 'corte', 'El haz atraviesa el material de lado a lado y separa la pieza.', 'Reloj de pared de madera calado con láser con un diseño de ramas y hojas'],
                            ['Corte y grabado', 'corte-y-grabado', 'Las dos operaciones en el mismo trabajo, cada una en su capa.', 'Posavasos hexagonal de MDF con una mandala grabada y dos llaveros cortados con iniciales grabadas'],
                        ] as [$label, $image, $definition, $alt])
                            @php $entry = $catalogWorkTypes->get(\Illuminate\Support\Str::slug($label)); @endphp
                            <li @class(['min-w-0', 'lg:mt-14' => $loop->odd === false])>
                                <a href="{{ $filterUrl('work_type_id', $entry) }}" class="group block">
                                    <span class="block overflow-hidden rounded-[10px] bg-aluminio">
                                        <img src="{{ asset('images/landing/trabajos/'.$image.'.webp') }}" alt="{{ $alt }}" width="960" height="720" loading="lazy" decoding="async" class="aspect-[4/3] w-full object-cover sm:aspect-[4/5] transition-transform duration-700 ease-[cubic-bezier(0.16,1,0.3,1)] group-hover:scale-[1.03] motion-reduce:transition-none motion-reduce:group-hover:scale-100">
                                    </span>
                                    <span class="mt-4 flex items-baseline justify-between gap-3">
                                        <span class="font-display text-xl font-extrabold text-grafito [font-stretch:118%] group-hover:underline group-hover:decoration-ventana group-hover:decoration-2 group-hover:underline-offset-4">{{ $label }}</span>
                                        <span class="shrink-0 text-sm text-grafito-500 tabular-nums">{{ $countLabel($entry['count'] ?? null) }}</span>
                                    </span>
                                    <span class="mt-1.5 block max-w-xs leading-relaxed">{{ $definition }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-12 max-w-prose text-sm leading-relaxed text-grafito-500">Fotos ilustrativas generadas con inteligencia artificial. No corresponden a experiencias registradas en Comunidad Láser. <a href="{{ route('creditos') }}" class="font-medium text-grafito underline decoration-grafito/30 underline-offset-2 hover:decoration-ventana">Créditos de imágenes</a></p>
                </div>
            </section>

            {{-- Últimas publicaciones: una bitácora con los dos parámetros que más se consultan. --}}
            <section id="ultimos" aria-labelledby="titulo-ultimos" class="bg-white">
                <div class="mx-auto max-w-[88rem] px-5 py-20 sm:px-8 lg:py-28">
                    <div class="flex flex-wrap items-end justify-between gap-x-10 gap-y-4">
                        <h2 id="titulo-ultimos" class="{{ $sectionTitle }}">Lo último que se publicó</h2>
                        <a href="{{ $catalogUrl }}" class="inline-flex min-h-11 items-center font-semibold text-grafito underline decoration-ventana decoration-2 underline-offset-[6px] hover:decoration-4">Ver todas las experiencias</a>
                    </div>

                    @if ($recent === [])
                        <div class="mt-10 rounded-[10px] border-2 border-dashed border-grafito/15 px-6 py-12 text-center">
                            <p class="text-lg text-grafito">Todavía no hay experiencias publicadas.</p>
                            <p class="mt-2">La primera puede ser la tuya.</p>
                        </div>
                    @else
                        <div class="mt-10 hidden grid-cols-[6rem_minmax(0,1fr)_8rem_8rem] gap-x-6 border-b-2 border-grafito px-1 pb-2 text-sm font-semibold text-grafito md:grid">
                            <span class="col-span-2">Trabajo</span>
                            <span class="text-right">Potencia</span>
                            <span class="text-right">Velocidad</span>
                        </div>
                        <ul role="list" class="max-md:mt-8 max-md:grid max-md:gap-6">
                            @foreach ($recent as $item)
                                @php
                                    $parameters = collect($item['parameters'])->keyBy('label');
                                @endphp
                                <li class="md:border-b md:border-grafito/12">
                                    <a href="{{ route('community.experiences.show', $item['id']) }}" class="group grid grid-cols-[5rem_minmax(0,1fr)] items-center gap-x-4 gap-y-3 md:grid-cols-[6rem_minmax(0,1fr)_8rem_8rem] md:gap-x-6 md:px-1 md:py-4">
                                        <span class="row-span-2 block aspect-square overflow-hidden rounded-[6px] bg-aluminio md:row-span-1">
                                            @if ($item['image'])
                                                <img src="{{ $item['image'] }}" alt="{{ $item['image_alt'] }}" loading="lazy" class="size-full object-cover">
                                            @endif
                                        </span>
                                        <span class="min-w-0">
                                            <span class="block font-semibold text-pretty text-grafito group-hover:underline group-hover:decoration-ventana group-hover:decoration-2 group-hover:underline-offset-4 [overflow-wrap:anywhere]">{{ $item['title'] }}</span>
                                            <span class="mt-1 block text-sm text-grafito-500">{{ collect([$item['work_type'], $item['material'] ? 'en '.mb_strtolower($item['material']) : null])->filter()->implode(' ') }}</span>
                                        </span>
                                        @foreach (['Potencia', 'Velocidad'] as $kind)
                                            <span class="text-sm tabular-nums md:text-right">
                                                <span class="text-grafito-500 md:sr-only">{{ $kind }}: </span>
                                                @if ($parameters->has($kind))
                                                    <span class="font-display text-lg font-bold text-grafito [font-stretch:105%] md:text-xl">{{ $parameters->get($kind)['value'] }}</span>
                                                @else
                                                    <span class="text-grafito-500">Sin dato</span>
                                                @endif
                                            </span>
                                        @endforeach
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>

            {{-- Cómo se publica: es un recorrido real, por eso va numerado y sobre una línea que se completa. --}}
            <section id="publicar" aria-labelledby="titulo-publicar" class="border-t border-grafito/10">
                <div class="mx-auto max-w-[88rem] px-5 py-20 sm:px-8 lg:py-28">
                    <div class="grid gap-x-12 gap-y-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,26rem)] lg:items-end">
                        <h2 id="titulo-publicar" class="{{ $sectionTitle }}">Cómo se publica una experiencia</h2>
                        <p class="text-lg leading-relaxed">Podés mirar el catálogo sin cuenta. Para aportar, el recorrido es este.</p>
                    </div>

                    <div class="relative mt-14">
                    <div aria-hidden="true" class="track-line absolute top-[1.1875rem] right-0 left-0 h-[3px] bg-grafito/12 max-md:hidden"></div>
                    <ol role="list" class="relative grid gap-10 md:grid-cols-4 md:gap-6">
                        @foreach ([
                            ['Creás tu cuenta', 'Con la sesión iniciada ya tenés tu panel, incluso antes de verificar tu correo.'],
                            ['Verificás tu correo', 'Verificá tu correo electrónico para publicar experiencias y acceder al asistente, sujeto a la disponibilidad del servicio.'],
                            ['Cargás el trabajo', 'Material, máquina, potencia, velocidad, pasadas, fotos del resultado y lo que aprendiste.'],
                            ['Lo revisa la moderación', 'Si se aprueba, se publica en el catálogo. Si se rechaza, ves el motivo y podés enviar una corrección.'],
                        ] as [$title, $description])
                            <li class="relative max-md:grid max-md:grid-cols-[2.5rem_minmax(0,1fr)] max-md:gap-x-4">
                                <span class="relative z-10 grid size-10 place-items-center rounded-full bg-grafito font-display text-base font-extrabold text-white tabular-nums ring-[6px] ring-chapa max-md:row-span-2">{{ $loop->iteration }}</span>
                                <h3 class="text-lg font-semibold text-grafito md:mt-5">{{ $title }}</h3>
                                <p class="mt-2 max-w-xs leading-relaxed max-md:col-start-2">{{ $description }}</p>
                            </li>
                        @endforeach
                    </ol>
                    </div>

                    <p class="mt-14 max-w-2xl border-s-[3px] border-ventana ps-4 text-sm leading-relaxed">
                        <strong class="font-semibold text-grafito">Revisión antes de publicar.</strong>
                        La aprobación confirma que la experiencia está completa y es pertinente. No es una certificación técnica ni garantiza resultados: cada máquina, lente y lote de material se comporta distinto.
                    </p>
                </div>
            </section>

            {{-- Asistente: la sección oscura es el gabinete de la máquina; la conversación es un ejemplo. --}}
            <section id="asistente" aria-labelledby="titulo-asistente" class="honeycomb-dark text-white/75">
                @php
                    $needsEmailVerification = $isAuthenticated && ! auth()->user()->hasVerifiedEmail();
                    $assistantCtaUrl = $needsEmailVerification ? route('verification.notice') : $accountUrl;
                    $assistantCtaLabel = $needsEmailVerification ? 'Verificá tu correo electrónico' : ($isAuthenticated ? $accountLabel : 'Creá una cuenta para usarlo');
                @endphp
                <div class="mx-auto grid max-w-[88rem] gap-14 px-5 py-20 sm:px-8 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,0.9fr)] lg:items-center lg:gap-20 lg:py-28">
                    <figure class="min-w-0 rounded-[14px] bg-grafito p-5 shadow-[0_0_0_1px_rgb(255_255_255/0.08)] sm:p-7 lg:order-2">
                        <div class="ms-auto w-fit max-w-[85%] rounded-[10px] rounded-br-[3px] bg-white px-4 py-3 leading-relaxed text-grafito">
                            ¿Con qué parámetros corto MDF de 3 mm en un láser de CO₂ de 60 W?
                        </div>
                        <div class="mt-5 max-w-[92%] rounded-[10px] rounded-tl-[3px] bg-night-800 px-4 py-4 leading-relaxed text-white/85">
                            <p>Dos experiencias aprobadas cortaron en una pasada con <strong class="font-semibold text-white">65 % de potencia a 15 mm/s</strong>, con asistencia de aire.</p>
                            <ul role="list" class="mt-4 grid gap-2 text-sm">
                                @foreach (['Corte de cajas en MDF 3 mm', 'Llaveros calados en MDF'] as $reference)
                                    <li class="flex items-center gap-2.5 border-t border-white/10 pt-2 text-white/70">
                                        <span aria-hidden="true" class="size-2 shrink-0 rounded-full bg-ventana"></span>
                                        {{ $reference }}
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                        <figcaption class="mt-5 text-xs leading-relaxed text-white/50">Conversación de ejemplo. Las respuestas son orientativas y no constituyen una certificación técnica ni una garantía de resultados.</figcaption>
                    </figure>

                    <div class="min-w-0">
                        <h2 id="titulo-asistente" class="font-display text-[clamp(1.875rem,3.4vw,2.75rem)] leading-[1.04] font-bold text-white">Preguntale al asistente</h2>
                        <p class="mt-5 max-w-md text-lg leading-relaxed">Responde con las experiencias aprobadas de la comunidad y te dice en cuáles se basó. Si no encuentra respaldo suficiente, te lo avisa en lugar de inventar.</p>
                        <dl class="mt-10 grid max-w-lg gap-6 text-sm sm:grid-cols-2">
                            <div class="border-t border-white/15 pt-4">
                                <dt class="flex items-center gap-2 font-semibold text-white"><span aria-hidden="true" class="size-2.5 rounded-full bg-emerald-400"></span>Evidencia disponible</dt>
                                <dd class="mt-2 leading-relaxed">La respuesta cita las experiencias aprobadas en las que se apoya.</dd>
                            </div>
                            <div class="border-t border-white/15 pt-4">
                                <dt class="flex items-center gap-2 font-semibold text-white"><span aria-hidden="true" class="size-2.5 rounded-full bg-amber-300"></span>Evidencia insuficiente</dt>
                                <dd class="mt-2 leading-relaxed">Un aviso de que no hay experiencias suficientes para respaldar una respuesta.</dd>
                            </div>
                        </dl>
                        <a href="{{ $assistantCtaUrl }}" class="key key-hot mt-10">{{ $assistantCtaLabel }}</a>
                        <p class="mt-5 max-w-md text-xs leading-relaxed text-white/50">Requiere una cuenta con correo electrónico verificado y está sujeto a la disponibilidad del servicio.</p>
                    </div>
                </div>
            </section>

            {{-- El proyecto: quiénes lo hacen y las preguntas frecuentes, lado a lado. --}}
            <section id="proyecto" aria-label="Sobre el proyecto" class="bg-white">
                <div class="mx-auto grid max-w-[88rem] gap-x-20 gap-y-16 px-5 py-20 sm:px-8 lg:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)] lg:py-28">
                    <div id="equipo">
                        <h2 class="{{ $sectionTitle }}">Quiénes somos</h2>
                        <p class="mt-5 max-w-sm leading-relaxed">Comunidad Láser nació como proyecto final de la Tecnicatura Universitaria en Programación y sigue creciendo como herramienta abierta para quienes trabajan con láser.</p>
                        <ul role="list" class="mt-10 grid gap-6">
                            @foreach ([
                                ['MLR', 'Maria Laura Riveros', 'Desarrollo backend'],
                                ['AQ', 'Alejandro Quiroga', 'Desarrollo frontend'],
                                ['FN', 'Fernando Nieva', 'Inteligencia Artificial'],
                            ] as [$initials, $name, $role])
                                <li class="flex items-center gap-4">
                                    @php $teamPhoto = 'images/equipo/'.\Illuminate\Support\Str::slug($name).'.webp'; @endphp
                                    @if (file_exists(public_path($teamPhoto)))
                                        <img src="{{ asset($teamPhoto) }}" alt="" width="128" height="128" loading="lazy" decoding="async" class="size-14 shrink-0 rounded-[6px] object-cover">
                                    @else
                                        <span aria-hidden="true" class="grid size-14 shrink-0 place-items-center rounded-[6px] bg-aluminio font-display font-bold text-grafito">{{ $initials }}</span>
                                    @endif
                                    <div>
                                        <h3 class="font-semibold text-grafito">{{ $name }}</h3>
                                        <p class="text-sm">{{ $role }}</p>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    <div id="preguntas">
                        <h2 class="{{ $sectionTitle }}">Preguntas frecuentes</h2>
                        <div class="mt-8 border-t-2 border-grafito">
                            @foreach ([
                                '¿Necesito una cuenta para ver los parámetros?' => 'No. El catálogo y cada experiencia publicada se pueden ver sin cuenta. La cuenta hace falta para publicar y para usar el asistente.',
                                '¿Para qué debo verificar mi correo?' => 'La verificación habilita la publicación de experiencias y el acceso al asistente, sujeto a la disponibilidad del servicio.',
                                '¿Qué significa que una experiencia esté aprobada?' => 'Que pasó la revisión previa requerida para su publicación. Esa revisión no certifica su exactitud técnica ni garantiza resultados.',
                                '¿Qué sucede si rechazan mi experiencia?' => 'Podés consultar el motivo del rechazo, preparar una revisión corregida y volver a enviarla para moderación.',
                                '¿Los parámetros me van a servir en mi máquina?' => 'Son un punto de partida. Cada experiencia indica máquina, potencia nominal y software, así podés buscar la más parecida a tu equipo y ajustar desde ahí con una prueba.',
                                '¿Qué sucede si el asistente no tiene evidencia suficiente?' => 'Te informa esa limitación. Si ofrece orientación adicional, la diferencia del conocimiento documentado por la comunidad. Sus respuestas son orientativas.',
                            ] as $question => $answer)
                                <details class="faq group border-b border-grafito/15">
                                    <summary class="flex min-h-16 cursor-pointer list-none items-center justify-between gap-6 py-4 text-lg font-semibold text-grafito [&::-webkit-details-marker]:hidden">
                                        {{ $question }}
                                        <svg aria-hidden="true" class="size-5 shrink-0 text-grafito-500 transition-transform duration-300 group-open:rotate-45 group-open:text-ventana-700 motion-reduce:transition-none" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"><path d="M8 2v12M2 8h12" /></svg>
                                    </summary>
                                    <p class="max-w-prose pe-10 pb-6 leading-relaxed">{{ $answer }}</p>
                                </details>
                            @endforeach
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <footer class="honeycomb-dark text-sm text-white/60">
            <div class="mx-auto max-w-[88rem] px-5 sm:px-8">
                <div class="flex flex-wrap items-end justify-between gap-x-12 gap-y-8 border-b border-white/10 py-16 lg:py-20">
                    <p class="max-w-3xl font-display text-[clamp(1.875rem,4vw,3.25rem)] leading-[1.02] font-bold text-white">Tu experiencia también puede aportar conocimiento.</p>
                    <a href="{{ $accountUrl }}" class="key key-hot">{{ $accountLabel }}</a>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-x-10 gap-y-4 py-8">
                    <a href="#inicio" class="inline-flex min-h-11 items-center gap-3 font-semibold text-white">
                        <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="36" height="36" class="size-8 shrink-0 object-contain">
                        <span>Comunidad Láser</span>
                    </a>
                    <nav aria-label="Pie de página">
                        <ul role="list" class="flex flex-wrap gap-x-6">
                            <li><a href="{{ $catalogUrl }}" class="inline-flex min-h-11 items-center hover:text-white">Catálogo</a></li>
                            <li><a href="#publicar" class="inline-flex min-h-11 items-center hover:text-white">Cómo se publica</a></li>
                            <li><a href="#equipo" class="inline-flex min-h-11 items-center hover:text-white">Quiénes somos</a></li>
                            <li><a href="{{ route('creditos') }}" class="inline-flex min-h-11 items-center hover:text-white">Créditos de imágenes</a></li>
                            @guest
                                <li><a href="{{ route('login') }}" class="inline-flex min-h-11 items-center hover:text-white">Iniciar sesión</a></li>
                            @endguest
                        </ul>
                    </nav>
                </div>
            </div>
        </footer>
    </div>
</body>
</html>
