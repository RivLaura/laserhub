<?php

namespace App\Services\Ai;

/**
 * Verificación de la sugerencia redactada por el modelo (asistente conversacional, modo
 * suggestion de config('ai.rag.answer_mode')). A diferencia de verifyCommunity(), no exige
 * una lista JSON copiada carácter por carácter: el modelo escribe en lenguaje natural y
 * Laravel comprueba la procedencia de cada cifra.
 *
 * Reglas:
 * - Las citas [En] tienen que corresponder a bloques del contexto, y si el texto trae cifras
 *   tiene que citar al menos un bloque.
 * - Una cifra seguida de una unidad de configuración (%, mm/s, kHz, pasadas…) tiene que
 *   coincidir, valor y unidad, con un parámetro de un bloque citado.
 * - Cualquier otra cifra tiene que figurar en un bloque citado o en la consulta (por ejemplo
 *   el espesor, la potencia nominal de la máquina o los 30 W que dijo la persona). Se admiten
 *   los números de una lista numerada al comienzo de la línea.
 * - El texto no puede traer instrucciones de control ni marcas de datos omitidos.
 *
 * @phpstan-type VerifiedSuggestion array{text: string, refs: list<string>}
 */
class SuggestionValidator
{
    private const MAX_BYTES = 8192;

    private const NUMBER = '(?<![\p{L}\p{N}.,])[+-]?\d+(?:[.,]\d+)?(?![\p{N}])';

    private const DEFAULT_SETTING_UNITS = ['%', 'mm/s', 'mm/min', 'pasadas', 'pasada', 'kHz', 'dpi', 'lpi'];

    public function __construct(
        private readonly PrivacySanitizer $sanitizer,
        private readonly TechnicalValueValidator $technical,
    ) {}

    /**
     * @param  list<array{ref: string, fields: array<string, array<string, mixed>>}>  $blocks
     * @return VerifiedSuggestion|null
     */
    public function verify(string $reply, array $blocks, string $question): ?array
    {
        $text = trim($reply);

        if ($text === '' || strlen($text) > self::MAX_BYTES || preg_match('//u', $text) !== 1) {
            return null;
        }

        $byRef = [];
        foreach ($blocks as $block) {
            $byRef[$block['ref']] = $block;
        }

        preg_match_all('/\[\s*(E\s*[0-9]+)\s*\]/u', $text, $citations);
        $refs = [];
        foreach ($citations[1] as $ref) {
            $ref = preg_replace('/\s+/', '', $ref) ?? $ref;
            if (! isset($byRef[$ref])) {
                return null;
            }
            $refs[$ref] = true;
        }

        $plain = (string) preg_replace('/\[\s*E\s*[0-9]+\s*\]/u', '', $text);

        if ($this->technical->hasControlText($plain) || $this->sanitizer->hasRedactions($plain)
            || preg_match('/https?:\/\/|www\.|<[a-z\/!]/iu', $plain) === 1) {
            return null;
        }

        $cited = array_values(array_intersect_key($byRef, $refs));
        $settings = $this->settingPairs($cited);
        $numbers = $this->numbersIn(implode("\n", array_map(fn (array $block): string => $this->blockText($block), $cited)));
        $numbers += $this->numbersIn($question);
        $units = $this->settingUnits();
        $hasNumbers = false;

        foreach (preg_split('/\R/u', $plain) ?: [] as $line) {
            $line = (string) preg_replace('/^\s*\d{1,2}[.)]\s+/u', '', $line);

            if (preg_match_all('/'.self::NUMBER.'\s*('.$units.')?/iu', $line, $matches, PREG_SET_ORDER) === false) {
                return null;
            }

            foreach ($matches as $match) {
                $hasNumbers = true;
                $value = $this->decimal($this->leadingNumber($match[0]));
                $unit = isset($match[1]) && $match[1] !== '' ? mb_strtolower($match[1]) : null;

                if ($value === null) {
                    return null;
                }

                if ($unit !== null && $unit !== '') {
                    if (! isset($settings[$value.'|'.$this->unitKey($unit)])) {
                        return null;
                    }

                    continue;
                }

                if (! isset($numbers[$value])) {
                    return null;
                }
            }
        }

        if ($hasNumbers && $refs === []) {
            return null;
        }

        return ['text' => $text, 'refs' => array_keys($refs)];
    }

    /**
     * @param  list<array{ref: string, fields: array<string, array<string, mixed>>}>  $blocks
     * @return array<string, true>
     */
    private function settingPairs(array $blocks): array
    {
        $pairs = [];

        foreach ($blocks as $block) {
            foreach ($block['fields'] as $key => $field) {
                if (! str_starts_with((string) $key, 'parameter_group:') || ! is_array($field['items'] ?? null)) {
                    continue;
                }

                foreach ($field['items'] as $item) {
                    $unit = is_string($item['unit'] ?? null) ? $item['unit'] : null;
                    if ($unit === null) {
                        continue;
                    }

                    foreach ($this->numbersIn((string) ($item['value'] ?? '')) as $number => $_) {
                        $pairs[$number.'|'.$this->unitKey($unit)] = true;
                    }
                }
            }
        }

        return $pairs;
    }

    /** @param array{fields: array<string, array<string, mixed>>} $block */
    private function blockText(array $block): string
    {
        $parts = [];

        foreach ($block['fields'] as $field) {
            $parts[] = (string) ($field['value'] ?? '');

            foreach (is_array($field['items'] ?? null) ? $field['items'] : [] as $item) {
                $parts[] = (string) ($item['display'] ?? '');
            }
        }

        return implode("\n", $parts);
    }

    /** @return array<string, true> */
    private function numbersIn(string $text): array
    {
        preg_match_all('/'.self::NUMBER.'/u', $text, $matches);
        $numbers = [];

        foreach ($matches[0] as $raw) {
            $value = $this->decimal($raw);
            if ($value !== null) {
                $numbers[$value] = true;
            }
        }

        return $numbers;
    }

    private function leadingNumber(string $match): string
    {
        return preg_match('/[+-]?\d+(?:[.,]\d+)?/u', $match, $number) === 1 ? $number[0] : $match;
    }

    private function decimal(string $value): ?string
    {
        if (preg_match('/\A[+-]?\d+(?:[.,]\d+)?\z/', $value) !== 1) {
            return null;
        }

        $negative = str_starts_with($value, '-');
        [$whole, $fraction] = array_pad(explode('.', str_replace(',', '.', ltrim($value, '+-')), 2), 2, '');
        $whole = ltrim($whole, '0');
        $fraction = rtrim($fraction, '0');
        $number = ($whole === '' ? '0' : $whole).($fraction === '' ? '' : '.'.$fraction);

        return ($negative && $number !== '0' ? '-' : '').$number;
    }

    private function unitKey(string $unit): string
    {
        $unit = mb_strtolower(trim($unit));

        return $unit === 'pasada' ? 'pasadas' : $unit;
    }

    private function settingUnits(): string
    {
        $configured = config('ai.validation.setting_units', self::DEFAULT_SETTING_UNITS);
        $units = is_array($configured) ? array_values(array_filter($configured, fn (mixed $unit): bool => is_string($unit) && $unit !== '')) : [];
        $units = $units === [] ? self::DEFAULT_SETTING_UNITS : $units;
        usort($units, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return implode('|', array_map(fn (string $unit): string => preg_quote($unit, '/'), $units));
    }
}
