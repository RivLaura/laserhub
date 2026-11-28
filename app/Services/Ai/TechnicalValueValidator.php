<?php

namespace App\Services\Ai;

/**
 * Validación de valores técnicos de la respuesta (SCRUM-199, RF20 y RNF09). Guía:
 * docs/ai/rag.md, "Validación de valores técnicos".
 *
 * Extrae del texto del modelo los valores técnicos (número + unidad) y las citas [En], y
 * devuelve los que NO están verificados: los valores que no figuran en el CONTEXTO que
 * armó Laravel ni en la consulta del usuario, y las citas a experiencias inexistentes.
 *
 * - Unidades: config('ai.validation.units'), sin distinguir mayúsculas y con límite de
 *   palabra ("mm" no matchea dentro de "mm/s" ni "W" dentro de "Wh").
 * - Rangos: "50-60 %", "50 – 60 %", "50 a 60 %" y "entre 50 y 60 %" generan un valor
 *   por extremo con la unidad final ("50 %" y "60 %").
 * - Normalización: minúsculas, sin espacios, coma decimal → punto y sin ceros decimales
 *   sobrantes ("60,0 %" = "60%"). "pasadas" equivale a "pasada". No convierte entre
 *   unidades: "33 mm/s" no verifica "2000 mm/min".
 * - Separador de miles (SCRUM-203): un número como "1.500" tiene dos lecturas, 1,5 y
 *   1500, y se considera verificado si cualquiera de las dos figura con una unidad
 *   compatible ("1.500 mm/min" con 1500 mm/min en el CONTEXTO; "1.500 mm" con 1.5 mm).
 *   "12.000.000" solo se lee como entero.
 * - En el CONTEXTO, "Pasadas: 1" (parámetro sin unidad, así lo escribe
 *   RevisionTechnicalText) cuenta como "1 pasada".
 *
 * Ejemplos con el CONTEXTO "Potencia: 60 %; Velocidad: 33 mm/s; Pasadas: 1" y 2 fuentes:
 *
 *   "Usá 60,0% [E1]"            → []
 *   "Usá 50-60 % [E2]"          → ["50 %"]
 *   "Velocidad 2000 mm/min"     → ["2000 mm/min"]
 *   "Una pasada: 1 pasada [E9]" → ["[E9]"]
 *
 * No depende de Laravel salvo config(): es determinista y se prueba sin base.
 */
class TechnicalValueValidator
{
    /** Unidades por defecto si config('ai.validation.units') falta. */
    public const DEFAULT_UNITS = ['%', 'mm/s', 'mm/min', 'mm', 'cm', 'W', 'kW', 'kHz', 'Hz', 'ns', 'dpi', 'lpi', 'µm', 'nm', '°', 'pasadas', 'pasada'];

    /** Unidades de configuración por defecto (orientación, settingsOnly). */
    public const DEFAULT_SETTING_UNITS = ['%', 'mm/s', 'mm/min', 'pasadas', 'pasada', 'kHz', 'dpi', 'lpi'];

    /** Primero el separador de miles ("1.500", "12.000.000"), después el decimal. */
    private const NUMBER = '\d{1,3}(?:\.\d{3})+(?![\d]|[.,]\d)|\d+(?:[.,]\d+)?';

    private const THOUSANDS = '/^\d{1,3}(?:\.\d{3})+$/';

    /**
     * Valores técnicos y citas del answer que no están verificados, sin repetidos y en el
     * orden en que aparecen. Los valores se devuelven como "60 %" ("45°" sin espacio) y
     * las citas tal cual ("[E9]").
     *
     * Con $settingsOnly (orientación sin evidencia) solo cuentan las unidades de
     * configuración (config('ai.validation.setting_units')); el resto ("10,6 µm",
     * "450 nm") se acepta. El contexto es vacío, así que solo valen los valores que
     * escribió el usuario.
     *
     * @return list<string>
     */
    public function unverified(string $answer, string $context, string $question, int $sourceCount, bool $settingsOnly = false): array
    {
        $units = $this->units('ai.validation.units', self::DEFAULT_UNITS);
        $known = [];

        foreach ([$context, $question] as $text) {
            foreach ($this->values($text, $units, true) as $value) {
                foreach ($value['keys'] as $key) {
                    $known[$key] = true;
                }
            }
        }

        $settingKeys = array_flip(array_map(
            fn (string $unit): string => $this->normalizeUnit($unit),
            $this->units('ai.validation.setting_units', self::DEFAULT_SETTING_UNITS),
        ));

        $found = [];

        foreach ($this->values($answer, $units) as $value) {
            if ($settingsOnly && ! isset($settingKeys[$value['unit']])) {
                continue;
            }

            if (array_filter($value['keys'], fn (string $key): bool => isset($known[$key])) === []) {
                $found[] = $value;
            }
        }

        foreach ($this->citations($answer, $sourceCount) as $citation) {
            $found[] = $citation;
        }

        usort($found, fn (array $a, array $b): int => $a['offset'] <=> $b['offset']);

        $result = [];

        foreach ($found as $item) {
            $result[$item['key']] ??= $item['label'];
        }

        return array_values($result);
    }

    /**
     * @param  list<string>  $units
     * @return list<array{key: string, keys: list<string>, unit: string, label: string, offset: int}>
     */
    private function values(string $text, array $units, bool $withLabeledCounts = false): array
    {
        $text = $this->prepare($text);
        $unitPattern = $this->unitPattern($units);
        $number = self::NUMBER;
        $pattern = '/(?<![\d.,])(?:\bentre\s+(?<a1>'.$number.')\s+y\s+(?<b1>'.$number.')'
            .'|(?<a2>'.$number.')(?:(?:\s*[-–—]\s*|\s+a\s+)(?<b2>'.$number.'))?)'
            .'\s*(?<unit>'.$unitPattern.')(?![\p{L}\p{N}\/])/iu';

        $values = [];

        preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

        foreach ($matches as $match) {
            $unit = (string) $match['unit'][0];
            $offset = (int) $match[0][1];
            $numbers = array_filter(
                [$match['a1'][0] ?? null, $match['b1'][0] ?? null, $match['a2'][0] ?? null, $match['b2'][0] ?? null],
                fn (?string $value): bool => $value !== null && $value !== '',
            );

            foreach (array_values($numbers) as $index => $numberText) {
                $values[] = $this->value((string) $numberText, $unit, $offset + $index);
            }
        }

        if ($withLabeledCounts) {
            // "Pasadas: 1" (parámetro sin unidad en RevisionTechnicalText) = "1 pasada".
            preg_match_all('/\bpasadas?\s*:\s*('.$number.')(?![\d.,])/iu', $text, $counts, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

            foreach ($counts as $count) {
                $values[] = $this->value((string) $count[1][0], 'pasada', (int) $count[0][1]);
            }
        }

        return $values;
    }

    /**
     * 'keys' son las lecturas posibles del número con la unidad: una sola, salvo con
     * separador de miles ("1.500" = 1,5 o 1500), que tiene las dos. 'key' es la primera
     * (la decimal) y se usa para no repetir valores en el resultado.
     *
     * @return array{key: string, keys: list<string>, unit: string, label: string, offset: int}
     */
    private function value(string $number, string $unit, int $offset): array
    {
        $normalizedUnit = $this->normalizeUnit($unit);
        $integer = $this->normalizeNumber(str_replace('.', '', $number)).$normalizedUnit;

        $keys = match (true) {
            preg_match(self::THOUSANDS, $number) !== 1 => [$this->normalizeNumber($number).$normalizedUnit],
            // "12.000.000" solo se puede leer como entero.
            substr_count($number, '.') > 1 => [$integer],
            default => [$this->normalizeNumber($number).$normalizedUnit, $integer],
        };

        return [
            'key' => $keys[0],
            'keys' => array_values(array_unique($keys)),
            'unit' => $normalizedUnit,
            'label' => $unit === '°' ? $number.$unit : $number.' '.$unit,
            'offset' => $offset,
        ];
    }

    /**
     * Citas [En] con n fuera de 1..$sourceCount.
     *
     * @return list<array{key: string, unit: string, label: string, offset: int}>
     */
    private function citations(string $answer, int $sourceCount): array
    {
        preg_match_all('/\[E(\d+)\]/', $this->prepare($answer), $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $invalid = [];

        foreach ($matches as $match) {
            $number = (int) $match[1][0];

            if ($number < 1 || $number > $sourceCount) {
                $invalid[] = ['key' => $match[0][0], 'unit' => '', 'label' => $match[0][0], 'offset' => (int) $match[0][1]];
            }
        }

        return $invalid;
    }

    /**
     * Espacios no separables como espacios y μ griega como signo micro. Los offsets de
     * valores y citas salen del mismo texto preparado, así que el orden es coherente.
     */
    private function prepare(string $text): string
    {
        return str_replace(["\u{00A0}", "\u{202F}", 'μ'], [' ', ' ', 'µ'], $text);
    }

    /**
     * @param  list<string>  $units
     */
    private function unitPattern(array $units): string
    {
        // Las más largas primero, para que "mm/min" gane sobre "mm".
        usort($units, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        return implode('|', array_map(fn (string $unit): string => preg_quote($unit, '/'), $units));
    }

    /**
     * @param  list<string>  $default
     * @return list<string>
     */
    private function units(string $key, array $default): array
    {
        $configured = config($key);

        $units = is_array($configured)
            ? array_values(array_filter($configured, fn (mixed $unit): bool => is_string($unit) && trim($unit) !== ''))
            : [];

        return array_map('trim', $units !== [] ? $units : $default);
    }

    private function normalizeNumber(string $number): string
    {
        [$integer, $decimals] = array_pad(explode('.', str_replace(',', '.', $number), 2), 2, '');
        $integer = ltrim($integer, '0');
        $decimals = rtrim($decimals, '0');

        return ($integer === '' ? '0' : $integer).($decimals === '' ? '' : '.'.$decimals);
    }

    private function normalizeUnit(string $unit): string
    {
        $unit = mb_strtolower(str_replace([' ', 'μ'], ['', 'µ'], $unit));

        return $unit === 'pasadas' ? 'pasada' : $unit;
    }
}
