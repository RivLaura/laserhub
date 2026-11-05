<x-layouts::auth.comunidad :title="__('Iniciar sesión')">
    <div class="flex flex-col gap-6">

        <div class="flex w-full flex-col text-center">
            <h1 class="text-3xl font-bold text-white">
                {{ __('Iniciar sesión') }}
            </h1>
            <p class="mt-2 text-gray-300">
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
                        class="absolute top-0 end-0 text-sm font-medium text-orange-500 transition hover:text-orange-400">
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
                    class="w-full rounded-lg bg-orange-500 px-7 py-3 font-semibold text-white transition hover:bg-orange-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-orange-500">
                    {{ __('Ingresar') }}
                </button>
            </div>
        </form>

        <div class="space-x-1 rtl:space-x-reverse text-center text-sm text-gray-300">
            <span>{{ __('¿Todavía no tenés una cuenta?') }}</span>
            <a href="{{ route('register') }}" wire:navigate
                class="font-medium text-orange-500 transition hover:text-orange-400">
                {{ __('Registrate') }}
            </a>
        </div>
    </div>

    @php
        /*
         | Ajuste de contraste de SCRUM-57.
         |
         | Root cause: el JS de Flux (@fluxAppearance) aplica el esquema "system";
         | cuando el sistema operativo del usuario está en modo claro, remueve la
         | clase `dark` del <html> y las utilidades dark:* de Flux quedan inactivas.
         | El resultado sobre la tarjeta oscura (#15161a): etiquetas zinc-800
         | (#262626) y texto tipeado zinc-700 (#404040), casi invisibles.
         |
         | Las reglas siguientes quedan fuera de cualquier @layer (CSS sin capa),
         | por lo que prevalecen sobre las utilidades de Tailwind y flux.css en
         | los dos modos, y usan los mismos ganchos que usa resources/css/app.css
         | ([data-flux-label], input[data-flux-control]).
         */
    @endphp
    <style>
        .auth-fields {
            /* Acento claro coherente con el tema dark del proyecto:
               anillo de foco visible y casilla marcada legible. */
            --color-accent: var(--color-gray-100);
            --color-accent-foreground: var(--color-gray-900);
        }

        /* Etiquetas de campos (incluye la de la casilla «Recordarme»). */
        .auth-fields [data-flux-label] {
            color: var(--color-gray-200);
        }

        /* Texto ingresado en los campos. */
        .auth-fields input[data-flux-control] {
            color: var(--color-gray-100);
        }

        /* Texto indicativo (placeholder). */
        .auth-fields input[data-flux-control]::placeholder {
            color: var(--color-gray-400);
        }

        /* Foco visible.
           app.css define el anillo en @layer base, pero la utilidad shadow-xs
           (capa utilities) pisa la box-shadow del anillo y outline-hidden lo
           deja en transparente: el foco quedaba invisible en los dos modos. */
        .auth-fields input:focus[data-flux-control],
        .auth-fields ui-checkbox:focus-visible {
            outline: 2px solid var(--color-orange-500);
            outline-offset: 2px;
        }
    </style>
</x-layouts::auth.comunidad>
