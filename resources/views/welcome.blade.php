<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Comunidad Láser</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-screen bg-white text-[#172554] antialiased">

    <!-- HEADER -->
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-6 py-4">

            <!-- LOGO -->
            <a href="#inicio" class="flex min-h-11 items-center gap-3">
                <img
                    src="{{ asset('images/comunidad-laser-simbolo.png') }}"
                    alt="Logo Comunidad Láser"
                    width="40"
                    height="40"
                    class="h-10 w-10 object-contain">

                <span class="text-xl font-bold">
                    Comunidad <span class="bg-linear-to-r from-[#3156A3] to-[#8050C7] bg-clip-text text-transparent">Láser</span>
                </span>
            </a>

            <!-- NAVEGACIÓN -->
            <nav aria-label="Navegación principal"
                class="flex flex-wrap items-center gap-x-2 gap-y-2 sm:gap-x-6 text-sm font-medium text-[#334155]">

                <a href="#inicio"
                    class="rounded-sm px-2 py-3 transition hover:text-[#3156A3] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]">
                    Inicio
                </a>

                <a href="#informacion"
                    class="rounded-sm px-2 py-3 transition hover:text-[#3156A3] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]">
                    Información
                </a>

                <a href="#experiencias"
                    class="rounded-sm px-2 py-3 transition hover:text-[#3156A3] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]">
                    Experiencias
                </a>

                <a href="#materiales"
                    class="rounded-sm px-2 py-3 transition hover:text-[#3156A3] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]">
                    Materiales
                </a>

            </nav>

            <!-- ACCESOS -->
            <div class="flex flex-wrap items-center gap-3">

                @guest
                    <a href="{{ route('login') }}"
                        class="rounded-lg border border-slate-300 px-4 py-3 text-sm font-medium text-[#172554] transition hover:border-[#3156A3] hover:text-[#3156A3]">
                        Iniciar sesión
                    </a>

                    <a href="{{ route('register') }}"
                        class="rounded-lg bg-[linear-gradient(100deg,#3156A3_0%,#8050C7_100%)] px-4 py-3 text-sm font-semibold text-white shadow-sm transition hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]">
                        Registrarse
                    </a>
                @else
                    <a href="{{ route('dashboard') }}"
                        class="rounded-lg bg-[linear-gradient(100deg,#3156A3_0%,#8050C7_100%)] px-4 py-3 text-sm font-semibold text-white shadow-sm transition hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]">
                        Ir al Dashboard
                    </a>
                @endguest

            </div>

        </div>
    </header>


    <!-- CONTENIDO PRINCIPAL -->
    <main>

        <!-- HERO -->
        <section id="inicio" class="relative overflow-hidden px-6 py-10 md:py-16">

            <!-- Detalles decorativos azul-violeta -->
            <div aria-hidden="true" class="pointer-events-none absolute -right-24 -top-24 h-72 w-72 rounded-full bg-[#8050C7]/10 blur-3xl"></div>
            <div aria-hidden="true" class="pointer-events-none absolute -left-32 top-1/3 h-72 w-72 rounded-full bg-[#3156A3]/10 blur-3xl"></div>

            <div class="relative mx-auto grid max-w-6xl items-center gap-10 md:grid-cols-2">

                <!-- Columna izquierda: presentación -->
                <div>
                    <h1 class="text-4xl font-bold leading-tight tracking-tight md:text-6xl">
                        Comunidad
                        <span class="bg-linear-to-r from-[#3156A3] to-[#8050C7] bg-clip-text text-transparent">Láser</span>
                    </h1>

                    <p class="mt-4 text-xl font-semibold text-[#334155] md:text-2xl">
                        Un espacio para crear, compartir y aprender juntos
                    </p>

                    <p class="mt-3 text-lg leading-relaxed text-[#334155]">
                        Conectamos personas apasionadas por el láser, la tecnología y la creatividad.
                    </p>

                    <div class="mt-8 flex flex-wrap items-center gap-4">

                        @guest
                            <a href="{{ route('register') }}"
                                class="rounded-lg bg-[linear-gradient(100deg,#3156A3_0%,#8050C7_100%)] px-7 py-3 font-semibold text-white shadow-sm transition hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]">
                                Unite a la comunidad
                            </a>
                        @endguest

                        <a href="#informacion"
                            class="rounded-lg border border-[#3156A3] px-6 py-3 font-semibold text-[#3156A3] transition hover:bg-[#3156A3]/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]">
                            Conocer más
                        </a>

                    </div>
                </div>

                <!-- Columna derecha: imagen de máquina láser -->
                <div class="relative">
                    <div class="relative rounded-2xl bg-[linear-gradient(100deg,#3156A3_0%,#8050C7_100%)] p-1 shadow-xl">
                        <img
                            src="{{ asset('images/maquina-laser-comunidad.png') }}"
                            alt="Máquina láser grabando un diseño sobre una placa de madera"
                            width="1536"
                            height="1024"
                            decoding="async"
                            class="h-64 w-full rounded-xl object-cover sm:h-80 lg:h-105">
                    </div>
                </div>

            </div>

        </section>


        <!-- TARJETAS DE BENEFICIOS -->
        <section class="mx-auto max-w-6xl px-6 py-14">

            <div class="grid gap-6 md:grid-cols-3">

                <article class="rounded-xl border border-slate-200 bg-white p-7 shadow-sm transition hover:shadow-md">

                    <span aria-hidden="true"
                        class="inline-flex h-11 w-11 items-center justify-center rounded-lg bg-[#3156A3]/10 text-[#3156A3]">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5">
                            <circle cx="18" cy="5" r="3" />
                            <circle cx="6" cy="12" r="3" />
                            <circle cx="18" cy="19" r="3" />
                            <path d="m8.59 13.51 6.83 3.98m-.01-10.98-6.82 3.98" />
                        </svg>
                    </span>

                    <h3 class="mt-4 text-lg font-bold text-[#172554]">
                        Compartí
                    </h3>

                    <p class="mt-2 leading-relaxed text-[#334155]">
                        Compartí tus proyectos y experiencias.
                    </p>

                </article>

                <article class="rounded-xl border border-slate-200 bg-white p-7 shadow-sm transition hover:shadow-md">

                    <span aria-hidden="true"
                        class="inline-flex h-11 w-11 items-center justify-center rounded-lg bg-[#8050C7]/10 text-[#8050C7]">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5">
                            <path d="M12 7v14" />
                            <path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z" />
                        </svg>
                    </span>

                    <h3 class="mt-4 text-lg font-bold text-[#172554]">
                        Aprendé
                    </h3>

                    <p class="mt-2 leading-relaxed text-[#334155]">
                        Descubrí nuevas técnicas y conocimientos.
                    </p>

                </article>

                <article class="rounded-xl border border-slate-200 bg-white p-7 shadow-sm transition hover:shadow-md">

                    <span aria-hidden="true"
                        class="inline-flex h-11 w-11 items-center justify-center rounded-lg bg-[linear-gradient(100deg,#3156A3_0%,#8050C7_100%)] text-white">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5">
                            <path d="M16 7h6v6" />
                            <path d="m22 7-8.5 8.5-5-5L2 17" />
                        </svg>
                    </span>

                    <h3 class="mt-4 text-lg font-bold text-[#172554]">
                        Crecé
                    </h3>

                    <p class="mt-2 leading-relaxed text-[#334155]">
                        Formá parte de una comunidad que te acompaña.
                    </p>

                </article>

            </div>

        </section>


        <!-- INFORMACIÓN GENERAL -->
        <section id="informacion" class="border-t border-slate-200 bg-slate-50 px-6 py-16 md:py-20">

            <div class="mx-auto max-w-6xl">

                <div class="mb-12 text-center">

                    <h2 class="text-3xl font-bold text-[#172554] md:text-4xl">
                        ¿Qué es Comunidad Láser?
                    </h2>

                    <p class="mx-auto mt-4 max-w-3xl text-lg leading-relaxed text-[#334155]">
                        Comunidad Láser es una plataforma para que los integrantes de una
                        comunidad compartan experiencias, conocimientos y recursos relacionados
                        con el uso de tecnologías láser.
                    </p>

                </div>

                <div class="grid grid-cols-1 gap-6 md:grid-cols-3">

                    <article class="rounded-xl border border-slate-200 bg-white p-7 shadow-sm">

                        <h3 class="text-xl font-semibold text-[#3156A3]">
                            Compartir experiencias
                        </h3>

                        <p class="mt-4 leading-relaxed text-[#334155]">
                            Un espacio para conocer proyectos, procesos y aprendizajes
                            relacionados con el uso de tecnologías láser.
                        </p>

                    </article>

                    <article class="rounded-xl border border-slate-200 bg-white p-7 shadow-sm">

                        <h3 class="text-xl font-semibold text-[#8050C7]">
                            Intercambiar conocimientos
                        </h3>

                        <p class="mt-4 leading-relaxed text-[#334155]">
                            Un espacio para compartir y consultar ideas, técnicas y
                            conocimientos relacionados con las tecnologías láser.
                        </p>

                    </article>

                    <article class="rounded-xl border border-slate-200 bg-white p-7 shadow-sm">

                        <h3 class="bg-linear-to-r from-[#3156A3] to-[#8050C7] bg-clip-text text-xl font-semibold text-transparent">
                            Acceder a recursos
                        </h3>

                        <p class="mt-4 leading-relaxed text-[#334155]">
                            Un espacio destinado a reunir materiales y recursos
                            relacionados con las tecnologías láser.
                        </p>

                    </article>

                </div>

            </div>

        </section>


        <!-- EXPERIENCIAS -->
        <section id="experiencias" class="border-t border-slate-200 px-6 py-16 md:py-20">

            <div class="mx-auto max-w-6xl">

                <div class="text-center">

                    <h2 class="text-3xl font-bold text-[#172554] md:text-4xl">
                        Experiencias de la comunidad
                    </h2>

                    <p class="mx-auto mt-4 max-w-2xl text-lg text-[#334155]">
                        Un espacio para descubrir y compartir experiencias
                        relacionadas con el grabado láser.
                    </p>

                </div>

                <div class="mt-10 rounded-xl border-2 border-dashed border-[#3156A3]/40 bg-slate-50 px-6 py-14 text-center">

                    <p class="text-[#334155]">
                        Próximamente encontrarás aquí las experiencias
                        compartidas por la comunidad.
                    </p>

                </div>

            </div>

        </section>


        <!-- MATERIALES -->
        <section id="materiales" class="border-t border-slate-200 bg-slate-50 px-6 py-16 md:py-20">

            <div class="mx-auto max-w-6xl">

                <div class="text-center">

                    <h2 class="text-3xl font-bold text-[#172554] md:text-4xl">
                        Recursos y materiales
                    </h2>

                    <p class="mx-auto mt-4 max-w-2xl text-lg text-[#334155]">
                        Un espacio destinado a reunir materiales y recursos
                        útiles para la comunidad.
                    </p>

                </div>

                <div class="mt-10 rounded-xl border-2 border-dashed border-[#8050C7]/40 bg-white px-6 py-14 text-center">

                    <p class="text-[#334155]">
                        Próximamente encontrarás aquí recursos y materiales
                        compartidos por la comunidad.
                    </p>

                </div>

            </div>

        </section>


        <!-- INVITACIÓN (solo visitantes) -->
        @guest
            <section class="px-6 py-16">

                <div class="mx-auto max-w-3xl rounded-2xl bg-[linear-gradient(100deg,#3156A3_0%,#8050C7_100%)] p-10 text-center text-white shadow-lg md:p-12">

                    <h2 class="text-3xl font-bold md:text-4xl">
                        Sumate a Comunidad Láser
                    </h2>

                    <p class="mt-4 text-lg text-white/90">
                        Participá de un espacio colaborativo para compartir
                        conocimientos y experiencias sobre tecnologías láser.
                    </p>

                    <a href="{{ route('register') }}"
                        class="mt-8 inline-block rounded-lg bg-white px-7 py-3 font-semibold text-[#3156A3] shadow-sm transition hover:bg-blue-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                        Crear una cuenta
                    </a>

                </div>

            </section>
        @endguest

    </main>


    <!-- FOOTER -->
    <footer class="border-t border-slate-200 bg-slate-50 px-6 py-8">

        <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-5 md:flex-row">

            <a href="#inicio" class="flex min-h-11 items-center gap-3">

                <img
                    src="{{ asset('images/comunidad-laser-simbolo.png') }}"
                    alt=""
                    width="36"
                    height="36"
                    class="h-9 w-9 object-contain">

                <span class="text-lg font-semibold">
                    Comunidad <span class="bg-linear-to-r from-[#3156A3] to-[#8050C7] bg-clip-text text-transparent">Láser</span>
                </span>

            </a>

            <p class="text-center text-sm text-[#334155]">
                Comunidad Láser - Espacio colaborativo sobre grabado láser.
            </p>

            <div class="flex flex-wrap items-center justify-center gap-x-4 gap-y-6 text-sm font-medium">

                @guest
                    <a href="{{ route('login') }}"
                        class="rounded-sm py-3 -my-3 text-[#334155] transition hover:text-[#3156A3] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]">
                        Iniciar sesión
                    </a>

                    <a href="{{ route('register') }}"
                        class="rounded-sm py-3 -my-3 font-semibold text-[#3156A3] transition hover:text-[#8050C7] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]">
                        Registrarse
                    </a>
                @else
                    <a href="{{ route('dashboard') }}"
                        class="rounded-sm py-3 -my-3 font-semibold text-[#3156A3] transition hover:text-[#8050C7] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]">
                        Ir al Dashboard
                    </a>
                @endguest

            </div>

        </div>

    </footer>

</body>
</html>
