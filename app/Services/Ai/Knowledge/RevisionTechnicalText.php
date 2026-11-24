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
        $lines = [
            'Título' => $revision->title,
            'Descripción' => $revision->description,
            'Material' => $this->materialLabel($revision),
            'Tipo de trabajo' => $revision->workType?->name,
            'Tecnología' => $this->technologyName($revision),
            'Máquina' => $this->machineLabel($revision),
            'Software' => $this->softwareLabel($revision),
            'Características del diseño' => $revision->design_characteristics,
        ];

        $text = [];

        foreach ($lines as $label => $value) {
            if ($this->filled($value)) {
                $text[] = "{$label}: ".trim((string) $value);
            }
        }

        array_push($text, ...$this->parameterLines($revision));

        foreach (['Resultado' => $revision->result, 'Observaciones' => $revision->observations] as $label => $value) {
            if ($this->filled($value)) {
                $text[] = "{$label}: ".trim((string) $value);
            }
        }

        return implode("\n", $text);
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
        $lines = [];

        $parameters = $this->ordered($revision->technicalParameters)
            ->map(fn (TechnicalParameter $parameter): string => $this->parameterText(
                $parameter->name, $parameter->value, $parameter->unit, $parameter->value_type, $parameter->observation,
            ))
            ->filter(fn (string $text): bool => $text !== '')
            ->values();

        if ($parameters->isNotEmpty()) {
            $lines[] = 'Parámetros: '.$parameters->implode('; ');
        }

        foreach ($this->ordered($revision->hatchConfigurations)->values() as $index => $configuration) {
            /** @var HatchConfiguration $configuration */
            $values = $this->ordered($configuration->hatchParameters)
                ->map(fn (HatchParameter $parameter): string => $this->parameterText(
                    $parameter->name, $parameter->value, $parameter->unit, $parameter->value_type,
                ))
                ->filter(fn (string $text): bool => $text !== '')
                ->implode('; ');

            if ($values === '') {
                continue;
            }

            $name = $this->nullIfBlank($configuration->name) ?? 'Bloque '.($index + 1);
            $observation = $this->nullIfBlank($configuration->observation);

            $lines[] = "Hatch {$name}".($observation !== null ? " ({$observation})" : '').": {$values}";
        }

        return $lines;
    }

    /**
     * "Nombre: valor unidad (observación)". Booleanos como "sí"/"no"; "45°" sin espacio.
     */
    private function parameterText(?string $name, ?string $value, ?string $unit, ?string $type, ?string $observation = null): string
    {
        $name = trim((string) $name);
        $value = trim((string) $value);

        if ($name === '' || $value === '') {
            return '';
        }

        if ($type === 'boolean') {
            $value = in_array(mb_strtolower($value), ['1', 'true', 'sí', 'si'], true) ? 'sí' : 'no';
        }

        $unit = trim((string) $unit);

        if ($unit !== '') {
            $value .= $unit === '°' ? $unit : " {$unit}";
        }

        $observation = $this->nullIfBlank($observation);

        return "{$name}: {$value}".($observation !== null ? " ({$observation})" : '');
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
