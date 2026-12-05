<?php

namespace App\Actions\Experiences;

final class TechnicalCollectionComparator
{
    /**
     * @param  array<int, array<string, mixed>>  $current  Persisted rows in display order, with ties ordered by ID.
     * @param  array<int, array<string, mixed>>  $proposal  Validated rows in input order.
     */
    public function parameters(array $current, array $proposal): bool
    {
        return $this->parameterSequence($current) === $this->parameterSequence($proposal);
    }

    /**
     * @param  array<int, array<string, mixed>>  $current  Persisted configurations and children in display order, with ties ordered by ID.
     * @param  array<int, array<string, mixed>>  $proposal  Validated configurations and children in input order.
     */
    public function hatch(array $current, array $proposal): bool
    {
        return $this->hatchSequence($current) === $this->hatchSequence($proposal);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return list<array{name: mixed, value: mixed, value_type: mixed, unit: mixed, observation: mixed}>
     */
    private function parameterSequence(array $rows): array
    {
        return array_map(fn (array $row): array => [
            'name' => $row['name'],
            'value' => $this->value($row),
            'value_type' => $row['value_type'],
            'unit' => $row['unit'] ?? null,
            'observation' => $row['observation'] ?? null,
        ], $this->ordered($rows));
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return list<array{name: mixed, observation: mixed, parameters: list<array{name: mixed, value: mixed, value_type: mixed, unit: mixed, observation: mixed}>}>
     */
    private function hatchSequence(array $rows): array
    {
        return array_map(fn (array $row): array => [
            'name' => $row['name'] ?? null,
            'observation' => $row['observation'] ?? null,
            'parameters' => $this->parameterSequence($row['parameters'] ?? []),
        ], $this->ordered($rows));
    }

    /**
     * PHP's stable sort preserves the original tie order. SQLite and MySQL
     * put null positions before numeric positions in ascending order.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function ordered(array $rows): array
    {
        usort($rows, static function (array $left, array $right): int {
            $leftOrder = $left['display_order'] ?? null;
            $rightOrder = $right['display_order'] ?? null;

            return [$leftOrder !== null, (int) $leftOrder] <=> [$rightOrder !== null, (int) $rightOrder];
        });

        return $rows;
    }

    /** @param array<string, mixed> $row */
    private function value(array $row): mixed
    {
        $value = $row['value'];

        return match ($row['value_type']) {
            'number' => is_numeric($value) ? $this->decimal((string) $value) : $value,
            'boolean' => match ($value) {
                true, 1, '1' => '1',
                false, 0, '0' => '0',
                default => $value,
            },
            'text', 'string' => is_string($value) ? trim($value) : $value,
            default => $value,
        };
    }

    /** @return array{sign: string, coefficient: string, exponent: string}|string */
    private function decimal(string $value): array|string
    {
        if (preg_match('/\A([+-]?)([0-9]*)(?:\.([0-9]*))?(?:[eE]([+-]?[0-9]+))?\z/', trim($value, " \t\n\r\v\f"), $parts) !== 1) {
            return $value;
        }

        $fraction = $parts[3] ?? '';
        $digits = ltrim($parts[2].$fraction, '0');

        if ($digits === '') {
            return ['sign' => '', 'coefficient' => '0', 'exponent' => '0'];
        }

        $coefficient = rtrim($digits, '0');
        $offset = strlen($digits) - strlen($coefficient) - strlen($fraction);

        return [
            'sign' => $parts[1] === '-' ? '-' : '',
            'coefficient' => $coefficient,
            'exponent' => $this->shiftExponent($parts[4] ?? '0', $offset),
        ];
    }

    private function shiftExponent(string $exponent, int $offset): string
    {
        $negative = str_starts_with($exponent, '-');
        $digits = ltrim($exponent, '+-0');

        if (strlen($digits) <= strlen((string) abs($offset))) {
            return (string) ((int) $exponent + $offset);
        }

        // The magnitude exceeds the shift. Apply carry or borrow digit by
        // digit without expanding the exponent or changing its sign.
        $carry = $negative ? -$offset : $offset;
        $reversed = '';

        for ($index = strlen($digits) - 1; $index >= 0; $index--) {
            $sum = (int) $digits[$index] + $carry;
            $digit = ($sum % 10 + 10) % 10;
            $reversed .= $digit;
            $carry = intdiv($sum - $digit, 10);
        }

        $magnitude = ltrim(($carry === 0 ? '' : (string) $carry).strrev($reversed), '0');

        return ($negative ? '-' : '').$magnitude;
    }
}
