<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Autores, fuentes y licencias de las imágenes ilustrativas de Comunidad Láser.">
    @include('partials.title', ['pageTitle' => __('Créditos de imágenes')])
    @include('partials.icons')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-white font-sans text-[#334155] antialiased [&_a:focus-visible]:outline-2 [&_a:focus-visible]:outline-offset-4 [&_a:focus-visible]:outline-[#8050C7]">
    @php
        $works = [
            [
                'Grabado', 'trabajos/grabado.webp', 960, 720,
                'Tabla de picar con paisaje de montañas grabado con láser', 'Generada con ChatGPT (OpenAI) para Comunidad Láser',
                'https://chatgpt.com/',
                'Imagen generada con IA · Términos de uso de OpenAI', 'https://openai.com/policies/terms-of-use/',
                'Imagen generada con inteligencia artificial; redimensionado de 1448 × 1086 a 960 × 720 y conversión a WebP (calidad 82).',
            ],
            [
                'Marcado', 'trabajos/marcado.webp', 960, 720,
                'Mate con virola marcada con láser', 'Generada con ChatGPT (OpenAI) para Comunidad Láser',
                'https://chatgpt.com/',
                'Imagen generada con IA · Términos de uso de OpenAI', 'https://openai.com/policies/terms-of-use/',
                'Imagen generada con inteligencia artificial; redimensionado de 1448 × 1086 a 960 × 720 y conversión a WebP (calidad 82).',
            ],
            [
                'Corte', 'trabajos/corte.webp', 960, 720,
                'Reloj de pared calado con láser', 'Generada con ChatGPT (OpenAI) para Comunidad Láser',
                'https://chatgpt.com/',
                'Imagen generada con IA · Términos de uso de OpenAI', 'https://openai.com/policies/terms-of-use/',
                'Imagen generada con inteligencia artificial; redimensionado de 1448 × 1086 a 960 × 720 y conversión a WebP (calidad 82).',
            ],
            [
                'Corte y grabado', 'trabajos/corte-y-grabado.webp', 960, 720,
                'Posavasos y llaveros cortados y grabados con láser', 'Generada con ChatGPT (OpenAI) para Comunidad Láser',
                'https://chatgpt.com/',
                'Imagen generada con IA · Términos de uso de OpenAI', 'https://openai.com/policies/terms-of-use/',
                'Imagen generada con inteligencia artificial; redimensionado de 1448 × 1086 a 960 × 720 y conversión a WebP (calidad 82).',
            ],
        ];
        $materials = [
            [
                'Madera', 'materiales/madera.webp', 322, 360,
                'Wooden Texture.jpg', 'HutchDoesStuff',
                'https://commons.wikimedia.org/wiki/File:Wooden_Texture.jpg',
                'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0',
                'Versión de Commons de 960 × 1074, redimensionado proporcional, conversión a WebP (calidad 86) sin recorte del archivo, versión publicada bajo CC BY-SA 4.0, con atribución y compartir igual.',
            ],
            [
                'MDF', 'materiales/mdf.webp', 480, 360,
                'MDF Sample.jpg', 'Vaderluck at English Wikipedia',
                'https://commons.wikimedia.org/wiki/File:MDF_Sample.jpg',
                'CC BY-SA 3.0', 'https://creativecommons.org/licenses/by-sa/3.0/',
                'Versión de Commons de 960 × 720, redimensionado proporcional, conversión a WebP (calidad 86) sin recorte del archivo, versión publicada bajo CC BY-SA 3.0, con atribución y compartir igual.',
            ],
            [
                'Cartón', 'materiales/carton.webp', 480, 319,
                'Cardboard-546867.jpg', 'Humusak',
                'https://commons.wikimedia.org/wiki/File:Cardboard-546867.jpg',
                'CC0', 'https://creativecommons.org/publicdomain/zero/1.0/deed.en',
                'Versión de Commons de 960 × 638, redimensionado proporcional, conversión a WebP (calidad 86) sin recorte del archivo.',
            ],
            [
                'Papel', 'materiales/papel.webp', 480, 360,
                'Texture paper.jpg', 'Paolo Neo',
                'https://commons.wikimedia.org/wiki/File:Texture_paper.jpg',
                'Dominio público por el autor', 'https://commons.wikimedia.org/wiki/File:Texture_paper.jpg#Licensing',
                'Versión de Commons de 960 × 720, redimensionado proporcional y conversión a WebP (calidad 86) sin recorte.',
            ],
            [
                'Corcho', 'materiales/corcho.webp', 480, 337,
                'Cork board.jpg', 'net_efekt from Oxford, UK',
                'https://commons.wikimedia.org/wiki/File:Cork_board.jpg',
                'CC BY 2.0', 'https://creativecommons.org/licenses/by/2.0',
                'Versión de Commons de 960 × 674, redimensionado proporcional, conversión a WebP (calidad 86) sin recorte del archivo, atribución y cambios indicados.',
            ],
            [
                'Acrílico', 'materiales/acrilico.webp', 480, 360,
                'Laser cut acrylic parts for PartyLand Remake pinball machine (4248757417).jpg', 'Felipe Sanches from São Paulo, Brazil',
                'https://commons.wikimedia.org/wiki/File:Laser_cut_acrylic_parts_for_PartyLand_Remake_pinball_machine_%284248757417%29.jpg',
                'CC BY-SA 2.0', 'https://creativecommons.org/licenses/by-sa/2.0',
                'Versión de Commons de 960 × 720, redimensionado proporcional, conversión a WebP (calidad 86) sin recorte del archivo, versión publicada bajo CC BY-SA 2.0, con atribución y compartir igual.',
            ],
            [
                'Goma', 'materiales/goma.webp', 480, 360,
                'Rubber sheet two versions.jpg', 'Vaikoovery',
                'https://commons.wikimedia.org/wiki/File:Rubber_sheet_two_versions.jpg',
                'CC BY 3.0', 'https://creativecommons.org/licenses/by/3.0',
                'Versión de Commons de 960 × 720, redimensionado proporcional, conversión a WebP (calidad 78) sin recorte del archivo, atribución y cambios indicados.',
            ],
            [
                'Metal', 'materiales/metal.webp', 360, 360,
                'Brushed aluminum.tif', 'floydian.pulse',
                'https://commons.wikimedia.org/wiki/File:Brushed_aluminum.tif',
                'CC0', 'https://creativecommons.org/publicdomain/zero/1.0/deed.en',
                'Versión de Commons de 960 × 960, redimensionado proporcional, conversión a WebP (calidad 86) sin recorte del archivo.',
            ],
            [
                'Vidrio', 'materiales/vidrio.webp', 270, 360,
                'Glass samples 01.jpg', 'Suzanarmenia',
                'https://commons.wikimedia.org/wiki/File:Glass_samples_01.jpg',
                'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0',
                'Versión de Commons de 960 × 1280, redimensionado proporcional, conversión a WebP (calidad 86) sin recorte del archivo, versión publicada bajo CC BY-SA 4.0, con atribución y compartir igual.',
            ],
            [
                'Cerámica', 'materiales/ceramica.webp', 360, 360,
                'Cream speckled ceramic cemented clean tile pattern floor ground texture.jpg', 'Sisters.seamless',
                'https://commons.wikimedia.org/wiki/File:Cream_speckled_ceramic_cemented_clean_tile_pattern_floor_ground_texture.jpg',
                'CC0', 'https://creativecommons.org/publicdomain/zero/1.0/deed.en',
                'Versión de Commons de 960 × 960, redimensionado proporcional, conversión a WebP (calidad 86) sin recorte del archivo.',
            ],
            [
                'Piedra', 'materiales/piedra.webp', 360, 360,
                'Cream granite rock seamless stone surface texture.jpg', 'Sisters.seamless',
                'https://commons.wikimedia.org/wiki/File:Cream_granite_rock_seamless_stone_surface_texture.jpg',
                'CC0', 'https://creativecommons.org/publicdomain/zero/1.0/deed.en',
                'Versión de Commons de 960 × 960, redimensionado proporcional, conversión a WebP (calidad 86) sin recorte del archivo.',
            ],
            [
                'Cuero', 'materiales/cuero.webp', 360, 360,
                'Leather005 PREVIEW.jpg', 'ambientCG.com / Lennart Demes',
                'https://commons.wikimedia.org/wiki/File:Leather005_PREVIEW.jpg',
                'CC0', 'https://creativecommons.org/publicdomain/zero/1.0/deed.en',
                'Versión de Commons de 960 × 960, redimensionado proporcional, conversión a WebP (calidad 86) sin recorte del archivo.',
            ],
            [
                'Tela', 'materiales/tela.webp', 299, 360,
                'Fabric002 4K Color.jpg', 'ambientCG.com / Lennart Demes',
                'https://commons.wikimedia.org/wiki/File:Fabric002_4K_Color.jpg',
                'CC0', 'https://creativecommons.org/publicdomain/zero/1.0/deed.en',
                'Versión de Commons de 960 × 1155, redimensionado proporcional, conversión a WebP (calidad 86) sin recorte del archivo.',
            ],
        ];

        $galleries = [
            ['trabajos', 'Trabajos que inspiran', 'Atribuciones de las imágenes utilizadas en la galería pública, generadas con inteligencia artificial.', $works],
            ['materiales', 'Diversidad de materiales', 'Atribuciones de las imágenes utilizadas en el catálogo de materiales.', $materials],
        ];
    @endphp

    <a href="#contenido" class="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:left-4 focus:z-10 focus:bg-white focus:px-4 focus:py-3 focus:text-[#172554]">Saltar al contenido principal</a>

    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-x-4 gap-y-1 px-5 py-3 sm:px-8">
            <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center gap-2 font-bold text-[#172554]">
                <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="36" height="36" class="size-9 shrink-0 object-contain">
                Comunidad Láser
            </a>
            <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-[#3156A3] px-3 text-sm font-semibold text-[#3156A3] hover:bg-[#F5F3FC] hover:underline">
                <svg aria-hidden="true" class="size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 12H5m7-7-7 7 7 7" />
                </svg>
                Volver al inicio
            </a>
        </div>
    </header>

    <main id="contenido" tabindex="-1">
        <section aria-labelledby="titulo-creditos" class="relative isolate overflow-hidden bg-[#F5F3FC]">
            <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10 bg-linear-to-br from-[#E9E7FA] to-[#DCD1F5] [clip-path:polygon(50%_100%,80%_0,100%_0,100%_100%)]"></div>

            <div class="mx-auto max-w-7xl px-5 py-10 sm:px-8 lg:py-14">
                <div class="grid items-center gap-6 md:grid-cols-[minmax(0,1fr)_15rem] lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <div>
                        <p class="text-sm font-bold tracking-wide text-[#6838AA] uppercase">Reconocimiento y atribución</p>
                        <h1 id="titulo-creditos" class="mt-3 text-4xl leading-tight font-extrabold tracking-tight text-[#172554] sm:text-5xl">Créditos de imágenes</h1>
                        <div aria-hidden="true" class="mt-3 h-1 w-14 rounded-full bg-[#8050C7]"></div>
                        <p class="mt-4 max-w-prose text-lg leading-relaxed">Reconocemos el trabajo de los autores y respetamos las licencias de los recursos gráficos utilizados en Comunidad Láser.</p>
                    </div>

                    <svg aria-hidden="true" class="mx-auto h-auto w-full max-w-56 sm:max-w-64" viewBox="0 0 260 160" fill="none" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="130" cy="80" r="71" fill="#EDE7FA" />
                        <rect x="31" y="36" width="138" height="94" rx="10" fill="white" stroke="#3156A3" stroke-width="3" />
                        <path d="m32 111 39-34 25 21 31-26 41 36" stroke="#3156A3" stroke-width="3" />
                        <circle cx="65" cy="61" r="9" stroke="#8050C7" stroke-width="3" />
                        <path d="M150 54h47l23 23v56a8 8 0 0 1-8 8h-62a8 8 0 0 1-8-8V62a8 8 0 0 1 8-8Z" fill="#F5F3FC" stroke="#8050C7" stroke-width="3" />
                        <path d="M197 54v23h23m-60 19h42m-42 12h42m-42 12h28" stroke="#8050C7" stroke-width="3" />
                    </svg>
                </div>
                <dl class="mt-6 grid gap-3 sm:grid-cols-3">
                    @foreach ([
                        [count($works) + count($materials), 'imágenes ilustrativas', 'M4 4h16v16H4zM4 16l5-5 4 4 3-3 4 4M15 8h.01'],
                        [count($works), 'tipos de trabajo', 'm12 3 9 5-9 5-9-5 9-5ZM3 12l9 5 9-5M3 16l9 5 9-5'],
                        [count($materials), 'materiales base', 'm12 3 8 4.5v9L12 21l-8-4.5v-9L12 3Zm0 9 8-4.5M12 12 4 7.5m8 4.5v9'],
                    ] as [$count, $label, $icon])
                        <div class="relative flex min-h-16 flex-col justify-center rounded-xl border border-[#DCD2F0] bg-white px-4 py-2 ps-15">
                            <svg aria-hidden="true" class="absolute start-4 top-1/2 size-7 -translate-y-1/2 text-[#8050C7]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                <path d="{{ $icon }}" />
                            </svg>
                            <dt class="order-last text-sm">{{ $label }}</dt>
                            <dd class="text-2xl font-bold text-[#172554]">{{ $count }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        </section>

        @foreach ($galleries as [$section, $title, $description, $images])
            <section aria-labelledby="creditos-{{ $section }}" class="border-b border-slate-200">
                <div class="mx-auto max-w-7xl px-5 py-10 sm:px-8 lg:py-12">
                    <h2 id="creditos-{{ $section }}" class="text-3xl leading-tight font-extrabold tracking-tight text-[#172554] sm:text-4xl">{{ $title }}</h2>
                    <p class="mt-2 leading-relaxed">{{ $description }}</p>

                    <ul role="list" @class([
                        'mt-6 grid gap-4 sm:grid-cols-2',
                        'xl:grid-cols-4' => $section === 'trabajos',
                        'lg:grid-cols-3' => $section === 'materiales',
                    ])>
                        @foreach ($images as [$label, $file, $width, $height, $original, $author, $source, $license, $rights, $changes])
                            <li class="min-w-0 overflow-hidden rounded-xl border border-[#E1E5F1] bg-white">
                                <div class="relative aspect-4/3 bg-[#EEF0F5]">
                                    <img src="{{ asset('images/landing/'.$file) }}" alt="Imagen ilustrativa de {{ $label }}" width="{{ $width }}" height="{{ $height }}" loading="lazy" decoding="async" @class([
                                        'absolute inset-0 size-full object-center',
                                        'object-contain' => in_array($file, ['materiales/vidrio.webp'], true),
                                        'object-cover' => ! in_array($file, ['materiales/vidrio.webp'], true),
                                    ])>
                                </div>
                                <div class="p-4 wrap-anywhere">
                                    <h3 class="text-xl font-bold text-[#172554]">{{ $label }}</h3>
                                    <dl class="mt-3 space-y-3 text-sm leading-relaxed">
                                        <div>
                                            <dt class="flex items-center gap-2 font-semibold text-[#172554]">
                                                <svg aria-hidden="true" class="size-4 shrink-0 text-[#6838AA]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                                    <path d="M13 5h6v6m0-6-9 9m7-2v7H5V7h7" />
                                                </svg>
                                                Fuente original
                                            </dt>
                                            <dd><a href="{{ $source }}" aria-label="Fuente original de {{ $label }}: {{ $original }}" class="inline-flex min-h-9 items-center py-1 text-[#3156A3] underline underline-offset-2 hover:text-[#6838AA]">{{ $original }}</a></dd>
                                        </div>
                                        <div>
                                            <dt class="flex items-center gap-2 font-semibold text-[#172554]">
                                                <svg aria-hidden="true" class="size-4 shrink-0 text-[#6838AA]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                                    <path d="M5 20v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z" />
                                                </svg>
                                                Autoría
                                            </dt>
                                            <dd>{{ $author }}</dd>
                                        </div>
                                        <div>
                                            <dt class="flex items-center gap-2 font-semibold text-[#172554]">
                                                <svg aria-hidden="true" class="size-4 shrink-0 text-[#6838AA]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                                    <path d="M7 3h8l4 4v14H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Zm8 0v5h4M9 12h6m-6 4h6" />
                                                </svg>
                                                Licencia o declaración de derechos
                                            </dt>
                                            <dd><a href="{{ $rights }}" aria-label="Licencia o derechos de {{ $label }}: {{ $license }}" class="inline-flex min-h-9 items-center py-1 text-[#3156A3] underline underline-offset-2 hover:text-[#6838AA]">{{ $license }}</a></dd>
                                        </div>
                                        <div>
                                            <dt class="flex items-center gap-2 font-semibold text-[#172554]">
                                                <svg aria-hidden="true" class="size-4 shrink-0 text-[#6838AA]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                                    <path d="m4 16-1 5 5-1L21 7l-4-4L4 16Zm10-10 4 4" />
                                                </svg>
                                                Transformaciones y condiciones
                                            </dt>
                                            <dd>{{ $changes }}</dd>
                                        </div>
                                    </dl>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>
        @endforeach

        <div class="mx-auto max-w-7xl px-5 py-9 sm:px-8">
            <aside aria-labelledby="nota-creditos" class="rounded-xl border-s-4 border-[#8050C7] bg-[#F0EBFA] px-5 py-4">
                <h2 id="nota-creditos" class="text-lg font-bold text-[#172554]">Importante</h2>
                <p class="mt-2 leading-relaxed">Las imágenes tienen carácter ilustrativo. Su utilización no implica una certificación técnica ni garantiza resultados.</p>
                <p class="mt-2 leading-relaxed">No corresponden necesariamente a experiencias registradas en Comunidad Láser. La inclusión de un material no implica compatibilidad universal con todas las tecnologías láser.</p>
            </aside>

            <section aria-labelledby="recursos-institucionales" class="mt-6">
                <h2 id="recursos-institucionales" class="text-xl font-bold text-[#172554]">Recursos institucionales originales</h2>
                <p class="mt-2 text-sm leading-relaxed">El registro identifica estos recursos institucionales y deja sin verificar su autoría y licencia externa.</p>
                <ul role="list" class="mt-3 grid gap-3 text-sm sm:grid-cols-3">
                    <li class="border-t border-slate-200 pt-2 wrap-anywhere"><span class="block font-semibold text-[#172554]">comunidad-laser-logo.png</span>Logotipo completo conservado · 1448 × 1086 px</li>
                    <li class="border-t border-slate-200 pt-2 wrap-anywhere"><span class="block font-semibold text-[#172554]">comunidad-laser-simbolo.png</span>Símbolo de encabezado y pie · 613 × 615 px</li>
                    <li class="border-t border-slate-200 pt-2 wrap-anywhere"><span class="block font-semibold text-[#172554]">maquina-laser-comunidad.png</span>Imagen principal original · 1536 × 1024 px</li>
                </ul>
            </section>
        </div>
    </main>

    <footer class="border-t border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-5 gap-y-2 px-5 py-5 sm:px-8">
            <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center gap-2 font-bold text-[#172554]">
                <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="36" height="36" class="size-9 shrink-0 object-contain">
                Comunidad Láser
            </a>
            <p class="text-sm leading-relaxed sm:border-s sm:border-slate-200 sm:ps-5">Conocimiento colaborativo y respeto por la autoría de los recursos gráficos.</p>
        </div>
    </footer>
</body>
</html>
