<?php

namespace App\Actions\Experiences;

use App\Support\LaserParameters\ParameterClassifier;
use App\Support\LaserParameters\ParameterKind;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;

/**
 * v1.2: comparación lado a lado de hasta tres experiencias publicadas.
 *
 * Usa GetApprovedExperienceDetail, así que solo entra lo que cualquiera puede ver en el
 * catálogo público. Los parámetros reconocidos (técnicos y de Hatch) se alinean por tipo y
 * se muestran en su unidad canónica; los demás se alinean por nombre, tal como se escribieron.
 *
 * @phpstan-type Cell list<string>
 * @phpstan-type Row array{label: string, cells: list<Cell>, differs: bool}
 */
class CompareApprovedExperiences
{
    public const MAX = 3;

    public function __construct(
        private readonly GetApprovedExperienceDetail $getDetail,
    ) {}

    /**
     * @param  list<int>  $experienceIds
     * @return array{
     *     experiences: list<array{id: int, title: string, author: ?string, version_number: int}>,
     *     missing: int,
     *     sections: list<array{title: string, rows: list<Row>}>
     * }
     */
    public function execute(array $experienceIds): array
    {
        $revisions = [];
        $missing = 0;

        foreach (array_slice(array_values(array_unique($experienceIds)), 0, self::MAX) as $id) {
            try {
                $revisions[$id] = $this->getDetail->execute($id)['revision'];
            } catch (ModelNotFoundException) {
                $missing++;
            }
        }

        return [
            'experiences' => array_map(
                static fn (int $id, array $revision): array => [
                    'id' => $id,
                    'title' => $revision['title'],
                    'author' => $revision['author']['name'] ?? null,
                    'version_number' => $revision['version_number'],
                ],
                array_keys($revisions),
                $revisions,
            ),
            'missing' => $missing,
            'sections' => $revisions === [] ? [] : [
                ['title' => 'Material y equipo', 'rows' => $this->generalRows(array_values($revisions))],
                ['title' => 'Parámetros principales', 'rows' => $this->recognizedRows(array_values($revisions))],
                ['title' => 'Otros parámetros', 'rows' => $this->otherRows(array_values($revisions))],
                ['title' => 'Resultado', 'rows' => [$this->row('Resultado obtenido', array_map(
                    static fn (array $revision): array => [$revision['result']],
                    array_values($revisions),
                ))]],
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $revisions
     * @return list<Row>
     */
    private function generalRows(array $revisions): array
    {
        $value = static function (array $revision, string $path): array {
            $found = data_get($revision, $path);

            return is_scalar($found) && filled($found) ? [(string) $found] : [];
        };

        return [
            $this->row('Material', array_map(fn (array $r): array => $value($r, 'material.name'), $revisions)),
            $this->row('Espesor', array_map(static fn (array $r): array => filled($r['material_thickness'] ?? null)
                ? [rtrim(rtrim((string) $r['material_thickness'], '0'), '.').' '.($r['material_thickness_unit'] ?? '')]
                : [], $revisions)),
            $this->row('Color o variante', array_map(static fn (array $r): array => array_values(array_filter([
                $r['material_color'] ?? null, $r['material_variant'] ?? null,
            ], 'filled')), $revisions)),
            $this->row('Tipo de trabajo', array_map(fn (array $r): array => $value($r, 'work_type.name'), $revisions)),
            $this->row('Tecnología láser', array_map(fn (array $r): array => $value($r, 'laser_technology.name'), $revisions)),
            $this->row('Máquina', array_map(static fn (array $r): array => isset($r['machine'])
                ? [trim(($r['machine']['brand'] ?? '').' '.$r['machine']['name'])]
                : [], $revisions)),
            $this->row('Software', array_map(static fn (array $r): array => isset($r['software'])
                ? [trim($r['software']['name'].' '.($r['software']['version'] ?? ''))]
                : [], $revisions)),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $revisions
     * @return list<Row>
     */
    private function recognizedRows(array $revisions): array
    {
        $rows = [];

        foreach (ParameterKind::cases() as $kind) {
            $cells = array_map(fn (array $revision): array => $this->recognizedValues($revision, $kind), $revisions);

            if (array_filter($cells) !== []) {
                $rows[] = $this->row($kind->label(), $cells);
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $revision
     * @return list<string>
     */
    private function recognizedValues(array $revision, ParameterKind $kind): array
    {
        $values = [];

        foreach ($this->allParameters($revision) as [$parameter, $context]) {
            $classified = ParameterClassifier::classify($parameter['name'], $parameter['value'], $parameter['unit'], $parameter['value_type']);
            if ($classified?->kind !== $kind) {
                continue;
            }

            // Si la unidad original era otra (mm/min, DPI, Hz…), se muestra también lo que se escribió.
            $text = $classified->formatted();
            if (Str::lower(trim((string) $parameter['unit'])) !== Str::lower($classified->unit)) {
                $text .= ' ('.trim($parameter['value'].' '.($parameter['unit'] ?? '')).')';
            }

            $label = Str::lower(Str::ascii($parameter['name'])) === Str::lower(Str::ascii($kind->label()))
                ? null
                : $parameter['name'];
            $prefix = collect([$context, $label])->filter()->implode(' · ');
            $values[] = $prefix === '' ? $text : $prefix.': '.$text;
        }

        return $values;
    }

    /**
     * @param  list<array<string, mixed>>  $revisions
     * @return list<Row>
     */
    private function otherRows(array $revisions): array
    {
        $names = [];
        $cells = [];

        foreach ($revisions as $index => $revision) {
            foreach ($this->allParameters($revision) as [$parameter, $context]) {
                if (ParameterClassifier::classify($parameter['name'], $parameter['value'], $parameter['unit'], $parameter['value_type']) !== null) {
                    continue;
                }

                $label = $context === null ? $parameter['name'] : $context.' · '.$parameter['name'];
                $key = Str::lower(Str::ascii(trim($label)));
                $names[$key] ??= $label;
                $cells[$key][$index][] = $this->displayValue($parameter);
            }
        }

        $rows = [];
        foreach ($names as $key => $label) {
            $rows[] = $this->row($label, array_map(
                static fn (int $index): array => $cells[$key][$index] ?? [],
                array_keys($revisions),
            ));
        }

        return $rows;
    }

    /**
     * Parámetros técnicos y de Hatch, con el nombre de la configuración como contexto.
     *
     * @param  array<string, mixed>  $revision
     * @return list<array{array{name: string, value: string, unit: ?string, value_type: string}, ?string}>
     */
    private function allParameters(array $revision): array
    {
        $all = [];

        foreach ($revision['technical_parameters'] ?? [] as $parameter) {
            $all[] = [$parameter, null];
        }

        foreach ($revision['hatch_configurations'] ?? [] as $configuration) {
            $context = 'Hatch '.(filled($configuration['name'] ?? null) ? $configuration['name'] : '');
            foreach ($configuration['parameters'] ?? [] as $parameter) {
                $all[] = [$parameter, trim($context)];
            }
        }

        return $all;
    }

    /**
     * @param  array{value: string, unit: ?string, value_type: string}  $parameter
     */
    private function displayValue(array $parameter): string
    {
        if ($parameter['value_type'] === 'boolean') {
            return $parameter['value'] === '1' ? 'Sí' : 'No';
        }

        return trim($parameter['value'].' '.($parameter['unit'] ?? ''));
    }

    /**
     * @param  list<list<string>>  $cells
     * @return Row
     */
    private function row(string $label, array $cells): array
    {
        $normalized = array_map(static fn (array $cell): string => Str::lower(implode('|', $cell)), $cells);

        return [
            'label' => $label,
            'cells' => $cells,
            'differs' => count(array_unique($normalized)) > 1,
        ];
    }
}
