<?php

namespace App\Services\Ai\Conversation;

use App\Services\Ai\Retrieval\StructuredRetriever;

/**
 * Decide, con reglas de Laravel y no con la IA, si falta un dato crítico del trabajo antes de
 * buscar experiencias, y qué advertencias corresponden (asistente conversacional).
 *
 * Datos críticos, en orden de prioridad: material, tipo de trabajo, variante (solo para los
 * materiales de config('ai.conversation.variant_required'), por ejemplo el tipo de metal),
 * recubrimiento (solo si la pieza es cilíndrica y el material está en coating_required) y
 * tipo de láser. El rotativo es opcional: se pregunta solo si la pieza es cilíndrica y entra
 * en una ronda que ya tiene otra pregunta.
 *
 * Un dato ya preguntado no se vuelve a preguntar, aunque la persona no lo haya respondido.
 * Como máximo max_rounds rondas por tema y questions_per_round preguntas por ronda; después
 * el asistente responde con lo que sabe y avisa qué quedó sin confirmar. Una consulta que ya
 * trae los datos críticos no recibe preguntas.
 *
 * @phpstan-import-type State from ConversationState
 *
 * @phpstan-type Question array{slot: string, text: string, options: list<string>}
 */
class ClarificationPolicy
{
    public function __construct(private readonly StructuredRetriever $retriever) {}

    /**
     * Preguntas de la próxima ronda, o [] si hay que responder.
     *
     * @param  State  $state
     * @return list<Question>
     */
    public function next(array $state): array
    {
        if ($state['rounds'] >= max(0, (int) config('ai.conversation.max_rounds', 2))) {
            return [];
        }

        $perRound = max(1, (int) config('ai.conversation.questions_per_round', 2));
        $missing = array_values(array_filter($this->required($state), fn (string $slot): bool => ! in_array($slot, $state['asked'], true)));

        if ($missing === []) {
            return [];
        }

        $slots = array_slice($missing, 0, $perRound);

        if (count($slots) < $perRound && $this->rotaryRelevant($state) && ! in_array('rotary', $state['asked'], true)) {
            $slots[] = 'rotary';
        }

        $questions = [];
        foreach ($slots as $slot) {
            $question = $this->question($slot, $state);

            if ($question !== null) {
                $questions[] = $question;
            }
        }

        return $questions;
    }

    /**
     * Advertencias por la combinación de material, láser y recubrimiento, y por palabras de la
     * consulta (por ejemplo PVC).
     *
     * @param  State  $state
     * @return list<string>
     */
    public function advisories(array $state, string $text): array
    {
        $slots = $state['slots'];
        $notes = [];

        foreach ((array) config('ai.conversation.advisories', []) as $rule) {
            if (! is_array($rule) || ! is_string($rule['message'] ?? null)) {
                continue;
            }

            $coatingRule = $rule['coating'] ?? null;

            if (($rule['material'] ?? null) === $slots['material']
                && in_array($slots['technology'], (array) ($rule['technologies'] ?? []), true)
                && ($coatingRule === null || in_array($slots['coating'], (array) $coatingRule, true))) {
                $notes[] = $rule['message'];
            }
        }

        $folded = $this->retriever->fold($text);
        foreach ((array) config('ai.conversation.keyword_advisories', []) as $keyword => $message) {
            if (is_string($keyword) && is_string($message) && preg_match('/\b'.preg_quote($this->retriever->fold($keyword), '/').'\b/', $folded) === 1) {
                $notes[] = $message;
            }
        }

        if ($slots['coating'] === 'pintado' && in_array($slots['material'], (array) config('ai.conversation.coating_required', []), true)) {
            $notes[] = (string) config('ai.conversation.coated_note');
        }

        if ($slots['shape'] === 'cilindrica' && $slots['rotary'] === 'no' && in_array($slots['technology'], ['Diodo', 'CO2'], true)) {
            $notes[] = (string) config('ai.conversation.no_rotary_note');
        }

        return array_values(array_unique(array_filter($notes, fn (string $note): bool => trim($note) !== '')));
    }

    /**
     * @param  State  $state
     * @return list<string>
     */
    private function required(array $state): array
    {
        $slots = $state['slots'];
        $required = [];

        foreach (['material', 'work'] as $slot) {
            if ($slots[$slot] === null) {
                $required[] = $slot;
            }
        }

        $material = $slots['material'];

        if ($material !== null && $slots['variant'] === null
            && in_array($material, (array) config('ai.conversation.variant_required', []), true)) {
            $required[] = 'variant';
        }

        if ($material !== null && $slots['coating'] === null && $slots['shape'] === 'cilindrica'
            && in_array($material, (array) config('ai.conversation.coating_required', []), true)) {
            $required[] = 'coating';
        }

        if ($slots['technology'] === null) {
            $required[] = 'technology';
        }

        return $required;
    }

    /** @param State $state */
    private function rotaryRelevant(array $state): bool
    {
        return $state['slots']['shape'] === 'cilindrica' && $state['slots']['rotary'] === null;
    }

    /**
     * @param  State  $state
     * @return Question|null
     */
    private function question(string $slot, array $state): ?array
    {
        $config = $slot === 'variant'
            ? config('ai.conversation.variant_questions.'.$state['slots']['material'])
            : config('ai.conversation.questions.'.$slot);

        if (! is_array($config) || ! is_string($config['text'] ?? null) || trim($config['text']) === '') {
            return null;
        }

        $options = array_values(array_filter((array) ($config['options'] ?? []), fn (mixed $option): bool => is_string($option) && trim($option) !== ''));

        return ['slot' => $slot, 'text' => $config['text'], 'options' => $options];
    }
}
