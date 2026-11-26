<?php

namespace App\Validators;

use App\Models\ExperienceRevision;
use App\Models\Machine;
use Illuminate\Support\Facades\Validator;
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
     * Valida una nueva revisión a partir de una revisión aprobada.
     * Conserva datos heredados sin permitir nuevos catálogos inactivos.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    public function validateForNewRevision(
        ExperienceRevision $source,
        array $changes
    ): array {
        $data = [];

        foreach (self::TECHNICAL_FIELDS as $field) {
            $data[$field] = array_key_exists($field, $changes)
                ? $changes[$field]
                : $source->getAttribute($field);
        }

        // La tecnología de una máquina no se almacena dos veces.
        // Si no se especifica una tecnología nueva, prevalece la máquina.
        if (
            $data['machine_id'] !== null
            && ! array_key_exists('laser_technology_id', $changes)
        ) {
            $data['laser_technology_id'] = null;
        }

        // Los catálogos heredados pueden estar inactivos,
        // pero los seleccionados nuevamente deben estar activos.
        $inheritedCatalogs = [];

        foreach (self::CATALOGS as $field => $table) {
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
            $allowLegacyMissingUnit
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $inheritedCatalogs
     * @param  array<string, list<string>>  $contentRules
     * @return array<string, mixed>
     */
    private function validatePayload(
        array $data,
        array $inheritedCatalogs = [],
        bool $allowLegacyMissingTechnology = false,
        bool $allowLegacyMissingUnit = false,
        array $contentRules = []
    ): array {
        $technologyRules = [
            'nullable',
            'integer',
        ];

        if (! $allowLegacyMissingTechnology) {
            $technologyRules[] = 'required_without:machine_id';
        }

        $technologyRules[] = $this->catalogRule(
            'laser_technology_id',
            $inheritedCatalogs
        );

        $thicknessUnitRules = [
            'nullable',
            'string',
            'max:30',
        ];

        if (! $allowLegacyMissingUnit) {
            $thicknessUnitRules[] = 'required_with:material_thickness';
        }

        $validator = Validator::make($data, [
            'material_id' => [
                'required',
                'integer',
                $this->catalogRule('material_id', $inheritedCatalogs),
            ],
            'material_color' => [
                'nullable',
                'string',
                'max:255',
            ],
            'material_variant' => [
                'nullable',
                'string',
                'max:255',
            ],
            'material_thickness' => [
                'nullable',
                'numeric',
                'min:0',
                'max:9999999.999',
                'decimal:0,3',
            ],
            'material_thickness_unit' => $thicknessUnitRules,
            'work_type_id' => [
                'required',
                'integer',
                $this->catalogRule('work_type_id', $inheritedCatalogs),
            ],
            'machine_id' => [
                'nullable',
                'integer',
                $this->catalogRule('machine_id', $inheritedCatalogs),
            ],
            'laser_technology_id' => $technologyRules,
            'software_id' => [
                'nullable',
                'integer',
                $this->catalogRule('software_id', $inheritedCatalogs),
            ],
            'observations' => ['nullable', 'string'],
            'design_characteristics' => ['nullable', 'string'],
            ...$contentRules,
        ], [
            'material_id.required' => 'Debe seleccionar un material.',
            'material_id.exists' => 'El material seleccionado no existe o está inactivo.',
            'work_type_id.required' => 'Debe seleccionar un tipo de trabajo.',
            'work_type_id.exists' => 'El tipo de trabajo seleccionado no existe o está inactivo.',
            'machine_id.exists' => 'La máquina seleccionada no existe o está inactiva.',
            'laser_technology_id.required_without' => 'Debe indicar una tecnología láser cuando no se selecciona una máquina.',
            'laser_technology_id.exists' => 'La tecnología láser no existe o está inactiva.',
            'software_id.exists' => 'El software seleccionado no existe o está inactivo.',
            'material_thickness_unit.required_with' => 'Debe indicar la unidad del espesor.',
        ]);

        if ($contentRules !== []) {
            $validator->after(function (LaravelValidator $validator): void {
                $errors = $validator->errors();
                $data = $validator->getData();

                if (! isset($data['machine_id']) || $errors->has('machine_id')) {
                    return;
                }

                $technologyId = $errors->has('laser_technology_id') ? null : ($data['laser_technology_id'] ?? null);

                foreach ($this->machineErrors((int) $data['machine_id'], $technologyId === null ? null : (int) $technologyId, false) as $field => $message) {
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

            $validated['laser_technology_id'] = null;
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
            return ['machine_id' => 'La máquina no tiene una tecnología láser válida.'];
        }

        if (! $machineIsInherited && ! $machine->laserTechnology->active) {
            return ['machine_id' => 'La máquina debe tener una tecnología láser activa.'];
        }

        if ($technologyId !== null && $technologyId !== (int) $machine->laser_technology_id) {
            return ['laser_technology_id' => 'La tecnología láser seleccionada no corresponde a la tecnología de la máquina.'];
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
