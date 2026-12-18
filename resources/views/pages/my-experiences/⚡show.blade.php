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
            editing: false,
            step: 'content',
            versionDrafts: {},
            hasVersionDrafts() {
                return Object.entries(this.versionDrafts).some(([group, entries]) =>
                    group !== 'uploads' && Object.values(entries).some(Boolean)
                ) || this.versionUploadsRunning();
            },
            openEditor() {
                this.editing = true;
                this.$nextTick(() => document.getElementById('nueva-version')?.scrollIntoView({ block: 'start', behavior: 'smooth' }));
            },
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
        x-init="if (window.location.hash === '#nueva-version') openEditor()"
        x-on:hashchange.window="if (window.location.hash === '#nueva-version') openEditor()"
    @endif
>
    @php
        $stateKey = match (true) {
            $detail['experience']['status'] === Experience::STATUS_PENDING && ! $latestRevisionSubmitted => 'draft',
            $detail['experience']['status'] === Experience::STATUS_PENDING => 'in_review',
            $detail['experience']['status'] === Experience::STATUS_REJECTED && ! $latestRevisionSubmitted => 'correction',
            default => $detail['experience']['status'],
        };
        $thickness = $shown['material_thickness'] ?? null;
        if (is_string($thickness) && str_contains($thickness, '.')) {
            $thickness = rtrim(rtrim($thickness, '0'), '.');
            $thickness = $thickness === '' ? '0' : $thickness;
        }
        $tags = array_values(array_filter([
            trim(($shown['material']['name'] ?? '').(filled($shown['material_variant'] ?? null) ? ' · '.$shown['material_variant'] : '').(filled($thickness) ? ' · '.trim($thickness.' '.($shown['material_thickness_unit'] ?? '')) : ''), ' ·'),
            $shown['work_type']['name'] ?? null,
            $shown['laser_technology']['name'] ?? null,
        ], static fn (mixed $value): bool => filled($value)));
        $submittedAt = filled($shown['submitted_at'] ?? null)
            ? \Illuminate\Support\Carbon::parse($shown['submitted_at'])->timezone(config('app.display_timezone'))
            : null;
        $approvedReviewedAt = collect($shown['moderations'] ?? [])
            ->where('decision', Experience::STATUS_APPROVED)
            ->pluck('reviewed_at')
            ->filter()
            ->sort()
            ->last();
        $approvedAt = $approvedReviewedAt !== null
            ? \Illuminate\Support\Carbon::parse($approvedReviewedAt)->timezone(config('app.display_timezone'))
            : null;
        $submissionNotice = session('my-experience-notice');
    @endphp

    <header class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0 space-y-2">
            <a
                href="{{ route('my-experiences.index') }}"
                wire:navigate
                class="inline-flex min-h-9 items-center gap-1 text-sm font-semibold text-brand hover:text-beam focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:text-brand-300 dark:hover:text-beam-200"
            >
                <flux:icon.arrow-left class="size-4" aria-hidden="true" />
                {{ __('Volver a mis experiencias') }}
            </a>

            <h1 class="[overflow-wrap:anywhere] font-display text-4xl leading-none font-extrabold tracking-[-0.03em] text-night [font-stretch:75%]! sm:text-[2.75rem] dark:text-zinc-100">
                {{ $shown['title'] }}
            </h1>

            <div class="flex flex-wrap items-center gap-x-3 gap-y-2 text-sm text-[#475569] dark:text-zinc-400">
                {{-- El estado general usa el envío de la revisión vigente. --}}
                <span data-experience-status-label class="inline-flex items-center">
                    <span class="sr-only">{{ __('Estado de la experiencia:') }}</span>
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

                <span aria-hidden="true" class="h-4 w-px bg-slate-300 dark:bg-zinc-600"></span>

                @if ($approvedAt !== null)
                    <span>{{ __('Publicada el') }} <time datetime="{{ $approvedAt->toIso8601String() }}">{{ $approvedAt->format('d/m/Y') }}</time></span>
                @elseif ($submittedAt !== null)
                    <span>{{ __('Enviada el') }} <time datetime="{{ $submittedAt->toIso8601String() }}">{{ $submittedAt->format('d/m/Y') }}</time></span>
                @else
                    <span>{{ __('Sin enviar') }}</span>
                @endif
            </div>

            @if ($tags !== [])
                <ul role="list" class="flex flex-wrap gap-2" aria-label="{{ __('Resumen de la experiencia') }}">
                    @foreach ($tags as $tag)
                        <li class="rounded-full bg-beam-100 px-3 py-1 text-sm font-semibold text-beam-800 dark:bg-beam/25 dark:text-beam-200">{{ $tag }}</li>
                    @endforeach
                </ul>
            @endif
        </div>

        @if ($isLatest && $detail['can_delete'])
            <div class="shrink-0 sm:pt-9">
                <livewire:my-experiences.delete-experience
                    :experience-id="$experience"
                    :key="'experience-delete-'.$experience"
                />
            </div>
        @endif
    </header>

    @if ($isLatest)
        @php
            [$bannerClass, $bannerIcon, $bannerText] = match ($stateKey) {
                'draft' => ['border-slate-200 bg-slate-50 text-[#334155] dark:border-zinc-700 dark:bg-zinc-800/60 dark:text-zinc-200', 'pencil', __('Todavía no la enviaste a revisión. Revisá los datos y enviala cuando esté lista.')],
                'in_review' => ['border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-700/60 dark:bg-amber-950/40 dark:text-amber-100', 'clock', __('Moderación está revisando la versión :version. Mientras tanto no se puede editar; te avisamos cuando haya una decisión.', ['version' => $shown['version_number']])],
                'correction' => ['border-slate-200 bg-slate-50 text-[#334155] dark:border-zinc-700 dark:bg-zinc-800/60 dark:text-zinc-200', 'pencil-square', __('Estás preparando una corrección. Enviala a revisión cuando esté lista.')],
                Experience::STATUS_REJECTED => ['border-red-200 bg-red-50 text-red-900 dark:border-red-800/60 dark:bg-red-950/40 dark:text-red-100', 'exclamation-circle', __('Moderación rechazó esta versión. Revisá el motivo en «Moderación de esta versión» y corregila.')],
                Experience::STATUS_APPROVED => ['border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-700/60 dark:bg-emerald-950/40 dark:text-emerald-100', 'check-circle', __('Está publicada en la comunidad.')],
                default => [null, null, null],
            };
        @endphp

        @if ($bannerText !== null)
            <div data-state-banner="{{ $stateKey }}" class="mb-4 flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border px-4 py-3 text-sm {{ $bannerClass }}">
                <flux:icon :name="$bannerIcon" class="size-5 shrink-0" aria-hidden="true" />
                <p class="min-w-0 flex-1">{{ $bannerText }}</p>
                @if ($stateKey === Experience::STATUS_APPROVED)
                    <a href="{{ route('community.experiences.show', $experience) }}" wire:navigate class="inline-flex min-h-9 items-center font-semibold underline underline-offset-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam">
                        {{ __('Ver en la comunidad') }}
                    </a>
                    @if ($detail['can_start_new_revision'])
                        <flux:button
                            href="#nueva-version"
                            x-on:click.prevent="openEditor(); history.replaceState(null, '', '#nueva-version')"
                            data-action="version"
                            variant="primary"
                            icon="document-duplicate"
                            class="min-h-10 [--color-accent:var(--color-night)] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:focus-visible:outline-beam-200"
                        >
                            {{ __('Nueva versión') }}
                        </flux:button>
                    @endif
                @endif
            </div>
        @endif
    @endif

    @if (in_array($submissionNotice, ['submitted', 'resubmitted'], true))
        <div
            role="status"
            tabindex="-1"
            data-notice="{{ $submissionNotice }}"
            x-data
            x-init="$nextTick(() => $el.focus())"
            class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-medium text-emerald-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:border-emerald-700/60 dark:bg-emerald-950/40 dark:text-emerald-100"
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
                class="mt-2 inline-flex min-h-11 items-center font-semibold text-brand underline-offset-2 hover:text-beam hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:text-brand-300 dark:hover:text-beam-200"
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
                    <flux:button type="button" variant="primary" data-action="correct" class="min-h-11 w-full sm:w-auto [--color-accent:var(--color-night)] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:focus-visible:outline-beam-200">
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
                            <flux:button type="button" variant="primary" wire:click="createCorrection" wire:loading.attr="disabled" wire:target="createCorrection" class="min-h-11 w-full sm:w-auto [--color-accent:var(--color-night)] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:focus-visible:outline-beam-200">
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
                    <div class="[--color-accent:var(--color-night)] [--color-accent-foreground:white]">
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


    </div>

    <div class="min-w-0 space-y-4">
        @if ($detail['can_start_new_revision'])
            @php
                $nextVersion = ((int) $latestVersionNumber) + 1;
                $parameterCount = count($shown['technical_parameters'] ?? []);
                $hatchCount = count($shown['hatch_configurations'] ?? []);
                $versionPhotoCount = count($shown['photos'] ?? []);
            @endphp

            {{-- Editor de la nueva versión: queda montado (oculto) para no perder lo que no se confirmó. --}}
            <section
                id="nueva-version"
                x-show="editing"
                x-cloak
                aria-labelledby="new-version-heading"
                class="scroll-mt-6 rounded-xl border border-beam/50 bg-[#F7F4FD] p-4 sm:p-5 xl:scroll-mt-[calc(var(--app-header-height)_+_1.5rem)] dark:border-beam-200/40 dark:bg-zinc-900/60"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="new-version-heading" class="text-xl font-bold text-ink dark:text-zinc-100">
                        {{ __('Preparar la versión :version', ['version' => $nextVersion]) }}
                    </h2>
                    <flux:button type="button" variant="ghost" x-on:click="editing = false; history.replaceState(null, '', window.location.pathname + window.location.search)" class="min-h-10">
                        {{ __('Cerrar') }}
                    </flux:button>
                </div>

                <p class="mt-3 flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-700/60 dark:bg-amber-950/40 dark:text-amber-100">
                    <flux:icon.exclamation-triangle class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    <span>{{ __('Al confirmar un cambio se crea la versión :version como borrador. La experiencia sale de la comunidad y del asistente hasta que Moderación la apruebe de nuevo.', ['version' => $nextVersion]) }}</span>
                </p>

                <div class="mt-4 grid gap-3">
                    <x-experience-form.step
                        key="content"
                        number="1"
                        :title="__('Datos de la experiencia')"
                        :summary="collect([$shown['material']['name'] ?? null, $shown['material_variant'] ?? null, $shown['work_type']['name'] ?? null])->filter()->implode(' · ')"
                    >
                        <livewire:experience-form.revision-content
                            :experience-id="$experience"
                            :revision-id="$shown['id']"
                            :versioning="true"
                            :key="'approved-version-'.$shown['id']"
                        />
                    </x-experience-form.step>

                    <x-experience-form.step
                        key="collections"
                        number="2"
                        :title="__('Parámetros técnicos y Hatch')"
                        :summary="trans_choice(':count parámetro|:count parámetros', $parameterCount, ['count' => $parameterCount]).' · '.trans_choice(':count configuración Hatch|:count configuraciones Hatch', $hatchCount, ['count' => $hatchCount])"
                    >
                        <livewire:experience-form.version-collections
                            :experience-id="$experience"
                            :revision-id="$shown['id']"
                            :key="'approved-collections-'.$shown['id']"
                        />
                    </x-experience-form.step>

                    <x-experience-form.step
                        id="fotografias"
                        key="photos"
                        number="3"
                        :title="__('Fotografías')"
                        :summary="trans_choice(':count fotografía|:count fotografías', $versionPhotoCount, ['count' => $versionPhotoCount])"
                        class="@container/own-photos scroll-mt-6 xl:scroll-mt-[calc(var(--app-header-height)_+_1.5rem)] [&_[data-stored-photos]]:grid-cols-1 @min-[30rem]/own-photos:[&_[data-stored-photos]]:grid-cols-2"
                    >
                        <livewire:experience-form.photos
                            :experience-id="$experience"
                            :revision-id="$shown['id']"
                            :can-edit="false"
                            :versioning="true"
                            :key="'approved-photos-'.$shown['id']"
                        />
                    </x-experience-form.step>
                </div>

                <p class="mt-3 text-sm text-[#475569] dark:text-zinc-400">{{ __('Cada paso tiene su botón para revisar los cambios, que pide confirmación antes de crear la versión.') }}</p>
            </section>

            <p x-show="! editing && hasVersionDrafts()" x-cloak role="status" class="flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:border-amber-700/60 dark:bg-amber-950/40 dark:text-amber-100">
                <flux:icon.pencil-square class="size-4 shrink-0" aria-hidden="true" />
                <span class="flex-1">{{ __('Tenés cambios sin confirmar en la nueva versión.') }}</span>
                <button type="button" x-on:click="openEditor()" class="font-semibold underline underline-offset-2">{{ __('Seguir editando') }}</button>
            </p>
        @endif

        <x-my-experiences.own-revision :revision="$shown" />

        <div class="grid items-start gap-4 lg:grid-cols-2">
            <div class="min-w-0 rounded-2xl border border-night/[0.07] bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-800">
                <x-my-experiences.revision-history
                    :revisions="$detail['revision_history']"
                    :current-revision-id="$shown['id']"
                    :latest-revision-id="$latestRevisionId"
                    :base-url="route('my-experiences.show', ['experience' => $experience])"
                />
            </div>

            <x-my-experiences.own-moderations :moderations="$shown['moderations'] ?? []" />
        </div>
    </div>
</div>
