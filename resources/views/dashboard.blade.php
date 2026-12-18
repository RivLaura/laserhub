<x-layouts::app :title="__('Inicio de la comunidad')">
    <div class="mx-auto w-full max-w-[88rem] space-y-5 px-5 py-6 sm:px-8 sm:py-8">
        <div class="flex items-center gap-4 rounded-[10px] border-s-4 border-ventana bg-white px-5 py-4 text-grafito shadow-[0_0_0_1px_rgb(28_33_38/0.08)] dark:bg-zinc-800 dark:text-zinc-100">
            <span aria-hidden="true" class="grid size-10 shrink-0 place-items-center rounded-[6px] bg-aluminio-100 dark:bg-zinc-700">
                <flux:icon.user-group class="size-5 text-ventana-700 dark:text-beam-300" />
            </span>
            <div>
                <p class="font-semibold">¡Bienvenido a Comunidad Láser!</p>
                <p class="text-sm text-grafito-500 dark:text-zinc-400">Explorá, compartí y consultá experiencias junto a la comunidad.</p>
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
