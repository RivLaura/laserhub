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
 * 3. Con community o partial: Laravel arma el CONTEXTO con el texto técnico de cada hit,
 *    [E1], [E2]…, dentro de max_context_tokens, y el modelo redacta la respuesta citando
 *    esos identificadores. Las fuentes son exactamente los hits que entraron al contexto,
 *    con sus experience_id y revision_id (trazabilidad).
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
 * Validación de valores técnicos (SCRUM-199, RF20 y RNF09): cada texto del modelo pasa por
 * TechnicalValueValidator antes de llegar al usuario. Si tiene valores o citas que no
 * figuran en el CONTEXTO ni en la consulta, se pide UNA corrección al mismo proveedor; si
 * siguen, se descarta el texto y se avisa con unverified_warning. En community/partial
 * quedan las fuentes (origin sources_only); en la orientación, origin none.
 *
 * status: community, partial, insufficient, out_of_scope o unavailable. unavailable es
 * solo para fallas inesperadas y lo arma unavailable() a pedido de ChatbotService
 * (SCRUM-194); las caídas de proveedor siguen como siempre: sources_only y degraded.
 *
 * @phpstan-type Reply array{text: string, provider: string}
 * @phpstan-type Orientation array{reply: ?Reply, discarded: bool}
 * @phpstan-type Source array{ref: string, experience_id: int, revision_id: int, title: string, material: string, work_type: ?string, technology: ?string, machine: ?string, parameters: list<string>, relevance: string, relevance_reason: string, cited: bool, url: string}
 * @phpstan-type RagResponse array{question: string, status: string, origin: string, backed_by_community: bool, notice: string, answer: ?string, orientation_label: ?string, disclaimer: string, unverified_warning: ?string, sources: list<Source>, sources_label: ?string, provider: ?string, degraded: bool, timestamp: string}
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

    /** Respaldo de la advertencia permanente si config('ai.messages.disclaimer') falta o está vacío. */
    public const FALLBACK_DISCLAIMER = 'Respuesta orientativa: no garantiza resultados.';

    /** Aproximación usada para el presupuesto del contexto. */
    public const CHARS_PER_TOKEN = 4;

    public function __construct(
        private readonly TopicGuard $topicGuard,
        private readonly EvidenceStatus $evidenceStatus,
        private readonly EvidenceNotice $evidenceNotice,
        private readonly RevisionTechnicalText $technicalText,
        private readonly AiManager $ai,
        private readonly ResponseLabels $labels,
        private readonly TechnicalValueValidator $validator,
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

        $topic = $this->topicGuard->check($question);

        if ($topic['topic'] !== TopicGuard::IN_SCOPE) {
            return $this->response($question, self::OUT_OF_SCOPE, (string) $topic['notice']);
        }

        $assessment = $this->evidenceStatus->assess($question);
        $classification = $assessment['classification'];
        $notice = $this->evidenceNotice->notice($classification);

        if ($classification['status'] === EvidenceStatus::INSUFFICIENT) {
            // Las relacionadas no se muestran como respaldo. La orientación, si está
            // habilitada y responde, va después del mismo aviso (RNF09).
            $orientation = $this->orientation($question);
            $reply = $orientation['reply'];

            if ($orientation['discarded']) {
                return $this->response(
                    $question,
                    EvidenceStatus::INSUFFICIENT,
                    $notice,
                    unverifiedWarning: (string) config('ai.messages.orientation_discarded'),
                );
            }

            return $reply === null
                ? $this->response($question, EvidenceStatus::INSUFFICIENT, $notice)
                : $this->response($question, EvidenceStatus::INSUFFICIENT, $notice, $reply['text'], [], $reply['provider']);
        }

        [$context, $used] = $this->buildContext($assessment['evaluation']['hits']);
        $sources = $this->sources($used);
        $messages = [['role' => 'user', 'content' => "CONTEXTO:\n{$context}\n\nCONSULTA:\n{$question}"]];

        $system = $this->systemPrompt($classification);

        try {
            $reply = $this->ai->chat($system, $messages);
        } catch (AiProviderException) {
            // Sin modelo, las experiencias siguen siendo útiles: se muestran con su aviso.
            return $this->response(
                $question,
                $classification['status'],
                (string) config('ai.messages.community_without_ai'),
                sources: $sources,
                degraded: true,
            );
        }

        $verified = $this->verified($system, $messages, $reply, $context, $question, count($used), 'correction_request', false);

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
            $this->markCited($sources, $verified['text']),
            $verified['provider'],
        );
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

        // Sin contexto: solo valen las cifras que escribió el usuario, y solo cuentan las
        // unidades de configuración (settingsOnly).
        $verified = $this->verified($system, $messages, $reply, '', $question, 0, 'orientation_correction_request', true);

        return $verified === null ? ['reply' => null, 'discarded' => true] : ['reply' => $verified, 'discarded' => false];
    }

    /**
     * Valida el texto del modelo (SCRUM-199). Devuelve el reply verificado (el original o
     * el corregido) o null si hay que descartarlo.
     *
     * - Validación apagada (ai.validation.enabled) o sin valores no verificados: $reply.
     * - Con valores no verificados y ai.validation.retry: pide UNA corrección al MISMO
     *   proveedor (para no mezclar modelos) con la conversación previa más
     *   messages.{$correctionKey}. Si la corrección falla, llega vacía o sigue con valores
     *   no verificados, devuelve null.
     *
     * Registra cuántos valores no verificados hubo, el proveedor y el resultado; nunca el
     * texto, la consulta ni los valores, que pueden contener datos del usuario.
     *
     * @param  list<array{role: string, content: string}>  $messages
     * @param  Reply  $reply
     * @return Reply|null
     */
    private function verified(
        string $system,
        array $messages,
        array $reply,
        string $context,
        string $question,
        int $sourceCount,
        string $correctionKey,
        bool $settingsOnly,
    ): ?array {
        if (! (bool) config('ai.validation.enabled', true)) {
            return $reply;
        }

        $unverified = $this->validator->unverified($reply['text'], $context, $question, $sourceCount, $settingsOnly);

        if ($unverified === []) {
            return $reply;
        }

        $corrected = null;

        if ((bool) config('ai.validation.retry', true)) {
            $request = strtr((string) config("ai.messages.{$correctionKey}"), [':values' => implode(', ', $unverified)]);

            try {
                $retry = $this->ai->chat($system, [
                    ...$messages,
                    ['role' => 'assistant', 'content' => $reply['text']],
                    ['role' => 'user', 'content' => $request],
                ], [$reply['provider']]);

                if (trim($retry['text']) !== ''
                    && $this->validator->unverified($retry['text'], $context, $question, $sourceCount, $settingsOnly) === []) {
                    $corrected = $retry;
                }
            } catch (AiProviderException) {
                // La corrección no está disponible: se descarta el texto original.
            }
        }

        Log::info('Valores técnicos no verificados en la respuesta de IA', [
            'unverified_count' => count($unverified),
            'provider' => $reply['provider'],
            'kind' => $settingsOnly ? 'orientation' : 'answer',
            'corrected' => $corrected !== null,
            'discarded' => $corrected === null,
        ]);

        return $corrected;
    }

    /**
     * Bloques "[En]\n<texto técnico>" en el orden de los hits, hasta max_context_tokens.
     * El primero siempre entra (recortado si hace falta); devuelve también los hits usados.
     *
     * @param  list<EvaluatedResult>  $hits
     * @return array{0: string, 1: list<EvaluatedResult>}
     */
    public function buildContext(array $hits): array
    {
        $tokens = config('ai.rag.max_context_tokens', 3000);
        $budget = max(1, (is_numeric($tokens) ? (int) $tokens : 3000) * self::CHARS_PER_TOKEN);
        $blocks = [];
        $used = [];
        $length = 0;

        foreach ($hits as $hit) {
            $block = '[E'.(count($blocks) + 1)."]\n".$this->technicalText->technical($hit['revision']);
            $separator = $blocks === [] ? 0 : 2;

            if ($blocks !== [] && $length + $separator + mb_strlen($block) > $budget) {
                break;
            }

            $block = mb_substr($block, 0, $budget);
            $blocks[] = $block;
            $used[] = $hit;
            $length += $separator + mb_strlen($block);
        }

        return [implode("\n\n", $blocks), $used];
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
                $prompt .= ' '.strtr($instruction, $this->evidenceNotice->replacements($classification, $reason === EvidenceStatus::REASON_WORK));
            }
        }

        return $prompt;
    }

    /**
     * @param  list<EvaluatedResult>  $hits
     * @return list<Source>
     */
    private function sources(array $hits): array
    {
        $sources = [];

        foreach ($hits as $index => $hit) {
            $summary = $this->technicalText->summary($hit['revision']);

            $sources[] = [
                'ref' => 'E'.($index + 1),
                'experience_id' => (int) $hit['experience']->id,
                'revision_id' => (int) $hit['revision']->id,
                'title' => $summary['title'],
                'material' => $summary['material'],
                'work_type' => $summary['work_type'],
                'technology' => $summary['technology'],
                'machine' => $summary['machine'],
                'parameters' => $summary['parameters'],
                'relevance' => $hit['relevance'],
                'relevance_reason' => $hit['relevance_reason'],
                'cited' => false,
                // Relativa, para no depender de APP_URL.
                'url' => route('experiences.show', ['experience' => (int) $hit['experience']->id], false),
            ];
        }

        return $sources;
    }

    /**
     * Marca cited en las fuentes cuya ref aparece como "[En]" en la respuesta. Las citas a
     * refs inexistentes (por ejemplo [E9] con 2 fuentes) las detecta antes
     * TechnicalValueValidator (SCRUM-199): una respuesta que llega acá no las tiene, salvo
     * con la validación apagada, y entonces se ignoran.
     * No cambia el orden, que sigue coincidiendo con [E1], [E2]…
     *
     * @param  list<Source>  $sources
     * @return list<Source>
     */
    private function markCited(array $sources, string $answer): array
    {
        preg_match_all('/\[E(\d+)\]/', $answer, $matches);
        $cited = array_flip(array_map(fn (string $number): string => 'E'.$number, $matches[1]));

        foreach ($sources as $index => $source) {
            $sources[$index]['cited'] = isset($cited[$source['ref']]);
        }

        return $sources;
    }

    /**
     * @param  list<Source>  $sources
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
    ): array {
        $origin = match (true) {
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
