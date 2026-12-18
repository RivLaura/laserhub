<?php

namespace App\Support\LaserParameters;

use Illuminate\Support\Facades\DB;

/**
 * Recalcula kind, normalized_value y normalized_unit de todos los parámetros guardados.
 * Lo usan la migración de v1.2 y el comando parameters:reclassify (por si cambian las reglas).
 * Va por el query builder para no tocar updated_at ni disparar eventos: es un dato derivado.
 */
class ReclassifyLaserParameters
{
    public const TABLES = ['technical_parameters', 'hatch_parameters'];

    /**
     * @return array<string, array{total: int, recognized: int}>
     */
    public function execute(): array
    {
        $summary = [];

        foreach (self::TABLES as $table) {
            $total = 0;
            $recognized = 0;

            DB::table($table)
                ->select(['id', 'name', 'value', 'unit', 'value_type', 'kind', 'normalized_value', 'normalized_unit'])
                ->orderBy('id')
                ->chunkById(500, function ($rows) use ($table, &$total, &$recognized): void {
                    foreach ($rows as $row) {
                        $columns = ParameterClassifier::columns($row->name, $row->value, $row->unit, $row->value_type);
                        $total++;

                        if ($columns['kind'] !== null) {
                            $recognized++;
                        }

                        $current = [
                            'kind' => $row->kind,
                            'normalized_value' => $row->normalized_value === null ? null : (float) $row->normalized_value,
                            'normalized_unit' => $row->normalized_unit,
                        ];
                        $next = [
                            ...$columns,
                            'normalized_value' => $columns['normalized_value'] === null ? null : (float) $columns['normalized_value'],
                        ];

                        if ($current !== $next) {
                            DB::table($table)->where('id', $row->id)->update($columns);
                        }
                    }
                });

            $summary[$table] = ['total' => $total, 'recognized' => $recognized];
        }

        return $summary;
    }
}
