<?php

namespace App\Services\Ai\Conversation;

use App\Services\Ai\Knowledge\PublishableExperiences;
use App\Services\Ai\RagService;
use App\Services\Ai\Retrieval\StructuredRetriever;
use App\Services\Ai\TopicGuard;
use Illuminate\Database\Eloquent\Builder;

/**
 * Un turno del asistente conversacional (laboratorio). Recibe el mensaje y la ficha del
 * trabajo de la persona, y devuelve la respuesta del contrato y la ficha actualizada:
 *
 * 1. Controles de RagService::guard() (vacía, datos que no se pueden enviar, texto de control).
 * 2. Si no hay un trabajo en curso y TopicGuard no la reconoce, el modelo decide si la
 *    consulta es de láser (modo hybrid). Si no lo es, se responde fuera de tema.
 * 3. QueryInterpreter extrae los datos del mensaje (reglas + IA validada) y la intención.
 *    Una pregunta de láser que no pide parámetros (cómo funciona, seguridad, fallas,
 *    software…) o que no aporta datos del trabajo se responde con conocimiento general
 *    (GeneralAnswerer, status general), sin cifras de configuración.
 * 4. La ficha se actualiza: un trabajo nuevo empieza de cero; una corrección del material
 *    borra la variante y el recubrimiento; lo preguntado no se vuelve a preguntar.
 * 5. ClarificationPolicy decide si falta un dato crítico: status clarification con las
 *    preguntas.
 * 6. Con la ficha completa (o sin más rondas), Laravel arma una consulta canónica con términos
 *    del catálogo, aplica las equivalencias de trabajo y las advertencias, y RagService
 *    responde con las experiencias aprobadas.
 *
 * La ficha nunca sale de Laravel completa: el modelo recibe solo la ficha en texto, la
 * consulta original sanitizada y el contexto de experiencias.
 *
 * @phpstan-import-type State from ConversationState
 * @phpstan-import-type RagResponse from RagService
 *
 * @phpstan-type Turn array{response: RagResponse, state: State}
 */
class ConversationalAssistant
{
    public function __construct(
        private readonly RagService $rag,
        private readonly QueryInterpreter $interpreter,
        private readonly ClarificationPolicy $policy,
        private readonly TopicGuard $topicGuard,
        private readonly PublishableExperiences $publishable,
        private readonly StructuredRetriever $retriever,
        private readonly GeneralAnswerer $general,
    ) {}

    /**
     * @return Turn
     */
    public function turn(string $question, mixed $stored): array
    {
        $state = ConversationState::normalize($stored);

        $early = $this->rag->guard($question);
        if ($early !== null) {
            return ['response' => $early, 'state' => $state];
        }

        $message = $this->rag->sanitizedQuestion($question);
        $pending = $state['pending'];
        $inScope = $this->topicGuard->check($question)['topic'] === TopicGuard::IN_SCOPE;

        if ($pending === [] && ! ConversationState::hasTopic($state) && ! $inScope) {
            return $this->generalOrOutOfScope($question, $message, $state, classify: true);
        }

        $parsed = $this->interpreter->interpret($message, $state, $this->pendingTexts($state));
        $answersPending = $parsed['unknown'] || array_filter($pending, fn (string $slot): bool => $parsed['slots'][$slot] !== null) !== [];

        // Otra pregunta de láser: se responde y la ficha (con su pregunta pendiente) queda como estaba.
        if ($parsed['intent'] === 'general' && ! $answersPending) {
            return $this->generalOrOutOfScope($question, $message, $state, classify: ! $inScope);
        }

        if ($pending === [] && ! $parsed['found']) {
            return $this->generalOrOutOfScope($question, $message, $state, classify: ! $inScope);
        }

        $state = $this->merge($state, $parsed, $message);
        $questions = $this->policy->next($state);

        if ($questions !== []) {
            $state['pending'] = array_values(array_map(fn (array $item): string => $item['slot'], $questions));
            $state['rounds']++;
            $state['updated_at'] = time();

            return [
                'response' => $this->rag->clarification($question, ['questions' => $questions, 'round' => $state['rounds']], $this->interpretation($state, [])),
                'state' => $state,
            ];
        }

        $state['pending'] = [];
        $state['updated_at'] = time();

        [$retrieval, $notes] = $this->retrievalQuestion($state);
        $notes = array_values(array_unique([...$notes, ...$this->policy->advisories($state, $message.' '.($state['origin_question'] ?? ''))]));

        $response = $this->rag->respondToTask(
            $question,
            $retrieval,
            $state['origin_question'] ?? $message,
            ConversationState::taskText($state, $notes),
            $this->interpretation($state, $notes),
        );

        return ['response' => $response, 'state' => $state];
    }

    /**
     * Pregunta de láser respondida con conocimiento general, o fuera de tema. Si TopicGuard no
     * la reconoció ($classify), el modelo decide si es de láser. Si el modelo no responde o su
     * texto no se verifica, se responde como una consulta aislada (RagService::query()).
     *
     * @param  State  $state
     * @return Turn
     */
    private function generalOrOutOfScope(string $question, string $message, array $state, bool $classify): array
    {
        $hybrid = config('ai.conversation.interpreter', 'hybrid') === 'hybrid';

        if ($classify && (! $hybrid || ! $this->general->isLaserTopic($message))) {
            return $this->standalone($question, $state);
        }

        $reply = $this->general->answer($message, $state);

        if ($reply === null) {
            return $this->standalone($question, $state);
        }

        $interpretation = ConversationState::hasTopic($state)
            ? ['summary' => ConversationState::summary($state), 'unknown' => [], 'notes' => []]
            : null;

        return ['response' => $this->rag->general($question, $reply['text'], $reply['provider'], $interpretation), 'state' => $state];
    }

    /**
     * Consulta que no aporta datos del trabajo: se responde como una consulta aislada y la
     * ficha queda como estaba.
     *
     * @param  State  $state
     * @return Turn
     */
    private function standalone(string $question, array $state): array
    {
        return ['response' => $this->rag->query($question), 'state' => $state];
    }

    /**
     * @param  State  $state
     * @param  array{slots: array<string, ?string>, unknown: bool, new_topic: ?bool, found: bool}  $parsed
     * @return State
     */
    private function merge(array $state, array $parsed, string $message): array
    {
        $slots = $parsed['slots'];
        $current = $state['slots'];
        $pending = $state['pending'];

        $changedMaterial = $slots['material'] !== null && $current['material'] !== null && $slots['material'] !== $current['material'];
        // Trabajo nuevo: la IA lo indica sin una pregunta pendiente, o el mensaje cambia de material
        // y trae un trabajo (aunque haya preguntas pendientes, la persona planteó otra cosa).
        $newTopic = ConversationState::hasTopic($state) && (
            ($pending === [] && $parsed['new_topic'] === true)
            || ($changedMaterial && $slots['work'] !== null)
            || ($pending === [] && $changedMaterial && count(preg_split('/\s+/u', trim($message)) ?: []) >= 4)
        );

        if ($newTopic) {
            $state = ConversationState::empty();
            $current = $state['slots'];
        } else {
            if ($changedMaterial) {
                $current['variant'] = null;
                $current['coating'] = null;
                $state['asked'] = array_values(array_diff($state['asked'], ['variant', 'coating']));
            }

            $state['asked'] = array_values(array_unique([...$state['asked'], ...$pending]));
        }

        foreach (ConversationState::SLOTS as $slot) {
            if ($slots[$slot] !== null) {
                $current[$slot] = $slots[$slot];
            }
        }

        // El recubrimiento solo cuenta para los materiales que lo requieren (por ejemplo, metal).
        if ($current['material'] !== null && ! in_array($current['material'], (array) config('ai.conversation.coating_required', []), true)) {
            $current['coating'] = null;
        }

        $state['slots'] = $current;

        if (! $newTopic) {
            foreach ($pending as $slot) {
                if ($current[$slot] === null) {
                    $state['unknown'][] = $slot;
                }
            }
        }

        $state['unknown'] = array_values(array_unique(array_filter($state['unknown'], fn (string $slot): bool => $current[$slot] === null)));
        $state['pending'] = [];
        $state['origin_question'] ??= $message;

        return $state;
    }

    /**
     * Consulta canónica para la recuperación, con términos del catálogo: trabajo, material o
     * variante, láser y, si la pieza es cilíndrica, palabras de piezas parecidas.
     *
     * @param  State  $state
     * @return array{string, list<string>}
     */
    private function retrievalQuestion(array $state): array
    {
        $slots = $state['slots'];
        $notes = [];
        $work = $slots['work'];
        $material = $slots['material'];

        $equivalent = $material !== null && $work !== null ? config("ai.conversation.work_equivalences.{$material}.{$work}") : null;
        if (is_string($equivalent) && $equivalent !== '' && ! $this->hasPublishable($material, $work) && $this->hasPublishable($material, $equivalent)) {
            $work = $equivalent;
            $notes[] = (string) config('ai.conversation.equivalence_note');
        }

        $parts = [];

        if ($work !== null) {
            $parts[] = mb_strtolower($work);
        }

        if ($material !== null) {
            $parts[] = $slots['variant'] ?? $this->retriever->fold($material);
        }

        if ($slots['technology'] !== null) {
            $parts[] = 'con laser '.$this->retriever->fold($slots['technology']);
        }

        if ($slots['shape'] === 'cilindrica') {
            $keywords = array_filter((array) config('ai.conversation.cylindrical_keywords', []), 'is_string');
            if ($keywords !== []) {
                $parts[] = implode(' ', $keywords);
            }
        }

        return [implode(' ', $parts), array_values(array_filter($notes))];
    }

    private function hasPublishable(string $material, string $work): bool
    {
        return $this->publishable->query()
            ->whereHas('latestRevision.material', fn (Builder $query) => $query->where('name', $material))
            ->whereHas('latestRevision.workType', fn (Builder $query) => $query->where('name', $work))
            ->exists();
    }

    /**
     * @param  State  $state
     * @param  list<string>  $notes
     * @return array{summary: string, unknown: list<string>, notes: list<string>}
     */
    private function interpretation(array $state, array $notes): array
    {
        return [
            'summary' => ConversationState::summary($state),
            'unknown' => ConversationState::unknownLabels($state),
            'notes' => $notes,
        ];
    }

    /**
     * Texto de las preguntas pendientes, para que la IA interprete la respuesta.
     *
     * @param  State  $state
     * @return list<string>
     */
    private function pendingTexts(array $state): array
    {
        $texts = [];

        foreach ($state['pending'] as $slot) {
            $config = $slot === 'variant'
                ? config('ai.conversation.variant_questions.'.$state['slots']['material'])
                : config('ai.conversation.questions.'.$slot);

            if (is_array($config) && is_string($config['text'] ?? null)) {
                $texts[] = $config['text'];
            }
        }

        return $texts;
    }
}
