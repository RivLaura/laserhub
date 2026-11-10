<?php

namespace App\Actions\Experiences;

use App\Models\ExperienceRevision;
use App\Models\Machine;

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
    public function execute(ExperienceRevision $revision, array $data): ExperienceRevision
    {
        $machineId = $data['machine_id'] ?? null;
        $laserTechnologyId = $data['laser_technology_id'] ?? null;

        if ($machineId !== null) {
            $machine = Machine::query()->findOrFail($machineId);
            $laserTechnologyId = $machine->laser_technology_id;
        }

        $revision->update([
            'material_id' => $data['material_id'],
            'material_color' => $data['material_color'] ?? null,
            'material_variant' => $data['material_variant'] ?? null,
            'material_thickness' => $data['material_thickness'] ?? null,
            'material_thickness_unit' => $data['material_thickness_unit'] ?? null,
            'work_type_id' => $data['work_type_id'],
            'laser_technology_id' => $laserTechnologyId,
            'machine_id' => $machineId,
            'software_id' => $data['software_id'] ?? null,
            'observations' => $data['observations'] ?? null,
            'design_characteristics' => $data['design_characteristics'] ?? null,
        ]);

        return $revision->refresh();
    }
}
