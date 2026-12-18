<?php

namespace App\Services\Ai;

use App\Services\Ai\Knowledge\PublishableExperiences;
use App\Services\Ai\Retrieval\HybridRetriever;
use Illuminate\Database\Eloquent\Builder;

/**
 * Clasifica la evidencia recuperada y detecta la ausencia o insuficiencia de información
 * (SCRUM-165). RF19 exige informar la insuficiencia de forma explícita y ANTES de cualquier
 * orientación, así que la decisión la toma Laravel, antes de llamar al modelo: esta clase
 * nunca llama al chat. Solo con la búsqueda vectorial activa (SCRUM-203, apagada por
 * defecto) HybridRetriever vectoriza la consulta; si eso falla, sigue con la recuperación
 * estructurada. Guía: docs/ai/criterio-de-relevancia.md.
 *
 * Estados:
 * - insufficient: no hay hits (EvidenceEvaluator). evidence = 'none' si la consulta nombra
 *   materiales y no existe ninguna experiencia publicable de esos materiales; 'insufficient'
 *   en cualquier otro caso (hay publicables del material que no respaldan lo pedido, o la
 *   consulta no nombra material). Una base sin ninguna experiencia publicable también es
 *   insufficient: es cierto que no hay evidencia. Nunca es "no disponible".
 * - community: hay hits, coincidencia conjunta y cobertura de los materiales y criterios.
 * - partial: hay hits, pero falta respaldo para algún criterio o combinación. Los motivos
 *   existentes conservan su prioridad. primary_reason es el primero.
 *
 * Los mensajes los arma SCRUM-166. out_of_scope lo decide SCRUM-196 antes de llegar acá, y
 * unavailable es solo para fallas de infraestructura (SCRUM-194).
 *
 * @phpstan-import-type Evaluation from EvidenceEvaluator
 * @phpstan-import-type RetrievalResult from EvidenceEvaluator
 *
 * @phpstan-type Details array{material: ?string, materials_found: list<string>, technology: ?string, work_requested: ?string, work_found: ?string, covered_alternative?: ?string}
 * @phpstan-type Classification array{status: string, evidence: ?string, partial_reasons: list<string>, primary_reason: ?string, details: Details}
 */
class EvidenceStatus
{
    public const COMMUNITY = 'community';

    public const PARTIAL = 'partial';

    public const INSUFFICIENT = 'insufficient';

    public const EVIDENCE_NONE = 'none';

    public const EVIDENCE_INSUFFICIENT = 'insufficient';

    /** Motivos parciales, en orden de prioridad. */
    public const REASON_WORK = 'work';

    public const REASON_TECHNOLOGY = 'technology';

    public const REASON_GENERIC_MATERIAL = 'generic_material';

    public const REASON_UNSPECIFIED_MATERIAL = 'unspecified_material';

    public const REASON_SPLIT_MATCH = 'split_match';

    public const REASON_INCOMPLETE_COVERAGE = 'incomplete_coverage';

    public function __construct(
        private readonly HybridRetriever $retriever,
        private readonly EvidenceEvaluator $evaluator,
        private readonly PublishableExperiences $publishable,
    ) {}

    /**
     * Punto de entrada para SCRUM-160: recupera, evalúa y clasifica, sin llamar al modelo
     * de chat. Recupera con HybridRetriever (SCRUM-203): con la búsqueda vectorial apagada
     * (por defecto) es exactamente StructuredRetriever; encendida, vectoriza la consulta.
     *
     * @return array{question: string, results: list<RetrievalResult>, evaluation: Evaluation, classification: Classification}
     */
    public function assess(string $question): array
    {
        $results = $this->retriever->retrieve($question);
        $evaluation = $this->evaluator->evaluate($question, $results);

        return [
            'question' => $question,
            'results' => $results,
            'evaluation' => $evaluation,
            'classification' => $this->classify($evaluation),
        ];
    }

    /**
     * @param  Evaluation  $evaluation
     * @return Classification
     */
    public function classify(array $evaluation, bool $effectiveContext = false): array
    {
        $materials = $evaluation['materials_requested'];

        $details = [
            'material' => $materials !== [] ? implode(', ', $materials) : null,
            'materials_found' => array_values(array_unique(array_map(
                fn (array $hit): string => $hit['facts']['material_label'],
                $evaluation['hits'],
            ))),
            'technology' => $evaluation['technologies_requested'] !== [] ? implode(', ', $evaluation['technologies_requested']) : null,
            'work_requested' => $this->workLabel($evaluation['work_types_requested']),
            'work_found' => $evaluation['work_types_found'] !== [] ? implode(', ', $evaluation['work_types_found']) : null,
            'covered_alternative' => $evaluation['covered_alternative'],
        ];

        if ($evaluation['hits'] === []) {
            return [
                'status' => self::INSUFFICIENT,
                'evidence' => ! $effectiveContext && $materials !== [] && ! in_array($evaluation['intent'], ['conceptual', 'unknown_material'], true)
                    && ! $this->hasPublishableOn($materials, $evaluation)
                    ? self::EVIDENCE_NONE
                    : self::EVIDENCE_INSUFFICIENT,
                'partial_reasons' => [],
                'primary_reason' => null,
                'details' => $details,
            ];
        }

        $reasons = $evaluation['coverage_complete'] ? [] : array_values(array_filter([
            $evaluation['work_matched'] ? null : self::REASON_WORK,
            $evaluation['technology_matched'] ? null : self::REASON_TECHNOLOGY,
            $evaluation['material_scope'] === 'generic' ? self::REASON_GENERIC_MATERIAL : null,
            $evaluation['material_scope'] === 'none' ? self::REASON_UNSPECIFIED_MATERIAL : null,
            $evaluation['split_match'] ? self::REASON_SPLIT_MATCH : null,
        ]));

        if (! $evaluation['coverage_complete']
            && ($evaluation['intent'] === 'ambiguous' || $evaluation['independent_coverage_gap'] || $reasons === [])) {
            $reasons[] = self::REASON_INCOMPLETE_COVERAGE;
        }

        return [
            'status' => $evaluation['coverage_complete'] ? self::COMMUNITY : self::PARTIAL,
            'evidence' => null,
            'partial_reasons' => $reasons,
            'primary_reason' => $reasons[0] ?? null,
            'details' => $details,
        ];
    }

    /**
     * Si existe alguna experiencia publicable de los materiales pedidos. Si entre las
     * relacionadas ya hay una, no hace falta consultar; si no, una sola consulta.
     *
     * @param  list<string>  $materials
     * @param  Evaluation  $evaluation
     */
    private function hasPublishableOn(array $materials, array $evaluation): bool
    {
        foreach ($evaluation['related'] as $related) {
            if (in_array($related['revision']->material?->name, $materials, true)) {
                return true;
            }
        }

        return $this->publishable->query()
            ->whereHas('latestRevision.material', fn (Builder $material) => $material->whereIn('name', $materials))
            ->exists();
    }

    /**
     * Tipo de trabajo pedido para los mensajes: "Corte y grabado" si se pidieron los dos.
     *
     * @param  list<string>  $workTypes
     */
    private function workLabel(array $workTypes): ?string
    {
        if (in_array('Corte y grabado', $workTypes, true)) {
            return 'Corte y grabado';
        }

        return $workTypes !== [] ? implode(', ', $workTypes) : null;
    }
}
