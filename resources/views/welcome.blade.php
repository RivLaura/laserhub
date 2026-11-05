<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Comunidad Láser</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-screen bg-[#101114] text-white">

    <!-- HEADER -->
    <header class="border-b border-white/10 bg-[#15161a]">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-6 py-4">

            <!-- LOGO -->
            <a href="#inicio" class="flex items-center gap-3">
                <img
                    src="{{ asset('images/comunidad-laser-simbolo.png') }}"
                    alt="Logo Comunidad Láser"
                    class="h-10 w-10 object-contain">

                <span class="text-xl font-bold">
                    Comunidad <span class="text-orange-500">Láser</span>
                </span>
            </a>

            <!-- NAVEGACIÓN -->
            <nav aria-label="Navegación principal"
                class="flex flex-wrap items-center gap-x-8 gap-y-3 text-sm text-gray-300">

                <a href="#inicio" class="transition hover:text-orange-400">
                    Inicio
                </a>

                <a href="#informacion" class="transition hover:text-orange-400">
                    Información
                </a>

                <a href="#experiencias" class="transition hover:text-orange-400">
                    Experiencias
                </a>

                <a href="#materiales" class="transition hover:text-orange-400">
                    Materiales
                </a>

            </nav>

            <!-- ACCESOS -->
            <div class="flex items-center gap-3">

                <a href="/login"
                    class="rounded-lg border border-white/20 px-4 py-2 text-sm font-medium transition hover:bg-white/10">
                    Iniciar sesión
                </a>

                <a href="/register"
                    class="rounded-lg bg-orange-500 px-4 py-2 text-sm font-semibold text-white transition hover:bg-orange-600">
                    Registrarse
                </a>

            </div>

        </div>
    </header>


    <!-- CONTENIDO PRINCIPAL -->
    <main>

        <!-- HERO -->
        <section id="inicio" class="px-6 py-8 text-center md:py-10">

            <div class="mx-auto max-w-4xl">

                <span class="inline-block rounded-full border border-orange-500/30 bg-orange-500/10 px-6 py-2 text-lg font-semibold text-orange-400">
                    Bienvenido a Comunidad Láser
                </span>

                <h1 class="mt-6 text-4xl font-bold leading-tight tracking-tight md:text-6xl">
                    Un espacio para
                    <span class="text-orange-500">compartir</span>
                    y conectar.
                </h1>

                <p class="mx-auto mt-6 max-w-3xl text-lg leading-relaxed text-gray-400 md:text-xl">
                    Una plataforma colaborativa para reunir, organizar y consultar
                    conocimientos, experiencias y recursos relacionados con el
                    grabado láser.
                </p>

                <a href="#informacion"
                    class="mt-6 inline-block rounded-lg bg-orange-500 px-7 py-3 font-semibold text-white transition hover:bg-orange-600">
                    Conocer la plataforma
                </a>

            </div>

        </section>


        <!-- INFORMACIÓN GENERAL -->
        <section id="informacion" class="border-t border-white/10 px-6 pt-14 pb-20 md:pt-20 md:pb-28">

            <div class="mx-auto max-w-7xl">

                <div class="mb-14 text-center">

                    <h2 class="text-3xl font-bold md:text-4xl">
                        ¿Qué es Comunidad Láser?
                    </h2>

                    <p class="mx-auto mt-5 max-w-3xl text-lg leading-relaxed text-gray-400">
                        Comunidad Láser es una plataforma para que los
                        integrantes de una comunidad compartan experiencias,
                        conocimientos y recursos relacionados con el uso de
                        tecnologías láser.
                    </p>

                </div>

                <div class="grid grid-cols-1 gap-6 md:grid-cols-3">

                    <article class="rounded-xl border border-white/10 bg-[#191a1f] p-7">

                        <h3 class="text-xl font-semibold text-orange-400">
                            Compartir experiencias
                        </h3>

                        <p class="mt-4 leading-relaxed text-gray-400">
                            Un espacio para conocer proyectos, procesos y
                            aprendizajes relacionados con el uso de
                            tecnologías láser.
                        </p>

                    </article>

                    <article class="rounded-xl border border-white/10 bg-[#191a1f] p-7">

                        <h3 class="text-xl font-semibold text-orange-400">
                            Intercambiar conocimientos
                        </h3>

                        <p class="mt-4 leading-relaxed text-gray-400">
                            Un espacio para compartir y consultar ideas,
                            técnicas y conocimientos relacionados con las
                            tecnologías láser.
                        </p>

                    </article>

                    <article class="rounded-xl border border-white/10 bg-[#191a1f] p-7">

                        <h3 class="text-xl font-semibold text-orange-400">
                            Acceder a recursos
                        </h3>

                        <p class="mt-4 leading-relaxed text-gray-400">
                            Un espacio destinado a reunir materiales y
                            recursos relacionados con las tecnologías láser.
                        </p>

                    </article>

                </div>

            </div>

        </section>


        <!-- EXPERIENCIAS -->
        <section id="experiencias" class="border-t border-white/10 px-6 py-20 md:py-28">

            <div class="mx-auto max-w-7xl">

                <div class="text-center">

                    <h2 class="text-3xl font-bold md:text-4xl">
                        Experiencias de la comunidad
                    </h2>

                    <p class="mx-auto mt-5 max-w-2xl text-lg text-gray-400">
                        Un espacio para descubrir y compartir experiencias
                        relacionadas con el grabado láser.
                    </p>

                </div>

                <div class="mt-12 rounded-xl border border-dashed border-white/20 bg-[#191a1f] px-6 py-14 text-center">

                    <p class="text-gray-400">
                        Próximamente encontrarás aquí las experiencias
                        compartidas por la comunidad.
                    </p>

                </div>

            </div>

        </section>


        <!-- MATERIALES -->
        <section id="materiales" class="border-t border-white/10 px-6 py-20 md:py-28">

            <div class="mx-auto max-w-7xl">

                <div class="text-center">

                    <h2 class="text-3xl font-bold md:text-4xl">
                        Recursos y materiales
                    </h2>

                    <p class="mx-auto mt-5 max-w-2xl text-lg text-gray-400">
                        Un espacio destinado a reunir materiales y recursos
                        útiles para la comunidad.
                    </p>

                </div>

                <div class="mt-12 rounded-xl border border-dashed border-white/20 bg-[#191a1f] px-6 py-14 text-center">

                    <p class="text-gray-400">
                        Próximamente encontrarás aquí recursos y materiales
                        compartidos por la comunidad.
                    </p>

                </div>

            </div>

        </section>


        <!-- INVITACIÓN -->
        <section class="border-t border-white/10 px-6 py-20 text-center md:py-28">

            <div class="mx-auto max-w-3xl">

                <h2 class="text-3xl font-bold md:text-4xl">
                    Sumate a Comunidad Láser
                </h2>

                <p class="mt-5 text-lg text-gray-400">
                    Participá de un espacio colaborativo para compartir
                    conocimientos y experiencias sobre grabado láser.
                </p>

                <a href="/register"
                    class="mt-8 inline-block rounded-lg bg-orange-500 px-7 py-3 font-semibold text-white transition hover:bg-orange-600">
                    Crear una cuenta
                </a>

            </div>

        </section>

    </main>


    <!-- FOOTER -->
    <footer class="border-t border-white/10 bg-[#15161a] px-6 py-8">

        <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-5 md:flex-row">

            <a href="#inicio" class="flex items-center gap-3">

                <img
                    src="{{ asset('images/comunidad-laser-simbolo.png') }}"
                    alt=""
                    class="h-9 w-9 object-contain">

                <span class="text-lg font-semibold">
                    Comunidad <span class="text-orange-500">Láser</span>
                </span>

            </a>

            <p class="text-center text-sm text-gray-500">
                Comunidad Láser - Espacio colaborativo sobre grabado láser.
            </p>

        </div>

    </footer>

</body>
</html>
