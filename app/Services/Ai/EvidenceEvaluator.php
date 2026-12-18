<?php

namespace App\Services\Ai;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Services\Ai\Knowledge\RevisionTechnicalText;
use App\Services\Ai\Retrieval\StructuredRetriever;

/**
 * Criterio de relevancia (SCRUM-164): decide cuáles de las experiencias recuperadas por
 * StructuredRetriever (o HybridRetriever, SCRUM-203) son evidencia para la consulta y con
 * qué relevancia. Trabaja solo sobre esos resultados (ya precargados), sin consultar la
 * base, y usa la misma detección de material, tecnología y tipo de trabajo que el
 * retriever, sobre la consulta normalizada (normalizeQuestion()). Guía:
 * docs/ai/criterio-de-relevancia.md.
 *
 * a. Material específico: si la consulta nombra un sinónimo específico (pino, roble, acero,
 *    aluminio, borosilicato…; no el nombre genérico ni sus alias de material_aliases), una
 *    variante declarada confirma los términos específicos. Una mención en título o
 *    descripción solo permite respaldo parcial en ausencia de una variante incompatible.
 *    La forma del objeto se confirma mediante título y características del diseño.
 * b. Material genérico: si solo nombra el material (madera, metal…), sus experiencias son
 *    evidencia. material_scope = generic si alguna es de una variante específica (pino),
 *    con relevancia parcial; exact si ninguna lo es.
 * c. Sin material: es evidencia solo si coincide con todas las dimensiones nombradas
 *    (la tecnología y el tipo de trabajo), y al menos una se nombró. Si no se nombra
 *    material, ni tecnología, ni tipo de trabajo, no hay evidencia (en TifTEST cualquier
 *    experiencia contaba). material_scope = none.
 * d. Tecnología: technology_matched es true si no se pidió o si algún hit usa una de las
 *    pedidas (la de la máquina o la de la revisión). Si ninguno la usa, los hits siguen
 *    siendo evidencia, pero parcial: sus valores pueden no trasladarse.
 * e. Tipo de trabajo: work_matched es true si no se pidió o si algún hit coincide
 *    ("Corte y grabado" coincide con Corte y con Grabado). Los hits del tipo pedido van
 *    primero. Si no hay ninguno, los hits son parciales: los valores de corte no son una
 *    receta de grabado.
 * f. Relevancia de cada hit: 'exacta' si coinciden el material (en scope exact), la
 *    tecnología (si se pidió) y el tipo de trabajo (si se pidió); si no, 'parcial'. Las
 *    relacionadas son 'indirecta' y NO cuentan como evidencia. Cada una trae una razón breve.
 * g. Es determinista: conserva el orden del retriever, salvo la preferencia del punto e.
 *
 * No decide el estado de la respuesta (community, partial, insufficient) ni los mensajes:
 * eso es SCRUM-165 y SCRUM-166. Los umbrales se calibran en SCRUM-203.
 *
 * @phpstan-import-type CoverageFacts from RevisionTechnicalText
 *
 * @phpstan-type Matched array{materials: list<string>, work_types: list<string>, technologies: list<string>, keywords: list<string>}
 * @phpstan-type RetrievalResult array{experience: Experience, revision: ExperienceRevision, score: float, matched: Matched}
 * @phpstan-type EvaluatedResult array{experience: Experience, revision: ExperienceRevision, score: float, matched: Matched, relevance: string, relevance_reason: string, technology_matches: bool, work_matches: bool, joint_match: bool, facts: CoverageFacts, matched_material_terms: list<string>}
 * @phpstan-type Evaluation array{hits: list<EvaluatedResult>, related: list<EvaluatedResult>, material_scope: string, materials_requested: list<string>, materials_found: list<string>, technologies_requested: list<string>, technology_matched: bool, work_types_requested: list<string>, work_types_found: list<string>, work_matched: bool, joint_match: bool, split_match: bool, uncovered_material_terms: array<string, list<string>>, independent_coverage_gap: bool, coverage_complete: bool, covered_alternative: ?string, intent: string}
 */
class EvidenceEvaluator
{
    public const EXACT = 'exacta';

    public const PARTIAL = 'parcial';

    public const INDIRECT = 'indirecta';

    public function __construct(
        private readonly StructuredRetriever $retriever,
        private readonly RevisionTechnicalText $technicalText,
    ) {}

    public function preservesCriteria(string $question, string $sanitizedQuestion): bool
    {
        return $question === $sanitizedQuestion
            || $this->criteriaSignature($question) === $this->criteriaSignature($sanitizedQuestion);
    }

    /** @return array<string, mixed> */
    private function criteriaSignature(string $question): array
    {
        $intent = $this->retriever->evidenceIntent($question);

        return [
            'mode' => $intent['mode'],
            'combined_work' => $intent['combined_work'],
            'criteria' => $this->detectedCriteria($question),
            'clauses' => array_map($this->detectedCriteria(...), $intent['clauses']),
        ];
    }

    /** @return array{materials: array<string, list<string>>, work_types: list<string>, technologies: list<string>} */
    private function detectedCriteria(string $question): array
    {
        $criteria = $this->retriever->detect($question);
        unset($criteria['keywords']);

        return $criteria;
    }

    /**
     * @param  list<RetrievalResult>  $results
     * @param  array<int, CoverageFacts>|null  $effectiveFacts  Clave: identidad del objeto revisión.
     * @return Evaluation
     */
    public function evaluate(string $question, array $results, ?array $effectiveFacts = null, bool $chooseAlternative = true): array
    {
        $intent = $this->retriever->evidenceIntent($question);
        $evaluation = $this->evaluateCriteria($question, $results, $intent['mode'], $intent['combined_work'], $effectiveFacts);

        if ($intent['clauses'] === []) {
            return $evaluation;
        }

        $clauses = array_map(
            fn (string $clause): array => $this->evaluateCriteria($clause, $results, 'simple', false, $effectiveFacts),
            $intent['clauses'],
        );

        if ($intent['mode'] === 'alternative' && $chooseAlternative) {
            foreach ($clauses as $index => $clause) {
                if ($clause['coverage_complete']) {
                    return [...$clause, 'intent' => 'alternative', 'covered_alternative' => $intent['clauses'][$index]];
                }
            }
        }

        return $this->mergeClauses($evaluation, $clauses, $results, $intent['mode'] === 'comparison');
    }

    /**
     * @param  list<RetrievalResult>  $results
     * @param  array<int, CoverageFacts>|null  $effectiveFacts
     * @return Evaluation
     */
    private function evaluateCriteria(string $question, array $results, string $mode, bool $combinedWork, ?array $effectiveFacts): array
    {
        $criteria = $this->detectedCriteria($question);
        $materials = $criteria['materials'];
        $technologies = $criteria['technologies'];
        $workTypes = $criteria['work_types'];
        $ambiguousCriteria = $mode === 'ambiguous';

        $specificRequested = [];
        $uncoveredMaterials = [];

        foreach ($materials as $material => $terms) {
            $specificRequested[$material] = array_values(array_diff($terms, $this->retriever->genericTerms($material)));
            $uncoveredMaterials[$material] = $specificRequested[$material] !== [] ? $specificRequested[$material] : [$material];
        }

        $materialElements = array_sum(array_map('count', $uncoveredMaterials));
        $unmatchedMaterials = $uncoveredMaterials;
        $hits = [];
        $related = [];
        $genericHit = false;

        foreach ($results as $result) {
            $revision = $result['revision'];
            $facts = $effectiveFacts === null ? $this->technicalText->coverageFacts($revision) : $effectiveFacts[spl_object_id($revision)];
            $material = $facts['material'];
            $technology = $facts['technology'];
            $workType = $facts['work_type'];

            $technologyOk = $technologies === [] || in_array($technology, $technologies, true);
            $workOk = $workTypes === [] || $this->retriever->workTypeMatches($workType, $workTypes);
            $jointMatch = ! $ambiguousCriteria && $technologyOk && $workOk && (! $combinedWork || $workType === 'Corte y grabado');
            $differences = [];
            $coveredTerms = [];

            if (in_array($mode, ['conceptual', 'unknown_material'], true)) {
                $related[] = $this->with($result, $facts, self::INDIRECT, 'la experiencia no acredita evidencia para esta consulta', $technologyOk, $workOk);

                continue;
            }

            if ($materials !== []) {
                if ($material === null || ! isset($materials[$material])) {
                    $related[] = $this->with($result, $facts, self::INDIRECT, 'otro material: '.($material ?? 'sin material'), $technologyOk, $workOk);

                    continue;
                }

                $variant = $this->retriever->fold($facts['variant']);
                $variantText = $this->retriever->fold($facts['variant'].' '.$facts['title'].' '.$facts['description']);
                $variantTerms = array_values(array_diff($this->specificTerms($material), $this->retriever->objectForms($material)));

                if ($specificRequested[$material] !== []) {
                    $coveredTerms = $this->confirmedMaterialTerms($facts, $material, $specificRequested[$material]);
                    $requestedVariants = array_values(array_intersect($specificRequested[$material], $variantTerms));
                    // La variante omitida solo puede descartar una atribución incompatible.
                    $declaredVariant = $facts['variant_unavailable']
                        ? $this->retriever->fold((string) $revision->material_variant)
                        : $variant;
                    $conflictingVariant = $requestedVariants !== []
                        && ! $this->retriever->mentions($declaredVariant, $requestedVariants)
                        && $this->retriever->mentions($declaredVariant, $variantTerms);

                    if ($conflictingVariant || ($coveredTerms === [] && ! $this->retriever->mentions($variantText, $specificRequested[$material]))) {
                        $related[] = $this->with($result, $facts, self::INDIRECT, sprintf(
                            'otro material específico: se pidió %s y la experiencia es de %s',
                            implode(', ', $specificRequested[$material]),
                            ($facts['variant'] !== '' ? $facts['variant'] : $material),
                        ), $technologyOk, $workOk);

                        continue;
                    }

                    if ($coveredTerms === []) {
                        $differences[] = 'variante mencionada sin confirmar cuál se trabajó';
                    }
                } elseif ($facts['variant_unavailable'] || $this->retriever->mentions($variantText, $variantTerms)) {
                    // b. Material genérico y experiencia de una variante específica.
                    $genericHit = true;
                    $differences[] = 'material genérico: la experiencia es de '.($facts['variant'] !== '' ? $facts['variant'] : $material);
                } else {
                    $coveredTerms = [$material];
                }

                $matchedTerms = $specificRequested[$material] === [] ? [$material] : $coveredTerms;
                $unmatchedMaterials[$material] = array_values(array_diff($unmatchedMaterials[$material], $matchedTerms));
            } else {
                // c. Sin material.
                if ($technologies === [] && $workTypes === []) {
                    $related[] = $this->with($result, $facts, self::INDIRECT, 'la consulta no nombra material, tecnología ni tipo de trabajo', $technologyOk, $workOk);

                    continue;
                }

                if (! $technologyOk || ! $workOk) {
                    $related[] = $this->with($result, $facts, self::INDIRECT, implode('; ', array_filter([
                        $technologyOk ? null : 'otra tecnología: '.($technology ?? 'sin indicar'),
                        $workOk ? null : 'otro tipo de trabajo: '.($workType ?? 'sin indicar'),
                    ])), $technologyOk, $workOk);

                    continue;
                }

                $differences[] = 'la consulta no nombra material: la experiencia es de '.$facts['material_label'];
            }

            // d y e. Tecnología y tipo de trabajo distintos: sigue siendo evidencia, parcial.
            if (! $technologyOk) {
                $differences[] = 'otra tecnología: '.($technology ?? 'sin indicar');
            }

            if (! $workOk) {
                $differences[] = 'otro tipo de trabajo: '.($workType ?? 'sin indicar');
            }

            if ($combinedWork && $workOk && $workType !== 'Corte y grabado') {
                $differences[] = 'la experiencia solo coincide con parte del trabajo pedido';
            }

            if ($ambiguousCriteria) {
                $differences[] = 'no se pudo establecer la combinación de criterios solicitada';
            }

            if ($material !== null && $coveredTerms !== [] && $jointMatch) {
                $uncoveredMaterials[$material] = array_values(array_diff($uncoveredMaterials[$material], $coveredTerms));
            }

            $hits[] = $this->with(
                $result,
                $facts,
                $differences === [] ? self::EXACT : self::PARTIAL,
                $differences === [] ? $this->exactReason($technologies !== [], $workTypes !== []) : implode('; ', $differences),
                $technologyOk,
                $workOk,
                $coveredTerms,
                $jointMatch,
            );
        }

        // e. Los del tipo de trabajo pedido primero, conservando el orden del retriever.
        if ($workTypes !== []) {
            $hits = [
                ...array_values(array_filter($hits, fn (array $hit): bool => $this->retriever->workTypeMatches($hit['facts']['work_type'], $workTypes))),
                ...array_values(array_filter($hits, fn (array $hit): bool => ! $this->retriever->workTypeMatches($hit['facts']['work_type'], $workTypes))),
            ];
        }

        $materialScope = match (true) {
            $materials === [] => 'none',
            $genericHit && array_filter($specificRequested) === [] => 'generic',
            default => 'exact',
        };

        $technologyMatched = $technologies === [] || array_any($hits, fn (array $hit): bool => $hit['technology_matches']);
        $workMatched = $workTypes === [] || array_any($hits, fn (array $hit): bool => $hit['work_matches']);
        $jointMatch = array_any($hits, fn (array $hit): bool => $hit['joint_match']);
        $uncoveredMaterials = array_filter($uncoveredMaterials);

        return [
            'hits' => $hits,
            'related' => $related,
            'material_scope' => $materialScope,
            'materials_requested' => array_keys($materials),
            'materials_found' => $this->unique(array_map(fn (array $hit): ?string => $hit['facts']['material'], $hits)),
            'technologies_requested' => $technologies,
            'technology_matched' => $technologyMatched,
            'work_types_requested' => $workTypes,
            'work_types_found' => $this->unique(array_map(fn (array $hit): ?string => $hit['facts']['work_type'], $hits)),
            'work_matched' => $workMatched,
            'joint_match' => $jointMatch,
            'split_match' => ! $jointMatch && $technologies !== [] && $workTypes !== []
                && $technologyMatched && $workMatched && ! $combinedWork && ! $ambiguousCriteria,
            'uncovered_material_terms' => $uncoveredMaterials,
            'independent_coverage_gap' => ($materialElements > 1 && array_filter($unmatchedMaterials) !== [])
                || ($combinedWork && $technologyMatched && $workMatched && ! $jointMatch),
            'coverage_complete' => $jointMatch && $materialScope === 'exact' && $uncoveredMaterials === [] && ! $ambiguousCriteria,
            'covered_alternative' => null,
            'intent' => $mode,
        ];
    }

    /**
     * @param  RetrievalResult  $result
     * @param  CoverageFacts  $facts
     * @param  list<string>  $coveredTerms
     * @return EvaluatedResult
     */
    private function with(array $result, array $facts, string $relevance, string $reason, bool $technologyMatches, bool $workMatches, array $coveredTerms = [], bool $jointMatch = false): array
    {
        return [
            ...$result,
            'facts' => $facts,
            'relevance' => $relevance,
            'relevance_reason' => $reason,
            'technology_matches' => $technologyMatches,
            'work_matches' => $workMatches,
            'joint_match' => $jointMatch,
            'matched_material_terms' => $coveredTerms,
        ];
    }

    /**
     * @param  Evaluation  $evaluation
     * @param  list<Evaluation>  $clauses
     * @param  list<RetrievalResult>  $results
     * @return Evaluation
     */
    private function mergeClauses(array $evaluation, array $clauses, array $results, bool $requiresEveryClause): array
    {
        $hits = [];
        $related = [];
        $uncoveredMaterials = [];
        $complete = $requiresEveryClause && array_all($clauses, fn (array $clause): bool => $clause['coverage_complete']);

        foreach ($clauses as $clause) {
            foreach ($clause['hits'] as $hit) {
                $id = spl_object_id($hit['revision']);
                $previous = $hits[$id] ?? null;

                if ($previous === null || ($previous['relevance'] !== self::EXACT && $hit['relevance'] === self::EXACT)
                    || (! $previous['joint_match'] && $hit['joint_match'] && $previous['relevance'] === $hit['relevance'])) {
                    $hits[$id] = $hit;
                }
            }

            foreach ($clause['related'] as $item) {
                $related[spl_object_id($item['revision'])] ??= $item;
            }

            foreach ($clause['uncovered_material_terms'] as $material => $terms) {
                $uncoveredMaterials[$material] = array_values(array_unique([...($uncoveredMaterials[$material] ?? []), ...$terms]));
            }
        }

        $retrievalOrder = array_flip(array_map(fn (array $result): int => spl_object_id($result['revision']), $results));
        uksort($hits, fn (int $left, int $right): int => $retrievalOrder[$left] <=> $retrievalOrder[$right]);

        // Los avisos de ausencia se refieren a las fuentes presentadas en conjunto.
        // La cobertura de cada cláusula se conserva por separado en $complete.
        $technologiesFound = array_map(fn (array $hit): ?string => $hit['facts']['technology'], $hits);
        $workTypesFound = $this->unique(array_map(fn (array $hit): ?string => $hit['facts']['work_type'], $hits));
        $requestedTechnologies = $evaluation['technologies_requested'];
        $requestedWorkTypes = $evaluation['work_types_requested'];

        return [
            ...$evaluation,
            'hits' => array_values($hits),
            'related' => array_values(array_diff_key($related, $hits)),
            'materials_found' => $this->unique(array_map(fn (array $hit): ?string => $hit['facts']['material'], $hits)),
            'technology_matched' => $requestedTechnologies === [] || array_intersect($requestedTechnologies, $technologiesFound) !== [],
            'work_types_found' => $workTypesFound,
            'work_matched' => $requestedWorkTypes === [] || array_any(
                $workTypesFound,
                fn (string $workType): bool => $this->retriever->workTypeMatches($workType, $requestedWorkTypes),
            ),
            'joint_match' => array_any($hits, fn (array $hit): bool => $hit['joint_match']),
            'split_match' => false,
            'uncovered_material_terms' => $uncoveredMaterials,
            'independent_coverage_gap' => ! $complete,
            'coverage_complete' => $complete,
        ];
    }

    /**
     * @param  CoverageFacts  $facts
     * @param  list<string>  $requested
     * @return list<string>
     */
    private function confirmedMaterialTerms(array $facts, string $material, array $requested): array
    {
        $forms = array_values(array_intersect($requested, $this->retriever->objectForms($material)));
        $variants = array_values(array_diff($requested, $forms));
        $variantText = $this->retriever->fold($facts['variant']);
        $confirmedVariants = array_values(array_filter($variants, fn (string $term): bool => $this->retriever->mentions($variantText, [$term])));

        if ($forms === []) {
            return $confirmedVariants;
        }

        $design = $this->retriever->fold($facts['design']);
        $title = $this->retriever->fold($facts['title']);
        $confirmedForms = array_values(array_filter(
            $forms,
            fn (string $term): bool => $this->retriever->mentions($design, [$term]) && $this->retriever->mentions($title, [$term]),
        ));

        if ($variants !== [] && ($confirmedVariants === [] || $confirmedForms === [])) {
            return [];
        }

        return [...$confirmedVariants, ...$confirmedForms];
    }

    private function exactReason(bool $technology, bool $work): string
    {
        $parts = ['mismo material'];

        if ($technology) {
            $parts[] = 'misma tecnología';
        }

        if ($work) {
            $parts[] = 'mismo tipo de trabajo';
        }

        return implode(', ', $parts);
    }

    /**
     * Sinónimos de un material que nombran una variante, no el material en general.
     *
     * @return list<string>
     */
    private function specificTerms(string $material): array
    {
        $groups = config('ai.retrieval.materials', []);
        $terms = is_array($groups) && is_array($groups[$material] ?? null) ? $groups[$material] : [];
        $terms = array_map(fn (mixed $term): string => $this->retriever->fold((string) (is_string($term) ? $term : '')), $terms);

        return array_values(array_filter(array_diff($terms, $this->retriever->genericTerms($material))));
    }

    /**
     * @param  array<int, ?string>  $values
     * @return list<string>
     */
    private function unique(array $values): array
    {
        return array_values(array_unique(array_filter($values, fn (?string $value): bool => $value !== null && $value !== '')));
    }
}
