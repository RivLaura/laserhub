<?php

namespace App\Concerns\Actions\Experiences;

use App\Models\ExperienceRevision;
use RuntimeException;

trait PersistsExperienceCollections
{
    /** @param array<int, array<string, mixed>> $rows */
    private function insertTechnicalParameters(ExperienceRevision $target, array $rows, bool $copy = false): void
    {
        foreach ($rows as $parameter) {
            $created = $target->technicalParameters()->create([
                'name' => $parameter['name'],
                'value' => $parameter['value'],
                'unit' => $parameter['unit'] ?? null,
                'value_type' => $parameter['value_type'],
                'observation' => $parameter['observation'] ?? null,
                'display_order' => $parameter['display_order'] ?? null,
            ]);

            if (! $created->exists) {
                throw new RuntimeException($copy
                    ? 'Technical parameter copy was cancelled.'
                    : 'Technical parameter creation was cancelled.');
            }
        }
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function insertHatchConfigurations(ExperienceRevision $target, array $rows, bool $copy = false): void
    {
        foreach ($rows as $configurationData) {
            $configuration = $target
                ->hatchConfigurations()
                ->create([
                    'name' => $configurationData['name'] ?? null,
                    'observation' => $configurationData['observation'] ?? null,
                    'display_order' => $configurationData['display_order'] ?? null,
                ]);

            if (! $configuration->exists) {
                throw new RuntimeException($copy
                    ? 'Hatch configuration copy was cancelled.'
                    : 'Hatch configuration creation was cancelled.');
            }

            foreach ($configurationData['parameters'] as $parameter) {
                $created = $configuration->hatchParameters()->create([
                    'name' => $parameter['name'],
                    'value' => $parameter['value'],
                    'unit' => $parameter['unit'] ?? null,
                    'value_type' => $parameter['value_type'],
                    'display_order' => $parameter['display_order'] ?? null,
                ]);

                if (! $created->exists) {
                    throw new RuntimeException($copy
                    ? 'Hatch parameter copy was cancelled.'
                    : 'Hatch parameter creation was cancelled.');
                }
            }
        }
    }
}
