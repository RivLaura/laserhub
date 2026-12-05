<?php

use App\Actions\Experiences\GetOwnExperienceDetail;
use App\Actions\Experiences\ListExperienceFormCatalogs;
use App\Actions\Experiences\ResolveEditableExperienceRevision;
use App\Actions\Experiences\ResubmitApprovedExperience;
use App\Actions\Experiences\UpdateExperienceRevisionContent;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    private const array REQUIRED_FIELDS = ['title', 'description', 'result', 'material_id', 'work_type_id'];

    private const array OPTIONAL_FIELDS = [
        'material_color', 'material_variant', 'material_thickness', 'material_thickness_unit',
        'machine_id', 'laser_technology_id', 'software_id', 'observations', 'design_characteristics',
    ];

    private const array CATALOG_FIELDS = [
        'material_id' => ['materials', 'material'],
        'work_type_id' => ['work_types', 'workType'],
        'machine_id' => ['machines', 'machine'],
        'laser_technology_id' => ['laser_technologies', 'laserTechnology'],
        'software_id' => ['software', 'software'],
    ];

    #[Locked]
    public int $experienceId;

    #[Locked]
    public int $revisionId;

    #[Locked]
    public bool $versioning = false;

    /** @var array<string, int|string|null> */
    #[Locked]
    public array $initial = [];

    /** @var array<string, array{id: int, name: string, technology: string|null}> */
    #[Locked]
    public array $registeredOptions = [];

    #[Locked]
    public bool $saved = false;

    public ?string $title = null;

    public ?string $description = null;

    public ?string $result = null;

    public int|string|null $material_id = null;

    public int|string|null $work_type_id = null;

    public ?string $material_color = null;

    public ?string $material_variant = null;

    public ?string $material_thickness = null;

    public ?string $material_thickness_unit = null;

    public int|string|null $machine_id = null;

    public int|string|null $laser_technology_id = null;

    public int|string|null $software_id = null;

    public ?string $observations = null;

    public ?string $design_characteristics = null;

    public function mount(int $experienceId, int $revisionId, bool $versioning = false): void
    {
        $this->experienceId = $experienceId;
        $this->revisionId = $revisionId;
        $this->versioning = $versioning;
        $user = $this->user();

        if ($versioning) {
            $detail = app(GetOwnExperienceDetail::class)->execute($user, $experienceId, $revisionId);
            abort_unless($detail['can_start_new_revision'], 403);
            $this->loadContent($this->ownRevision($user));
        } else {
            $this->loadContent(app(ResolveEditableExperienceRevision::class)->execute($user, $experienceId, $revisionId));
        }
    }

    public function updatedMachineId(): void
    {
        if ($this->catalogValue($this->machine_id) !== $this->initial['machine_id']) {
            $this->laser_technology_id = null;
        }
    }

    public function save(UpdateExperienceRevisionContent $updateContent): void
    {
        abort_if($this->versioning, 403);

        $revision = $this->persist(fn (): ExperienceRevision => $updateContent->execute(
            $this->user(), $this->experienceId, $this->revisionId, $this->payload()
        ));

        if ($revision !== null) {
            $this->loadContent($revision);
            $this->saved = true;
            $this->dispatch('revision-content-saved');
        }
    }

    public function requestVersionConfirmation(): void
    {
        abort_unless($this->versioning, 403);

        $this->modal('confirm-experience-version-'.$this->revisionId)->show();
    }

    public function confirmVersion(ResubmitApprovedExperience $resubmit): void
    {
        abort_unless($this->versioning, 403);

        $user = $this->user();
        $original = $this->ownRevision($user);
        $revision = $this->persist(fn (): ExperienceRevision => $resubmit->execute($user, $original, $this->payload()));

        if ($revision === null) {
            return;
        }

        if ($revision->id === $this->revisionId) {
            $this->loadContent($revision);
            $this->saved = true;

            return;
        }

        session()->flash('my-experience-new-version', [
            'revision_id' => $revision->id,
            'version_number' => $revision->version_number,
        ]);

        $this->redirectRoute('my-experiences.edit', [
            'experience' => $this->experienceId,
            'revision' => $revision->id,
        ], navigate: true);
    }

    private function ownRevision(User $user): ExperienceRevision
    {
        $experience = $user->experiences()->whereKey($this->experienceId)->firstOrFail();

        return $experience->revisions()->whereKey($this->revisionId)->firstOrFail();
    }

    private function persist(Closure $operation): ?ExperienceRevision
    {
        $this->saved = false;
        $this->resetErrorBag();

        if ($this->versioning) {
            $this->modal('confirm-experience-version-'.$this->revisionId)->close();
        }

        try {
            return $operation();
        } catch (ValidationException $exception) {
            $this->dispatch('revision-content-invalid');

            throw $exception;
        } catch (QueryException $exception) {
            $this->showPersistenceError($exception);
        } catch (RuntimeException $exception) {
            $cancellations = $this->versioning ? [
                'Experience revision creation was cancelled.',
                'Technical parameter copy was cancelled.',
                'Hatch configuration copy was cancelled.',
                'Hatch parameter copy was cancelled.',
                'Experience status update was cancelled.',
            ] : ['Experience revision update was cancelled.'];

            if (! in_array($exception->getMessage(), $cancellations, true)) {
                throw $exception;
            }

            $this->showPersistenceError($exception);
        }

        return null;
    }

    public function render(): View
    {
        $catalogs = app(ListExperienceFormCatalogs::class)->execute($this->user());
        $historicalOptions = [];

        foreach ($this->registeredOptions as $field => $option) {
            [$catalog] = self::CATALOG_FIELDS[$field];

            if ($this->catalogValue($this->{$field}) === $option['id'] && ! $catalogs[$catalog]->contains('id', $option['id'])) {
                $historicalOptions[$field] = $option;
            }
        }

        return $this->view(compact('catalogs', 'historicalOptions'));
    }

    private function loadContent(ExperienceRevision $revision): void
    {
        foreach ([...self::REQUIRED_FIELDS, ...self::OPTIONAL_FIELDS] as $field) {
            $value = $revision->getAttribute($field);
            $this->initial[$field] = $this->{$field} = isset(self::CATALOG_FIELDS[$field]) && $value !== null
                ? (int) $value
                : $value;
        }

        $revision->load(['material', 'workType', 'machine.laserTechnology', 'laserTechnology', 'software']);
        $this->registeredOptions = [];

        foreach (self::CATALOG_FIELDS as $field => [, $relation]) {
            $option = $revision->getRelation($relation);

            if ($option !== null) {
                $this->registeredOptions[$field] = [
                    'id' => (int) $option->id,
                    'name' => $option->name,
                    'technology' => $field === 'machine_id' ? $option->laserTechnology?->name : null,
                ];
            }
        }
    }

    /** @return array<string, int|string|null> */
    private function payload(): array
    {
        $data = [];

        foreach ([...self::REQUIRED_FIELDS, ...self::OPTIONAL_FIELDS] as $field) {
            if (! $this->versioning && in_array($field, self::REQUIRED_FIELDS, true)) {
                $data[$field] = isset(self::CATALOG_FIELDS[$field]) ? $this->catalogValue($this->{$field}) : $this->{$field};

                continue;
            }

            $value = $this->{$field};

            if ($value === $this->initial[$field]) {
                continue;
            }

            $value = $value === '' ? null : $value;

            if (isset(self::CATALOG_FIELDS[$field])) {
                $value = $this->catalogValue($value);
            }

            if ($field === 'material_thickness' && $value !== null) {
                $value = trim($value);
                if (substr_count($value, ',') === 1 && ! str_contains($value, '.')) {
                    $value = str_replace(',', '.', $value);
                }
                $value = $value === '' ? null : $value;
            }

            if ($value !== $this->initial[$field] && ! (
                $field === 'material_thickness'
                && $value !== null
                && $this->initial[$field] !== null
                && $this->decimalKey($value) === $this->decimalKey((string) $this->initial[$field])
            )) {
                $data[$field] = $value;
            }
        }

        if ($this->catalogValue($this->machine_id) !== null) {
            unset($data['laser_technology_id']);
        } elseif (array_key_exists('machine_id', $data)) {
            $data['laser_technology_id'] = $this->catalogValue($this->laser_technology_id);
        }

        return $data;
    }

    private function catalogValue(int|string|null $value): int|string|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT);

        return $integer === false ? $value : $integer;
    }

    private function decimalKey(string $value): string
    {
        // Solo se comparan representaciones decimales válidas a la escala persistida.
        if (! is_numeric($value) || ! preg_match('/^([+-]?)(\d*)(?:\.(\d{0,3}))?$/D', $value, $parts)) {
            return $value;
        }

        $integer = ltrim($parts[2], '0') ?: '0';
        $fraction = str_pad($parts[3] ?? '', 3, '0');
        $negative = $parts[1] === '-' && ($integer !== '0' || $fraction !== '000');

        return ($negative ? '-' : '').$integer.'.'.$fraction;
    }

    private function showPersistenceError(RuntimeException $exception): void
    {
        report($exception);
        $this->addError('persistence', __('No pudimos guardar los cambios. Volvé a intentarlo.'));
        $this->dispatch('revision-content-invalid');
    }

    private function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}; ?>

<form
    wire:submit="{{ $versioning ? 'requestVersionConfirmation' : 'save' }}"
    novalidate
    class="mt-6 grid gap-5"
    data-revision-content
    @if ($versioning)
        data-approved-version
        data-version-focus-scope
        x-data="{
            ...versionConfirmationFocus(),
            scalarDraftChanged(wire) {
                return Object.entries(wire.initial).some(([field, value]) =>
                    !(field === 'laser_technology_id' && wire.machine_id) && String(wire[field] ?? '') !== String(value ?? ''));
            }
        }"
        x-on:submit.capture="rememberVersionTrigger($event)"
        x-on:version-confirming="forgetVersionTrigger()"
        x-effect="$dispatch('experience-version-drafts', { group: 'scalar', entries: {
            scalar: scalarDraftChanged($wire),
        } })"
    @else
        x-data
    @endif
    x-on:revision-content-invalid="
        $nextTick(() => {
            $refs.errors?.focus();
        })
    "
>
    @if ($errors->any())
        <div
            id="revision-content-errors-{{ $revisionId }}"
            x-ref="errors"
            role="alert"
            tabindex="-1"
            class="scroll-mt-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 focus-visible:outline-2 focus-visible:outline-offset-2 dark:border-red-700/60 dark:bg-red-950/40 dark:text-red-200"
        >
            {{ $errors->first('persistence') ?: __('No pudimos guardar los cambios. Revisá los mensajes de validación.') }}
            @foreach (['experience', 'revision'] as $field)
                @error($field)
                    <p>{{ $message }}</p>
                @enderror
            @endforeach
            @if ($versioning && $errors->hasAny(['experience', 'revision']))
                <a href="{{ route('my-experiences.show', ['experience' => $experienceId]) }}" wire:navigate class="inline-flex min-h-11 items-center font-semibold underline focus-visible:outline-2">
                    {{ __('Consultar la revisión vigente') }}
                </a>
            @endif
        </div>
    @endif

    @if ($saved)
        <div role="status" @if ($versioning) x-show="!scalarDraftChanged($wire)" @endif class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-700/60 dark:bg-emerald-950/40 dark:text-emerald-100">
            {{ $versioning
                ? __('No se detectaron cambios relevantes. La experiencia continúa aprobada.')
                : __('Cambios guardados.') }}
        </div>
    @endif

    <x-experience-form.content-fields
        :catalogs="$catalogs"
        :machine-id="$machine_id"
        :historical-options="$historicalOptions"
        :retain-historical-required="$versioning"
        :thickness-unit-options-id="'revision-thickness-unit-options-'.$revisionId"
    />

    @if ($versioning)
        <div class="flex justify-end">
            <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="requestVersionConfirmation, confirmVersion" data-version-trigger="scalar" class="min-h-11 w-full sm:w-auto">
                {{ __('Revisar cambios') }}
            </flux:button>
        </div>

        <flux:modal :name="'confirm-experience-version-'.$revisionId" class="w-full max-w-md" x-on:close="restoreVersionTrigger($event)" data-version-modal>
            <div class="grid gap-4">
                <flux:heading size="lg">{{ __('¿Confirmar los cambios en la experiencia aprobada?') }}</flux:heading>
                <flux:text>{{ __('Si los cambios requieren una nueva versión, la experiencia dejará temporalmente de estar disponible en la comunidad y como fuente publicable del asistente hasta obtener una nueva aprobación. Las versiones anteriores se conservarán. Si no hay cambios relevantes, la experiencia seguirá aprobada.') }}</flux:text>
                <flux:text>{{ __('La versión nueva comienza sin fotografías heredadas. Una nueva versión necesitará una fotografía propia antes de enviarse a moderación.') }}</flux:text>

                <x-experience-form.version-confirmation-actions operation="scalar" method="confirmVersion" />
            </div>
        </flux:modal>
    @else
        <div class="flex justify-end">
            <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save" class="min-h-11 w-full sm:w-auto">
                <span wire:loading.remove wire:target="save">{{ __('Guardar cambios') }}</span>
                <span wire:loading wire:target="save">{{ __('Guardando cambios…') }}</span>
            </flux:button>
        </div>
    @endif
</form>
