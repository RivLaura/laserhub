<x-layouts::auth.comunidad :title="__('Iniciar sesión')">
    <div class="flex flex-col gap-6">

        <div class="flex w-full flex-col text-center">
            <h1 class="text-3xl font-bold text-[#172554]">
                {{ __('Iniciar sesión') }}
            </h1>
            <p class="mt-2 text-slate-600">
                {{ __('Ingresá tu correo electrónico y contraseña para acceder a tu cuenta') }}
            </p>
        </div>

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('login.store') }}" class="auth-fields flex flex-col gap-6">
            @csrf

            <!-- Correo electrónico -->
            <flux:input
                name="email"
                :label="__('Correo electrónico')"
                :value="old('email')"
                type="email"
                required
                autofocus
                autocomplete="email"
                placeholder="email@example.com"
            />

            <!-- Contraseña -->
            <div class="relative">
                <flux:input
                    name="password"
                    :label="__('Contraseña')"
                    type="password"
                    required
                    autocomplete="current-password"
                    :placeholder="__('Contraseña')"
                    viewable
                />

                @if (Route::has('password.request'))
                    <a href="{{ route('password.request') }}" wire:navigate
                        class="absolute -top-6 end-0 flex h-11 items-start text-sm font-medium text-[#3156A3] transition hover:text-[#8050C7]">
                        {{ __('¿Olvidaste tu contraseña?') }}
                    </a>
                @endif
            </div>

            <!-- Recordarme -->
            <flux:checkbox name="remember" :label="__('Recordarme')" :checked="old('remember')" />

            <div class="flex items-center justify-end">
                <button
                    type="submit"
                    data-test="login-button"
                    class="w-full rounded-lg bg-[linear-gradient(100deg,#3156A3_0%,#8050C7_100%)] px-7 py-3 font-semibold text-white shadow-sm transition hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]">
                    {{ __('Ingresar') }}
                </button>
            </div>
        </form>

        <div class="space-x-1 rtl:space-x-reverse text-center text-sm text-slate-600">
            <span>{{ __('¿Todavía no tenés una cuenta?') }}</span>
            <a href="{{ route('register') }}" wire:navigate
                class="inline-flex min-h-11 items-center font-medium text-[#3156A3] transition hover:text-[#8050C7]">
                {{ __('Registrate') }}
            </a>
        </div>

    </div>

    @php
        /*
         | Contraste y foco sobre tarjeta blanca (SCRUM-190).
         |
         | El acento de Flux ahora lo fija el layout (--color-accent azul #3156A3),
         | que gobierna el anillo de foco de app.css (ring-accent) y los controles.
         | La utilidad shadow-xs de Flux pisa la box-shadow del anillo de foco
         | (mismo root cause documentado en SCRUM-57), así que el foco se refuerza
         | con outline azul usando los mismos ganchos del CSS de app.css.
         */
    @endphp
    <style>
        .auth-fields input:focus[data-flux-control],
        .auth-fields ui-checkbox:focus-visible {
            outline: 2px solid #3156A3;
            outline-offset: 2px;
        }

        /* SCRUM-69: el toggle de Flux mide 32px; se eleva a 44px sin tocar el vendor. */
        .auth-fields button[aria-label="Toggle password visibility"] {
            min-width: 44px;
            min-height: 44px;
        }
    </style>
</x-layouts::auth.comunidad>
