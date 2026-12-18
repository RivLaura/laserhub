<?php

namespace App\Support\LaserParameters;

use App\Models\TechnicalParameter;
use Illuminate\Support\Collection;

/**
 * Resumen corto de los parámetros reconocidos de una revisión, para la tarjeta del catálogo.
 */
class ParameterSummary
{
    /**
     * Un valor por tipo (el primero según el orden de la persona), en el orden de ParameterKind.
     *
     * @param  iterable<TechnicalParameter>|null  $parameters
     * @return list<array{label: string, value: string}>
     */
    public static function forCard(?iterable $parameters, int $limit = 4): array
    {
        if ($parameters === null) {
            return [];
        }

        /** @var Collection<string, TechnicalParameter> $byKind */
        $byKind = collect($parameters)
            ->filter(fn (TechnicalParameter $parameter): bool => $parameter->kindEnum() !== null && is_numeric($parameter->getAttribute('normalized_value')))
            ->unique(fn (TechnicalParameter $parameter): string => (string) $parameter->kindEnum()?->value)
            ->keyBy(fn (TechnicalParameter $parameter): string => (string) $parameter->kindEnum()?->value);

        $summary = [];
        foreach (ParameterKind::cases() as $kind) {
            $parameter = $byKind->get($kind->value);
            if ($parameter === null) {
                continue;
            }

            $summary[] = [
                'label' => $kind->label(),
                'value' => ParameterClassifier::format((float) $parameter->getAttribute('normalized_value'), (string) $parameter->getAttribute('normalized_unit')),
            ];
        }

        return array_slice($summary, 0, $limit);
    }
}
