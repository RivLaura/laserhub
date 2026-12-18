<?php

namespace App\Support\LaserParameters;

/**
 * Parámetros láser que la plataforma entiende como dato (v1.2). El resto de los
 * parámetros siguen siendo texto libre: se guardan y se muestran tal cual.
 *
 * Cada tipo tiene una unidad canónica en la que se guarda normalized_value, para poder
 * filtrar y comparar experiencias aunque cada persona haya escrito la unidad a su manera.
 * La potencia es la excepción: % y W no se pueden convertir entre sí sin conocer la
 * potencia de la máquina, así que se guardan por separado.
 */
enum ParameterKind: string
{
    case Power = 'power';
    case Speed = 'speed';
    case Frequency = 'frequency';
    case Passes = 'passes';
    case LineInterval = 'line_interval';

    public function label(): string
    {
        return match ($this) {
            self::Power => 'Potencia',
            self::Speed => 'Velocidad',
            self::Frequency => 'Frecuencia',
            self::Passes => 'Pasadas',
            self::LineInterval => 'Intervalo de línea',
        };
    }

    /**
     * Unidades canónicas posibles para normalized_unit. La primera es la predeterminada.
     *
     * @return list<string>
     */
    public function canonicalUnits(): array
    {
        return match ($this) {
            self::Power => ['%', 'W'],
            self::Speed => ['mm/s'],
            self::Frequency => ['kHz'],
            self::Passes => [''],
            self::LineInterval => ['mm'],
        };
    }

    /**
     * Valores sugeridos al agregar el parámetro desde el formulario.
     *
     * @return array{name: string, unit: string}
     */
    public function preset(): array
    {
        return match ($this) {
            self::Power => ['name' => 'Potencia', 'unit' => '%'],
            self::Speed => ['name' => 'Velocidad', 'unit' => 'mm/s'],
            self::Frequency => ['name' => 'Frecuencia', 'unit' => 'kHz'],
            self::Passes => ['name' => 'Pasadas', 'unit' => ''],
            self::LineInterval => ['name' => 'Intervalo de línea', 'unit' => 'mm'],
        };
    }

    /**
     * Ayuda que se muestra en el filtro y en el formulario.
     */
    public function hint(): string
    {
        return match ($this) {
            self::Power => 'En % o en W (no se mezclan).',
            self::Speed => 'En mm/s. Los valores en mm/min se convierten.',
            self::Frequency => 'En kHz. Los valores en Hz se convierten.',
            self::Passes => 'Cantidad entera de pasadas.',
            self::LineInterval => 'En mm. La resolución en DPI se convierte (254 DPI = 0,1 mm).',
        };
    }
}
