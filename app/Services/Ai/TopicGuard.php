<?php

namespace App\Services\Ai;

use App\Services\Ai\Retrieval\StructuredRetriever;

/**
 * Decide si una consulta es del dominio de Comunidad Láser (SCRUM-196), sin llamar al
 * modelo, sin peticiones HTTP y sin consultar la base. Guía: docs/ai/fuera-de-tema.md.
 *
 * Reglas, en este orden (términos en config('ai.topic'), con la misma normalización que
 * StructuredRetriever: minúsculas y sin tildes):
 * 1. in_scope si menciona un material del catálogo o un alias (detectMaterials), una
 *    tecnología (detectTechnologies) o un término fuerte del oficio (strong_terms). Un tipo
 *    de trabajo junto a un término fuerte también ("¿cómo grabar más rápido con LightBurn?").
 * 2. in_scope si menciona un término débil (potencia, velocidad, humo…) junto a un tipo de
 *    trabajo o a otro término débil, y no hay contexto ajeno (off_topic_context). Esta regla
 *    viene de TifTEST: cubre las preguntas de concepto, diagnóstico y seguridad
 *    ("¿cómo influye la potencia en el grabado?").
 * 3. related si menciona un tema cercano que no es la especialidad (related_terms: CNC,
 *    impresión 3D, Arduino…) → aviso out_of_scope_related.
 * 4. out_of_scope en cualquier otro caso → aviso out_of_scope. Incluye un tipo de trabajo
 *    solo ("grabar un video", "cortar el pasto", "marcar un gol"): no alcanza para estar
 *    en tema.
 *
 * SCRUM-160 llama a check() ANTES de EvidenceStatus::assess(). Si la consulta no es
 * in_scope, devuelve el aviso sin recuperar experiencias ni llamar al modelo. Como toda
 * respuesta, lleva igual la advertencia permanente que agrega RagService (SCRUM-170).
 */
class TopicGuard
{
    public const IN_SCOPE = 'in_scope';

    public const RELATED = 'related';

    public const OUT_OF_SCOPE = 'out_of_scope';

    public function __construct(
        private readonly StructuredRetriever $retriever,
    ) {}

    /**
     * @return array{topic: string, notice: ?string}
     */
    public function check(string $question): array
    {
        $text = $this->retriever->normalizeQuestion($question);

        if (trim($text) === '') {
            return $this->outOfScope();
        }

        if (
            $this->retriever->detectMaterials($text) !== []
            || $this->retriever->detectTechnologies($text) !== []
            || $this->mentionsAny($text, $this->terms('strong_terms'))
        ) {
            return ['topic' => self::IN_SCOPE, 'notice' => null];
        }

        $weak = count(array_filter($this->terms('weak_terms'), fn (string $term): bool => $this->mentionsAny($text, [$term])));
        $hasWork = $this->retriever->detectWorkTypes($text) !== [];

        if ($weak > 0 && ($hasWork || $weak >= 2) && ! $this->mentionsAny($text, $this->terms('off_topic_context'))) {
            return ['topic' => self::IN_SCOPE, 'notice' => null];
        }

        if ($this->mentionsAny($text, $this->terms('related_terms'))) {
            return ['topic' => self::RELATED, 'notice' => $this->message('out_of_scope_related')];
        }

        return $this->outOfScope();
    }

    /**
     * @return array{topic: string, notice: ?string}
     */
    private function outOfScope(): array
    {
        return ['topic' => self::OUT_OF_SCOPE, 'notice' => $this->message('out_of_scope')];
    }

    /**
     * Palabra completa (admite plural) o, si el término termina en *, comienzo de palabra.
     *
     * @param  list<string>  $terms
     */
    private function mentionsAny(string $foldedText, array $terms): bool
    {
        foreach ($terms as $term) {
            if (str_ends_with($term, '*')) {
                $prefix = preg_quote(rtrim($term, '*'), '/');

                if ($prefix !== '' && preg_match("/(?<![a-z0-9]){$prefix}/", $foldedText) === 1) {
                    return true;
                }
            } elseif ($this->retriever->mentions($foldedText, [$term])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function terms(string $key): array
    {
        $terms = config("ai.topic.{$key}", []);

        if (! is_array($terms)) {
            return [];
        }

        return array_values(array_map(
            fn (string $term): string => $this->retriever->fold($term),
            array_filter($terms, 'is_string'),
        ));
    }

    private function message(string $key): string
    {
        return (string) config("ai.messages.{$key}");
    }
}
