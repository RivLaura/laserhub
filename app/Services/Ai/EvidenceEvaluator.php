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
 *    experiencia de ese material es evidencia solo si su variante, título o descripción
 *    contiene alguno de esos sinónimos. Si no, es relacionada: el pino no respalda al
 *    roble. material_scope = exact.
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
 * @phpstan-type Matched array{materials: list<string>, work_types: list<string>, technologies: list<string>, keywords: list<string>}
 * @phpstan-type RetrievalResult array{experience: Experience, revision: ExperienceRevision, score: float, matched: Matched}
 * @phpstan-type EvaluatedResult array{experience: Experience, revision: ExperienceRevision, score: float, matched: Matched, relevance: string, relevance_reason: string}
 * @phpstan-type Evaluation array{hits: list<EvaluatedResult>, related: list<EvaluatedResult>, material_scope: string, materials_requested: list<string>, materials_found: list<string>, technologies_requested: list<string>, technology_matched: bool, work_types_requested: list<string>, work_types_found: list<string>, work_matched: bool}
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

    /**
     * @param  list<RetrievalResult>  $results
     * @return Evaluation
     */
    public function evaluate(string $question, array $results): array
    {
        $text = $this->retriever->normalizeQuestion($question);
        $materials = $this->retriever->detectMaterials($text);
        $technologies = $this->retriever->detectTechnologies($text);
        $workTypes = $this->retriever->detectWorkTypes($text);

        // Por material: los términos específicos que nombró la consulta.
        $specificRequested = [];

        foreach ($materials as $material => $terms) {
            $specificRequested[$material] = array_values(array_diff($terms, $this->retriever->genericTerms($material)));
        }

        $hits = [];
        $related = [];
        $genericHit = false;

        foreach ($results as $result) {
            $revision = $result['revision'];
            $material = $revision->material?->name;
            $technology = $this->technicalText->technologyName($revision);
            $workType = $revision->workType?->name;

            $technologyOk = $technologies === [] || in_array($technology, $technologies, true);
            $workOk = $workTypes === [] || $this->retriever->workTypeMatches($workType, $workTypes);
            $differences = [];

            if ($materials !== []) {
                if ($material === null || ! isset($materials[$material])) {
                    $related[] = $this->with($result, self::INDIRECT, 'otro material: '.$this->materialName($revision));

                    continue;
                }

                $variantText = $this->retriever->fold($revision->material_variant.' '.$revision->title.' '.$revision->description);

                if ($specificRequested[$material] !== []) {
                    // a. Material específico.
                    if (! $this->retriever->mentions($variantText, $specificRequested[$material])) {
                        $related[] = $this->with($result, self::INDIRECT, sprintf(
                            'otro material específico: se pidió %s y la experiencia es de %s',
                            implode(', ', $specificRequested[$material]),
                            $this->variantName($revision),
                        ));

                        continue;
                    }
                } elseif ($this->retriever->mentions($variantText, $this->specificTerms($material))) {
                    // b. Material genérico y experiencia de una variante específica.
                    $genericHit = true;
                    $differences[] = 'material genérico: la experiencia es de '.$this->variantName($revision);
                }
            } else {
                // c. Sin material.
                if ($technologies === [] && $workTypes === []) {
                    $related[] = $this->with($result, self::INDIRECT, 'la consulta no nombra material, tecnología ni tipo de trabajo');

                    continue;
                }

                if (! $technologyOk || ! $workOk) {
                    $related[] = $this->with($result, self::INDIRECT, implode('; ', array_filter([
                        $technologyOk ? null : 'otra tecnología: '.($technology ?? 'sin indicar'),
                        $workOk ? null : 'otro tipo de trabajo: '.($workType ?? 'sin indicar'),
                    ])));

                    continue;
                }

                $differences[] = 'la consulta no nombra material: la experiencia es de '.$this->technicalText->materialLabel($revision);
            }

            // d y e. Tecnología y tipo de trabajo distintos: sigue siendo evidencia, parcial.
            if (! $technologyOk) {
                $differences[] = 'otra tecnología: '.($technology ?? 'sin indicar');
            }

            if (! $workOk) {
                $differences[] = 'otro tipo de trabajo: '.($workType ?? 'sin indicar');
            }

            $hits[] = $differences === []
                ? $this->with($result, self::EXACT, $this->exactReason($technologies !== [], $workTypes !== []))
                : $this->with($result, self::PARTIAL, implode('; ', $differences));
        }

        // e. Los del tipo de trabajo pedido primero, conservando el orden del retriever.
        if ($workTypes !== []) {
            $hits = [
                ...array_values(array_filter($hits, fn (array $hit): bool => $this->retriever->workTypeMatches($hit['revision']->workType?->name, $workTypes))),
                ...array_values(array_filter($hits, fn (array $hit): bool => ! $this->retriever->workTypeMatches($hit['revision']->workType?->name, $workTypes))),
            ];
        }

        $materialScope = match (true) {
            $materials === [] => 'none',
            array_filter($specificRequested) !== [] => 'exact',
            $genericHit => 'generic',
            default => 'exact',
        };

        return [
            'hits' => $hits,
            'related' => $related,
            'material_scope' => $materialScope,
            'materials_requested' => array_keys($materials),
            'materials_found' => $this->unique(array_map(fn (array $hit): ?string => $hit['revision']->material?->name, $hits)),
            'technologies_requested' => $technologies,
            'technology_matched' => $technologies === [] || array_filter(
                $hits,
                fn (array $hit): bool => in_array($this->technicalText->technologyName($hit['revision']), $technologies, true),
            ) !== [],
            'work_types_requested' => $workTypes,
            'work_types_found' => $this->unique(array_map(fn (array $hit): ?string => $hit['revision']->workType?->name, $hits)),
            'work_matched' => $workTypes === [] || array_filter(
                $hits,
                fn (array $hit): bool => $this->retriever->workTypeMatches($hit['revision']->workType?->name, $workTypes),
            ) !== [],
        ];
    }

    /**
     * @param  RetrievalResult  $result
     * @return EvaluatedResult
     */
    private function with(array $result, string $relevance, string $reason): array
    {
        return [...$result, 'relevance' => $relevance, 'relevance_reason' => $reason];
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

    private function variantName(ExperienceRevision $revision): string
    {
        $variant = trim((string) $revision->material_variant);

        return $variant !== '' ? $variant : $this->materialName($revision);
    }

    private function materialName(ExperienceRevision $revision): string
    {
        return $revision->material->name ?? 'sin material';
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
