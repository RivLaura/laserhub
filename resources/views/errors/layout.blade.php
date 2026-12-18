<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.title', ['pageTitle' => $pageTitle])
    @include('partials.icons')
    <style>
        /* Sin Vite a propósito: la página tiene que verse aunque falle la compilación de assets. */
        body {
            margin: 0;
            background: #E5E8E6;
            color: #1B2A4A;
            font: 1.0625rem/1.6 system-ui, sans-serif;
        }
        .error-page {
            box-sizing: border-box;
            display: grid;
            align-content: center;
            min-height: 100vh;
            max-width: 44rem;
            margin: 0 auto;
            padding: clamp(1.25rem, 6vw, 3rem);
        }
        .error-brand {
            display: flex;
            align-items: center;
            gap: 0.625rem;
            margin-bottom: 2.5rem;
            border-bottom: 2px solid #1B2A4A;
            padding-bottom: 1rem;
            font-weight: 700;
        }
        .error-brand img {
            width: 2rem;
            height: 2rem;
            object-fit: contain;
            filter: brightness(0);
        }
        .error-code {
            margin: 0;
            color: #4A5568;
            font-size: 1rem;
            font-variant-numeric: tabular-nums;
        }
        .error-code::before {
            content: "Error ";
        }
        h1 {
            margin: 0.25rem 0 0;
            font-size: clamp(2rem, 7vw, 3rem);
            line-height: 1.05;
            letter-spacing: -0.02em;
        }
        .error-message {
            margin: 0.75rem 0 2rem;
            max-width: 32rem;
            color: #4A5568;
        }
        .error-home {
            box-sizing: border-box;
            display: inline-flex;
            align-items: center;
            min-height: 3rem;
            border-radius: 2px;
            background: #1B2A4A;
            color: #FFFFFF;
            padding: 0.625rem 1.25rem;
            font-weight: 700;
            text-decoration: none;
        }
        .error-home:hover {
            background: #24479A;
        }
        .error-home:focus-visible {
            outline: 2px solid #1F5ACB;
            outline-offset: 3px;
        }
    </style>
</head>
<body>
    <main class="error-page">
        <section class="error-content" aria-labelledby="error-heading">
            <header class="error-brand">
                <img src="{{ asset('images/comunidad-laser-simbolo.png') }}" alt="" width="40" height="40">
                <span>{{ config('app.display_name') }}</span>
            </header>

            <p class="error-code">{{ $statusCode }}</p>
            <h1 id="error-heading">{{ $pageTitle }}</h1>
            <p class="error-message">{{ $errorMessage }}</p>

            <a class="error-home" href="{{ route('home') }}">Volver al inicio</a>
        </section>
    </main>
</body>
</html>
