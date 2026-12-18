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

<body class="bg-paper font-sans text-ink-soft antialiased [&_a:focus-visible]:outline-2 [&_a:focus-visible]:outline-offset-4 [&_a:focus-visible]:outline-beam">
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
                'Madera', 'materiales/madera.webp', 640, 480,
                'Muestra de madera', 'Generada con ChatGPT (OpenAI) para Comunidad Láser',
                'https://chatgpt.com/',
                'Imagen generada con IA · Términos de uso de OpenAI', 'https://openai.com/policies/terms-of-use/',
                'Imagen generada con inteligencia artificial; redimensionado de 1448 × 1086 a 640 × 480 y conversión a WebP (calidad 82).',
            ],
            [
                'MDF', 'materiales/mdf.webp', 640, 480,
                'Muestra de MDF', 'Generada con ChatGPT (OpenAI) para Comunidad Láser',
                'https://chatgpt.com/',
                'Imagen generada con IA · Términos de uso de OpenAI', 'https://openai.com/policies/terms-of-use/',
                'Imagen generada con inteligencia artificial; redimensionado de 1448 × 1086 a 640 × 480 y conversión a WebP (calidad 82).',
            ],
            [
                'Cartón', 'materiales/carton.webp', 640, 480,
                'Muestra de cartón', 'Generada con ChatGPT (OpenAI) para Comunidad Láser',
                'https://chatgpt.com/',
                'Imagen generada con IA · Términos de uso de OpenAI', 'https://openai.com/policies/terms-of-use/',
                'Imagen generada con inteligencia artificial; redimensionado de 1448 × 1086 a 640 × 480 y conversión a WebP (calidad 82).',
            ],
            [
                'Papel', 'materiales/papel.webp', 640, 480,
                'Muestra de papel', 'Generada con ChatGPT (OpenAI) para Comunidad Láser',
                'https://chatgpt.com/',
                'Imagen generada con IA · Términos de uso de OpenAI', 'https://openai.com/policies/terms-of-use/',
                'Imagen generada con inteligencia artificial; redimensionado de 1448 × 1086 a 640 × 480 y conversión a WebP (calidad 82).',
            ],
            [
                'Corcho', 'materiales/corcho.webp', 640, 480,
                'Muestra de corcho', 'Generada con ChatGPT (OpenAI) para Comunidad Láser',
                'https://chatgpt.com/',
                'Imagen generada con IA · Términos de uso de OpenAI', 'https://openai.com/policies/terms-of-use/',
                'Imagen generada con inteligencia artificial; redimensionado de 1448 × 1086 a 640 × 480 y conversión a WebP (calidad 82).',
            ],
            [
                'Acrílico', 'materiales/acrilico.webp', 640, 480,
                'Muestra de acrílico', 'Generada con ChatGPT (OpenAI) para Comunidad Láser',
                'https://chatgpt.com/',
                'Imagen generada con IA · Términos de uso de OpenAI', 'https://openai.com/policies/terms-of-use/',
                'Imagen generada con inteligencia artificial; redimensionado de 1448 × 1086 a 640 × 480 y conversión a WebP (calidad 82).',
            ],
            [
                'Goma', 'materiales/goma.webp', 640, 480,
                'Muestra de goma', 'Generada con ChatGPT (OpenAI) para Comunidad Láser',
                'https://chatgpt.com/',
                'Imagen generada con IA · Términos de uso de OpenAI', 'https://openai.com/policies/terms-of-use/',
                'Imagen generada con inteligencia artificial; redimensionado de 1448 × 1086 a 640 × 480 y conversión a WebP (calidad 82).',
            ],
            [
                'Metal', 'materiales/metal.webp', 640, 480,
                'Muestra de metal', 'Generada con ChatGPT (OpenAI) para Comunidad Láser',
                'https://chatgpt.com/',
                'Imagen generada con IA · Términos de uso de OpenAI', 'https://openai.com/policies/terms-of-use/',
                'Imagen generada con inteligencia artificial; redimensionado de 1448 × 1086 a 640 × 480 y conversión a WebP (calidad 82).',
            ],
            [
                'Vidrio', 'materiales/vidrio.webp', 640, 480,
                'Muestra de vidrio', 'Generada con ChatGPT (OpenAI) para Comunidad Láser',
                'https://chatgpt.com/',
                'Imagen generada con IA · Términos de uso de OpenAI', 'https://openai.com/policies/terms-of-use/',
                'Imagen generada con inteligencia artificial; redimensionado de 1448 × 1086 a 640 × 480 y conversión a WebP (calidad 82).',
            ],
            [
                'Cerámica', 'materiales/ceramica.webp', 640, 480,
                'Muestra de cerámica', 'Generada con ChatGPT (OpenAI) para Comunidad Láser',
                'https://chatgpt.com/',
                'Imagen generada con IA · Términos de uso de OpenAI', 'https://openai.com/policies/terms-of-use/',
                'Imagen generada con inteligencia artificial; redimensionado de 1448 × 1086 a 640 × 480 y conversión a WebP (calidad 82).',
            ],
            [
                'Piedra', 'materiales/piedra.webp', 640, 480,
                'Muestra de piedra', 'Generada con ChatGPT (OpenAI) para Comunidad Láser',
                'https://chatgpt.com/',
                'Imagen generada con IA · Términos de uso de OpenAI', 'https://openai.com/policies/terms-of-use/',
                'Imagen generada con inteligencia artificial; redimensionado de 1448 × 1086 a 640 × 480 y conversión a WebP (calidad 82).',
            ],
            [
                'Cuero', 'materiales/cuero.webp', 640, 480,
                'Muestra de cuero', 'Generada con ChatGPT (OpenAI) para Comunidad Láser',
                'https://chatgpt.com/',
                'Imagen generada con IA · Términos de uso de OpenAI', 'https://openai.com/policies/terms-of-use/',
                'Imagen generada con inteligencia artificial; redimensionado de 1448 × 1086 a 640 × 480 y conversión a WebP (calidad 82).',
            ],
            [
                'Tela', 'materiales/tela.webp', 640, 480,
                'Muestra de tela', 'Generada con ChatGPT (OpenAI) para Comunidad Láser',
                'https://chatgpt.com/',
                'Imagen generada con IA · Términos de uso de OpenAI', 'https://openai.com/policies/terms-of-use/',
                'Imagen generada con inteligencia artificial; redimensionado de 1448 × 1086 a 640 × 480 y conversión a WebP (calidad 82).',
            ],
        ];

        $galleries = [
            ['trabajos', 'Corte, grabado y marcado', 'Atribuciones de las imágenes utilizadas en la galería pública, generadas con inteligencia artificial.', $works],
            ['materiales', 'Trece materiales base', 'Atribuciones de las imágenes utilizadas en el catálogo de materiales, generadas con inteligencia artificial.', $materials],
        ];
    @endphp

    <a href="#contenido" class="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:left-4 focus:z-10 focus:bg-white focus:px-4 focus:py-3 focus:text-ink">Saltar al contenido principal</a>

    <header class="border-b border-ink/15 bg-paper">
        <div class="mx-auto flex max-w-[84rem] flex-wrap items-center justify-between gap-x-4 gap-y-1 px-5 py-2.5 sm:px-8">
            <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center gap-2.5 text-ink">
                <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="36" height="36" class="size-8 shrink-0 object-contain brightness-0">
                <span class="font-display text-[1.625rem] leading-none">Comunidad Láser</span>
            </a>
            <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center gap-2 font-bold text-ink underline-offset-4 hover:underline">
                <svg aria-hidden="true" class="size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 12H5m7-7-7 7 7 7" />
                </svg>
                Volver al inicio
            </a>
        </div>
    </header>

    <main id="contenido" tabindex="-1">
        <section aria-labelledby="titulo-creditos" class="border-b border-ink/15">
            <div class="mx-auto max-w-[84rem] px-5 pt-12 pb-10 sm:px-8 lg:pt-16">
                <h1 id="titulo-creditos" class="font-display text-[clamp(2.75rem,6vw,4.5rem)] text-ink">Créditos de imágenes</h1>
                <p class="mt-5 max-w-2xl text-lg">De dónde sale cada imagen de la portada, quién la hizo y con qué licencia se usa. Son {{ count($works) + count($materials) }} imágenes ilustrativas: {{ count($works) }} de tipos de trabajo y {{ count($materials) }} de materiales base.</p>
            </div>
        </section>

        @foreach ($galleries as [$section, $title, $description, $images])
            <section aria-labelledby="creditos-{{ $section }}" class="border-b border-ink/15">
                <div class="mx-auto max-w-[84rem] px-5 py-10 sm:px-8 lg:py-12">
                    <h2 id="creditos-{{ $section }}" class="font-display text-[2.5rem] text-ink sm:text-[3rem]">{{ $title }}</h2>
                    <p class="mt-2 leading-relaxed">{{ $description }}</p>

                    <ul role="list" @class([
                        'mt-6 grid gap-4 sm:grid-cols-2',
                        'xl:grid-cols-4' => $section === 'trabajos',
                        'lg:grid-cols-3' => $section === 'materiales',
                    ])>
                        @foreach ($images as [$label, $file, $width, $height, $original, $author, $source, $license, $rights, $changes])
                            <li class="min-w-0 overflow-hidden rounded-sheet border border-ink/15 bg-white">
                                <div class="relative aspect-4/3 bg-paper">
                                    <img src="{{ asset('images/landing/'.$file) }}" alt="Imagen ilustrativa de {{ $label }}" width="{{ $width }}" height="{{ $height }}" loading="lazy" decoding="async" @class([
                                        'absolute inset-0 size-full object-center',
                                        'object-cover',
                                    ])>
                                </div>
                                <div class="p-4 wrap-anywhere">
                                    <h3 class="text-xl font-bold text-ink">{{ $label }}</h3>
                                    <dl class="mt-3 space-y-3 text-sm leading-relaxed">
                                        <div>
                                            <dt class="flex items-center gap-2 font-semibold text-ink">
                                                <svg aria-hidden="true" class="size-4 shrink-0 text-ink-soft" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                                    <path d="M13 5h6v6m0-6-9 9m7-2v7H5V7h7" />
                                                </svg>
                                                Fuente original
                                            </dt>
                                            <dd><a href="{{ $source }}" aria-label="Fuente original de {{ $label }}: {{ $original }}" class="inline-flex min-h-9 items-center py-1 text-brand underline underline-offset-2 hover:text-ink-soft">{{ $original }}</a></dd>
                                        </div>
                                        <div>
                                            <dt class="flex items-center gap-2 font-semibold text-ink">
                                                <svg aria-hidden="true" class="size-4 shrink-0 text-ink-soft" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                                    <path d="M5 20v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z" />
                                                </svg>
                                                Autoría
                                            </dt>
                                            <dd>{{ $author }}</dd>
                                        </div>
                                        <div>
                                            <dt class="flex items-center gap-2 font-semibold text-ink">
                                                <svg aria-hidden="true" class="size-4 shrink-0 text-ink-soft" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                                    <path d="M7 3h8l4 4v14H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Zm8 0v5h4M9 12h6m-6 4h6" />
                                                </svg>
                                                Licencia o declaración de derechos
                                            </dt>
                                            <dd><a href="{{ $rights }}" aria-label="Licencia o derechos de {{ $label }}: {{ $license }}" class="inline-flex min-h-9 items-center py-1 text-brand underline underline-offset-2 hover:text-ink-soft">{{ $license }}</a></dd>
                                        </div>
                                        <div>
                                            <dt class="flex items-center gap-2 font-semibold text-ink">
                                                <svg aria-hidden="true" class="size-4 shrink-0 text-ink-soft" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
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
            <aside aria-labelledby="nota-creditos" class="rounded-xl border-s-4 border-beam bg-paper px-5 py-4">
                <h2 id="nota-creditos" class="text-lg font-bold text-ink">Importante</h2>
                <p class="mt-2 leading-relaxed">Las imágenes tienen carácter ilustrativo. Su utilización no implica una certificación técnica ni garantiza resultados.</p>
                <p class="mt-2 leading-relaxed">No corresponden necesariamente a experiencias registradas en Comunidad Láser. La inclusión de un material no implica compatibilidad universal con todas las tecnologías láser.</p>
            </aside>

            <section aria-labelledby="recursos-institucionales" class="mt-6">
                <h2 id="recursos-institucionales" class="text-xl font-bold text-ink">Recursos institucionales originales</h2>
                <p class="mt-2 text-sm leading-relaxed">El registro identifica estos recursos institucionales y deja sin verificar su autoría y licencia externa.</p>
                <ul role="list" class="mt-3 grid gap-3 text-sm sm:grid-cols-3">
                    <li class="border-t border-slate-200 pt-2 wrap-anywhere"><span class="block font-semibold text-ink">comunidad-laser-logo.png</span>Logotipo completo conservado · 1448 × 1086 px</li>
                    <li class="border-t border-slate-200 pt-2 wrap-anywhere"><span class="block font-semibold text-ink">comunidad-laser-simbolo.png</span>Símbolo de encabezado y pie · 613 × 615 px</li>
                    <li class="border-t border-slate-200 pt-2 wrap-anywhere"><span class="block font-semibold text-ink">maquina-laser-comunidad.png</span>Imagen principal original · 1536 × 1024 px</li>
                </ul>
            </section>
        </div>
    </main>

    <footer class="border-t border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-5 gap-y-2 px-5 py-5 sm:px-8">
            <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center gap-2 font-bold text-ink">
                <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="36" height="36" class="size-9 shrink-0 object-contain">
                Comunidad Láser
            </a>
            <p class="text-sm leading-relaxed sm:border-s sm:border-slate-200 sm:ps-5">Conocimiento colaborativo y respeto por la autoría de los recursos gráficos.</p>
        </div>
    </footer>
</body>
</html>
