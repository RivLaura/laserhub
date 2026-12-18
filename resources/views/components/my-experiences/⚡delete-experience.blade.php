<?php

use App\Actions\Experiences\DeleteExperience;
use App\Models\Experience;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public int $experienceId;

    /** En el listado se muestra solo el ícono del tacho (con su nombre para lectores de pantalla). */
    #[Locked]
    public bool $compact = false;

    #[Locked]
    public string $experienceTitle = '';

    public function mount(int $experienceId, bool $compact = false, string $experienceTitle = ''): void
    {
        $this->experienceId = $experienceId;
        $this->compact = $compact;
        $this->experienceTitle = $experienceTitle;
        $user = $this->user();

        Gate::forUser($user)->authorize('delete', $this->experience($user));
    }

    public function confirmDeletion(DeleteExperience $deleteExperience): void
    {
        $this->resetErrorBag('deletion');
        $user = $this->user();
        $experience = $this->experience($user);

        try {
            $deleteExperience->execute($user, $experience);
        } catch (QueryException $exception) {
            $this->deletionFailed($exception);

            return;
        }

        if (! $experience->trashed()) {
            $this->deletionFailed(new RuntimeException('Experience soft delete was cancelled.'));

            return;
        }

        session()->flash('my-experience-notice', 'deleted');

        $this->redirectRoute('my-experiences.index', navigate: true);
    }

    private function deletionFailed(RuntimeException $exception): void
    {
        report($exception);

        $this->addError('deletion', __('No pudimos eliminar la experiencia. Volvé a intentarlo.'));
    }

    private function experience(User $user): Experience
    {
        return $user->experiences()->whereKey($this->experienceId)->firstOrFail();
    }

    private function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}; ?>

<div>
    <flux:modal.trigger :name="'confirm-experience-delete-'.$experienceId">
        @if ($compact)
            <flux:tooltip :content="__('Eliminar')">
                <flux:button
                    type="button"
                    variant="ghost"
                    icon="trash"
                    square
                    data-action="delete"
                    :aria-label="__('Eliminar').($experienceTitle !== '' ? ': '.$experienceTitle : '')"
                    class="size-10 border border-red-300 bg-white text-red-700 hover:bg-red-50 hover:text-red-800 dark:border-red-800/70 dark:bg-zinc-800 dark:text-red-300 dark:hover:bg-red-950/40 dark:hover:text-red-200"
                />
            </flux:tooltip>
        @else
            <flux:button type="button" variant="ghost" icon="trash" data-action="delete" class="min-h-10 w-full border border-red-300 text-red-700 hover:bg-red-50 hover:text-red-800 sm:w-auto dark:border-red-800/70 dark:text-red-300 dark:hover:bg-red-950/40 dark:hover:text-red-200">
                {{ __('Eliminar') }}<span class="sr-only"> {{ __('experiencia') }}</span>
            </flux:button>
        @endif
    </flux:modal.trigger>

    <flux:modal :name="'confirm-experience-delete-'.$experienceId" class="w-full max-w-md" data-experience-delete-modal>
        <div class="grid gap-4">
            <flux:heading size="lg">{{ __('¿Eliminar la experiencia completa?') }}</flux:heading>
            <flux:text>
                {{ __('La experiencia y todas sus versiones desaparecerán de las vistas de gestión. Si estaba publicada, dejará de estar disponible en la comunidad. También dejará de ser una fuente publicable del asistente. Las revisiones y las decisiones de moderación se conservarán internamente.') }}
            </flux:text>

            <flux:error name="deletion" />

            <div class="flex flex-col gap-2 sm:flex-row sm:justify-end">
                <flux:modal.close>
                    <flux:button type="button" variant="ghost" data-experience-delete-cancel class="min-h-11 w-full sm:w-auto">
                        {{ __('Cancelar') }}
                    </flux:button>
                </flux:modal.close>

                <flux:button
                    type="button"
                    variant="danger"
                    wire:click="confirmDeletion"
                    wire:loading.attr="disabled"
                    wire:target="confirmDeletion"
                    data-experience-delete-confirm
                    class="min-h-11 w-full sm:w-auto"
                >
                    <span wire:loading.remove wire:target="confirmDeletion">{{ __('Confirmar eliminación') }}</span>
                    <span wire:loading wire:target="confirmDeletion">{{ __('Eliminando…') }}</span>
                </flux:button>
            </div>
        </div>
    </flux:modal>
</div>
