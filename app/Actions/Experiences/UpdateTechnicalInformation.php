<?php

namespace App\Actions\Experiences;

use App\Models\ExperienceRevision;
use App\Models\Machine;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class UpdateTechnicalInformation
{
    /**
     * @param  array{
     *     material_id: int,
     *     material_color?: string|null,
     *     material_variant?: string|null,
     *     material_thickness?: float|int|string|null,
     *     material_thickness_unit?: string|null,
     *     work_type_id: int,
     *     laser_technology_id?: int|null,
     *     machine_id?: int|null,
     *     software_id?: int|null,
     *     observations?: string|null,
     *     design_characteristics?: string|null
     * } $data
     */
    public function execute(
        User $user,
        ExperienceRevision $revision,
        array $data
    ): ExperienceRevision {
        Gate::forUser($user)->authorize('update', $revision);

        $validated = Validator::make($data, [
            'material_id' => ['required', 'integer', 'exists:materials,id'],
            'material_color' => ['nullable', 'string', 'max:255'],
            'material_variant' => ['nullable', 'string', 'max:255'],
            'material_thickness' => ['nullable', 'numeric', 'min:0'],
            'material_thickness_unit' => ['nullable', 'string', 'max:30'],
            'work_type_id' => ['required', 'integer', 'exists:work_types,id'],
            'laser_technology_id' => [
                'nullable',
                'integer',
                'exists:laser_technologies,id',
                'required_without:machine_id',
            ],
            'machine_id' => ['nullable', 'integer', 'exists:machines,id'],
            'software_id' => ['nullable', 'integer', 'exists:software,id'],
            'observations' => ['nullable', 'string'],
            'design_characteristics' => ['nullable', 'string'],
        ], [
            'material_id.required' => 'Debe seleccionar un material.',
            'material_id.exists' => 'El material seleccionado no existe.',
            'work_type_id.required' => 'Debe seleccionar un tipo de trabajo.',
            'work_type_id.exists' => 'El tipo de trabajo seleccionado no existe.',
            'laser_technology_id.required_without' => 'Debe indicar una tecnología láser cuando no se selecciona una máquina.',
            'laser_technology_id.exists' => 'La tecnología láser seleccionada no existe.',
            'machine_id.exists' => 'La máquina seleccionada no existe.',
            'software_id.exists' => 'El software seleccionado no existe.',
            'material_thickness.numeric' => 'El espesor debe ser un valor numérico.',
            'material_thickness.min' => 'El espesor no puede ser negativo.',
        ])->validate();

        $machineId = $validated['machine_id'] ?? null;
        $laserTechnologyId = $validated['laser_technology_id'] ?? null;

        if ($machineId !== null) {
            $machine = Machine::query()
                ->whereKey($machineId)
                ->firstOrFail();

            if (
                $laserTechnologyId !== null
                && $laserTechnologyId !== $machine->laser_technology_id
            ) {
                throw ValidationException::withMessages([
                    'laser_technology_id' => 'La tecnología láser seleccionada no corresponde a la tecnología de la máquina.',
                ]);
            }

            $laserTechnologyId = $machine->laser_technology_id;
        }

        $revision->update([
            'material_id' => $validated['material_id'],
            'material_color' => $validated['material_color'] ?? null,
            'material_variant' => $validated['material_variant'] ?? null,
            'material_thickness' => $validated['material_thickness'] ?? null,
            'material_thickness_unit' => $validated['material_thickness_unit'] ?? null,
            'work_type_id' => $validated['work_type_id'],
            'laser_technology_id' => $laserTechnologyId,
            'machine_id' => $machineId,
            'software_id' => $validated['software_id'] ?? null,
            'observations' => $validated['observations'] ?? null,
            'design_characteristics' => $validated['design_characteristics'] ?? null,
        ]);

        return $revision->refresh();
    }
}
