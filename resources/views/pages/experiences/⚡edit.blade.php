<?php

use App\Actions\Experiences\GetOwnExperienceDetail;
use App\Actions\Experiences\ResolveEditableExperienceRevision;
use App\Actions\Experiences\StoreHatchConfigurations;
use App\Actions\Experiences\StoreTechnicalParameters;
use App\Concerns\EditsExperienceCollectionDrafts;
use App\Models\Experience;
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
    }

    #[On('revision-content-saved')]
    public function refreshExperienceTitle(ResolveEditableExperienceRevision $resolveRevision): void
    {
        $revision = $resolveRevision->execute($this->user(), $this->experienceId, $this->revisionId);
        $this->experienceTitle = $revision->title;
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

    private function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}; ?>

<div class="w-full min-w-0 max-w-5xl">
    <header class="mb-5 space-y-2">
        <nav aria-label="{{ __('Regresar') }}" class="flex flex-wrap gap-x-4">
            <a
                href="{{ route('dashboard') }}"
                wire:navigate
                class="inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-[#3156A3] hover:text-[#8050C7] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-[#93c5fd] dark:hover:text-[#c4b5fd]"
            >
                <flux:icon.arrow-left class="size-4" aria-hidden="true" />
                {{ __('Volver al inicio') }}
            </a>

            {{-- SCRUM-216: enlace al detalle propio. --}}
            <a
                href="{{ route('my-experiences.show', ['experience' => $experienceId, 'revision' => $revisionId]) }}"
                wire:navigate
                data-back-to-experience
                class="inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-[#3156A3] hover:text-[#8050C7] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-[#93c5fd] dark:hover:text-[#c4b5fd]"
            >
                {{ __('Volver a la experiencia') }}
            </a>
        </nav>

        <h1 class="text-[1.75rem] font-bold leading-tight tracking-tight text-[#172554] sm:text-[2rem] dark:text-zinc-100">
            {{ __('Editar experiencia') }}
        </h1>

        <p class="max-w-2xl break-words text-base leading-relaxed text-[#334155] dark:text-zinc-300">
            {{ $experienceTitle }}
        </p>
    </header>

    @if ($canEdit && session('my-experience-correction-revision') === $revisionId)
        <div role="status" tabindex="-1" x-data x-init="$nextTick(() => $el.focus())" data-correction-created class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 focus-visible:outline-2 dark:border-emerald-700/60 dark:bg-emerald-950/40 dark:text-emerald-100">
            <p>{{ __('Se creó una revisión editable de esta misma experiencia con los datos descriptivos, técnicos, parámetros y Hatch de la versión rechazada.') }}</p>
            <p class="mt-2">{{ __('La nueva revisión empieza sin fotografías propias.') }}</p>
            <a href="#fotografias" class="mt-2 inline-flex min-h-11 items-center font-semibold underline">{{ __('Ir a Fotografías') }}</a>
        </div>
    @endif

    @php($newVersion = session('my-experience-new-version'))
    @if ($canEdit && ($newVersion['revision_id'] ?? null) === $revisionId)
        <div role="status" tabindex="0" data-new-version-notice class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 focus-visible:outline-2 dark:border-emerald-700/60 dark:bg-emerald-950/40 dark:text-emerald-100">
            <p>{{ __('Versión :version creada como borrador pendiente de completar. La experiencia queda fuera de la comunidad y del asistente hasta que se apruebe nuevamente.', ['version' => $newVersion['version_number']]) }}</p>
            <a href="#fotografias" class="mt-2 inline-flex min-h-11 items-center font-semibold underline">
                {{ ($newVersion['has_photos'] ?? false)
                    ? __('Revisá las fotografías de esta versión antes de enviarla.')
                    : __('Cargá una fotografía propia de esta versión antes de enviarla.') }}
            </a>
        </div>
    @endif

    @if ($canEdit)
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

    <x-experience-form.section
        :title="__('Parámetros técnicos')"
        :description="__('Agregá los parámetros que usaste (potencia, velocidad, frecuencia, etc.). Al guardar se reemplaza la lista completa.')"
        class="mt-5"
    >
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
                    remove="removeParameter"
                />

                <div class="flex justify-end">
                    <flux:button type="submit" variant="primary" class="min-h-11 w-full sm:w-auto [--color-accent:#3156A3] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:focus-visible:outline-[#C4B5FD]">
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
                        <dt class="font-semibold text-[#172554] dark:text-zinc-100">{{ $parameter['name'] }}:</dt>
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
    </x-experience-form.section>

    <x-experience-form.section
        :title="__('Configuraciones Hatch')"
        :description="__('Cada configuración agrupa los parámetros de un relleno (por ejemplo, ángulo, interlineado o potencia). Al guardar se reemplazan todas las configuraciones.')"
        class="mt-5"
    >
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
                    <flux:button type="submit" variant="primary" class="min-h-11 w-full sm:w-auto [--color-accent:#3156A3] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:focus-visible:outline-[#C4B5FD]">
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
                        <h2 class="text-sm font-semibold text-[#172554] dark:text-zinc-100">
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
                                        <dt class="font-semibold text-[#172554] dark:text-zinc-100">{{ $parameter['name'] }}:</dt>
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
    </x-experience-form.section>

    <x-experience-form.section
        id="fotografias"
        :title="__('Fotografías')"
        :description="__('Subí fotografías del resultado final. Cada foto se guarda en la revisión al subirla.')"
        class="mt-5 scroll-mt-6 xl:scroll-mt-[calc(var(--app-header-height)_+_1.5rem)]"
    >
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
    </x-experience-form.section>

    @if ($canEdit && in_array($experienceStatus, [Experience::STATUS_PENDING, Experience::STATUS_REJECTED], true))
        @php($isResubmission = $experienceStatus === Experience::STATUS_REJECTED)
        <x-experience-form.section :title="$isResubmission ? __('Reenviar a revisión') : __('Enviar a revisión')" class="mt-5">
            <livewire:experience-form.submission
                :experience-id="$experienceId"
                :revision-id="$revisionId"
                :is-resubmission="$isResubmission"
                :key="'revision-submission-'.$revisionId"
            />
        </x-experience-form.section>
    @endif
</div>
