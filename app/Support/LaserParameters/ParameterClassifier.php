<?php

namespace App\Support\LaserParameters;

use Illuminate\Support\Str;

/**
 * Reconoce los parámetros láser principales a partir de lo que la persona escribió
 * (nombre, valor y unidad) y los lleva a una unidad canónica (v1.2).
 *
 * Es deliberadamente conservador: si el nombre, el número o la unidad no son claros,
 * devuelve null y el parámetro queda como texto libre, sin perder nada de lo escrito.
 * Supuestos (documentados en el CHANGELOG y en el PR):
 * - La potencia sin unidad no se reconoce: 30 puede ser % o W.
 * - La velocidad sin unidad no se reconoce: puede ser mm/s o mm/min.
 * - La frecuencia sin unidad se toma en kHz, la unidad que usan EzCad y LightBurn.
 * - La resolución en DPI/LPI se convierte a intervalo de línea en mm (25,4 / DPI).
 * - "Potencia del tubo", "de la máquina", "nominal", etc. describen el equipo, no el trabajo.
 * - "Velocidad de salto/desplazamiento" es el movimiento sin láser: no se reconoce.
 */
class ParameterClassifier
{
    private const NAME_PATTERNS = [
        'power' => '/^(potencia|power)\b/',
        'speed' => '/^(velocidad|speed|feed ?rate)\b/',
        'frequency' => '/^(frecuencia|frequency|freq|q-?freq)\b/',
        'passes' => '/^((numero|cantidad) de )?(pasadas?|passes|pass|repeticiones|loops?)\b/',
        'line_interval' => '/^(intervalo|interval|line interval|espaciado|separacion|hatch spacing|line spacing|resolucion|resolution|dpi|lpi)\b/',
    ];

    private const NAME_EXCLUSIONS = [
        'power' => '/\b(tubo|equipo|maquina|nominal|fuente|modulo)\b/',
        'speed' => '/\b(salto|jump|desplazamiento|travel|vacio|rapid[oa]?|aire)\b/',
    ];

    public static function classify(
        ?string $name,
        mixed $value,
        ?string $unit,
        ?string $valueType = null,
    ): ?ClassifiedParameter {
        if ($valueType === 'boolean' || ! is_string($name) || (! is_string($value) && ! is_int($value) && ! is_float($value))) {
            return null;
        }

        $kind = self::kindFromName($name);
        if ($kind === null) {
            return null;
        }

        [$number, $inlineUnit] = self::parseValue((string) $value) ?? [null, null];
        if ($number === null || $number <= 0) {
            return null;
        }

        $unit = self::normalizeUnit($unit ?? '');
        if ($unit === '' && $inlineUnit !== null) {
            $unit = self::normalizeUnit($inlineUnit);
        }

        $result = match ($kind) {
            ParameterKind::Power => self::power($number, $unit),
            ParameterKind::Speed => self::speed($number, $unit),
            ParameterKind::Frequency => self::frequency($number, $unit),
            ParameterKind::Passes => self::passes($number, $unit),
            ParameterKind::LineInterval => self::lineInterval($number, $unit, self::normalizeName($name)),
        };

        if ($result === null) {
            return null;
        }

        return new ClassifiedParameter($kind, round($result[0], 6), $result[1]);
    }

    /**
     * Valores para guardar en las columnas kind, normalized_value y normalized_unit.
     *
     * @return array{kind: ?string, normalized_value: ?string, normalized_unit: ?string}
     */
    public static function columns(?string $name, mixed $value, ?string $unit, ?string $valueType = null): array
    {
        $classified = self::classify($name, $value, $unit, $valueType);

        return [
            'kind' => $classified?->kind->value,
            'normalized_value' => $classified === null ? null : self::decimal($classified->value),
            'normalized_unit' => $classified?->unit,
        ];
    }

    public static function kindFromName(string $name): ?ParameterKind
    {
        $normalized = self::normalizeName($name);

        foreach (self::NAME_PATTERNS as $kind => $pattern) {
            if (preg_match($pattern, $normalized) !== 1) {
                continue;
            }

            $exclusion = self::NAME_EXCLUSIONS[$kind] ?? null;
            if ($exclusion !== null && preg_match($exclusion, $normalized) === 1) {
                return null;
            }

            return ParameterKind::from($kind);
        }

        return null;
    }

    public static function format(float $value, string $unit): string
    {
        $text = rtrim(rtrim(number_format($value, 4, ',', '.'), '0'), ',');

        return $unit === '' ? $text : $text.' '.$unit;
    }

    private static function decimal(float $value): string
    {
        return rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');
    }

    private static function normalizeName(string $name): string
    {
        $ascii = Str::lower(Str::ascii(trim($name)));

        return (string) preg_replace('/\s+/', ' ', $ascii);
    }

    private static function normalizeUnit(string $unit): string
    {
        $unit = str_replace(['µ', 'μ'], 'u', trim($unit));
        $unit = Str::lower(Str::ascii($unit));

        return (string) preg_replace('/\s+/', '', $unit);
    }

    /**
     * Acepta "30", "0,05", "1.5" y también el número con la unidad pegada ("30 %", "300mm/s").
     * Rangos ("20-30"), listas o texto quedan afuera.
     *
     * @return array{float, ?string}|null
     */
    private static function parseValue(string $value): ?array
    {
        if (preg_match('/^\s*(\d+(?:[.,]\d+)?|[.,]\d+)\s*([a-zA-Zµμ%\/]+(?:\/[a-zA-Z]+)?)?\s*$/u', $value, $matches) !== 1) {
            return null;
        }

        $number = (float) str_replace(',', '.', $matches[1]);

        return is_finite($number) ? [$number, $matches[2] ?? null] : null;
    }

    /** @return array{float, string}|null */
    private static function power(float $value, string $unit): ?array
    {
        return match ($unit) {
            '%' => $value <= 100 ? [$value, '%'] : null,
            'w', 'watts', 'watt', 'vatios' => [$value, 'W'],
            'mw' => [$value / 1000, 'W'],
            default => null,
        };
    }

    /** @return array{float, string}|null */
    private static function speed(float $value, string $unit): ?array
    {
        $factor = match ($unit) {
            'mm/s', 'mm/seg', 'mms', 'mm/sec' => 1.0,
            'mm/min', 'mm/m' => 1 / 60,
            'm/min' => 1000 / 60,
            'cm/s' => 10.0,
            'in/s', 'ips' => 25.4,
            'in/min', 'ipm' => 25.4 / 60,
            default => null,
        };

        return $factor === null ? null : [$value * $factor, 'mm/s'];
    }

    /** @return array{float, string}|null */
    private static function frequency(float $value, string $unit): ?array
    {
        $factor = match ($unit) {
            'khz', '' => 1.0,
            'hz' => 1 / 1000,
            'mhz' => 1000.0,
            default => null,
        };

        return $factor === null ? null : [$value * $factor, 'kHz'];
    }

    /** @return array{float, string}|null */
    private static function passes(float $value, string $unit): ?array
    {
        if (! in_array($unit, ['', 'x', 'pasadas', 'pasada', 'veces', 'passes', 'pass'], true)) {
            return null;
        }

        return floor($value) === $value ? [$value, ''] : null;
    }

    /** @return array{float, string}|null */
    private static function lineInterval(float $value, string $unit, string $name): ?array
    {
        if ($unit === '' && preg_match('/\b(dpi|lpi)\b/', $name) === 1) {
            $unit = 'dpi';
        }

        return match ($unit) {
            'mm' => [$value, 'mm'],
            'um', 'micras', 'micrones', 'micron' => [$value / 1000, 'mm'],
            'cm' => [$value * 10, 'mm'],
            'dpi', 'ppp', 'lpi', 'ppi' => [25.4 / $value, 'mm'],
            'lineas/cm', 'l/cm', 'lpcm' => [10 / $value, 'mm'],
            'lineas/mm', 'l/mm', 'lpmm' => [1 / $value, 'mm'],
            default => null,
        };
    }
}
