<?php

namespace App\Services\Ai\Calibration;

use RuntimeException;

/**
 * Banco de calibración del criterio de relevancia (SCRUM-203):
 * tests/Fixtures/ai/banco-calibracion.json. Lo usan CalibrationBankTest y ai:benchmark.
 * Guía: docs/ai/criterio-de-relevancia.md, "Calibración".
 *
 * @phpstan-type BankEntry array{question: string, category: string, expected_status: string, expected_titles: list<string>, known_gap: bool, note: ?string}
 */
class CalibrationBank
{
    public const STATUSES = ['community', 'partial', 'insufficient', 'out_of_scope'];

    public const CATEGORIES = [
        'con_evidencia', 'material_sin_experiencias', 'otra_tecnologia', 'otro_trabajo',
        'fuera_de_tema', 'conceptual', 'sinonimos',
    ];

    public static function path(): string
    {
        return base_path('tests/Fixtures/ai/banco-calibracion.json');
    }

    /**
     * @return list<BankEntry>
     */
    public function load(?string $path = null): array
    {
        $path ??= static::path();

        // El banco vive en tests/: en un despliegue sin tests no existe.
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('No se encontró el banco de calibración ('.$this->relative($path).'). ai:benchmark necesita los archivos de tests del repositorio.');
        }

        $json = file_get_contents($path);
        $data = is_string($json) ? json_decode($json, true) : null;

        if (! is_array($data) || ! is_array($data['questions'] ?? null)) {
            throw new RuntimeException('El banco de calibración ('.$this->relative($path).') no es un JSON válido con la lista "questions".');
        }

        $entries = [];

        foreach ($data['questions'] as $item) {
            if (! is_array($item) || ! is_string($item['question'] ?? null) || ! is_string($item['category'] ?? null)
                || ! in_array($item['expected_status'] ?? null, self::STATUSES, true)) {
                throw new RuntimeException('El banco de calibración tiene una entrada inválida.');
            }

            $titles = is_array($item['expected_titles'] ?? null)
                ? array_values(array_filter($item['expected_titles'], 'is_string'))
                : [];

            $entries[] = [
                'question' => $item['question'],
                'category' => $item['category'],
                'expected_status' => (string) $item['expected_status'],
                'expected_titles' => $titles,
                'known_gap' => ($item['known_gap'] ?? false) === true,
                'note' => is_string($item['note'] ?? null) ? $item['note'] : null,
            ];
        }

        return $entries;
    }

    /**
     * Ruta relativa al proyecto para los mensajes (sin rutas absolutas del servidor).
     */
    private function relative(string $path): string
    {
        $base = rtrim(base_path(), '/').'/';

        return str_starts_with($path, $base) ? substr($path, strlen($base)) : basename($path);
    }

    /**
     * Si los títulos de la evidencia coinciden con los esperados: cada título esperado es el
     * comienzo de alguno de la evidencia, y cada uno de la evidencia empieza con alguno de
     * los esperados.
     *
     * @param  list<string>  $expected
     * @param  list<string>  $evidence
     */
    public static function titlesMatch(array $expected, array $evidence): bool
    {
        foreach ($expected as $start) {
            if (array_filter($evidence, fn (string $title): bool => str_starts_with($title, $start)) === []) {
                return false;
            }
        }

        foreach ($evidence as $title) {
            if (array_filter($expected, fn (string $start): bool => str_starts_with($title, $start)) === []) {
                return false;
            }
        }

        return true;
    }

    /**
     * Si un título es uno de los esperados (empieza con alguno).
     *
     * @param  list<string>  $expected
     */
    public static function isExpected(string $title, array $expected): bool
    {
        return array_filter($expected, fn (string $start): bool => str_starts_with($title, $start)) !== [];
    }
}
