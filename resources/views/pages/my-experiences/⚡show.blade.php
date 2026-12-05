<?php

use App\Actions\Experiences\GetOwnExperienceDetail;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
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

    public function mount(int $experience): void
    {
        $this->experience = $experience;
    }

    public function render()
    {
        $detail = app(GetOwnExperienceDetail::class)->execute($this->user(), $this->experience, $this->revision);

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
    class="mx-auto w-full max-w-4xl lg:px-3"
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
    <div class="mb-8">
        <a
            href="{{ route('my-experiences.index') }}"
            wire:navigate
            class="inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-[#3156A3] hover:text-[#8050C7] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-[#93c5fd] dark:hover:text-[#c4b5fd]"
        >
            <flux:icon.arrow-left class="size-4" aria-hidden="true" />
            {{ __('Volver a mis experiencias') }}
        </a>

        <h1 class="mt-2 break-words text-3xl font-bold leading-tight tracking-tight text-[#172554] sm:text-4xl dark:text-zinc-100">
            {{ $shown['title'] }}
        </h1>

        <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2 text-sm text-[#475569] dark:text-zinc-400">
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
    </div>

    @if (session('my-experience-notice') === 'submitted')
        <div
            role="status"
            tabindex="-1"
            data-notice="submitted"
            x-data
            x-init="$nextTick(() => $el.focus())"
            class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-medium text-emerald-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:border-emerald-700/60 dark:bg-emerald-950/40 dark:text-emerald-100"
        >
            {{ __('La experiencia se envió a revisión. Te avisamos cuando tenga una decisión de moderación.') }}
        </div>
    @endif

    @if (! $isLatest)
        <div role="note" data-historical class="mb-6 rounded-xl border border-slate-200 bg-slate-50 px-5 py-4 text-sm leading-relaxed text-[#334155] dark:border-zinc-700 dark:bg-zinc-900/40 dark:text-zinc-300">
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

    @if ($canEdit)
        <div class="mb-6 grid gap-4" data-actions>
            <div class="flex flex-col gap-3 sm:flex-row">
                <flux:button
                    :href="route('my-experiences.edit', ['experience' => $experience, 'revision' => $shown['id']])"
                    wire:navigate
                    icon="pencil-square"
                    data-action="edit"
                    class="min-h-11 w-full sm:w-auto"
                >
                    {{ __('Editar') }}<span class="sr-only">: {{ $shown['title'] }}</span>
                </flux:button>
            </div>

            {{-- Envío solo para pending: el reenvío de una rechazada corregida es de SCRUM-217 (ver ⚡submission). --}}
            @if ($detail['experience']['status'] === \App\Models\Experience::STATUS_PENDING)
                <livewire:experience-form.submission
                    :experience-id="$experience"
                    :revision-id="$shown['id']"
                    :key="'revision-submission-'.$shown['id']"
                />
            @endif
        </div>
    @endif

    @if ($isLatest && $detail['can_delete'])
        <div class="mb-6">
            <livewire:my-experiences.delete-experience
                :experience-id="$experience"
                :key="'experience-delete-'.$experience"
            />
        </div>
    @endif

    @if ($detail['can_start_new_revision'])
        <div class="mb-6">
            <flux:button href="#nueva-version" data-action="version" class="min-h-11 w-full sm:w-auto">
                {{ __('Generar nueva versión') }}
            </flux:button>
        </div>
    @endif

    <div class="space-y-8">
        <x-my-experiences.revision-detail :revision="$shown" :show-photos="!$detail['can_start_new_revision']" />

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
                class="scroll-mt-6"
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

            <x-experience-form.section id="fotografias" :title="__('Fotografías')">
                <livewire:experience-form.photos
                    :experience-id="$experience"
                    :revision-id="$shown['id']"
                    :can-edit="false"
                    :versioning="true"
                    :key="'approved-photos-'.$shown['id']"
                />
            </x-experience-form.section>
        @endif

        <x-my-experiences.revision-history
            :revisions="$detail['revision_history']"
            :current-revision-id="$shown['id']"
            :latest-revision-id="$latestRevisionId"
            :base-url="route('my-experiences.show', ['experience' => $experience])"
        />
    </div>
</div>
