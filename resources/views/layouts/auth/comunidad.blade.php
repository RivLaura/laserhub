<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-[#101114] text-white antialiased">
        <div class="flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10">
            <div class="flex w-full max-w-md flex-col gap-6">

                <!-- Marca -->
                <a href="{{ route('home') }}" class="flex flex-col items-center gap-3" wire:navigate>
                    <img
                        src="{{ asset('images/comunidad-laser-simbolo.png') }}"
                        alt="Logo Comunidad Láser"
                        width="48"
                        height="48"
                        class="h-12 w-12 object-contain">

                    <span class="text-lg font-semibold">
                        Comunidad <span class="text-orange-500">Láser</span>
                    </span>
                </a>

                <!-- Superficie del formulario -->
                <div class="w-full rounded-xl border border-white/10 bg-[#15161a] px-6 py-8 sm:px-8">
                    <div class="flex flex-col gap-6">
                        {{ $slot }}
                    </div>
                </div>

            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
