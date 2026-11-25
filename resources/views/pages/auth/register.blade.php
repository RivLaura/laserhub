<x-layouts::auth.comunidad :title="__('Registro')">
    <div class="flex flex-col gap-6">

        <div class="flex w-full flex-col text-center">
            <h1 class="text-3xl font-bold text-[#172554]">
                {{ __('Crear una cuenta') }}
            </h1>
            <p class="mt-2 text-slate-600">
                {{ __('Completá tus datos para crear tu cuenta.') }}
            </p>
        </div>

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('register.store') }}" class="auth-fields flex flex-col gap-6">
            @csrf
            <!-- Nombre -->
            <flux:input
                name="name"
                :label="__('Nombre')"
                :value="old('name')"
                type="text"
                required
                autofocus
                autocomplete="given-name"
                :placeholder="__('Nombre')"
            />

            <!-- Apellido -->
            <flux:input
                name="last_name"
                :label="__('Apellido')"
                :value="old('last_name')"
                type="text"
                required
                autocomplete="family-name"
                :placeholder="__('Apellido')"
            />

            <!-- Email Address -->
            <flux:input
                name="email"
                :label="__('Correo electrónico')"
                :value="old('email')"
                type="email"
                required
                autocomplete="email"
                placeholder="email@example.com"
            />

            <!-- Contraseña -->
            <flux:input
                name="password"
                :label="__('Contraseña')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Contraseña')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <!-- Confirmar contraseña -->
            <flux:input
                name="password_confirmation"
                :label="__('Confirmar contraseña')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Confirmar contraseña')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <div class="flex items-center justify-end">
                <button
                    type="submit"
                    data-test="register-user-button"
                    class="w-full rounded-lg bg-[linear-gradient(100deg,#3156A3_0%,#8050C7_100%)] px-7 py-3 font-semibold text-white shadow-sm transition hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]">
                    {{ __('Crear cuenta') }}
                </button>
            </div>
        </form>

        <div class="space-x-1 rtl:space-x-reverse text-center text-sm text-slate-600">
            <span>{{ __('¿Ya tenés una cuenta?') }}</span>
            <a href="{{ route('login') }}" wire:navigate
                class="inline-flex min-h-11 items-center font-medium text-[#3156A3] transition hover:text-[#8050C7]">
                {{ __('Iniciá sesión') }}
            </a>
        </div>
    </div>

    {{-- SCRUM-69: el toggle de Flux mide 32px; se eleva a 44px sin tocar el vendor. --}}
    <style>
        .auth-fields button[aria-label="Toggle password visibility"] {
            min-width: 44px;
            min-height: 44px;
        }
    </style>
</x-layouts::auth.comunidad>
