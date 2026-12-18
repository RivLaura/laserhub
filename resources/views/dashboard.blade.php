<x-layouts::app :title="__('Inicio de la comunidad')">
    <div class="mx-auto w-full max-w-[100rem] space-y-5 px-3 py-5 sm:px-6 sm:py-6">
        @php($member = auth()->user())
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-[var(--radius-panel)] border border-rule bg-paper px-5 py-4 dark:border-zinc-700 dark:bg-zinc-800">
            <div>
                <p class="font-display text-xl font-semibold text-ink dark:text-zinc-100">Hola, {{ $member->name }}</p>
                <p class="text-sm text-muted dark:text-zinc-300">Buscá parámetros probados o documentá lo que te funcionó.</p>
            </div>
            @can('create', \App\Models\Experience::class)
                <a href="{{ route('my-experiences.create') }}" wire:navigate class="inline-flex min-h-11 items-center gap-2 rounded-[var(--radius-control)] bg-ink px-4 text-sm font-semibold text-white transition-colors hover:bg-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam">
                    <flux:icon.plus class="size-4" aria-hidden="true" />
                    Publicar experiencia
                </a>
            @endcan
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
