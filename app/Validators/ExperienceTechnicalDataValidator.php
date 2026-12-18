<?php

namespace App\Validators;

use App\Models\ExperienceRevision;
use App\Models\Machine;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as LaravelValidator;

class ExperienceTechnicalDataValidator
{
    private const CATALOGS = [
        'material_id' => 'materials',
        'work_type_id' => 'work_types',
        'laser_technology_id' => 'laser_technologies',
        'machine_id' => 'machines',
        'software_id' => 'software',
    ];

    private const TECHNICAL_FIELDS = [
        'material_id',
        'material_color',
        'material_variant',
        'material_thickness',
        'material_thickness_unit',
        'work_type_id',
        'laser_technology_id',
        'machine_id',
        'software_id',
        'observations',
        'design_characteristics',
    ];

    public function __construct(
        private readonly ExperienceContentValidator $contentValidator
    ) {}

    /**
     * Validación completa para creación y actualización técnica.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function validate(array $data): array
    {
        return $this->validatePayload($data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, list<string>>  $contentRules
     * @return array<string, mixed>
     */
    public function validateForCreation(array $data, array $contentRules): array
    {
        return $this->validatePayload($data, contentRules: $contentRules);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function validateForCombinedUpdate(
        ExperienceRevision $source,
        array $data
    ): array {
        return $this->validateWithInheritance(
            $source,
            $this->contentValidator->forValidation($data),
            contentRules: $this->contentValidator->combinedRules()
        );
    }

    /**
     * Validate submitted values and affected groups before comparing changes.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    public function validateVersionChanges(
        ExperienceRevision $source,
        array $changes
    ): array {
        $validated = $this->validateWithInheritance(
            $source,
            $this->contentValidator->forValidation($changes),
            contentRules: $this->contentValidator->partialRules(),
            compareChanges: true
        );

        return array_intersect_key($validated, $changes);
    }

    /** @return array<string, list<string>> */
    public function versionFormRules(): array
    {
        $orderedRules = array_replace(array_fill_keys(self::TECHNICAL_FIELDS, []), $this->fieldRules());
        $rules = array_diff_key($orderedRules, $this->contentValidator->sharedRules());

        return array_map(fn (array $fieldRules): array => ['sometimes', ...$fieldRules], $rules);
    }

    /**
     * Valida una nueva revisión a partir de una revisión aprobada.
     * Conserva datos heredados sin permitir nuevos catálogos inactivos.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    public function validateForNewRevision(
        ExperienceRevision $source,
        array $changes,
        bool $preserveInheritedEquipment = false
    ): array {
        return $this->validateWithInheritance($source, $changes, preserveInheritedEquipment: $preserveInheritedEquipment);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @param  array<string, list<string>>  $contentRules
     * @return array<string, mixed>
     */
    private function validateWithInheritance(
        ExperienceRevision $source,
        array $changes,
        array $contentRules = [],
        bool $compareChanges = false,
        bool $preserveInheritedEquipment = false
    ): array {
        $fields = self::TECHNICAL_FIELDS;

        if ($compareChanges) {
            $fields = array_values(array_intersect($fields, array_keys($changes)));

            foreach ([['machine_id', 'laser_technology_id'], ['material_thickness', 'material_thickness_unit']] as $group) {
                if (array_intersect($fields, $group) !== []) {
                    $fields = array_unique([...$fields, ...$group]);
                }
            }
        }

        $data = $changes;

        foreach ($fields as $field) {
            $data[$field] = array_key_exists($field, $changes)
                ? $changes[$field]
                : $source->getAttribute($field);
        }

        $combinedUpdate = $contentRules !== [] && ! $compareChanges;

        if ($combinedUpdate) {
            foreach (['material_id', 'work_type_id'] as $field) {
                if (! array_key_exists($field, $changes)) {
                    unset($data[$field]);
                }
            }
        }

        // Los flujos que copian el equipo histórico validan ambas referencias.
        $preserveEquipment = ($combinedUpdate || $preserveInheritedEquipment)
            && ! array_key_exists('machine_id', $changes)
            && ! array_key_exists('laser_technology_id', $changes);

        if (
            ! $preserveEquipment
            && isset($data['machine_id'])
            && ! array_key_exists('laser_technology_id', $changes)
        ) {
            $data['laser_technology_id'] = null;
        }

        // Los catálogos heredados pueden estar inactivos,
        // pero los seleccionados nuevamente deben estar activos.
        $inheritedCatalogs = [];

        foreach (array_keys(self::CATALOGS) as $field) {
            if (! array_key_exists($field, $changes)) {
                $inheritedCatalogs[] = $field;
            }
        }

        // Compatibilidad con revisiones antiguas sin tecnología registrada.
        $allowLegacyMissingTechnology =
            $source->machine_id === null
            && $source->laser_technology_id === null
            && ! array_key_exists('machine_id', $changes)
            && ! array_key_exists('laser_technology_id', $changes);

        // Conserva unidades ausentes en registros históricos.
        $allowLegacyMissingUnit =
            $source->material_thickness !== null
            && $source->material_thickness_unit === null
            && ! array_key_exists('material_thickness', $changes)
            && ! array_key_exists('material_thickness_unit', $changes);

        return $this->validatePayload(
            $data,
            $inheritedCatalogs,
            $allowLegacyMissingTechnology,
            $allowLegacyMissingUnit,
            $contentRules,
            technicalFields: $fields,
            preserveTechnology: $compareChanges || $preserveEquipment,
            rejectBlankTypedValues: $contentRules !== []
        );
    }

    /** @return array<string, list<string>> */
    private function fieldRules(): array
    {
        return [
            'material_id' => ['required', 'integer'],
            'material_color' => ['nullable', 'string', 'max:255'],
            'material_variant' => ['nullable', 'string', 'max:255'],
            'material_thickness' => ['nullable', 'numeric', 'min:0', 'max:9999999.999', 'decimal:0,3'],
            'material_thickness_unit' => ['nullable', 'string', 'max:30'],
            'work_type_id' => ['required', 'integer'],
            'machine_id' => ['nullable', 'integer'],
            'laser_technology_id' => ['nullable', 'integer'],
            'software_id' => ['nullable', 'integer'],
            ...$this->contentValidator->sharedRules(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $inheritedCatalogs
     * @param  array<string, list<string>>  $contentRules
     * @param  array<int, string>  $technicalFields
     * @return array<string, mixed>
     */
    private function validatePayload(
        array $data,
        array $inheritedCatalogs = [],
        bool $allowLegacyMissingTechnology = false,
        bool $allowLegacyMissingUnit = false,
        array $contentRules = [],
        array $technicalFields = self::TECHNICAL_FIELDS,
        bool $preserveTechnology = false,
        bool $rejectBlankTypedValues = false
    ): array {
        $rules = $this->fieldRules();

        if (! $allowLegacyMissingTechnology) {
            $rules['laser_technology_id'][] = 'required_without:machine_id';
        }

        if (! $allowLegacyMissingUnit) {
            $rules['material_thickness_unit'][] = 'required_with:material_thickness';
        }

        foreach (array_keys(self::CATALOGS) as $field) {
            $rules[$field][] = $this->catalogRule($field, $inheritedCatalogs);
        }

        $rules = array_intersect_key($rules, array_flip($technicalFields));
        $validator = Validator::make($data, [...$rules, ...$contentRules], [
            'material_id.required' => __('experiences.material_required'),
            'material_id.exists' => __('experiences.material_invalid'),
            'work_type_id.required' => __('experiences.work_type_required'),
            'work_type_id.exists' => __('experiences.work_type_invalid'),
            'machine_id.exists' => __('experiences.machine_invalid'),
            'laser_technology_id.required_without' => __('experiences.technology_required'),
            'laser_technology_id.exists' => __('experiences.technology_invalid'),
            'software_id.exists' => __('experiences.software_invalid'),
            'material_thickness_unit.required_with' => __('experiences.thickness_unit_required'),
        ]);

        if ($rejectBlankTypedValues) {
            $validator->after(function (LaravelValidator $validator) use ($rules): void {
                foreach (array_keys(self::CATALOGS + ['material_thickness' => '']) as $field) {
                    $value = $validator->getData()[$field] ?? null;

                    if (isset($rules[$field]) && is_string($value) && Str::trim($value) === ''
                        && ! $validator->errors()->has($field)) {
                        $validator->addFailure($field, $field === 'material_thickness' ? 'Numeric' : 'Integer');
                    }
                }
            });
        }

        if ($contentRules !== []) {
            $validator->after(function (LaravelValidator $validator) use ($inheritedCatalogs, $rules): void {
                $errors = $validator->errors();
                $data = $validator->getData();

                if (! isset($rules['machine_id'], $data['machine_id']) || $errors->has('machine_id')) {
                    return;
                }

                $technologyId = $errors->has('laser_technology_id') ? null : ($data['laser_technology_id'] ?? null);

                foreach ($this->machineErrors(
                    (int) $data['machine_id'],
                    $technologyId === null ? null : (int) $technologyId,
                    in_array('machine_id', $inheritedCatalogs, true)
                ) as $field => $message) {
                    $errors->add($field, $message);
                }
            });
        }

        $validated = $validator->validate();

        if (isset($validated['machine_id'])) {
            if ($contentRules === []) {
                $errors = $this->machineErrors(
                    (int) $validated['machine_id'],
                    isset($validated['laser_technology_id']) ? (int) $validated['laser_technology_id'] : null,
                    in_array('machine_id', $inheritedCatalogs, true),
                );

                if ($errors !== []) {
                    throw ValidationException::withMessages($errors);
                }
            }

            if (! $preserveTechnology) {
                $validated['laser_technology_id'] = null;
            }
        }

        return $validated;
    }

    /**
     * @return array<string, string>
     */
    private function machineErrors(int $machineId, ?int $technologyId, bool $machineIsInherited): array
    {
        $machine = Machine::query()->with('laserTechnology')->find($machineId);

        if (! $machine?->laserTechnology) {
            return ['machine_id' => __('experiences.machine_missing_technology')];
        }

        if (! $machineIsInherited && ! $machine->laserTechnology->active) {
            return ['machine_id' => __('experiences.machine_inactive_technology')];
        }

        if ($technologyId !== null && $technologyId !== (int) $machine->laser_technology_id) {
            return ['laser_technology_id' => __('experiences.machine_technology_mismatch')];
        }

        return [];
    }

    /**
     * @param  array<int, string>  $inheritedCatalogs
     */
    private function catalogRule(
        string $field,
        array $inheritedCatalogs
    ): Exists {
        $rule = Rule::exists(self::CATALOGS[$field], 'id');

        if (in_array($field, $inheritedCatalogs, true)) {
            return $rule;
        }

        return $rule->where('active', true);
    }
}
