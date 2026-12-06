<?php

namespace App\Services\Ai\Retrieval;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Services\Ai\Knowledge\PublishableExperiences;
use App\Services\Ai\Knowledge\RevisionTechnicalText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Recuperación estructurada, sin embeddings (SCRUM-159): busca entre las experiencias
 * publicables (PublishableExperiences) las pertinentes para una consulta, según el
 * material, el tipo de trabajo, la tecnología y las palabras clave que nombra.
 *
 * - Si la consulta nombra materiales, los candidatos se restringen a esos materiales.
 * - Puntaje: material +3 (+1 si la variante coincide con un término nombrado), tipo de
 *   trabajo +2, tecnología +2 (la de la máquina o la de la revisión) y +0,5 por palabra
 *   clave presente en el título o la descripción, con tope de +2.
 * - Se devuelven solo los de puntaje > 0, por puntaje descendente y, ante empate, por
 *   experience_id ascendente, hasta max_results.
 *
 * Cada resultado conserva la experiencia y su revisión vigente aprobada exactas (sus ids
 * son la referencia de trazabilidad). El modelo nunca accede a la base: recibe solo el
 * texto de RevisionTechnicalText que arma SCRUM-160.
 *
 * HybridRetriever (SCRUM-203) le suma, si está activa, la recuperación vectorial con el
 * mismo formato de resultado, y SCRUM-164 decide si los resultados alcanzan como evidencia.
 *
 * Los candidatos se traen en una sola consulta (con todo precargado) y se puntúan en
 * memoria. Con muchos datos y sin material nombrado eso no escala; la búsqueda vectorial
 * es la que escala (docs/ai/recuperacion.md).
 */
class StructuredRetriever
{
    /**
     * Clasificación léxica acotada para evaluar evidencia. La recuperación conserva
     * detect() y su ranking. Las cláusulas se devuelven solo si son evaluables por separado.
     *
     * @return array{mode: string, clauses: list<string>, combined_work: bool}
     */
    public function evidenceIntent(string $question): array
    {
        $text = trim($this->normalizeQuestion($question), " \t\r\n?!");
        $materials = $this->detectMaterials($text);
        $work = $this->detectWorkTypes($text);
        $technologies = $this->detectTechnologies($text);
        $combinedWork = preg_match('/\b(?:corte y grabado|cortar y grabar|grabado y corte|grabar y cortar)\b/', $text) === 1
            && in_array('Corte', $work, true) && in_array('Grabado', $work, true)
            && array_diff($work, ['Corte', 'Grabado', 'Corte y grabado']) === [];
        $mode = match (true) {
            preg_match('/^(?:que es|que son|que significa|en que consiste)\b/', $text) === 1 => 'conceptual',
            $this->hasExcludedCriteria($text) => 'ambiguous',
            $this->hasUnknownMaterial($text) => $materials === [] ? 'unknown_material' : 'ambiguous',
            preg_match('/\b(?:comparar|compara|comparacion|versus|vs\.?|frente a)\b/', $text) === 1 => 'comparison',
            preg_match('/\bo\b/', $text) === 1 => 'alternative',
            default => 'simple',
        };

        $clauses = match ($mode) {
            'comparison' => $this->comparisonClauses($text),
            'alternative' => $this->alternativeClauses($text),
            default => [],
        };

        $elementCount = 0;
        foreach ($materials as $material => $terms) {
            $elementCount += max(1, count(array_diff($terms, $this->genericTerms($material))));
        }

        $sharedComparison = $mode === 'comparison' && $clauses === []
            && $this->hasSharedComparison($text, $work !== [] || $technologies !== []);

        if (($mode === 'alternative' && $clauses === [])
            || ($mode === 'comparison' && $clauses === [] && ! $sharedComparison)
            || ($clauses === [] && (count($technologies) > 1 || (count($work) > 1 && ! $combinedWork))
                && in_array($mode, ['simple', 'comparison'], true))) {
            $mode = 'ambiguous';
        } elseif ($mode === 'simple') {
            $mode = match (true) {
                $materials === [] => 'unspecified_material',
                $elementCount > 1 || $combinedWork => 'joint',
                default => 'simple',
            };
        }

        return ['mode' => $mode, 'clauses' => $clauses, 'combined_work' => $combinedWork];
    }

    private function hasExcludedCriteria(string $text): bool
    {
        if (preg_match('/\b(?:no|excepto|salvo|excluir|excluyendo|en lugar de|en vez de)\b/', $text) === 1) {
            return true;
        }

        preg_match_all('/\bsin\s+(?:(?:usar|utilizar|el|la|los|las|material|tecnologia)\s+)*([a-z0-9-]+)/', $text, $matches);

        foreach ($matches[1] as $term) {
            if ($this->detectMaterials($term) !== [] || $this->detectWorkTypes($term) !== [] || $this->detectTechnologies($term) !== []) {
                return true;
            }
        }

        return false;
    }

    private function hasSharedComparison(string $text, bool $hasTechnicalCriteria): bool
    {
        if (preg_match('/\bo\b/', $text) === 1) {
            return false;
        }

        $parts = preg_split('/\s+(?:versus|vs\.?|frente a)\s+/', $text) ?: [];

        if (count($parts) > 1 && $hasTechnicalCriteria) {
            return false;
        }

        if (count($parts) === 1) {
            $parts = explode(' y ', $text);
        }

        if (count($parts) !== 2) {
            return false;
        }

        $left = $this->detectMaterials($parts[0]);
        $right = $this->detectMaterials($parts[1]);

        return count($left) === 1 && count($right) === 1 && $left !== $right
            && (! $hasTechnicalCriteria || ($this->detectTechnologies($parts[0]) === [] && $this->detectWorkTypes($parts[1]) === []));
    }

    private function hasUnknownMaterial(string $text): bool
    {
        $knownOutsideCatalog = $this->stringList(config('ai.retrieval.unrecognized_material_terms', []));

        foreach ($knownOutsideCatalog as $term) {
            if ($this->mentions($text, [$term]) && $this->detectMaterials($term) === []) {
                return true;
            }
        }

        if (preg_match('/\b(?:material (?:llamado|denominado) |(?:placa|lamina|plancha) de )([a-z][a-z0-9-]*)(?=\s+(?:con|para)\b|[,.]|$)/', $text, $match) !== 1) {
            return false;
        }

        return ! in_array($match[1], ['descarte', 'prueba', 'pruebas', 'muestra', 'muestras', 'las', 'los'], true)
            && $this->detectMaterials($match[1]) === [];
    }

    /** @return list<string> */
    private function comparisonClauses(string $text): array
    {
        $parts = preg_split('/\s+(?:versus|vs\.?|frente a)\s+/', $text) ?: [];

        if (count($parts) !== 2 || preg_match('/\bo\b/', $text) === 1) {
            return [];
        }

        foreach ($parts as $part) {
            if (count($this->detectMaterials($part)) !== 1
                || count($this->detectWorkTypes($part)) !== 1
                || count($this->detectTechnologies($part)) !== 1) {
                return [];
            }
        }

        return $parts;
    }

    /** @return list<string> */
    private function alternativeClauses(string $text): array
    {
        if (preg_match('/^(\w+) ([a-z]+) o ([a-z]+)( con [a-z0-9]+)?$/', $text, $matches) !== 1
            || count($this->detectWorkTypes($matches[1])) !== 1) {
            return [];
        }

        $left = $this->detectMaterials($matches[2]);
        $right = $this->detectMaterials($matches[3]);
        $qualifier = $matches[4] ?? '';

        if (count($left) !== 1 || count($right) !== 1 || $left === $right
            || ($qualifier !== '' && count($this->detectTechnologies($qualifier)) !== 1)) {
            return [];
        }

        return [$matches[1].' '.$matches[2].$qualifier, $matches[1].' '.$matches[3].$qualifier];
    }

    /** @return list<string> */
    public function objectForms(string $material): array
    {
        return $this->termGroups('object_forms')[$material] ?? [];
    }

    public const MATERIAL_SCORE = 3.0;

    public const VARIANT_SCORE = 1.0;

    public const WORK_TYPE_SCORE = 2.0;

    public const TECHNOLOGY_SCORE = 2.0;

    public const KEYWORD_SCORE = 0.5;

    public const KEYWORD_MAX_SCORE = 2.0;

    public function __construct(
        private readonly PublishableExperiences $publishable,
        private readonly RevisionTechnicalText $technicalText,
    ) {}

    /**
     * @return list<array{experience: Experience, revision: ExperienceRevision, score: float, matched: array{materials: list<string>, work_types: list<string>, technologies: list<string>, keywords: list<string>}}>
     */
    public function retrieve(string $question, ?int $limit = null): array
    {
        $limit ??= $this->maxResults();

        if ($limit <= 0) {
            return [];
        }

        $detection = $this->detect($question);
        $materials = $detection['materials'];

        $query = $this->publishable->query();

        if ($materials !== []) {
            $names = array_keys($materials);
            $query->whereHas('latestRevision.material', fn (Builder $material) => $material->whereIn('name', $names));
        }

        $results = [];

        foreach ($query->get() as $experience) {
            $revision = $this->publishable->revisionFor($experience);

            if ($revision === null) {
                continue;
            }

            ['score' => $score, 'matched' => $matched] = $this->scoreRevision($revision, $detection);

            if ($score > 0) {
                $results[] = ['experience' => $experience, 'revision' => $revision, 'score' => $score, 'matched' => $matched];
            }
        }

        usort($results, fn (array $a, array $b): int => [$b['score'], $a['experience']->id] <=> [$a['score'], $b['experience']->id]);

        return array_slice($results, 0, $limit);
    }

    /**
     * Qué nombra la consulta: materiales (con los términos que los nombraron), tipos de
     * trabajo, tecnologías y palabras clave. Lo usan retrieve() y HybridRetriever (SCRUM-203)
     * para calcular el matched de los resultados vectoriales con la misma detección.
     *
     * @return array{materials: array<string, list<string>>, work_types: list<string>, technologies: list<string>, keywords: list<string>}
     */
    public function detect(string $question): array
    {
        $text = $this->normalizeQuestion($question);

        return [
            'materials' => $this->detectMaterials($text),
            'work_types' => $this->detectWorkTypes($text),
            'technologies' => $this->detectTechnologies($text),
            'keywords' => $this->keywords($text),
        ];
    }

    /**
     * Puntaje y coincidencias de una revisión para lo que detectó detect().
     *
     * @param  array{materials: array<string, list<string>>, work_types: list<string>, technologies: list<string>, keywords: list<string>}  $detection
     * @return array{score: float, matched: array{materials: list<string>, work_types: list<string>, technologies: list<string>, keywords: list<string>}}
     */
    public function scoreRevision(ExperienceRevision $revision, array $detection): array
    {
        $materials = $detection['materials'];
        $variantTerms = $materials !== [] ? array_merge(...array_values($materials)) : [];
        $matched = ['materials' => [], 'work_types' => [], 'technologies' => [], 'keywords' => []];
        $score = 0.0;

        $material = $revision->material?->name;

        if ($material !== null && isset($materials[$material])) {
            $matched['materials'][] = $material;
            $score += self::MATERIAL_SCORE;

            if ($this->containsAny($this->fold((string) $revision->material_variant), $variantTerms)) {
                $score += self::VARIANT_SCORE;
            }
        }

        $workType = $revision->workType?->name;

        if ($workType !== null && $this->workTypeMatches($workType, $detection['work_types'])) {
            $matched['work_types'][] = $workType;
            $score += self::WORK_TYPE_SCORE;
        }

        $technology = $this->technicalText->technologyName($revision);

        if ($technology !== null && in_array($technology, $detection['technologies'], true)) {
            $matched['technologies'][] = $technology;
            $score += self::TECHNOLOGY_SCORE;
        }

        $haystack = $this->fold($revision->title.' '.$revision->description);

        foreach ($detection['keywords'] as $keyword) {
            if ($this->containsAny($haystack, [$keyword])) {
                $matched['keywords'][] = $keyword;
            }
        }

        $score += min(self::KEYWORD_MAX_SCORE, count($matched['keywords']) * self::KEYWORD_SCORE);

        return ['score' => $score, 'matched' => $matched];
    }

    /**
     * Materiales nombrados: nombre del catálogo → términos que lo nombraron.
     *
     * @return array<string, list<string>>
     */
    public function detectMaterials(string $foldedText): array
    {
        $found = [];

        foreach ($this->termGroups('materials') as $name => $terms) {
            $matches = array_values(array_filter($terms, fn (string $term): bool => $this->containsAny($foldedText, [$term])));

            if ($matches !== []) {
                $found[$name] = $matches;
            }
        }

        return $found;
    }

    /**
     * Tipos de trabajo nombrados (por raíz al comienzo de una palabra). Si aparecen las
     * raíces de corte y de grabado, también "Corte y grabado". Las palabras de
     * work_type_exclusions no cuentan: "marca" (de máquina) no es Marcado.
     *
     * @return list<string>
     */
    public function detectWorkTypes(string $foldedText): array
    {
        $found = [];

        foreach ($this->stringList(config('ai.retrieval.work_type_exclusions', [])) as $excluded) {
            $foldedText = (string) preg_replace('/\b'.preg_quote($this->fold($excluded), '/').'\b/', ' ', $foldedText);
        }

        foreach ($this->termGroups('work_types') as $name => $roots) {
            foreach ($roots as $root) {
                if (preg_match('/\b'.preg_quote($root, '/').'/', $foldedText) === 1) {
                    $found[] = $name;

                    break;
                }
            }
        }

        if (in_array('Corte', $found, true) && in_array('Grabado', $found, true)) {
            $found[] = 'Corte y grabado';
        }

        return $found;
    }

    /**
     * Si el tipo de trabajo de una experiencia coincide con alguno de los pedidos.
     * "Corte y grabado" coincide con Corte y con Grabado (lo usa también EvidenceEvaluator).
     *
     * @param  list<string>  $requested
     */
    public function workTypeMatches(?string $workType, array $requested): bool
    {
        if ($workType === null || $requested === []) {
            return false;
        }

        if (in_array($workType, $requested, true)) {
            return true;
        }

        return $workType === 'Corte y grabado'
            && (in_array('Corte', $requested, true) || in_array('Grabado', $requested, true));
    }

    /**
     * Términos de un material que son solo otro nombre del material genérico (su nombre
     * en el catálogo y material_aliases): "pmma" o "plexiglas" son acrílico, no una variante.
     *
     * @return list<string>
     */
    public function genericTerms(string $material): array
    {
        $aliases = config('ai.retrieval.material_aliases', []);
        $aliases = is_array($aliases) ? $this->stringList($aliases[$material] ?? []) : [];

        return array_values(array_unique(array_map(fn (string $term): string => $this->fold($term), [$material, ...$aliases])));
    }

    /**
     * Si el texto (ya normalizado) contiene alguno de los términos como palabra completa.
     *
     * @param  list<string>  $terms
     */
    public function mentions(string $foldedText, array $terms): bool
    {
        return $this->containsAny($foldedText, $terms);
    }

    /** @return list<string> */
    public function detectTechnologies(string $foldedText): array
    {
        $found = [];

        foreach ($this->termGroups('technologies') as $name => $terms) {
            if ($this->containsAny($foldedText, $terms)) {
                $found[] = $name;
            }
        }

        return $found;
    }

    /**
     * Palabras de 3 letras o más que no son stopwords ni números, sin repetir.
     *
     * @return list<string>
     */
    public function keywords(string $foldedText): array
    {
        $stopwords = $this->stringList(config('ai.retrieval.stopwords', []));
        $words = preg_split('/[^a-z0-9]+/', $foldedText, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter(
            $words,
            fn (string $word): bool => strlen($word) >= 3 && ! ctype_digit($word) && ! in_array($word, $stopwords, true),
        )));
    }

    /**
     * La consulta como la usa la detección: fold() y, después, las abreviaturas de
     * retrieval.term_expansions reemplazadas por la palabra completa (SCRUM-203). "inox"
     * pasa a "inoxidable", así coincide con la variante "Acero inoxidable" de la experiencia,
     * que se compara por palabra completa. La usan también EvidenceEvaluator y TopicGuard.
     */
    public function normalizeQuestion(string $question): string
    {
        $text = $this->fold($question);
        $expansions = config('ai.retrieval.term_expansions', []);

        if (! is_array($expansions)) {
            return $text;
        }

        foreach ($expansions as $short => $full) {
            if (is_string($short) && is_string($full) && trim($short) !== '') {
                $replacement = $this->fold($full);
                $text = (string) preg_replace_callback('/\b'.preg_quote($this->fold($short), '/').'\b/', fn (): string => $replacement, $text);
            }
        }

        return $text;
    }

    /**
     * Minúsculas y sin tildes (adaptado de TifTEST).
     */
    public function fold(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }

    /**
     * Palabra completa, admitiendo plural: "uv" no coincide con "uva" ni "oro" con "poroso".
     *
     * @param  list<string>  $terms
     */
    private function containsAny(string $foldedText, array $terms): bool
    {
        foreach ($terms as $term) {
            $stem = preg_quote(rtrim($term, 's'), '/');

            if ($stem !== '' && preg_match("/\\b{$stem}(s|es)?\\b/", $foldedText) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, list<string>>
     */
    private function termGroups(string $key): array
    {
        $groups = config("ai.retrieval.{$key}", []);
        $result = [];

        if (! is_array($groups)) {
            return [];
        }

        foreach ($groups as $name => $terms) {
            if (is_string($name) && is_array($terms)) {
                $result[$name] = array_map(fn (string $term): string => $this->fold($term), $this->stringList($terms));
            }
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    private function stringList(mixed $values): array
    {
        return is_array($values) ? array_values(array_filter($values, 'is_string')) : [];
    }

    private function maxResults(): int
    {
        $max = config('ai.retrieval.max_results', 5);

        return is_numeric($max) ? (int) $max : 5;
    }
}
