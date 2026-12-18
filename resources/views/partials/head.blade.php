<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

@include('partials.title', ['pageTitle' => $title ?? null])
@include('partials.seo', ['pageTitle' => $title ?? null, 'seo' => $seo ?? null])
@include('partials.icons')

@fonts

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance
