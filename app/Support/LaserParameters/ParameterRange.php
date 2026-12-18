<?php

namespace App\Support\LaserParameters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Un filtro por rango sobre un parámetro reconocido, en su unidad canónica.
 */
final readonly class ParameterRange
{
    public function __construct(
        public ParameterKind $kind,
        public string $unit,
        public ?float $min = null,
        public ?float $max = null,
    ) {}

    /**
     * Limita una consulta de parámetros (técnicos o de Hatch) a los que caen en el rango.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public function apply(Builder $query): void
    {
        $query->where($query->qualifyColumn('kind'), $this->kind->value)
            ->where($query->qualifyColumn('normalized_unit'), $this->unit);

        if ($this->min !== null) {
            $query->where($query->qualifyColumn('normalized_value'), '>=', $this->min);
        }

        if ($this->max !== null) {
            $query->where($query->qualifyColumn('normalized_value'), '<=', $this->max);
        }
    }
}
