<?php

use App\Actions\Experiences\GetOwnExperienceDetail;
use App\Actions\Experiences\ResolveEditableExperienceRevision;
use App\Actions\Experiences\StoreHatchConfigurations;
use App\Actions\Experiences\StoreTechnicalParameters;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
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
    /** Topes de HatchConfigurationsValidator. Solo evitan agregar de más: la regla es del backend. */
    public const MAX_CONFIGURATIONS = 50;

    public const MAX_HATCH_PARAMETERS = 100;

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

    /**
     * Filas tal como las edita el usuario. `uid` solo sirve para wire:key y no se envía.
     *
     * @var list<array{uid: string, name: string, value_type: string, value: string, unit: string, observation: string}>
     */
    public array $parameters = [];

    public bool $parametersSaved = false;

    /**
     * Configuraciones Hatch tal como las edita el usuario. Los `uid` (de la configuración y de cada
     * parámetro) solo sirven para wire:key y no se envían. Los parámetros Hatch no tienen observación.
     *
     * @var list<array{uid: string, name: string, observation: string, parameters: list<array{uid: string, name: string, value_type: string, value: string, unit: string}>}>
     */
    public array $configurations = [];

    public bool $configurationsSaved = false;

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

        $this->parameters = array_values(array_map(
            fn (array $parameter): array => $this->rowFromBackend($parameter, withObservation: true),
            $detail['revision']['technical_parameters'],
        ));

        $this->configurations = array_values(array_map(
            fn (array $configuration): array => [
                'uid' => (string) Str::uuid(),
                'name' => (string) ($configuration['name'] ?? ''),
                'observation' => (string) ($configuration['observation'] ?? ''),
                'parameters' => array_values(array_map(
                    fn (array $parameter): array => $this->rowFromBackend($parameter, withObservation: false),
                    $configuration['parameters'],
                )),
            ],
            $detail['revision']['hatch_configurations'],
        ));
    }

    #[On('revision-content-saved')]
    public function refreshExperienceTitle(ResolveEditableExperienceRevision $resolveRevision): void
    {
        $revision = $resolveRevision->execute($this->user(), $this->experienceId, $this->revisionId);
        $this->experienceTitle = $revision->title;
    }

    public function addParameter(): void
    {
        $this->parameters[] = $this->emptyRow();
        $this->parametersSaved = false;
    }

    public function removeParameter(int $index): void
    {
        unset($this->parameters[$index]);
        // Reindexar para que las claves sigan siendo 0..n-1, como las del backend (parameters.N.*).
        $this->parameters = array_values($this->parameters);
        // Los errores apuntaban a los índices anteriores: se limpian para no mostrarlos en otra fila.
        $this->resetErrorBag();
        $this->parametersSaved = false;
    }

    /**
     * Al cambiar el tipo, el valor anterior ya no corresponde al nuevo control: se limpia.
     */
    public function updatedParameters(mixed $value, ?string $key = null): void
    {
        // Livewire pasa $key = null cuando se asigna la lista completa: no hay tipo puntual que limpiar.
        if ($key === null || ! str_ends_with($key, '.value_type')) {
            return;
        }

        $index = (int) Str::before($key, '.');

        if (isset($this->parameters[$index])) {
            $this->parameters[$index]['value'] = '';
            $this->resetErrorBag("parameters.{$index}.value");
        }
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

    public function addConfiguration(): void
    {
        if (count($this->configurations) >= self::MAX_CONFIGURATIONS) {
            return;
        }

        $this->configurations[] = ['uid' => (string) Str::uuid(), 'name' => '', 'observation' => '', 'parameters' => []];
        $this->configurationsSaved = false;
    }

    public function removeConfiguration(int $configurationIndex): void
    {
        unset($this->configurations[$configurationIndex]);
        // Reindexar para que las claves sigan siendo 0..n-1, como las del backend (configurations.N.*).
        $this->configurations = array_values($this->configurations);
        $this->resetErrorBag(['configurations', 'configurations.*']);
        $this->configurationsSaved = false;
    }

    public function addHatchParameter(int $configurationIndex): void
    {
        if (
            ! isset($this->configurations[$configurationIndex])
            || count($this->configurations[$configurationIndex]['parameters']) >= self::MAX_HATCH_PARAMETERS
        ) {
            return;
        }

        $this->configurations[$configurationIndex]['parameters'][] = $this->emptyRow(withObservation: false);
        $this->configurationsSaved = false;
    }

    public function removeHatchParameter(int $configurationIndex, int $parameterIndex): void
    {
        if (! isset($this->configurations[$configurationIndex])) {
            return;
        }

        unset($this->configurations[$configurationIndex]['parameters'][$parameterIndex]);
        $this->configurations[$configurationIndex]['parameters'] = array_values($this->configurations[$configurationIndex]['parameters']);
        $this->resetErrorBag(['configurations', 'configurations.*']);
        $this->configurationsSaved = false;
    }

    /**
     * Igual que updatedParameters: al cambiar el tipo de un parámetro Hatch se limpia su valor.
     * Clave esperada: "{configuración}.parameters.{parámetro}.value_type".
     */
    public function updatedConfigurations(mixed $value, ?string $key = null): void
    {
        // $key = null: se asignó la lista completa, no hay tipo puntual que limpiar.
        if ($key === null || ! preg_match('/^(\d+)\.parameters\.(\d+)\.value_type$/', $key, $matches)) {
            return;
        }

        [, $ci, $pi] = $matches;

        if (isset($this->configurations[(int) $ci]['parameters'][(int) $pi])) {
            $this->configurations[(int) $ci]['parameters'][(int) $pi]['value'] = '';
            $this->resetErrorBag("configurations.{$ci}.parameters.{$pi}.value");
        }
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

    /**
     * Datos que espera el backend, en el orden de la pantalla. Sin `uid`.
     *
     * @return list<array{name: string, value: string, unit: ?string, value_type: string, observation: ?string, display_order: int}>
     */
    private function parametersPayload(): array
    {
        return array_map(
            fn (array $row, int $index): array => $this->rowPayload($row, $index, withObservation: true),
            array_values($this->parameters),
            array_keys(array_values($this->parameters)),
        );
    }

    /**
     * Datos que espera StoreHatchConfigurations, en el orden de la pantalla. Sin `uid`.
     * Los parámetros van sin la clave `observation`: el validador de Hatch la rechaza aunque sea null.
     *
     * @return list<array{name: ?string, observation: ?string, display_order: int, parameters: list<array<string, mixed>>}>
     */
    private function configurationsPayload(): array
    {
        $payload = [];

        foreach (array_values($this->configurations) as $ci => $configuration) {
            $parameters = [];

            foreach (array_values($configuration['parameters']) as $pi => $row) {
                $parameters[] = $this->rowPayload($row, $pi, withObservation: false);
            }

            $payload[] = [
                'name' => $this->blankToNull($configuration['name']),
                'observation' => $this->blankToNull($configuration['observation']),
                'display_order' => $ci + 1,
                'parameters' => $parameters,
            ];
        }

        return $payload;
    }

    /**
     * Una fila tal como la espera TechnicalParametersValidator (lo usan las dos Actions).
     * Mismo orden de claves y mismas conversiones que tenía parametersPayload().
     *
     * @param  array<string, string>  $row
     * @return array<string, string|int|null>
     */
    private function rowPayload(array $row, int $index, bool $withObservation): array
    {
        $payload = [
            'name' => $row['name'],
            'value' => $row['value_type'] === 'number'
                ? $this->normalizeDecimal($row['value'])
                : $row['value'],
            'unit' => $this->blankToNull($row['unit']),
            'value_type' => $row['value_type'],
        ];

        if ($withObservation) {
            $payload['observation'] = $this->blankToNull($row['observation']);
        }

        $payload['display_order'] = $index + 1;

        return $payload;
    }

    /**
     * Fila editable a partir de lo que devuelve GetOwnExperienceDetail.
     *
     * @param  array<string, mixed>  $parameter
     * @return array<string, string>
     */
    private function rowFromBackend(array $parameter, bool $withObservation): array
    {
        $row = [
            'uid' => (string) Str::uuid(),
            'name' => (string) $parameter['name'],
            // "string" no se ofrece en la interfaz: se muestra como texto (equivalente para el backend).
            'value_type' => $parameter['value_type'] === 'string' ? 'text' : (string) $parameter['value_type'],
            'value' => (string) $parameter['value'],
            'unit' => (string) ($parameter['unit'] ?? ''),
        ];

        if ($withObservation) {
            $row['observation'] = (string) ($parameter['observation'] ?? '');
        }

        return $row;
    }

    /**
     * @return array{uid: string, name: string, value_type: string, value: string, unit: string, observation: string}
     */
    private function emptyRow(bool $withObservation = true): array
    {
        $row = ['uid' => (string) Str::uuid(), 'name' => '', 'value_type' => 'number', 'value' => '', 'unit' => ''];

        if ($withObservation) {
            $row['observation'] = '';
        }

        return $row;
    }

    private function blankToNull(string $value): ?string
    {
        return $value === '' ? null : $value;
    }

    /**
     * Como en creación, recorta los bordes y convierte una única coma si no hay punto.
     * El backend valida el valor resultante.
     */
    private function normalizeDecimal(string $value): string
    {
        $value = trim($value);

        if (substr_count($value, ',') === 1 && ! str_contains($value, '.')) {
            return str_replace(',', '.', $value);
        }

        return $value;
    }

    private function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}; ?>

<div class="mx-auto w-full max-w-4xl lg:px-3">
    <div class="mb-8">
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
            class="ms-4 inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-[#3156A3] hover:text-[#8050C7] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-[#93c5fd] dark:hover:text-[#c4b5fd]"
        >
            {{ __('Volver a la experiencia') }}
        </a>

        <h1 class="mt-2 text-3xl font-bold leading-tight tracking-tight text-[#172554] sm:text-4xl dark:text-zinc-100">
            {{ __('Editar experiencia') }}
        </h1>

        <p class="mt-3 max-w-2xl break-words text-base leading-relaxed text-[#334155] dark:text-zinc-300">
            {{ $experienceTitle }}
        </p>
    </div>

    @php($newVersion = session('my-experience-new-version'))
    @if ($canEdit && ($newVersion['revision_id'] ?? null) === $revisionId)
        <div role="status" tabindex="0" data-new-version-notice class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm text-emerald-900 focus-visible:outline-2 dark:border-emerald-700/60 dark:bg-emerald-950/40 dark:text-emerald-100">
            <p>{{ __('Versión :version creada como borrador pendiente de completar. La experiencia queda fuera de la comunidad y del asistente hasta que se apruebe nuevamente.', ['version' => $newVersion['version_number']]) }}</p>
            <a href="#fotografias" class="mt-2 inline-flex min-h-11 items-center font-semibold underline">
                {{ __('Cargá una fotografía propia de esta versión antes de enviarla.') }}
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
        <div role="note" class="rounded-xl border border-slate-200 bg-slate-50 px-5 py-4 text-sm leading-relaxed text-[#334155] dark:border-zinc-700 dark:bg-zinc-900/40 dark:text-zinc-300">
            {{ __('Esta revisión ya no se puede editar: fue enviada a revisión o ya tiene una decisión de moderación.') }}
        </div>
    @endif

    <x-experience-form.section
        :title="__('Parámetros técnicos')"
        :description="__('Agregá los parámetros que usaste (potencia, velocidad, frecuencia, etc.). Al guardar se reemplaza la lista completa.')"
        class="mt-6"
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
                    <flux:button type="submit" variant="primary" class="min-h-11">
                        {{ __('Guardar parámetros') }}
                    </flux:button>
                </div>
            </form>
        @elseif ($parameters === [])
            <p class="text-sm text-[#64748b] dark:text-zinc-400">{{ __('Sin parámetros registrados.') }}</p>
        @else
            <dl class="grid gap-2 text-sm">
                @foreach ($parameters as $parameter)
                    <div class="flex flex-wrap gap-x-2">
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
        class="mt-6"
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
                    <flux:button type="submit" variant="primary" class="min-h-11">
                        {{ __('Guardar configuraciones Hatch') }}
                    </flux:button>
                </div>
            </form>
        @elseif ($configurations === [])
            <p class="text-sm text-[#64748b] dark:text-zinc-400">{{ __('Sin configuraciones Hatch registradas.') }}</p>
        @else
            <div class="grid gap-4">
                @foreach ($configurations as $configuration)
                    <section class="rounded-lg border border-slate-200 p-4 dark:border-zinc-700">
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
                                    <div class="flex flex-wrap gap-x-2">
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
        class="mt-6 scroll-mt-6"
    >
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

    {{-- SCRUM-216: envío a moderación, solo con can_edit y estado pending (el reenvío de rechazadas es de SCRUM-217). --}}
    @if ($canEdit && $experienceStatus === \App\Models\Experience::STATUS_PENDING)
        <x-experience-form.section :title="__('Enviar a revisión')" class="mt-6">
            <livewire:experience-form.submission
                :experience-id="$experienceId"
                :revision-id="$revisionId"
                :key="'revision-submission-'.$revisionId"
            />
        </x-experience-form.section>
    @endif
</div>
