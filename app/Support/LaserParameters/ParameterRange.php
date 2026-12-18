<?php

namespace App\Support\LaserParameters;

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
}
