<?php

use App\Actions\Experiences\CreateRejectedExperienceCorrection;
use App\Actions\Experiences\GetOwnExperienceDetail;
use App\Models\Experience;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
 * SCRUM-216 — Detalle de una experiencia propia, con el historial de versiones.
 * Datos y autorización: GetOwnExperienceDetail (solo experiencias propias y no borradas; 404 si es ajena, si está
 * borrada o si la revisión pedida es de otra experiencia; 403 sin permiso). Sus excepciones llegan sin capturar,
 * como en ⚡edit y ⚡photos. ?revision=ID muestra una versión anterior; sin el parámetro, la vigente.
 * Vigente o histórica sale de is_latest_revision y la acción "Editar" solo de can_edit: nunca del status.
 * El envío, la eliminación y el versionado se presentan según las banderas del backend.
 */
new class extends Component
{
    #[Locked]
    public int $experience;

    #[Url(except: null)]
    public ?int $revision = null;

    #[Locked]
    public ?int $correctionSourceRevisionId = null;

    public function mount(int $experience): void
    {
        $this->experience = $experience;
    }

    public function createCorrection(CreateRejectedExperienceCorrection $createCorrection): void
    {
        $this->resetErrorBag(['experience', 'revision']);

        $user = $this->user();
        $experience = $user->experiences()->whereKey($this->experience)->firstOrFail();
        abort_if($this->revision !== null && $this->revision !== $this->correctionSourceRevisionId, 404);
        $source = $experience->revisions()->whereKey($this->correctionSourceRevisionId)->firstOrFail();

        try {
            $correction = $createCorrection->execute($user, $source);
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->errors());
            $this->modal('confirm-experience-correction')->close();
            $this->dispatch('experience-correction-failed');

            return;
        }

        session()->flash('my-experience-correction-revision', $correction->id);

        $this->redirectRoute('my-experiences.edit', ['experience' => $experience->id, 'revision' => $correction->id], navigate: true);
    }

    public function render()
    {
        $detail = app(GetOwnExperienceDetail::class)->execute($this->user(), $this->experience, $this->revision);

        // Capture the first rendered revision for this page instance, including when the URL omits the selector.
        $this->correctionSourceRevisionId ??= (int) $detail['revision']['id'];

        $history = collect($detail['revision_history']);
        $latest = $history->sortByDesc(static fn (array $item): int => (int) $item['version_number'])->first();

        return $this->view([
            'detail' => $detail,
            'shown' => $detail['revision'],
            'isLatest' => (bool) $detail['is_latest_revision'],
            'canEdit' => (bool) $detail['can_edit'],
            'latestRevisionId' => $latest['id'] ?? null,
            'latestVersionNumber' => $latest['version_number'] ?? null,
            'latestRevisionSubmitted' => ($latest['submitted_at'] ?? null) !== null,
        ])->title($detail['revision']['title']);
    }

    private function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}; ?>

<div
    class="@container w-full min-w-0"
    @if ($detail['can_start_new_revision'])
        x-data="{
            versionDrafts: {},
            hasOtherVersionDrafts(operation) {
                return Object.entries(this.versionDrafts).some(([group, entries]) =>
                    group !== 'uploads' && Object.entries(entries).some(([item, dirty]) => item !== operation && dirty)
                );
            },
            versionUploadsRunning() {
                return Boolean(this.versionDrafts.uploads?.uploading);
            }
        }"
        x-on:experience-version-drafts="versionDrafts[$event.detail.group] = $event.detail.entries"
    @endif
>
    <header class="mb-5 space-y-2">
        <a
            href="{{ route('my-experiences.index') }}"
            wire:navigate
            class="inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-[#3156A3] hover:text-[#8050C7] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-[#93c5fd] dark:hover:text-[#c4b5fd]"
        >
            <flux:icon.arrow-left class="size-4" aria-hidden="true" />
            {{ __('Volver a mis experiencias') }}
        </a>

        <h1 class="[overflow-wrap:anywhere] text-[1.75rem] font-bold leading-tight tracking-tight text-[#172554] sm:text-[2rem] dark:text-zinc-100">
            {{ $shown['title'] }}
        </h1>

        <div class="flex flex-wrap items-center gap-x-3 gap-y-2 text-sm text-[#475569] dark:text-zinc-400">
            {{-- El estado general usa el envío de la revisión vigente. --}}
            <span data-experience-status-label class="inline-flex flex-wrap items-center gap-x-2 gap-y-1">
                <span>{{ __('Estado de la experiencia:') }}</span>
                <x-experience-status-badge
                    :status="$detail['experience']['status']"
                    :submitted="$latestRevisionSubmitted"
                />
            </span>

            <span data-version-line="{{ $isLatest ? 'latest' : 'historical' }}">
                @if ($isLatest)
                    {{ __('Versión') }} {{ $shown['version_number'] }} {{ __('de') }} {{ $latestVersionNumber }} · {{ __('vigente') }}
                @else
                    {{ __('Versión') }} {{ $shown['version_number'] }} · {{ __('histórica') }}
                @endif
            </span>
        </div>
    </header>

    @php($submissionNotice = session('my-experience-notice'))
    @if (in_array($submissionNotice, ['submitted', 'resubmitted'], true))
        <div
            role="status"
            tabindex="-1"
            data-notice="{{ $submissionNotice }}"
            x-data
            x-init="$nextTick(() => $el.focus())"
            class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-medium text-emerald-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:border-emerald-700/60 dark:bg-emerald-950/40 dark:text-emerald-100"
        >
            {{ $submissionNotice === 'resubmitted'
                ? __('La corrección se reenvió a revisión. Te avisamos cuando tenga una decisión de moderación.')
                : __('La experiencia se envió a revisión. Te avisamos cuando tenga una decisión de moderación.') }}
        </div>
    @endif

    @if (! $isLatest)
        <div role="note" data-historical class="mb-4 rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm leading-relaxed text-[#334155] dark:border-zinc-700 dark:bg-zinc-900/40 dark:text-zinc-300">
            <p>{{ __('Estás viendo una versión anterior. Es de solo lectura.') }}</p>

            <a
                href="{{ route('my-experiences.show', ['experience' => $experience]) }}"
                data-latest-link
                class="mt-2 inline-flex min-h-11 items-center font-semibold text-[#3156A3] underline-offset-2 hover:text-[#8050C7] hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-[#93c5fd] dark:hover:text-[#c4b5fd]"
            >
                {{ __('Ir a la versión vigente') }}
            </a>
        </div>
    @endif

    <div x-data x-on:experience-correction-failed.window="setTimeout(() => $refs.correctionErrors?.focus(), 0)">
        @if ($errors->has('experience') || $errors->has('revision'))
            <div role="alert" tabindex="-1" x-ref="correctionErrors" data-correction-errors class="mb-4 rounded-lg border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-800 focus-visible:outline-2 dark:border-red-800/60 dark:bg-red-950/40 dark:text-red-200">
                <p class="font-semibold">{{ __('No se pudo crear la corrección.') }}</p>
                <ul class="mt-2 list-disc space-y-1 ps-5">
                    @foreach ($errors->get('experience') as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                    @foreach ($errors->get('revision') as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
                <a href="{{ route('my-experiences.show', ['experience' => $experience]) }}" data-correction-latest-link class="mt-2 inline-flex min-h-11 items-center font-semibold underline underline-offset-2">
                    {{ __('Ir a la versión vigente') }}
                </a>
            </div>
        @endif
    </div>

    <div class="flex min-w-0 flex-wrap items-start gap-2.5 [&:has([data-action])]:mb-5">
        @if ($detail['can_create_correction'] && $shown['id'] === $correctionSourceRevisionId)
            <div id="corregir" class="scroll-mt-6 xl:scroll-mt-[calc(var(--app-header-height)_+_1.5rem)]">
                <flux:modal.trigger name="confirm-experience-correction">
                    <flux:button type="button" variant="primary" data-action="correct" class="min-h-11 w-full sm:w-auto [--color-accent:#3156A3] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:focus-visible:outline-[#C4B5FD]">
                        {{ __('Corregir') }}
                    </flux:button>
                </flux:modal.trigger>
                <flux:modal name="confirm-experience-correction" class="w-full max-w-md" data-correction-modal>
                    <div class="grid gap-4">
                        <flux:heading size="lg">{{ __('¿Crear una corrección?') }}</flux:heading>
                        <p class="text-sm leading-relaxed text-[#334155] dark:text-zinc-300">
                            {{ __('Se creará una nueva revisión editable de esta experiencia. La revisión rechazada conservará sus datos, moderaciones y fotografías. Tendrás que cargar al menos una fotografía válida en la nueva revisión antes de reenviarla.') }}
                        </p>
                        <div class="flex flex-col gap-2 sm:flex-row sm:justify-end">
                            <flux:modal.close>
                                <flux:button type="button" variant="ghost" class="min-h-11 w-full sm:w-auto">{{ __('Cancelar') }}</flux:button>
                            </flux:modal.close>
                            <flux:button type="button" variant="primary" wire:click="createCorrection" wire:loading.attr="disabled" wire:target="createCorrection" class="min-h-11 w-full sm:w-auto [--color-accent:#3156A3] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:focus-visible:outline-[#C4B5FD]">
                                {{ __('Confirmar corrección') }}
                            </flux:button>
                        </div>
                    </div>
                </flux:modal>
            </div>
        @endif

        @if ($canEdit)
            <div class="contents" data-actions>
                <flux:button
                    :href="route('my-experiences.edit', ['experience' => $experience, 'revision' => $shown['id']])"
                    wire:navigate
                    variant="outline"
                    icon="pencil-square"
                    data-action="edit"
                    class="min-h-11"
                >
                    {{ __('Editar') }}<span class="sr-only">: {{ $shown['title'] }}</span>
                </flux:button>

                @if (in_array($detail['experience']['status'], [Experience::STATUS_PENDING, Experience::STATUS_REJECTED], true))
                    <div class="[--color-accent:#3156A3] [--color-accent-foreground:white]">
                        <livewire:experience-form.submission
                            :experience-id="$experience"
                            :revision-id="$shown['id']"
                            :is-resubmission="$detail['experience']['status'] === Experience::STATUS_REJECTED"
                            :key="'revision-submission-'.$shown['id']"
                        />
                    </div>
                @endif
            </div>
        @endif

        @if ($detail['can_start_new_revision'])
            <div>
                <flux:button href="#nueva-version" data-action="version" class="min-h-11">
                    {{ __('Generar nueva versión') }}
                </flux:button>
            </div>
        @endif

        @if ($isLatest && $detail['can_delete'])
            <div>
                <livewire:my-experiences.delete-experience
                    :experience-id="$experience"
                    :key="'experience-delete-'.$experience"
                />
            </div>
        @endif
    </div>

    <div class="grid min-w-0 items-start gap-5 @min-[60rem]:grid-cols-[minmax(0,1fr)_clamp(360px,35%,420px)] @min-[60rem]:gap-6">
        <div class="@container/own-revision min-w-0 space-y-5">
            <x-my-experiences.revision-detail :revision="$shown" :show-photos="!$detail['can_start_new_revision']" :side-by-side-photos="true">
                @if ($detail['can_start_new_revision'])
                    <x-slot:gallery>
                        <x-experience-form.section id="fotografias" :title="__('Fotografías')" class="@container/own-photos min-w-0 scroll-mt-6 xl:scroll-mt-[calc(var(--app-header-height)_+_1.5rem)] [&_[data-stored-photos]]:grid-cols-1 @min-[30rem]/own-photos:[&_[data-stored-photos]]:grid-cols-2">
                            <livewire:experience-form.photos
                                :experience-id="$experience"
                                :revision-id="$shown['id']"
                                :can-edit="false"
                                :versioning="true"
                                :key="'approved-photos-'.$shown['id']"
                            />
                        </x-experience-form.section>
                    </x-slot:gallery>
                @endif
            </x-my-experiences.revision-detail>

            @unless ($detail['can_start_new_revision'])
                <x-my-experiences.revision-parameters
                    :technical-parameters="$shown['technical_parameters']"
                    :hatch-configurations="$shown['hatch_configurations']"
                />
            @endunless

            @if ($detail['can_start_new_revision'])
                <x-experience-form.section
                    id="nueva-version"
                    :title="__('Preparar cambios para una nueva versión')"
                    class="scroll-mt-6 xl:scroll-mt-[calc(var(--app-header-height)_+_1.5rem)]"
                >
                    <livewire:experience-form.revision-content
                        :experience-id="$experience"
                        :revision-id="$shown['id']"
                        :versioning="true"
                        :key="'approved-version-'.$shown['id']"
                    />
                </x-experience-form.section>

                <livewire:experience-form.version-collections
                    :experience-id="$experience"
                    :revision-id="$shown['id']"
                    :key="'approved-collections-'.$shown['id']"
                />
            @endif
        </div>

        <div class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-800">
            <x-my-experiences.revision-history
                :revisions="$detail['revision_history']"
                :current-revision-id="$shown['id']"
                :latest-revision-id="$latestRevisionId"
                :base-url="route('my-experiences.show', ['experience' => $experience])"
            />
        </div>
    </div>
</div>
