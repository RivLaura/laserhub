<?php

use App\Actions\Experiences\ResolveEditableExperienceRevision;
use App\Actions\Experiences\SubmitExperienceRevision;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/*
 * SCRUM-216 — Envío de la revisión editable a moderación (componente anidado en "Mis experiencias" y en
 * "Editar experiencia"), con confirmación en un modal de Flux.
 * Al confirmar: ResolveEditableExperienceRevision (404 si no existe o es ajena, 403 si ya no es editable) y después
 * SubmitExperienceRevision. La vista no decide nada: no mira la cantidad de fotos ni valida el contenido; si la
 * Action rechaza el envío, sus mensajes se muestran en un aviso con foco.
 *
 * Alcance: solo el primer envío de una experiencia "pending" (incluida la nueva versión de una aprobada, que ya
 * queda en pending). OwnExperienceController::submit usa ResubmitRejectedExperience cuando la experiencia está
 * "rejected" y SubmitExperienceRevision en los demás casos. El reenvío de una rechazada corregida es de SCRUM-217:
 * por eso las pantallas montan este componente solo con can_edit y estado pending.
 * Uso: <livewire:experience-form.submission :experience-id :revision-id />
 */
new class extends Component
{
    /** Claves que devuelve SubmitExperienceRevision, en el orden en que se muestran. */
    private const array ERROR_KEYS = ['experience', 'revision', 'title', 'description', 'result', 'photos'];

    #[Locked]
    public int $experienceId;

    #[Locked]
    public int $revisionId;

    public function submit(
        ResolveEditableExperienceRevision $resolveRevision,
        SubmitExperienceRevision $submitRevision,
    ): void {
        $this->resetErrorBag();

        $user = $this->user();
        $revision = $resolveRevision->execute($user, $this->experienceId, $this->revisionId);

        try {
            $submitRevision->execute($user, $revision);
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->errors());
            $this->modal('confirm-revision-submission')->close();
            $this->dispatch('revision-submission-failed');

            return;
        }

        session()->flash('my-experience-notice', 'submitted');

        $this->redirectRoute('my-experiences.show', ['experience' => $this->experienceId, 'revision' => $this->revisionId], navigate: true);
    }

    public function render()
    {
        $messages = [];

        foreach (self::ERROR_KEYS as $key) {
            foreach ($this->getErrorBag()->get($key) as $message) {
                $messages[] = ['key' => $key, 'message' => $message];
            }
        }

        return $this->view([
            'messages' => $messages,
            'photosFailed' => $this->getErrorBag()->has('photos'),
        ]);
    }

    private function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}; ?>

{{-- Si el envío falla: después de que el modal se cierre y el navegador devuelva el foco al botón, se lo pasamos al aviso. --}}
<div
    class="grid gap-4"
    data-submission
    x-data
    x-on:revision-submission-failed.window="
        setTimeout(() => {
            const alert = $el.querySelector('#revision-submission-errors');
            if (alert) {
                alert.focus({ preventScroll: true });
                alert.scrollIntoView({ block: 'start' });
            }
        }, 0)
    "
>
    @if ($messages !== [])
        <div
            id="revision-submission-errors"
            role="alert"
            tabindex="-1"
            data-submission-errors
            class="scroll-mt-6 rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:border-red-800/60 dark:bg-red-950/40 dark:text-red-200"
        >
            <p class="font-semibold">{{ __('No se pudo enviar a revisión:') }}</p>

            <ul class="mt-2 list-disc space-y-1 ps-5">
                @foreach ($messages as $error)
                    <li data-error-key="{{ $error['key'] }}">{{ $error['message'] }}</li>
                @endforeach
            </ul>

            @if ($photosFailed)
                <a
                    href="{{ route('my-experiences.edit', ['experience' => $experienceId, 'revision' => $revisionId]) }}#fotografias"
                    data-photos-link
                    class="mt-3 inline-flex min-h-11 items-center font-semibold text-[#3156A3] underline-offset-2 hover:text-[#8050C7] hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-[#93c5fd] dark:hover:text-[#c4b5fd]"
                >
                    {{ __('Ir a Fotografías') }}
                </a>
            @endif
        </div>
    @endif

    <div class="flex flex-col gap-3 sm:flex-row">
        <flux:modal.trigger name="confirm-revision-submission">
            <flux:button type="button" variant="primary" icon="paper-airplane" data-submission-open class="min-h-11 w-full sm:w-auto">
                {{ __('Enviar a revisión') }}
            </flux:button>
        </flux:modal.trigger>
    </div>

    <flux:modal name="confirm-revision-submission" class="w-full max-w-md" data-submission-modal>
        <div class="grid gap-4">
            <flux:heading size="lg">{{ __('¿Enviar a revisión?') }}</flux:heading>

            <p class="text-sm leading-relaxed text-[#334155] dark:text-zinc-300">
                {{ __('Una vez enviada, no vas a poder editar esta versión hasta que se modere.') }}
                {{ __('Se envía lo que ya está guardado; guardá antes tus cambios pendientes.') }}
            </p>

            {{-- "Cancelar" va primero en el DOM: es el que recibe el foco al abrir (como en el borrado de fotos). --}}
            <div class="flex flex-col gap-2 sm:flex-row sm:justify-end">
                <flux:modal.close>
                    <flux:button type="button" variant="ghost" data-submission-cancel class="min-h-11 w-full sm:w-auto">{{ __('Cancelar') }}</flux:button>
                </flux:modal.close>

                <flux:button
                    type="button"
                    variant="primary"
                    data-submission-confirm
                    class="min-h-11 w-full sm:w-auto"
                    wire:click="submit"
                    wire:loading.attr="disabled"
                    wire:target="submit"
                >
                    {{ __('Confirmar envío') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>
</div>
