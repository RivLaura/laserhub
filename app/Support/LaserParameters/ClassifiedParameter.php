<?php

namespace App\Support\LaserParameters;

/**
 * Resultado de reconocer un parámetro: el tipo y el valor en su unidad canónica.
 */
final readonly class ClassifiedParameter
{
    public function __construct(
        public ParameterKind $kind,
        public float $value,
        public string $unit,
    ) {}

    /**
     * El valor canónico para mostrar: sin ceros de más y con coma decimal.
     */
    public function formatted(): string
    {
        return ParameterClassifier::format($this->value, $this->unit);
    }
}
