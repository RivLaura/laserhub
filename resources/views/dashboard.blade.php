<x-layouts::app :title="__('Inicio de la comunidad')">
    <div class="mx-auto w-full max-w-[100rem] space-y-5 px-3 py-5 sm:px-6 sm:py-6">
        <div class="flex items-start gap-3 rounded-lg bg-[#E5EDFB] px-4 py-3 dark:bg-[#3156A3]/25">
            <flux:icon.user-group class="mt-0.5 size-6 shrink-0 text-[#3156A3] dark:text-blue-200" aria-hidden="true" />
            <div>
                <p class="text-lg font-bold">¡Bienvenido a Comunidad Láser!</p>
                <p class="text-sm text-[#334155] dark:text-zinc-200">Explorá, compartí y consultá experiencias junto a la comunidad.</p>
            </div>
        </div>

        @if (! auth()->user()->hasVerifiedEmail())
            <div class="rounded-lg border border-amber-200 bg-amber-50 px-5 py-4 text-sm text-amber-800 dark:border-amber-700/60 dark:bg-amber-950/40 dark:text-amber-200" role="status">
                <p class="font-semibold">
                    Tu correo electrónico aún no está verificado.
                </p>

                <p class="mt-1">
                    Algunas funcionalidades comunitarias requieren verificar tu correo electrónico antes de poder usarlas.
                </p>

                <form method="POST" action="{{ route('verification.send') }}" class="mt-4">
                    @csrf

                    <button
                        type="submit"
                        class="rounded-lg bg-[#3156A3] px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-[#2a4a8c] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]"
                    >
                        Reenviar correo de verificación
                    </button>
                </form>

                @if (session('status') === 'verification-link-sent')
                    <p class="mt-3 text-xs font-medium text-emerald-700 dark:text-emerald-300">
                        Enviamos un nuevo enlace de verificación a tu correo electrónico.
                    </p>
                @elseif (session('status') === \App\Models\User::VERIFICATION_MAIL_FAILED)
                    <p role="alert" class="mt-3 text-sm font-medium">No pudimos enviar el correo de verificación.</p>
                @endif
            </div>
        @endif

        <livewire:pages::experiences.index :embedded="true" />
    </div>
</x-layouts::app>
