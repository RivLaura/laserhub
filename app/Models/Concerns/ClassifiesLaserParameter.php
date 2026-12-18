<?php

namespace App\Models\Concerns;

use App\Support\LaserParameters\ParameterClassifier;
use App\Support\LaserParameters\ParameterKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Completa kind, normalized_value y normalized_unit cada vez que se guarda el parámetro (v1.2).
 * Lo escrito por la persona (name, value, unit) no se toca: estas columnas son derivadas.
 *
 * @mixin Model
 */
trait ClassifiesLaserParameter
{
    public static function bootClassifiesLaserParameter(): void
    {
        static::saving(function (Model $parameter): void {
            /** @var string|null $name */
            $name = $parameter->getAttribute('name');
            /** @var string|null $unit */
            $unit = $parameter->getAttribute('unit');
            /** @var string|null $valueType */
            $valueType = $parameter->getAttribute('value_type');

            $parameter->forceFill(ParameterClassifier::columns(
                $name,
                $parameter->getAttribute('value'),
                $unit,
                $valueType,
            ));
        });
    }

    public function kindEnum(): ?ParameterKind
    {
        $kind = $this->getAttribute('kind');

        return is_string($kind) ? ParameterKind::tryFrom($kind) : null;
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeWithinRange(Builder $query, ParameterKind $kind, string $unit, ?float $min, ?float $max): void
    {
        $query->where($this->qualifyColumn('kind'), $kind->value)
            ->where($this->qualifyColumn('normalized_unit'), $unit);

        if ($min !== null) {
            $query->where($this->qualifyColumn('normalized_value'), '>=', $min);
        }

        if ($max !== null) {
            $query->where($this->qualifyColumn('normalized_value'), '<=', $max);
        }
    }
}
