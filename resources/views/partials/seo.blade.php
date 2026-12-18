{{--
    Metadatos para buscadores y vista previa al compartir (v1.1).
    $seo es opcional: ['description' => ?string, 'image' => ?string, 'image_alt' => ?string,
    'canonical' => ?string, 'type' => ?string, 'robots' => ?string]. Sin datos, se usa la descripción general del sitio.
--}}
@php
    $seo = is_array($seo ?? null) ? $seo : [];
    $siteName = config('app.display_name');
    $seoTitle = filled($pageTitle ?? null) ? $pageTitle : $siteName;
    $seoDescription = \Illuminate\Support\Str::limit(
        trim(preg_replace('/\s+/u', ' ', (string) ($seo['description'] ?? '')) ?? ''),
        160,
    );
    $seoDescription = $seoDescription !== '' ? $seoDescription : 'Consultá y compartí experiencias documentadas sobre trabajos láser: corte, grabado y marcado.';
    $seoImage = $seo['image'] ?? asset('images/maquina-laser-comunidad.png');
    $seoCanonical = $seo['canonical'] ?? null;
@endphp
<meta name="description" content="{{ $seoDescription }}" />
@if (filled($seo['robots'] ?? null))
<meta name="robots" content="{{ $seo['robots'] }}" />
@endif
@if ($seoCanonical)
<link rel="canonical" href="{{ $seoCanonical }}" />
@endif
<meta property="og:site_name" content="{{ $siteName }}" />
<meta property="og:locale" content="es_AR" />
<meta property="og:type" content="{{ $seo['type'] ?? 'website' }}" />
<meta property="og:title" content="{{ $seoTitle }}" />
<meta property="og:description" content="{{ $seoDescription }}" />
<meta property="og:url" content="{{ $seoCanonical ?? url()->current() }}" />
<meta property="og:image" content="{{ $seoImage }}" />
@if (filled($seo['image_alt'] ?? null))
<meta property="og:image:alt" content="{{ $seo['image_alt'] }}" />
@endif
<meta name="twitter:card" content="summary_large_image" />
<meta name="twitter:title" content="{{ $seoTitle }}" />
<meta name="twitter:description" content="{{ $seoDescription }}" />
<meta name="twitter:image" content="{{ $seoImage }}" />
@if (! empty($seo['json_ld']))
<script type="application/ld+json">{!! json_encode($seo['json_ld'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
@endif
