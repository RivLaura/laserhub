<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.title', ['pageTitle' => $pageTitle])
    @include('partials.icons')
    <style>
        body {
            margin: 0;
            background: #F2F4F8;
            color: #131F4A;
            font: 1rem/1.5 system-ui, sans-serif;
        }

        .error-page {
            box-sizing: border-box;
            display: grid;
            place-items: center;
            min-height: 100vh;
            padding: clamp(1rem, 5vw, 3rem);
        }

        .error-content {
            box-sizing: border-box;
            width: 100%;
            max-width: 38rem;
            border: 1px solid #DCE1EB;
            border-radius: 1rem;
            background: linear-gradient(90deg, #12B5EA, #1F5FD8 35%, #7E2BD6 70%, #D61FD6) top / 100% 2px no-repeat #FFFFFF;
            padding: clamp(1.5rem, 6vw, 3rem);
            text-align: center;
        }

        .error-brand {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            font-weight: 700;
        }

        .error-brand img {
            object-fit: contain;
        }

        .error-code {
            margin: 1.5rem 0 0.5rem;
            color: #131F4A;
            font-size: clamp(3rem, 12vw, 5rem);
            font-weight: 600;
            line-height: 1;
        }

        h1 {
            margin: 0;
            font-size: clamp(1.5rem, 5vw, 2rem);
            line-height: 1.2;
        }

        .error-message {
            margin: 0.75rem 0 1.5rem;
            color: #55607E;
        }

        .error-home {
            box-sizing: border-box;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 2.75rem;
            border-radius: 0.5rem;
            background: #131F4A;
            color: #FFFFFF;
            padding: 0.625rem 1.25rem;
            font-weight: 600;
            text-decoration: none;
        }

        .error-home:hover {
            background: #1F5FD8;
        }

        .error-home:focus-visible {
            outline: 2px solid #7E2BD6;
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
