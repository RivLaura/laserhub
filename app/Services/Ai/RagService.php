<?php

namespace App\Services\Ai;

use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\Knowledge\RevisionTechnicalText;
use Illuminate\Support\Facades\Log;

/**
 * Estrategia RAG (SCRUM-160): responde una consulta usando como fuente interna solo las
 * experiencias aprobadas y pertinentes. Guía: docs/ai/rag.md.
 *
 * Flujo:
 * 1. TopicGuard (SCRUM-196): si la consulta no es del dominio, se responde con su aviso,
 *    sin recuperar experiencias ni llamar al modelo.
 * 2. EvidenceStatus::assess() (SCRUM-159/164/165): recupera, evalúa y clasifica.
 *    EvidenceNotice (SCRUM-166) arma el aviso. Con insufficient no se llama al modelo
 *    (RF19: la insuficiencia se informa antes de cualquier orientación), salvo que esté
 *    habilitada la orientación adicional (SCRUM-198, config('ai.orientation')): entonces
 *    el modelo redacta una orientación general sin contexto ni fuentes, que se presenta
 *    después del aviso con origin ai_orientation. Si falla, se omite.
 * 3. Laravel selecciona campos completos sanitizados dentro de max_context_tokens,
 *    vuelve a evaluar su cobertura y asigna [E1], [E2]… a las fuentes efectivas.
 *
 * El modelo nunca accede a la base: solo recibe el contexto que arma Laravel, y AiManager
 * lo sanitiza (SCRUM-173). El RAG no depende del proveedor: AiManager elige Gemini u
 * Ollama y aplica la contingencia. El aviso, el estado y las fuentes los pone Laravel, no
 * el modelo. Si ningún proveedor responde, se devuelven igual las experiencias con el aviso
 * community_without_ai. La recuperación la hace HybridRetriever dentro de assess()
 * (SCRUM-203): la estructurada siempre y, con AI_VECTOR_RETRIEVAL, también la vectorial
 * sobre el índice de SCRUM-192 (apagada por defecto; docs/ai/calibracion.md). Este flujo
 * no cambia: el evaluador decide la evidencia igual, venga el resultado de donde venga, y
 * la similitud no llega a la respuesta.
 *
 * @phpstan-import-type EvaluatedResult from EvidenceEvaluator
 * @phpstan-import-type Evaluation from EvidenceEvaluator
 * @phpstan-import-type VerifiedAnswer from TechnicalValueValidator
 * @phpstan-import-type ContextField from RevisionTechnicalText
 * @phpstan-import-type CoverageFacts from RevisionTechnicalText
 * @phpstan-import-type Classification from EvidenceStatus
 *
 * Origen de la respuesta (SCRUM-168, RF20): cada respuesta indica de dónde sale (origin) y
 * cada fuente, qué experiencia respalda su cita [En] (ref), si el modelo la citó (cited) y
 * dónde consultarla (url, el detalle JSON de experiences.show). Los orígenes son
 * community_context, sources_only, ai_orientation (SCRUM-198) y none.
 *
 * Advertencia permanente (SCRUM-170, RNF09): todas las respuestas traen disclaimer, sea
 * cual sea el estado. Es un texto fijo de Laravel (config('ai.messages.disclaimer')); no
 * se envía al modelo ni se le pide que lo escriba.
 *
 * Las respuestas comunitarias se renderizan a partir de atribuciones verificadas contra
 * los bloques efectivos. Si la validación falla, se puede pedir una corrección al mismo
 * proveedor. Cuando se descarta el texto, se conserva el aviso y las fuentes efectivas.
 *
 * status: community, partial, insufficient, out_of_scope o unavailable. unavailable es
 * solo para fallas inesperadas y lo arma unavailable() a pedido de ChatbotService
 * (SCRUM-194); las caídas de proveedor siguen como siempre: sources_only y degraded.
 *
 * @phpstan-type Reply array{text: string, provider: string}
 * @phpstan-type VerifiedReply array{text: string, refs: list<string>, provider: string}
 * @phpstan-type Orientation array{reply: ?Reply, discarded: bool}
 * @phpstan-type EffectiveBlock array{ref: string, experience_id: int, revision_id: int, local_title: string, fields: array<string, ContextField>, hit: EvaluatedResult}
 * @phpstan-type Source array{ref: string, experience_id: int, revision_id: int, title: string, material: string, work_type: ?string, technology: ?string, machine: ?string, parameters: list<string>, relevance: string, relevance_reason: string, cited: bool, url: string}
 * @phpstan-type ClarificationQuestion array{slot: string, text: string, options: list<string>}
 * @phpstan-type Clarification array{questions: list<ClarificationQuestion>, round: int}
 * @phpstan-type Interpretation array{summary: string, unknown: list<string>, notes: list<string>}
 * @phpstan-type Task array{consulta: string, task: string, interpretation: Interpretation}
 * @phpstan-type RagResponse array{question: string, status: string, origin: string, backed_by_community: bool, notice: string, answer: ?string, orientation_label: ?string, disclaimer: string, unverified_warning: ?string, sources: list<Source>, sources_label: ?string, provider: ?string, degraded: bool, timestamp: string, clarification: ?Clarification, interpretation: ?Interpretation}
 *
 * Asistente conversacional (laboratorio): status clarification cuando faltan datos del trabajo
 * (lo arma clarification() a pedido de ConversationalAssistant), interpretation con la ficha
 * entendida, y en modo suggestion (config('ai.rag.answer_mode')) el modelo redacta la
 * sugerencia, SuggestionValidator la verifica y, si no se puede verificar o el proveedor no
 * responde, SuggestionRenderer arma una con los valores registrados (origin community_summary).
 */
class RagService
{
    public const OUT_OF_SCOPE = 'out_of_scope';

    /**
     * Falla inesperada (SCRUM-194): ChatbotService la usa cuando query() lanza. No se usa
     * para la caída de un proveedor (eso es sources_only + degraded) ni para la falta de
     * evidencia (insufficient).
     */
    public const UNAVAILABLE = 'unavailable';

    /*
     * Origen de la respuesta. SCRUM-169 lo usa para el rótulo diferenciado.
     */

    /** El modelo redactó answer con experiencias de la comunidad como contexto. */
    public const ORIGIN_COMMUNITY_CONTEXT = 'community_context';

    /**
     * Solo se muestran las experiencias: el modelo no estuvo disponible o su texto se
     * descartó por valores no verificados (SCRUM-199, con unverified_warning).
     */
    public const ORIGIN_SOURCES_ONLY = 'sources_only';

    /**
     * Orientación general del modelo sin experiencias que la respalden (SCRUM-198): solo
     * con insufficient y la orientación habilitada. Sin fuentes.
     */
    public const ORIGIN_AI_ORIENTATION = 'ai_orientation';

    /** Sin respaldo y sin respuesta (insufficient y out_of_scope). */
    public const ORIGIN_NONE = 'none';

    /**
     * Sugerencia armada por Laravel con los valores registrados de las experiencias citadas
     * (modo suggestion), cuando la IA no respondió o su texto no se pudo verificar.
     */
    public const ORIGIN_COMMUNITY_SUMMARY = 'community_summary';

    /** El asistente necesita datos del trabajo antes de buscar (asistente conversacional). */
    public const CLARIFICATION = 'clarification';

    /** Pregunta de láser que no pide parámetros, respondida con conocimiento general (asistente conversacional). */
    public const GENERAL = 'general';

    /** Respuesta general de la IA sobre tecnología láser, sin experiencias ni cifras de configuración. */
    public const ORIGIN_AI_KNOWLEDGE = 'ai_knowledge';

    public const ANSWER_MODE_CLAIMS = 'claims';

    public const ANSWER_MODE_SUGGESTION = 'suggestion';

    private const TASK_PREFIX = "FICHA DEL TRABAJO:\n";

    /**
     * Interpretación de la ficha mientras respond() arma una respuesta: response() la adjunta
     * a todas las respuestas de esa consulta.
     *
     * @var array{summary: string, unknown: list<string>, notes: list<string>}|null
     */
    private ?array $currentInterpretation = null;

    /** Respaldo de la advertencia permanente si config('ai.messages.disclaimer') falta o está vacío. */
    public const FALLBACK_DISCLAIMER = 'Respuesta orientativa: no garantiza resultados.';

    /** Aproximación usada para el presupuesto del contexto. */
    public const CHARS_PER_TOKEN = 4;

    private const CONTEXT_PREFIX = "CONTEXTO:\n";

    private const QUESTION_SEPARATOR = "\n\nCONSULTA:\n";

    public function __construct(
        private readonly TopicGuard $topicGuard,
        private readonly EvidenceStatus $evidenceStatus,
        private readonly EvidenceNotice $evidenceNotice,
        private readonly RevisionTechnicalText $technicalText,
        private readonly AiManager $ai,
        private readonly ResponseLabels $labels,
        private readonly TechnicalValueValidator $validator,
        private readonly EvidenceEvaluator $evaluator,
        private readonly PrivacySanitizer $sanitizer,
        private readonly SuggestionValidator $suggestions,
        private readonly SuggestionRenderer $renderer,
    ) {}

    /**
     * Respuesta para una falla inesperada (SCRUM-194): status unavailable, aviso
     * messages.ai_unavailable, degraded, sin answer ni fuentes (origin none) y con el
     * disclaimer de siempre. Usa response(), así el contrato queda en un solo lugar.
     *
     * @return RagResponse
     */
    public function unavailable(string $question): array
    {
        return $this->response($question, self::UNAVAILABLE, (string) config('ai.messages.ai_unavailable'), degraded: true);
    }

    /**
     * @return RagResponse
     */
    public function query(string $question): array
    {
        if (trim($question) === '') {
            return $this->response($question, self::OUT_OF_SCOPE, (string) config('ai.messages.out_of_scope'));
        }

        $line = preg_replace('/\R/u', ' ', $question);
        $providerQuestion = $line === null ? PrivacySanitizer::OMITTED : $this->sanitizer->clean($line);
        if ($providerQuestion === PrivacySanitizer::OMITTED) {
            return $this->response(PrivacySanitizer::OMITTED, EvidenceStatus::INSUFFICIENT, (string) config('ai.messages.insufficient'));
        }

        $topic = $this->topicGuard->check($question);

        if ($topic['topic'] !== TopicGuard::IN_SCOPE) {
            return $this->response($question, self::OUT_OF_SCOPE, (string) $topic['notice']);
        }

        if ($this->validator->hasControlText($question) || $this->validator->hasControlText($providerQuestion)
            || ! $this->evaluator->preservesCriteria($question, $providerQuestion)) {
            return $this->response($question, EvidenceStatus::INSUFFICIENT, (string) config('ai.messages.insufficient'));
        }

        return $this->respond($question, $providerQuestion);
    }

    /**
     * Recuperación, evaluación, contexto y respuesta a partir de una consulta ya admitida.
     * query() la usa con la consulta de la persona; respondToTask(), con la consulta canónica
     * armada a partir de la ficha del trabajo.
     *
     * @param  Task|null  $task
     * @return RagResponse
     */
    private function respond(string $question, string $providerQuestion, ?array $task = null): array
    {
        $interpretation = $task['interpretation'] ?? null;
        $this->currentInterpretation = $interpretation;

        try {
            return $this->respondWithInterpretation($question, $providerQuestion, $task, $interpretation);
        } finally {
            $this->currentInterpretation = null;
        }
    }

    /**
     * @param  Task|null  $task
     * @param  Interpretation|null  $interpretation
     * @return RagResponse
     */
    private function respondWithInterpretation(string $question, string $providerQuestion, ?array $task, ?array $interpretation): array
    {
        $consulta = $task['consulta'] ?? $providerQuestion;

        $assessment = $this->evidenceStatus->assess($providerQuestion);
        $classification = $assessment['classification'];
        $context = '';
        $blocks = [];

        if ($classification['status'] !== EvidenceStatus::INSUFFICIENT) {
            $hits = $assessment['evaluation']['hits'];

            if (($classification['details']['covered_alternative'] ?? null) !== null) {
                $hits = $this->evaluator->evaluate($providerQuestion, $assessment['results'], chooseAlternative: false)['hits'];
            }

            [$context, $blocks, $evaluation] = $this->buildContext($providerQuestion, $hits);
            $classification = $this->evidenceStatus->classify($evaluation, effectiveContext: true);
        }

        $notice = $this->evidenceNotice->notice($classification);

        if ($classification['status'] === EvidenceStatus::INSUFFICIENT) {
            // Las relacionadas no se muestran como respaldo. La orientación, si está
            // habilitada y responde, va después del mismo aviso (RNF09).
            $orientation = $this->orientation($consulta);
            $reply = $orientation['reply'];

            if ($orientation['discarded']) {
                return $this->response(
                    $question,
                    EvidenceStatus::INSUFFICIENT,
                    $notice,
                    unverifiedWarning: (string) config('ai.messages.orientation_discarded'),
                );
            }

            // Modo suggestion: una pregunta conceptual con orientación no es falta de evidencia.
            if ($reply !== null && $this->suggestionMode() && $this->isConceptual($question)) {
                $notice = (string) config('ai.messages.conceptual');
            }

            return $reply === null
                ? $this->response($question, EvidenceStatus::INSUFFICIENT, $notice)
                : $this->response($question, EvidenceStatus::INSUFFICIENT, $notice, $reply['text'], [], $reply['provider']);
        }

        $sources = $this->sources($blocks);

        if ($this->suggestionMode()) {
            return $this->suggest($question, $classification, $notice, $context, $blocks, $sources, $consulta, $task['task'] ?? '', $interpretation);
        }

        $messages = [['role' => 'user', 'content' => self::CONTEXT_PREFIX.$context.self::QUESTION_SEPARATOR.$consulta]];

        $system = $this->systemPrompt($classification);

        try {
            $reply = $this->ai->chat($system, $messages);
        } catch (AiProviderException) {
            $fallbackNotice = (string) config('ai.messages.community_without_ai');
            if ($classification['status'] === EvidenceStatus::PARTIAL || ($classification['details']['covered_alternative'] ?? null) !== null) {
                $fallbackNotice = $notice.' '.$fallbackNotice;
            }

            return $this->response(
                $question,
                $classification['status'],
                $fallbackNotice,
                sources: $sources,
                degraded: true,
            );
        }

        $verified = $this->verified(
            $system, $messages, $reply,
            fn (string $text): ?array => $this->validator->verifyCommunity($text, $blocks, $consulta),
            'correction_request', 'answer',
        );

        if ($verified === null) {
            // Texto descartado: se muestran las experiencias con sus parámetros reales, sin
            // citas (cited queda en false) y con el aviso. No es una falla de infraestructura.
            return $this->response(
                $question,
                $classification['status'],
                $notice,
                sources: $sources,
                provider: $reply['provider'],
                unverifiedWarning: (string) config('ai.messages.answer_discarded'),
            );
        }

        return $this->response(
            $question,
            $classification['status'],
            $notice,
            $verified['text'],
            $this->markCited($sources, $verified['refs']),
            $verified['provider'],
        );
    }

    /**
     * Respuesta a una ficha del trabajo completa (asistente conversacional). $retrievalQuestion
     * es la consulta canónica que arma Laravel con términos del catálogo; $consulta, la
     * consulta original sanitizada; $taskText, la ficha en texto para el modelo.
     *
     * @param  Interpretation  $interpretation
     * @return RagResponse
     */
    public function respondToTask(string $displayQuestion, string $retrievalQuestion, string $consulta, string $taskText, array $interpretation): array
    {
        return $this->respond($displayQuestion, $retrievalQuestion, [
            'consulta' => $consulta,
            'task' => $taskText,
            'interpretation' => $interpretation,
        ]);
    }

    /**
     * Pedido de datos del trabajo (asistente conversacional): status clarification, sin
     * answer ni fuentes, con las preguntas y la ficha entendida hasta el momento.
     *
     * @param  Clarification  $clarification
     * @param  Interpretation  $interpretation
     * @return RagResponse
     */
    public function clarification(string $question, array $clarification, array $interpretation): array
    {
        return $this->response($question, self::CLARIFICATION, (string) config('ai.messages.clarification'),
            clarification: $clarification, interpretation: $interpretation);
    }

    /**
     * Respuesta general sobre tecnología láser (asistente conversacional): status general,
     * origin ai_knowledge, sin fuentes. El texto ya fue verificado por GeneralAnswerer.
     *
     * @param  Interpretation|null  $interpretation
     * @return RagResponse
     */
    public function general(string $question, string $answer, string $provider, ?array $interpretation = null): array
    {
        return $this->response($question, self::GENERAL, (string) config('ai.messages.general'), $answer,
            provider: $provider, origin: self::ORIGIN_AI_KNOWLEDGE, interpretation: $interpretation);
    }

    /**
     * Controles previos de query() que no dependen del tema: consulta vacía, contenido que la
     * sanitización no puede conservar y texto de control. Devuelve la respuesta temprana, o
     * null si la consulta puede seguir.
     *
     * @return RagResponse|null
     */
    public function guard(string $question): ?array
    {
        if (trim($question) === '') {
            return $this->response($question, self::OUT_OF_SCOPE, (string) config('ai.messages.out_of_scope'));
        }

        $providerQuestion = $this->sanitizedQuestion($question);
        if ($providerQuestion === PrivacySanitizer::OMITTED) {
            return $this->response(PrivacySanitizer::OMITTED, EvidenceStatus::INSUFFICIENT, (string) config('ai.messages.insufficient'));
        }

        if ($this->validator->hasControlText($question) || $this->validator->hasControlText($providerQuestion)) {
            return $this->response($question, EvidenceStatus::INSUFFICIENT, (string) config('ai.messages.insufficient'));
        }

        return null;
    }

    /** La consulta en una línea y sanitizada, como la recibe el proveedor. */
    public function sanitizedQuestion(string $question): string
    {
        $line = preg_replace('/\R/u', ' ', $question);

        return $line === null ? PrivacySanitizer::OMITTED : $this->sanitizer->clean($line);
    }

    /**
     * Sugerencia redactada (modo suggestion): el modelo recibe la ficha, el contexto y la
     * consulta; SuggestionValidator verifica cada cifra. Si el proveedor no responde o el
     * texto no se verifica (ni con una corrección), Laravel arma la sugerencia con los
     * valores registrados.
     *
     * @param  Classification  $classification
     * @param  list<EffectiveBlock>  $blocks
     * @param  list<Source>  $sources
     * @param  Interpretation|null  $interpretation
     * @return RagResponse
     */
    private function suggest(string $question, array $classification, string $notice, string $context, array $blocks, array $sources, string $consulta, string $taskText, ?array $interpretation): array
    {
        $system = $this->suggestionPrompt($classification);
        $content = ($taskText !== '' ? self::TASK_PREFIX.$taskText."\n\n" : '').self::CONTEXT_PREFIX.$context.self::QUESTION_SEPARATOR.$consulta;
        $messages = [['role' => 'user', 'content' => $content]];
        $rendered = $this->renderer->render($blocks);
        $summary = $rendered['text'] !== '' ? $rendered['text'] : null;

        try {
            $reply = $this->ai->chat($system, $messages);
        } catch (AiProviderException) {
            $fallbackNotice = (string) config('ai.messages.community_without_ai');
            if ($classification['status'] === EvidenceStatus::PARTIAL || ($classification['details']['covered_alternative'] ?? null) !== null) {
                $fallbackNotice = $notice.' '.$fallbackNotice;
            }

            return $this->response($question, $classification['status'], $fallbackNotice, $summary,
                $this->markCited($sources, $rendered['refs']), degraded: true,
                origin: $summary !== null ? self::ORIGIN_COMMUNITY_SUMMARY : null, interpretation: $interpretation);
        }

        $evidenceQuestion = trim($consulta."\n".$taskText);
        $verified = $this->verified(
            $system, $messages, $reply,
            fn (string $text): ?array => $this->suggestions->verify($text, $blocks, $evidenceQuestion),
            'suggestion_correction_request', 'suggestion',
        );

        if ($verified === null) {
            return $this->response($question, $classification['status'], $notice, $summary,
                $this->markCited($sources, $rendered['refs']), $reply['provider'],
                origin: $summary !== null ? self::ORIGIN_COMMUNITY_SUMMARY : null, interpretation: $interpretation);
        }

        return $this->response($question, $classification['status'], $notice, $verified['text'],
            $this->markCited($sources, $verified['refs']), $verified['provider'], interpretation: $interpretation);
    }

    /**
     * Instrucción de la sugerencia redactada más la de cada motivo parcial.
     *
     * @param  Classification  $classification
     */
    public function suggestionPrompt(array $classification): string
    {
        $prompt = (string) config('ai.rag.suggestion_prompt');

        foreach ($classification['partial_reasons'] as $reason) {
            $instruction = config("ai.rag.suggestion_partial_instructions.{$reason}");

            if (is_string($instruction) && $instruction !== '') {
                $prompt .= ' '.$instruction;
            }
        }

        return $prompt;
    }

    /** Pregunta conceptual: qué es, qué significa, para qué sirve, cómo funciona. */
    private function isConceptual(string $question): bool
    {
        return preg_match('/^\s*¿?\s*(?:qu[eé]\s+(?:es|son|significa)|en\s+qu[eé]\s+consiste|para\s+qu[eé]\s+sirve|c[oó]mo\s+funciona)\b/iu', $question) === 1;
    }

    private function suggestionMode(): bool
    {
        return config('ai.rag.answer_mode', self::ANSWER_MODE_CLAIMS) === self::ANSWER_MODE_SUGGESTION;
    }

    /**
     * Orientación general sin evidencia (SCRUM-198). Solo se envía la consulta (AiManager
     * la sanitiza), sin CONTEXTO.
     *
     * Devuelve ['reply' => texto y proveedor, 'discarded' => false] si hay orientación
     * válida. Sin orientación, reply es null y discarded distingue el motivo:
     * - false: está apagada, ningún proveedor admitido respondió o el texto llegó vacío
     *   (la orientación es un extra y la falta de evidencia ya es un resultado válido);
     * - true: el texto traía configuraciones sin respaldo y la corrección no las sacó
     *   (SCRUM-199). Se avisa con messages.orientation_discarded.
     *
     * @return Orientation
     */
    private function orientation(string $question): array
    {
        $none = ['reply' => null, 'discarded' => false];

        if (! (bool) config('ai.orientation.enabled', false)) {
            return $none;
        }

        $configured = config('ai.orientation.providers', []);
        // Lista vacía: todos los proveedores de la cadena.
        $providers = is_array($configured)
            ? array_values(array_filter($configured, fn (mixed $name): bool => is_string($name) && trim($name) !== ''))
            : [];

        $system = (string) config('ai.orientation.prompt');
        $messages = [['role' => 'user', 'content' => $question]];

        try {
            $reply = $this->ai->chat($system, $messages, $providers);
        } catch (AiProviderException) {
            return $none;
        }

        if (trim($reply['text']) === '') {
            return $none;
        }

        $checkSettings = (bool) config('ai.validation.enabled', true);
        $verified = $this->verified(
            $system, $messages, $reply,
            fn (string $text): ?array => $this->validator->verifyOrientation($text, $question, $checkSettings),
            'orientation_correction_request', 'orientation',
        );

        return $verified === null ? ['reply' => null, 'discarded' => true] : ['reply' => $verified, 'discarded' => false];
    }

    /**
     * Pide una sola corrección al proveedor original con los mismos datos y una instrucción fija.
     *
     * @param  list<array{role: string, content: string}>  $messages
     * @param  Reply  $reply
     * @param  callable(string): (VerifiedAnswer|null)  $validate
     * @return VerifiedReply|null
     */
    private function verified(
        string $system,
        array $messages,
        array $reply,
        callable $validate,
        string $correctionKey,
        string $kind,
    ): ?array {
        $answer = $validate($reply['text']);
        if ($answer !== null) {
            return [...$answer, 'provider' => $reply['provider']];
        }

        if ((bool) config('ai.validation.retry', true)) {
            try {
                $retry = $this->ai->chat($system, [
                    ...$messages,
                    ['role' => 'user', 'content' => (string) config("ai.messages.{$correctionKey}")],
                ], [$reply['provider']]);

                $answer = $validate($retry['text']);
            } catch (AiProviderException) {
                // Sin una corrección disponible, se conserva el descarte.
            }
        }

        Log::info('Respuesta de IA no verificada', [
            'provider' => $reply['provider'],
            'kind' => $kind,
            'corrected' => $answer !== null,
            'discarded' => $answer === null,
        ]);

        return $answer === null ? null : [...$answer, 'provider' => $reply['provider']];
    }

    /**
     * Selecciona campos completos y vuelve a evaluar solo las revisiones representadas.
     *
     * @param  list<EvaluatedResult>  $hits
     * @return array{string, list<EffectiveBlock>, Evaluation}
     */
    private function buildContext(string $question, array $hits): array
    {
        $tokens = config('ai.rag.max_context_tokens', 3000);
        $budget = max(1, (is_numeric($tokens) ? (int) $tokens : 3000) * self::CHARS_PER_TOKEN);
        $remaining = $budget - mb_strlen(self::CONTEXT_PREFIX.self::QUESTION_SEPARATOR);
        $selected = [];
        $candidates = [];
        $facts = [];

        foreach ($hits as $hit) {
            $revision = $hit['revision'];
            $key = spl_object_id($revision);
            $ref = 'E'.(count($selected) + 1);
            $separator = $selected === [] ? 0 : 2;
            $overhead = $separator + mb_strlen("[{$ref}]\n");
            $fields = $this->selectFields($this->technicalText->contextFields($revision), $remaining - $overhead);
            $coverage = $this->technicalText->coverageFacts($revision, $fields);

            if ($coverage['material'] === null
                || $this->evaluator->evaluate($question, [$hit], [$key => $coverage])['hits'] === []) {
                continue;
            }

            $selected[$key] = $fields;
            $candidates[] = $hit;
            $facts[$key] = $coverage;
            $remaining -= $overhead + mb_strlen($this->renderFields($fields));
        }

        $evaluation = $this->evaluator->evaluate($question, $candidates, $facts);
        $effectiveHits = [];
        foreach ($evaluation['hits'] as $hit) {
            $effectiveHits[spl_object_id($hit['revision'])] = $hit;
        }

        $blocks = [];
        $text = [];
        foreach (array_intersect_key($selected, $effectiveHits) as $key => $fields) {
            $hit = $effectiveHits[$key];
            $ref = 'E'.(count($blocks) + 1);
            $text[] = "[{$ref}]\n".$this->renderFields($fields);
            $localTitle = $this->sanitizer->cleanEvidenceField((string) $hit['revision']->title);
            $blocks[] = [
                'ref' => $ref,
                'experience_id' => (int) $hit['experience']->id,
                'revision_id' => (int) $hit['revision']->id,
                'local_title' => $localTitle !== null && ! $this->validator->hasControlText($localTitle)
                    ? $localTitle : 'Experiencia '.$hit['experience']->id,
                'fields' => $fields,
                'hit' => $hit,
            ];
        }

        $context = implode("\n\n", $text);
        $message = self::CONTEXT_PREFIX.$context.self::QUESTION_SEPARATOR.$question;

        // AiManager vuelve a sanear el mensaje completo antes de entregarlo al proveedor.
        if ($this->sanitizer->clean($message) !== $message) {
            return ['', [], $this->evaluator->evaluate($question, [], [])];
        }

        return [$context, $blocks, $evaluation];
    }

    /**
     * Prioriza los campos que acreditan cobertura y conserva el orden de presentación.
     *
     * @param  array<string, ContextField>  $fields
     * @return array<string, ContextField>
     */
    private function selectFields(array $fields, int $budget): array
    {
        $priority = array_flip(['material', 'work_type', 'technology', 'design', 'result', 'description', 'observations']);
        $order = fn (string $key): int => $priority[$key] ?? (str_starts_with($key, 'parameter_group:') ? count($priority) : PHP_INT_MAX);
        $ordered = $fields;
        uksort($ordered, fn (string $left, string $right): int => $order($left) <=> $order($right));
        $selected = [];
        $length = 0;

        foreach ($ordered as $key => $field) {
            $value = preg_replace('/\R/u', ' ', $field['value']);
            $clean = $value === null ? null : $this->sanitizer->cleanEvidenceField($value);

            if ($clean === null || $this->validator->hasControlText($field['value']) || $this->validator->hasControlText($clean)) {
                continue;
            }

            if ($clean !== $field['value']) {
                unset($field['items'], $field['group_label']);
            }

            $field['value'] = $clean;
            $fieldLength = mb_strlen($this->technicalText->fieldLine($field)) + ($selected === [] ? 0 : 1);

            if ($length + $fieldLength <= $budget) {
                $selected[$key] = $field;
                $length += $fieldLength;
            }
        }

        if (! array_any(array_keys($selected), fn (string $key): bool => ! $this->sanitizer->hasRedactions($selected[$key]['value'])
            && (in_array($key, ['description', 'design', 'result', 'observations'], true)
                || (str_starts_with($key, 'parameter_group:') && isset($selected[$key]['items']))))) {
            return [];
        }

        return array_replace(array_intersect_key($fields, $selected), $selected);
    }

    /** @param array<string, ContextField> $fields */
    private function renderFields(array $fields): string
    {
        return implode("\n", array_map($this->technicalText->fieldLine(...), $fields));
    }

    /**
     * Instrucción base más la de cada motivo parcial, en orden de prioridad.
     *
     * @param  Classification  $classification
     */
    public function systemPrompt(array $classification): string
    {
        $prompt = (string) config('ai.rag.community_prompt');

        foreach ($classification['partial_reasons'] as $reason) {
            $instruction = config("ai.rag.partial_instructions.{$reason}");

            if (is_string($instruction) && $instruction !== '') {
                $prompt .= ' '.$instruction;
            }
        }

        return $prompt;
    }

    /**
     * @param  list<EffectiveBlock>  $blocks
     * @return list<Source>
     */
    private function sources(array $blocks): array
    {
        $sources = [];

        foreach ($blocks as $block) {
            $fields = $block['fields'];
            $parameters = [];
            foreach ($fields as $key => $field) {
                if (str_starts_with($key, 'parameter_group:')) {
                    $parameters[] = $field['value'];
                }
            }

            $sources[] = [
                'ref' => $block['ref'],
                'experience_id' => $block['experience_id'],
                'revision_id' => $block['revision_id'],
                'title' => $fields['title']['value'] ?? $block['local_title'],
                'material' => $fields['material']['value'] ?? '',
                'work_type' => $fields['work_type']['value'] ?? null,
                'technology' => $fields['technology']['value'] ?? null,
                'machine' => $fields['machine']['value'] ?? null,
                'parameters' => $parameters,
                'relevance' => $block['hit']['relevance'],
                'relevance_reason' => $block['hit']['relevance_reason'],
                'cited' => false,
                'url' => route('experiences.show', ['experience' => $block['experience_id']], false),
            ];
        }

        return $sources;
    }

    /**
     * @param  list<Source>  $sources
     * @param  list<string>  $refs
     * @return list<Source>
     */
    private function markCited(array $sources, array $refs): array
    {
        $cited = array_fill_keys($refs, true);

        foreach ($sources as $index => $source) {
            $sources[$index]['cited'] = isset($cited[$source['ref']]);
        }

        return $sources;
    }

    /**
     * @param  list<Source>  $sources
     * @param  ?Clarification  $clarification
     * @param  ?Interpretation  $interpretation
     * @return RagResponse
     */
    private function response(
        string $question,
        string $status,
        string $notice,
        ?string $answer = null,
        array $sources = [],
        ?string $provider = null,
        bool $degraded = false,
        ?string $unverifiedWarning = null,
        ?string $origin = null,
        ?array $clarification = null,
        ?array $interpretation = null,
    ): array {
        $interpretation ??= $this->currentInterpretation;
        $origin ??= match (true) {
            $answer !== null && $sources !== [] => self::ORIGIN_COMMUNITY_CONTEXT,
            $sources !== [] => self::ORIGIN_SOURCES_ONLY,
            $answer !== null => self::ORIGIN_AI_ORIENTATION,
            default => self::ORIGIN_NONE,
        };
        // Rótulos de Laravel (SCRUM-169). Orden de presentación: notice → orientation_label
        // → answer → unverified_warning → sources_label → sources → disclaimer.
        $labels = $this->labels->for($origin, $status);

        return [
            'question' => $question,
            'status' => $status,
            'origin' => $origin,
            'backed_by_community' => in_array($status, [EvidenceStatus::COMMUNITY, EvidenceStatus::PARTIAL], true),
            'notice' => $notice,
            'answer' => $answer,
            'orientation_label' => $labels['orientation_label'],
            'disclaimer' => $this->disclaimer(),
            'unverified_warning' => $unverifiedWarning,
            'sources' => $sources,
            'sources_label' => $labels['sources_label'],
            'provider' => $provider,
            'degraded' => $degraded,
            'timestamp' => now()->toIso8601String(),
            'clarification' => $clarification,
            'interpretation' => $interpretation,
        ];
    }

    /**
     * Advertencia permanente (SCRUM-170, RNF09). Nunca queda vacía: si falta el texto de
     * config, se usa FALLBACK_DISCLAIMER.
     */
    private function disclaimer(): string
    {
        $text = config('ai.messages.disclaimer');

        return is_string($text) && trim($text) !== '' ? $text : self::FALLBACK_DISCLAIMER;
    }
}
