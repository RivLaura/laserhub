<?php

use App\Actions\Experiences\GetOwnExperienceDetail;
use App\Actions\Experiences\ResolveEditableExperienceRevision;
use App\Actions\Experiences\StoreHatchConfigurations;
use App\Actions\Experiences\StoreTechnicalParameters;
use App\Concerns\EditsExperienceCollectionDrafts;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Moderation;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * SCRUM-87 — Editar la revisión vigente de una experiencia propia: parámetros técnicos y
 * configuraciones Hatch. SCRUM-90 y SCRUM-93: la carga y la gestión de fotografías (miniaturas,
 * reemplazo, borrado, texto alternativo y orden) son un componente anidado aparte
 * (<livewire:experience-form.photos>), con su propio estado, errores y guardado.
 * Datos descriptivos y técnicos, listado y navegación son de SCRUM-216.
 * Precarga con GetOwnExperienceDetail (solo experiencias propias: 404 si es ajena) y guarda con
 * StoreTechnicalParameters y StoreHatchConfigurations. Antes de cada guardado, la revisión cargada se
 * vuelve a resolver con ResolveEditableExperienceRevision (404 si no existe o es ajena, 403 si ya no es
 * editable); cada Action vuelve a autorizar, valida y reemplaza su propio conjunto. Son dos guardados
 * independientes (dos botones).
 * Los controles dependen de la bandera can_edit del backend, nunca del status.
 */
new #[Title('Editar experiencia')] class extends Component
{
    use EditsExperienceCollectionDrafts;

    #[Locked]
    public int $experienceId;

    #[Locked]
    public int $revisionId;

    #[Locked]
    public bool $canEdit = false;

    #[Locked]
    public string $experienceTitle = '';

    /** SCRUM-216: estado de la experiencia según GetOwnExperienceDetail; el envío se monta solo en pending. */
    #[Locked]
    public string $experienceStatus = '';

    /** Resumen de los pasos del formulario (solo informativo: el envío vuelve a validar todo en el backend). */
    public int $photoCount = 0;

    public bool $contentComplete = false;

    public string $contentSummary = '';

    /** @var array{reason: ?string, observation: ?string, version_number: int, reviewed_at: string}|null */
    #[Locked]
    public ?array $rejection = null;

    public function mount(int $experience): void
    {
        $query = request()->query();
        $revisionId = null;

        if (array_key_exists('revision', $query)) {
            $selector = $query['revision'];
            abort_unless(is_string($selector) && ctype_digit($selector), 404);
            $revisionId = filter_var($selector, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            abort_if($revisionId === false, 404);
        }

        $detail = app(GetOwnExperienceDetail::class)->execute($this->user(), $experience, $revisionId);

        $this->experienceId = (int) $detail['experience']['id'];
        $this->revisionId = (int) $detail['revision']['id'];
        $this->experienceTitle = (string) $detail['revision']['title'];
        $this->canEdit = (bool) $detail['can_edit'];
        $this->experienceStatus = (string) $detail['experience']['status'];

        $this->loadCollectionDrafts($detail['revision']);

        $this->photoCount = count($detail['revision']['photos'] ?? []);
        $this->setContentState(
            [
                $detail['revision']['title'] ?? null,
                $detail['revision']['description'] ?? null,
                $detail['revision']['material_id'] ?? null,
                $detail['revision']['work_type_id'] ?? null,
                $detail['revision']['result'] ?? null,
            ],
            [
                $detail['revision']['material']['name'] ?? null,
                $detail['revision']['material_variant'] ?? null,
                $detail['revision']['work_type']['name'] ?? null,
            ],
        );

        if ($this->experienceStatus === Experience::STATUS_REJECTED) {
            $this->rejection = $this->latestRejection();
        }
    }

    #[On('photos-changed')]
    #[On('photo-deleted')]
    public function refreshPhotoCount(): void
    {
        $this->photoCount = ExperienceRevision::query()->whereKey($this->revisionId)->first()?->photos()->count() ?? 0;
    }

    /**
     * @param  array<int, mixed>  $required
     * @param  array<int, mixed>  $summary
     */
    private function setContentState(array $required, array $summary): void
    {
        $this->contentComplete = collect($required)->every(fn (mixed $value): bool => filled($value));
        $this->contentSummary = collect($summary)->filter(fn (mixed $value): bool => filled($value))->implode(' · ');
    }

    /**
     * Último rechazo de la experiencia, para mostrar el motivo mientras se corrige.
     *
     * @return array{reason: ?string, observation: ?string, version_number: int, reviewed_at: string}|null
     */
    private function latestRejection(): ?array
    {
        $moderation = Moderation::query()
            ->where('decision', Experience::STATUS_REJECTED)
            ->whereHas('experienceRevision', fn ($query) => $query->where('experience_id', $this->experienceId))
            ->with('experienceRevision:id,version_number')
            ->orderByDesc('reviewed_at')
            ->orderByDesc('id')
            ->first();

        if ($moderation === null || $moderation->experienceRevision === null) {
            return null;
        }

        $reviewedAt = $moderation->getAttribute('reviewed_at');

        return [
            'reason' => $moderation->reason,
            'observation' => $moderation->observation,
            'version_number' => $moderation->experienceRevision->version_number,
            'reviewed_at' => $reviewedAt instanceof \DateTimeInterface
                ? \Illuminate\Support\Carbon::instance($reviewedAt)->timezone(config('app.display_timezone'))->format('d/m/Y')
                : '',
        ];
    }

    #[On('revision-content-saved')]
    public function refreshExperienceTitle(ResolveEditableExperienceRevision $resolveRevision): void
    {
        $revision = $resolveRevision->execute($this->user(), $this->experienceId, $this->revisionId);
        $this->experienceTitle = $revision->title;
        $this->setContentState(
            [$revision->title, $revision->description, $revision->material_id, $revision->work_type_id, $revision->result],
            [$revision->material?->name, $revision->material_variant, $revision->workType?->name],
        );
    }

    /**
     * Reemplaza todos los parámetros de la revisión (lista vacía = borrar todos).
     */
    public function saveParameters(
        ResolveEditableExperienceRevision $resolveRevision,
        StoreTechnicalParameters $storeTechnicalParameters,
    ): void {
        $this->parametersSaved = false;

        $user = $this->user();
        $revision = $resolveRevision->execute($user, $this->experienceId, $this->revisionId);

        $storeTechnicalParameters->execute($user, $revision, $this->parametersPayload());

        $this->resetErrorBag();
        $this->parametersSaved = true;
    }

    /**
     * Reemplaza todas las configuraciones Hatch de la revisión (lista vacía = borrar todas).
     */
    public function saveConfigurations(
        ResolveEditableExperienceRevision $resolveRevision,
        StoreHatchConfigurations $storeHatchConfigurations,
    ): void {
        $this->configurationsSaved = false;

        $user = $this->user();
        $revision = $resolveRevision->execute($user, $this->experienceId, $this->revisionId);

        $storeHatchConfigurations->execute($user, $revision, $this->configurationsPayload());

        $this->resetErrorBag(['configurations', 'configurations.*']);
        $this->configurationsSaved = true;
    }

    public function render()
    {
        $canSubmit = $this->canEdit
            && in_array($this->experienceStatus, [Experience::STATUS_PENDING, Experience::STATUS_REJECTED], true);

        return $this->view([
            'isCorrection' => $this->canEdit && $this->experienceStatus === Experience::STATUS_REJECTED,
            'canSubmit' => $canSubmit,
            // Se abre el primer paso que falta completar; si está todo, los datos de la experiencia.
            'initialStep' => match (true) {
                ! $this->canEdit, ! $this->contentComplete => 'content',
                $this->photoCount === 0 => 'photos',
                default => 'content',
            },
        ]);
    }

    private function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}; ?>

<div
    class="w-full min-w-0 max-w-4xl xl:max-w-6xl"
    x-data="{
        step: @js($initialStep),
        openFromHash() {
            if (window.location.hash === '#fotografias') {
                this.step = 'photos';
                this.$nextTick(() => document.getElementById('fotografias')?.scrollIntoView({ block: 'start' }));
            }
        }
    }"
    x-init="openFromHash()"
    x-on:hashchange.window="openFromHash()"
>
    <header class="mb-5 space-y-2">
        {{-- SCRUM-216: enlace al detalle propio. --}}
        <a
            href="{{ route('my-experiences.show', ['experience' => $experienceId, 'revision' => $revisionId]) }}"
            wire:navigate
            data-back-to-experience
            class="inline-flex min-h-9 items-center gap-1 text-sm font-semibold text-brand hover:text-beam focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:text-brand-300 dark:hover:text-beam-200"
        >
            <flux:icon.arrow-left class="size-4" aria-hidden="true" />
            {{ __('Volver a la experiencia') }}
        </a>

        <h1 class="font-display text-4xl leading-none font-extrabold tracking-[-0.03em] text-night [font-stretch:75%]! sm:text-[2.75rem] dark:text-zinc-100">
            {{ $isCorrection ? __('Corregir experiencia') : __('Editar experiencia') }}
        </h1>

        <p class="flex max-w-3xl flex-wrap items-center gap-x-3 gap-y-1 break-words text-base leading-relaxed text-[#334155] dark:text-zinc-300">
            <span>{{ $experienceTitle }}</span>
            @if ($isCorrection)
                <span aria-hidden="true" class="h-4 w-px bg-slate-300 dark:bg-zinc-600"></span>
                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-[#334155] dark:bg-zinc-700 dark:text-zinc-200">{{ __('Corrección') }}</span>
            @endif
        </p>
    </header>

    @if ($canEdit && session('my-experience-correction-revision') === $revisionId)
        <div role="status" tabindex="-1" x-data x-init="$nextTick(() => $el.focus())" data-correction-created class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 focus-visible:outline-2 dark:border-emerald-700/60 dark:bg-emerald-950/40 dark:text-emerald-100">
            <p>{{ __('Se creó una revisión editable de esta misma experiencia con los datos descriptivos, técnicos, parámetros y Hatch de la versión rechazada.') }}</p>
            <p class="mt-2">{{ __('La nueva revisión empieza sin fotografías propias.') }}</p>
            <a href="#fotografias" x-on:click="step = 'photos'" class="mt-2 inline-flex min-h-11 items-center font-semibold underline">{{ __('Ir a Fotografías') }}</a>
        </div>
    @endif

    @php
        $newVersion = session('my-experience-new-version');
    @endphp
    @if ($canEdit && ($newVersion['revision_id'] ?? null) === $revisionId)
        <div role="status" tabindex="0" data-new-version-notice class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 focus-visible:outline-2 dark:border-emerald-700/60 dark:bg-emerald-950/40 dark:text-emerald-100">
            <p>{{ __('Versión :version creada como borrador pendiente de completar. La experiencia queda fuera de la comunidad y del asistente hasta que se apruebe nuevamente.', ['version' => $newVersion['version_number']]) }}</p>
            <a href="#fotografias" x-on:click="step = 'photos'" class="mt-2 inline-flex min-h-11 items-center font-semibold underline">
                {{ ($newVersion['has_photos'] ?? false)
                    ? __('Revisá las fotografías de esta versión antes de enviarla.')
                    : __('Cargá una fotografía propia de esta versión antes de enviarla.') }}
            </a>
        </div>
    @endif

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_20rem]">
        {{-- Panel lateral: en pantallas chicas va arriba del formulario. --}}
        <aside class="grid gap-4 xl:sticky xl:top-6 xl:order-last" aria-label="{{ __('Estado de la edición') }}">
            @if ($rejection !== null)
                <section data-rejection-panel class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-950 [overflow-wrap:anywhere] dark:border-red-800/60 dark:bg-red-950/30 dark:text-red-100" aria-labelledby="rejection-panel-heading">
                    <h2 id="rejection-panel-heading" class="flex items-center gap-2 font-bold">
                        <flux:icon.exclamation-circle class="size-5 shrink-0" aria-hidden="true" />
                        {{ __('Por qué se rechazó') }}
                    </h2>
                    <dl class="mt-2 space-y-2">
                        @if (filled($rejection['reason']))
                            <div>
                                <dt class="font-semibold">{{ __('Motivo') }}</dt>
                                <dd class="whitespace-pre-wrap">{{ $rejection['reason'] }}</dd>
                            </div>
                        @endif
                        @if (filled($rejection['observation']))
                            <div>
                                <dt class="font-semibold">{{ __('Observaciones') }}</dt>
                                <dd class="whitespace-pre-wrap">{{ $rejection['observation'] }}</dd>
                            </div>
                        @endif
                    </dl>
                    <p class="mt-2 text-xs text-red-800 dark:text-red-300">
                        {{ __('Versión :version · rechazada el :date', ['version' => $rejection['version_number'], 'date' => $rejection['reviewed_at']]) }}
                    </p>
                </section>
            @endif

            @if ($canSubmit)
                <section class="rounded-2xl border border-night/[0.07] bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-800" aria-labelledby="submission-panel-heading" data-submission-panel>
                    <h2 id="submission-panel-heading" class="font-bold text-ink dark:text-zinc-100">
                        {{ $isCorrection ? __('Para reenviar') : __('Para enviar') }}
                    </h2>
                    <ul class="mt-2 space-y-1.5 text-sm" data-submission-checklist>
                        <li @class(['flex items-start gap-2', 'text-emerald-800 dark:text-emerald-300' => $contentComplete, 'text-red-800 dark:text-red-300' => ! $contentComplete])>
                            @if ($contentComplete)
                                <flux:icon.check-circle class="size-5 shrink-0" aria-hidden="true" />
                            @else
                                <flux:icon.x-circle class="size-5 shrink-0" aria-hidden="true" />
                            @endif
                            <span>{{ __('Datos obligatorios guardados') }}</span>
                        </li>
                        <li @class(['flex items-start gap-2', 'text-emerald-800 dark:text-emerald-300' => $photoCount > 0, 'text-red-800 dark:text-red-300' => $photoCount === 0])>
                            @if ($photoCount > 0)
                                <flux:icon.check-circle class="size-5 shrink-0" aria-hidden="true" />
                            @else
                                <flux:icon.x-circle class="size-5 shrink-0" aria-hidden="true" />
                            @endif
                            <span>{{ __('Al menos una fotografía') }}</span>
                        </li>
                    </ul>
                    <p class="mt-2 text-xs text-[#475569] dark:text-zinc-400">{{ __('Guardá cada sección antes de enviar: lo que no se guardó no se envía.') }}</p>

                    <div class="mt-3 [--color-accent:var(--color-night)] [--color-accent-foreground:white]">
                        <livewire:experience-form.submission
                            :experience-id="$experienceId"
                            :revision-id="$revisionId"
                            :is-resubmission="$isCorrection"
                            :key="'revision-submission-'.$revisionId"
                        />
                    </div>
                </section>
            @endif
        </aside>

        <div class="grid min-w-0 gap-3">
            <x-experience-form.step
                key="content"
                number="1"
                :title="__('Datos de la experiencia')"
                :summary="$contentSummary !== '' ? $contentSummary : __('Título, material, trabajo y resultado')"
                :state="$contentComplete ? 'complete' : 'missing'"
            >
                @if ($canEdit)
                    <p class="mb-4 text-sm text-[#475569] dark:text-zinc-400">{{ __('Información general, material, trabajo y equipo, y resultado. Se guardan juntos con «Guardar cambios».') }}</p>
                    <livewire:experience-form.revision-content
                        :experience-id="$experienceId"
                        :revision-id="$revisionId"
                        :key="'revision-content-'.$revisionId"
                    />
                @else
                    <div role="note" class="rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm leading-relaxed text-[#334155] dark:border-zinc-700 dark:bg-zinc-900/40 dark:text-zinc-300">
                        {{ __('Esta revisión ya no se puede editar: fue enviada a revisión o ya tiene una decisión de moderación.') }}
                    </div>
                @endif
            </x-experience-form.step>

            <x-experience-form.step
                key="parameters"
                number="2"
                :title="__('Parámetros técnicos')"
                :summary="count($parameters) === 0 ? __('Sin parámetros') : trans_choice(':count parámetro|:count parámetros', count($parameters), ['count' => count($parameters)])"
                :state="count($parameters) === 0 ? 'optional' : 'complete'"
                dirty-target="parameters"
            >
                <p class="mb-4 text-sm leading-relaxed text-[#334155] dark:text-zinc-300">{{ __('Agregá los parámetros que usaste (potencia, velocidad, frecuencia, etc.). Al guardar se reemplaza la lista completa.') }}</p>
            @if ($canEdit)
                <form wire:submit="saveParameters" novalidate class="grid gap-5">
                    {{-- Solo los errores de esta sección: un error de Hatch no tiene que decir "parámetros". --}}
                    @if ($errors->hasAny(['parameters', 'parameters.*']))
                        <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-800/60 dark:bg-red-950/40 dark:text-red-200">
                            {{ __('No pudimos guardar los parámetros. Revisá los campos marcados.') }}
                        </div>
                    @endif

                    @if ($parametersSaved)
                        <div role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-700/60 dark:bg-emerald-950/40 dark:text-emerald-100">
                            {{ __('Parámetros guardados.') }}
                        </div>
                    @endif

                    <x-experience-form.parameter-rows
                        model="parameters"
                        :rows="$parameters"
                        add="addParameter"
                        add-preset="addPresetParameter"
                        remove="removeParameter"
                    />

                    <div class="flex justify-end">
                        <flux:button type="submit" variant="primary" class="min-h-11 w-full sm:w-auto [--color-accent:var(--color-night)] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:focus-visible:outline-beam-200">
                            {{ __('Guardar parámetros') }}
                        </flux:button>
                    </div>
                </form>
            @elseif ($parameters === [])
                <p class="text-sm text-[#64748b] dark:text-zinc-400">{{ __('Sin parámetros registrados.') }}</p>
            @else
                <dl class="grid gap-2 text-sm">
                    @foreach ($parameters as $parameter)
                        <div class="flex min-w-0 flex-wrap gap-x-2 [overflow-wrap:anywhere]">
                            <dt class="font-semibold text-ink dark:text-zinc-100">{{ $parameter['name'] }}:</dt>
                            <dd class="text-[#334155] dark:text-zinc-300">
                                @if ($parameter['value_type'] === 'boolean')
                                    {{ $parameter['value'] === '1' ? __('Sí') : __('No') }}
                                @else
                                    {{ $parameter['value'] }} {{ $parameter['unit'] }}
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
            @endif
            </x-experience-form.step>

            <x-experience-form.step
                key="hatch"
                number="3"
                :title="__('Configuraciones Hatch')"
                :summary="count($configurations) === 0 ? __('Opcional · ninguna') : trans_choice(':count configuración|:count configuraciones', count($configurations), ['count' => count($configurations)])"
                :state="count($configurations) === 0 ? 'optional' : 'complete'"
                dirty-target="configurations"
            >
                <p class="mb-4 text-sm leading-relaxed text-[#334155] dark:text-zinc-300">{{ __('Cada configuración agrupa los parámetros de un relleno (por ejemplo, ángulo, interlineado o potencia). Al guardar se reemplazan todas las configuraciones.') }}</p>
            @if ($canEdit)
                <form wire:submit="saveConfigurations" novalidate class="grid gap-5">
                    @if ($errors->hasAny(['configurations', 'configurations.*']))
                        <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-800/60 dark:bg-red-950/40 dark:text-red-200">
                            {{ __('No pudimos guardar las configuraciones Hatch. Revisá los campos marcados.') }}
                        </div>
                    @endif

                    @if ($configurationsSaved)
                        <div role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-700/60 dark:bg-emerald-950/40 dark:text-emerald-100">
                            {{ __('Configuraciones Hatch guardadas.') }}
                        </div>
                    @endif

                    <x-experience-form.hatch-configurations
                        :configurations="$configurations"
                        :max-configurations="$this::MAX_CONFIGURATIONS"
                        :max-parameters="$this::MAX_HATCH_PARAMETERS"
                    />

                    <div class="flex justify-end">
                        <flux:button type="submit" variant="primary" class="min-h-11 w-full sm:w-auto [--color-accent:var(--color-night)] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:focus-visible:outline-beam-200">
                            {{ __('Guardar configuraciones Hatch') }}
                        </flux:button>
                    </div>
                </form>
            @elseif ($configurations === [])
                <p class="text-sm text-[#64748b] dark:text-zinc-400">{{ __('Sin configuraciones Hatch registradas.') }}</p>
            @else
                <div class="grid gap-4 md:grid-cols-2">
                    @foreach ($configurations as $configuration)
                        <section class="min-w-0 rounded-lg border border-slate-200 p-4 [overflow-wrap:anywhere] dark:border-zinc-700">
                            {{-- h2: la página solo tiene el h1 y el título de la sección es un <legend>. --}}
                            <h2 class="text-sm font-semibold text-ink dark:text-zinc-100">
                                {{ $configuration['name'] !== '' ? $configuration['name'] : __('Configuración').' '.$loop->iteration }}
                            </h2>

                            @if ($configuration['observation'] !== '')
                                <p class="mt-1 text-sm text-[#334155] dark:text-zinc-300">{{ $configuration['observation'] }}</p>
                            @endif

                            @if ($configuration['parameters'] === [])
                                <p class="mt-2 text-sm text-[#64748b] dark:text-zinc-400">{{ __('Sin parámetros registrados.') }}</p>
                            @else
                                <dl class="mt-2 grid gap-2 text-sm">
                                    @foreach ($configuration['parameters'] as $parameter)
                                        <div class="flex min-w-0 flex-wrap gap-x-2 [overflow-wrap:anywhere]">
                                            <dt class="font-semibold text-ink dark:text-zinc-100">{{ $parameter['name'] }}:</dt>
                                            <dd class="text-[#334155] dark:text-zinc-300">
                                                @if ($parameter['value_type'] === 'boolean')
                                                    {{ $parameter['value'] === '1' ? __('Sí') : __('No') }}
                                                @else
                                                    {{ $parameter['value'] }} {{ $parameter['unit'] }}
                                                @endif
                                            </dd>
                                        </div>
                                    @endforeach
                                </dl>
                            @endif
                        </section>
                    @endforeach
                </div>
            @endif
            </x-experience-form.step>

            <x-experience-form.step
                id="fotografias"
                key="photos"
                number="4"
                :title="__('Fotografías')"
                :summary="$photoCount === 0 ? __('Falta al menos una foto') : trans_choice(':count fotografía|:count fotografías', $photoCount, ['count' => $photoCount])"
                :state="$photoCount === 0 ? 'missing' : 'complete'"
                class="scroll-mt-6 xl:scroll-mt-[calc(var(--app-header-height)_+_1.5rem)]"
            >
                <p class="mb-4 text-sm leading-relaxed text-[#334155] dark:text-zinc-300">{{ __('Subí fotografías del resultado final. Cada foto se guarda en la revisión al subirla.') }}</p>
            @if ($canEdit && $experienceStatus === Experience::STATUS_REJECTED)
                <p data-correction-photo-requirement class="mb-4 text-sm text-[#334155] dark:text-zinc-300">
                    {{ __('Cargá al menos una fotografía válida antes de reenviar la corrección.') }}
                </p>
            @endif

            {{-- Componente anidado (SCRUM-90 y SCRUM-93): lista con ListRevisionPhotos y guarda con StorePhoto,
                 ReplacePhoto, DeleteExperiencePhoto, UpdateExperiencePhotoMetadata y ReorderExperiencePhotos,
                 resolviendo la revisión editable antes de cada escritura. --}}
            <livewire:experience-form.photos
                :experience-id="$experienceId"
                :revision-id="$revisionId"
                :can-edit="$canEdit"
                :key="'experience-photos-'.$revisionId"
            />
            </x-experience-form.step>
        </div>
    </div>
</div>
