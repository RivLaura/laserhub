<?php

namespace App\Services\Ai\Knowledge;

use App\Models\ExperienceRevision;
use App\Models\HatchConfiguration;
use App\Models\HatchParameter;
use App\Models\TechnicalParameter;
use Illuminate\Support\Collection;

/**
 * Contexto técnico controlado de una revisión (SCRUM-161): el único texto de una
 * experiencia que sale hacia el modelo.
 *
 * Se lee de la revisión, no de la experiencia, para que lo que responde el asistente
 * se pueda rastrear hasta la versión exacta que se aprobó. Quien recupera las revisiones
 * (SCRUM-159) decide cuál es la vigente y aprobada; esta clase solo la describe.
 *
 * Incluye solo datos técnicos: título, descripción, material (base, variante, color y
 * espesor), tipo de trabajo, tecnología, máquina, software, características del diseño,
 * parámetros, bloques Hatch, resultado y observaciones. Nunca incluye datos del autor
 * (usuario, nombre, apellido, correo), fotos (ruta, nombre de archivo, texto alternativo),
 * moderaciones (motivo, moderador), estados, fechas ni IDs internos. Las referencias
 * (experience_id y revision_id) las agrega quien arma la respuesta.
 *
 * Regla del informe: con máquina, la tecnología sale de la máquina (la revisión guarda
 * laser_technology_id en null); sin máquina, de la revisión.
 *
 * No sanitiza: AiManager pasa por PrivacySanitizer todo lo que sale hacia cualquier
 * proveedor (SCRUM-173), así que el texto libre que cargó el autor ya queda cubierto.
 *
 * Es determinista: la misma revisión siempre produce el mismo texto.
 *
 * @phpstan-type ParameterFact array{name: string, value: string, unit: ?string, type: string, display: string}
 * @phpstan-type ContextField array{label: ?string, value: string, items?: list<ParameterFact>, group_label?: string}
 * @phpstan-type CoverageFacts array{material: ?string, material_label: string, variant: string, variant_unavailable: bool, title: string, description: string, design: string, technology: ?string, work_type: ?string}
 */
class RevisionTechnicalText
{
    /**
     * Relaciones que hay que precargar para que technical() y summary() no hagan
     * consultas N+1. La recuperación (SCRUM-159) tiene que usarlas:
     * ExperienceRevision::with(RevisionTechnicalText::eagerLoads()).
     *
     * @return list<string>
     */
    public static function eagerLoads(): array
    {
        return [
            'material',
            'workType',
            'laserTechnology',
            'machine.laserTechnology',
            'software',
            'technicalParameters',
            'hatchConfigurations.hatchParameters',
        ];
    }

    /**
     * Texto técnico, una línea por dato y sin las vacías.
     */
    public function technical(ExperienceRevision $revision): string
    {
        return implode("\n", array_map($this->fieldLine(...), $this->contextFields($revision)));
    }

    /** @return array<string, ContextField> */
    public function contextFields(ExperienceRevision $revision): array
    {
        $fields = [
            'title' => ['Título', $revision->title],
            'description' => ['Descripción', $revision->description],
            'material' => ['Material', $this->materialLabel($revision)],
            'work_type' => ['Tipo de trabajo', $revision->workType?->name],
            'technology' => ['Tecnología', $this->technologyName($revision)],
            'machine' => ['Máquina', $this->machineLabel($revision)],
            'software' => ['Software', $this->softwareLabel($revision)],
            'design' => ['Características del diseño', $revision->design_characteristics],
        ];

        $context = array_map(
            fn (array $field): array => ['label' => $field[0], 'value' => trim((string) $field[1])],
            array_filter($fields, fn (array $field): bool => $this->filled($field[1])),
        );

        foreach ($this->parameterGroups($revision) as $position => $group) {
            $context['parameter_group:'.$position] = [
                'label' => null, 'value' => $group['line'], 'items' => $group['items'], 'group_label' => $group['label'],
            ];
        }

        foreach (['result' => ['Resultado', $revision->result], 'observations' => ['Observaciones', $revision->observations]] as $key => [$label, $value]) {
            if ($this->filled($value)) {
                $context[$key] = ['label' => $label, 'value' => trim((string) $value)];
            }
        }

        return $context;
    }

    /** @param ContextField $field */
    public function fieldLine(array $field): string
    {
        return $field['label'] === null ? $field['value'] : $field['label'].': '.$field['value'];
    }

    /**
     * Los metadatos de catálogo identifican partes del campo Material seleccionado.
     * Un componente solo se acredita si su forma original sigue presente en esa posición.
     *
     * @param  array<string, ContextField>|null  $fields
     * @return CoverageFacts
     */
    public function coverageFacts(ExperienceRevision $revision, ?array $fields = null): array
    {
        $material = $revision->material?->name;
        $variant = trim((string) $revision->material_variant);

        if ($fields === null) {
            return [
                'material' => $material, 'material_label' => $this->materialLabel($revision), 'variant' => $variant, 'variant_unavailable' => false,
                'title' => (string) $revision->title, 'description' => (string) $revision->description,
                'design' => (string) $revision->design_characteristics,
                'technology' => $this->technologyName($revision), 'work_type' => $revision->workType?->name,
            ];
        }

        $label = $fields['material']['value'] ?? '';
        $material = $material !== null && ($label === $material || str_starts_with($label, $material.' (')) ? $material : null;
        $variantPrefix = $material.' ('.$variant;
        $visibleVariant = $material !== null && $variant !== ''
            && ($label === $variantPrefix.')' || str_starts_with($label, $variantPrefix.', ')) ? $variant : '';

        return [
            'material' => $material, 'material_label' => $label, 'variant' => $visibleVariant, 'variant_unavailable' => $variant !== $visibleVariant,
            'title' => $fields['title']['value'] ?? '', 'description' => $fields['description']['value'] ?? '',
            'design' => $fields['design']['value'] ?? '',
            'technology' => $fields['technology']['value'] ?? null, 'work_type' => $fields['work_type']['value'] ?? null,
        ];
    }

    /**
     * Resumen estructurado para las fuentes de la respuesta (SCRUM-168) y la validación
     * de valores (SCRUM-199). Sin datos personales ni IDs.
     *
     * @return array{title: string, material: string, work_type: ?string, technology: ?string, machine: ?string, software: ?string, parameters: list<string>}
     */
    public function summary(ExperienceRevision $revision): array
    {
        return [
            'title' => trim((string) $revision->title),
            'material' => $this->materialLabel($revision),
            'work_type' => $this->nullIfBlank($revision->workType?->name),
            'technology' => $this->technologyName($revision),
            'machine' => $this->machineLabel($revision),
            'software' => $this->softwareLabel($revision),
            'parameters' => $this->parameterLines($revision),
        ];
    }

    /**
     * Material base con sus detalles: "Metal (Acero inoxidable AISI 304, 1.5 mm)".
     * Sin detalles no lleva paréntesis. El espesor va sin ceros sobrantes (3.000 → 3).
     */
    public function materialLabel(ExperienceRevision $revision): string
    {
        $thickness = $this->filled($revision->material_thickness)
            ? trim($this->trimZeros((string) $revision->material_thickness).' '.$revision->material_thickness_unit)
            : null;

        $details = array_values(array_filter(
            [$this->nullIfBlank($revision->material_variant), $this->nullIfBlank($revision->material_color), $thickness],
            fn (?string $detail): bool => $this->filled($detail),
        ));

        $base = trim((string) $revision->material?->name);

        return trim($base.($details !== [] ? ' ('.implode(', ', $details).')' : ''));
    }

    /**
     * Con máquina, la tecnología de la máquina; sin máquina, la de la revisión.
     */
    public function technologyName(ExperienceRevision $revision): ?string
    {
        if ($revision->machine !== null) {
            return $this->nullIfBlank($revision->machine->laserTechnology?->name);
        }

        return $this->nullIfBlank($revision->laserTechnology?->name);
    }

    /**
     * "Marca Nombre (potencia)". La marca no se repite si el nombre ya empieza con ella,
     * y la potencia no se repite si ya está en el nombre ("Nova 51 80W").
     */
    public function machineLabel(ExperienceRevision $revision): ?string
    {
        $machine = $revision->machine;

        if ($machine === null) {
            return null;
        }

        $name = trim((string) $machine->name);
        $brand = trim((string) $machine->brand);
        $power = trim((string) $machine->nominal_power);

        $label = $brand === '' || str_starts_with(mb_strtolower($name), mb_strtolower($brand))
            ? $name
            : trim("{$brand} {$name}");

        if ($power !== '' && ! str_contains(mb_strtolower($label), mb_strtolower($power))) {
            $label .= " ({$power})";
        }

        return $this->nullIfBlank($label);
    }

    /**
     * "Nombre versión", o solo el nombre si no tiene versión.
     */
    public function softwareLabel(ExperienceRevision $revision): ?string
    {
        $software = $revision->software;

        if ($software === null) {
            return null;
        }

        return $this->nullIfBlank(trim($software->name.' '.$software->version));
    }

    /**
     * Línea "Parámetros: …" y una línea "Hatch …: …" por bloque, todo por display_order.
     *
     * @return list<string>
     */
    public function parameterLines(ExperienceRevision $revision): array
    {
        return array_column($this->parameterGroups($revision), 'line');
    }

    /** @return list<array{label: string, line: string, items: list<ParameterFact>}> */
    private function parameterGroups(ExperienceRevision $revision): array
    {
        $groups = [];
        $parameters = array_values($this->ordered($revision->technicalParameters)
            ->map(fn (TechnicalParameter $parameter): ?array => $this->parameterFact(
                $parameter->name, $parameter->value, $parameter->unit, $parameter->value_type, $parameter->observation,
            ))
            ->filter(fn (?array $fact): bool => $fact !== null)
            ->all());

        if ($parameters !== []) {
            $groups[] = ['label' => 'Parámetros', 'line' => 'Parámetros: '.implode('; ', array_column($parameters, 'display')), 'items' => $parameters];
        }

        foreach ($this->ordered($revision->hatchConfigurations)->values() as $index => $configuration) {
            /** @var HatchConfiguration $configuration */
            $values = array_values($this->ordered($configuration->hatchParameters)
                ->map(fn (HatchParameter $parameter): ?array => $this->parameterFact(
                    $parameter->name, $parameter->value, $parameter->unit, $parameter->value_type,
                ))
                ->filter(fn (?array $fact): bool => $fact !== null)
                ->all());

            if ($values === []) {
                continue;
            }

            $name = $this->nullIfBlank($configuration->name) ?? 'Bloque '.($index + 1);
            $observation = $this->nullIfBlank($configuration->observation);

            $label = "Hatch {$name}".($observation !== null ? " ({$observation})" : '');
            $line = $label.': '.implode('; ', array_column($values, 'display'));
            $groups[] = ['label' => $label, 'line' => $line, 'items' => $values];
        }

        return $groups;
    }

    /**
     * @return ParameterFact|null
     */
    private function parameterFact(?string $name, ?string $value, ?string $unit, ?string $type, ?string $observation = null): ?array
    {
        $name = trim((string) $name);
        $value = trim((string) $value);

        if ($name === '' || $value === '') {
            return null;
        }

        if ($type === 'boolean') {
            $value = in_array(mb_strtolower($value), ['1', 'true', 'sí', 'si'], true) ? 'sí' : 'no';
        }

        $unit = $this->nullIfBlank($unit);
        $suffix = match ($unit) {
            null => '',
            '°' => '°',
            default => " {$unit}",
        };
        $observation = $this->nullIfBlank($observation);

        return [
            'name' => $name, 'value' => $value, 'unit' => $unit, 'type' => $type ?? 'text',
            'display' => "{$name}: {$value}{$suffix}".($observation !== null ? " ({$observation})" : ''),
        ];
    }

    /**
     * Ordena en memoria por display_order (y por id para desempatar), sin consultas.
     *
     * @template TModel of TechnicalParameter|HatchConfiguration|HatchParameter
     *
     * @param  Collection<int, TModel>  $items
     * @return Collection<int, TModel>
     */
    private function ordered(Collection $items): Collection
    {
        return $items->sort(
            fn (TechnicalParameter|HatchConfiguration|HatchParameter $a, TechnicalParameter|HatchConfiguration|HatchParameter $b): int => [$a->display_order ?? PHP_INT_MAX, $a->getKey()]
                <=> [$b->display_order ?? PHP_INT_MAX, $b->getKey()],
        )->values();
    }

    private function trimZeros(string $number): string
    {
        return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }

    private function nullIfBlank(?string $value): ?string
    {
        $value = $value !== null ? trim($value) : null;

        return $value === '' ? null : $value;
    }

    private function filled(mixed $value): bool
    {
        return $value !== null && trim((string) (is_scalar($value) ? $value : '')) !== '';
    }
}
