<x-layouts::app :title="__('Inicio de la comunidad')">
    <div class="mx-auto w-full max-w-[100rem] space-y-5 px-3 py-5 sm:px-6 sm:py-6">
        <div class="relative isolate flex items-center gap-4 overflow-hidden rounded-2xl bg-night px-5 py-4 text-white">
            <div aria-hidden="true" class="pointer-events-none absolute -top-16 right-0 -z-10 h-40 w-96 rounded-full bg-beam/40 blur-[80px]"></div>
            <span aria-hidden="true" class="grid size-10 shrink-0 place-items-center rounded-full bg-white/10">
                <flux:icon.user-group class="size-5 text-beam-300" />
            </span>
            <div>
                <p class="font-semibold">¡Bienvenido a Comunidad Láser!</p>
                <p class="text-sm text-white/65">Explorá, compartí y consultá experiencias junto a la comunidad.</p>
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
                        class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam"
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
