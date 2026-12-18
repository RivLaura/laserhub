<x-layouts::auth.comunidad :title="__('Verificar correo electrónico')">
    <div class="flex flex-col gap-6 text-center">

        <!-- Icono decorativo -->
        <span aria-hidden="true"
            class="mx-auto inline-flex h-12 w-12 items-center justify-center rounded-xl bg-brand/10 text-brand">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round" class="h-6 w-6">
                <rect x="2" y="4" width="20" height="16" rx="2" />
                <path d="m2 7 10 6 10-6" />
            </svg>
        </span>

        <div class="flex w-full flex-col">
            <h1 class="font-display text-[2.5rem] leading-none font-extrabold tracking-[-0.03em] text-night">
                {{ __('Verificá tu dirección de correo electrónico') }}
            </h1>

            <p class="mt-3 leading-relaxed text-slate-600">
                {{ __('Para verificar tu cuenta, abrí el enlace de verificación que recibas por correo electrónico.') }}
            </p>

            <p class="mt-2 text-sm text-slate-600">
                {{ __('Si no encontrás el mensaje, revisá también la carpeta de spam o correo no deseado.') }}
            </p>
        </div>

        @if (session('status') == 'verification-link-sent')
            <div role="status"
                class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700">
                {{ __('Enviamos un nuevo enlace de verificación al correo electrónico que ingresaste durante el registro.') }}
            </div>
        @elseif (session('status') === \App\Models\User::VERIFICATION_MAIL_FAILED)
            <div role="alert">
                {{ __('No pudimos enviar el correo de verificación. Volvé a solicitarlo en unos minutos.') }}
            </div>
        @endif

        <div class="flex flex-col gap-3">

            <form method="POST" action="{{ route('verification.send') }}">
                @csrf
                <button
                    type="submit"
                    class="w-full rounded-[6px] bg-grafito! hover:bg-[#2C333A]! shadow-[0_3px_0_#000] px-7 py-3 font-semibold text-white transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam">
                    {{ __('Reenviar correo de verificación') }}
                </button>
            </form>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button
                    type="submit"
                    data-test="logout-button"
                    class="w-full rounded-lg border border-slate-300 px-7 py-3 font-medium text-ink transition hover:border-brand hover:text-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam">
                    {{ __('Cerrar sesión') }}
                </button>
            </form>

        </div>

    </div>
</x-layouts::auth.comunidad>
