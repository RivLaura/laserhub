<?php

namespace App\Actions\Experiences;

use App\Models\ExperienceRevision;

class DetectTechnicalChanges
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(
        ExperienceRevision $revision,
        array $data
    ): bool {
        $technicalFields = [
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

        foreach ($technicalFields as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            if ($this->valuesAreDifferent(
                $field,
                $revision->getAttribute($field),
                $data[$field]
            )) {
                return true;
            }
        }

        return false;
    }

    private function valuesAreDifferent(
        string $field,
        mixed $currentValue,
        mixed $newValue
    ): bool {
        if ($currentValue === null || $newValue === null) {
            return $currentValue !== $newValue;
        }

        if ($field === 'material_thickness') {
            return (float) $currentValue !== (float) $newValue;
        }

        if (in_array($field, [
            'material_id',
            'work_type_id',
            'laser_technology_id',
            'machine_id',
            'software_id',
        ], true)) {
            return (int) $currentValue !== (int) $newValue;
        }

        return (string) $currentValue !== (string) $newValue;
    }
}
