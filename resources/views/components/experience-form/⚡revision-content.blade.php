<?php

use App\Actions\Experiences\ListExperienceFormCatalogs;
use App\Actions\Experiences\ResolveEditableExperienceRevision;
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

    public function mount(int $experienceId, int $revisionId, ResolveEditableExperienceRevision $resolveRevision): void
    {
        $this->experienceId = $experienceId;
        $this->revisionId = $revisionId;
        $this->loadContent($resolveRevision->execute($this->user(), $experienceId, $revisionId));
    }

    public function updatedMachineId(): void
    {
        if ($this->catalogValue($this->machine_id) !== $this->initial['machine_id']) {
            $this->laser_technology_id = null;
        }
    }

    public function save(UpdateExperienceRevisionContent $updateContent): void
    {
        $this->saved = false;
        $this->resetErrorBag();

        try {
            $revision = $updateContent->execute($this->user(), $this->experienceId, $this->revisionId, $this->payload());
        } catch (ValidationException $exception) {
            $this->dispatch('revision-content-invalid');

            throw $exception;
        } catch (QueryException $exception) {
            $this->showPersistenceError($exception);

            return;
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'Experience revision update was cancelled.') {
                throw $exception;
            }

            $this->showPersistenceError($exception);

            return;
        }

        $this->loadContent($revision);
        $this->saved = true;
        $this->dispatch('revision-content-saved');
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

        foreach (self::REQUIRED_FIELDS as $field) {
            $data[$field] = isset(self::CATALOG_FIELDS[$field]) ? $this->catalogValue($this->{$field}) : $this->{$field};
        }

        foreach (self::OPTIONAL_FIELDS as $field) {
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
    wire:submit="save"
    novalidate
    class="mt-6 grid gap-5"
    data-revision-content
    x-data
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
            {{ $errors->first('persistence') ?: __('No pudimos guardar los cambios. Revisá los campos marcados.') }}
        </div>
    @endif

    @if ($saved)
        <div role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-700/60 dark:bg-emerald-950/40 dark:text-emerald-100">
            {{ __('Cambios guardados.') }}
        </div>
    @endif

    <x-experience-form.content-fields
        :catalogs="$catalogs"
        :machine-id="$machine_id"
        :historical-options="$historicalOptions"
        :thickness-unit-options-id="'revision-thickness-unit-options-'.$revisionId"
    />

    <div class="flex justify-end">
        <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save" class="min-h-11 w-full sm:w-auto">
            <span wire:loading.remove wire:target="save">{{ __('Guardar cambios') }}</span>
            <span wire:loading wire:target="save">{{ __('Guardando cambios…') }}</span>
        </flux:button>
    </div>
</form>
