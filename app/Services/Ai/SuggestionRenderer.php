<?php

namespace App\Services\Ai;

/**
 * Sugerencia armada por Laravel con los valores registrados en las experiencias efectivas
 * (asistente conversacional, modo suggestion). Se usa cuando el proveedor de IA no responde
 * o cuando su texto no se pudo verificar: en lugar de descartar la respuesta, la persona
 * recibe igual los parámetros reales, cada uno con su cita [En].
 *
 * Solo copia campos y parámetros de los bloques (ya sanitizados por RagService) y escapa los
 * caracteres de Markdown de esos datos; no redacta ni calcula nada.
 *
 * @phpstan-type RenderedSuggestion array{text: string, refs: list<string>}
 */
class SuggestionRenderer
{
    /** Experiencias que se muestran como máximo. */
    public const MAX_BLOCKS = 2;

    /**
     * @param  list<array{ref: string, fields: array<string, array<string, mixed>>, local_title: string, hit: array<string, mixed>}>  $blocks
     * @return RenderedSuggestion
     */
    public function render(array $blocks): array
    {
        $blocks = array_slice($blocks, 0, self::MAX_BLOCKS);

        if ($blocks === []) {
            return ['text' => '', 'refs' => []];
        }

        $lines = [count($blocks) === 1
            ? 'Luego de analizar las experiencias aprobadas de Comunidad Láser, esta es la configuración registrada más cercana a tu trabajo:'
            : 'Luego de analizar las experiencias aprobadas de Comunidad Láser, estas son las configuraciones registradas más cercanas a tu trabajo:'];
        $refs = [];

        foreach ($blocks as $block) {
            $fields = $block['fields'];
            $ref = $block['ref'];
            $refs[] = $ref;
            $title = (string) ($fields['title']['value'] ?? $block['local_title']);
            $details = array_values(array_filter(
                [$fields['material']['value'] ?? null, $fields['technology']['value'] ?? null, $fields['machine']['value'] ?? null],
                fn (mixed $value): bool => is_string($value) && trim($value) !== '',
            ));

            $lines[] = '';
            $lines[] = '**'.$this->literal($title).'** ['.$ref.']'
                .($details !== [] ? "\n".$this->literal(implode(' · ', $details)) : '');

            $parameters = [];
            foreach ($fields as $key => $field) {
                if (! str_starts_with((string) $key, 'parameter_group:')) {
                    continue;
                }

                $items = is_array($field['items'] ?? null) ? $field['items'] : [];
                $label = is_string($field['group_label'] ?? null) && $field['group_label'] !== 'Parámetros' ? $field['group_label'].' · ' : '';

                if ($items === []) {
                    $parameters[] = '- '.$this->literal((string) ($field['value'] ?? '')).' ['.$ref.']';

                    continue;
                }

                foreach ($items as $item) {
                    $parameters[] = '- '.$this->literal($label.(string) ($item['display'] ?? '')).' ['.$ref.']';
                }
            }

            if ($parameters === []) {
                $parameters[] = '- La experiencia no registra parámetros: consultá su descripción y resultado. ['.$ref.']';
            }

            array_push($lines, ...$parameters);

            $relevance = $block['hit']['relevance'] ?? null;
            $reason = $block['hit']['relevance_reason'] ?? null;
            if ($relevance !== EvidenceEvaluator::EXACT && is_string($reason) && trim($reason) !== '') {
                $lines[] = 'Diferencias con tu consulta: '.$this->literal($reason).'.';
            }
        }

        return ['text' => implode("\n", $lines), 'refs' => $refs];
    }

    private function literal(string $text): string
    {
        return addcslashes(trim($text), '\\`*_~[]&<>#');
    }
}
