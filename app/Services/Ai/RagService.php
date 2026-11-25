<?php

namespace App\Services\Ai;

use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\Knowledge\RevisionTechnicalText;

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
 * community_without_ai. SCRUM-192 suma la recuperación vectorial sin cambiar este flujo.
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
 * @phpstan-type Source array{ref: string, experience_id: int, revision_id: int, title: string, material: string, work_type: ?string, technology: ?string, machine: ?string, parameters: list<string>, relevance: string, relevance_reason: string, cited: bool, url: string}
 * @phpstan-type RagResponse array{question: string, status: string, origin: string, backed_by_community: bool, notice: string, answer: ?string, orientation_label: ?string, disclaimer: string, unverified_warning: null, sources: list<Source>, sources_label: ?string, provider: ?string, degraded: bool, timestamp: string}
 */
class RagService
{
    public const OUT_OF_SCOPE = 'out_of_scope';

    /*
     * Origen de la respuesta. SCRUM-169 lo usa para el rótulo diferenciado.
     */

    /** El modelo redactó answer con experiencias de la comunidad como contexto. */
    public const ORIGIN_COMMUNITY_CONTEXT = 'community_context';

    /** Solo se muestran las experiencias: el modelo no estuvo disponible. */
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
    ) {}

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

            return $orientation === null
                ? $this->response($question, EvidenceStatus::INSUFFICIENT, $notice)
                : $this->response($question, EvidenceStatus::INSUFFICIENT, $notice, $orientation['text'], [], $orientation['provider']);
        }

        [$context, $used] = $this->buildContext($assessment['evaluation']['hits']);
        $sources = $this->sources($used);
        $messages = [['role' => 'user', 'content' => "CONTEXTO:\n{$context}\n\nCONSULTA:\n{$question}"]];

        try {
            $reply = $this->ai->chat($this->systemPrompt($classification), $messages);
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

        return $this->response(
            $question,
            $classification['status'],
            $notice,
            $reply['text'],
            $this->markCited($sources, $reply['text']),
            $reply['provider'],
        );
    }

    /**
     * Orientación general sin evidencia (SCRUM-198). Devuelve null si está apagada, si
     * ningún proveedor admitido responde o si el texto llega vacío: la orientación es un
     * extra y la falta de evidencia ya es un resultado válido. Solo se envía la consulta
     * (AiManager la sanitiza), sin CONTEXTO.
     *
     * @return array{text: string, provider: string}|null
     */
    private function orientation(string $question): ?array
    {
        if (! (bool) config('ai.orientation.enabled', false)) {
            return null;
        }

        $configured = config('ai.orientation.providers', []);
        // Lista vacía: todos los proveedores de la cadena.
        $providers = is_array($configured)
            ? array_values(array_filter($configured, fn (mixed $name): bool => is_string($name) && trim($name) !== ''))
            : [];

        try {
            $reply = $this->ai->chat(
                (string) config('ai.orientation.prompt'),
                [['role' => 'user', 'content' => $question]],
                $providers,
            );
        } catch (AiProviderException) {
            return null;
        }

        return trim($reply['text']) === '' ? null : $reply;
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
     * refs inexistentes (por ejemplo [E9] con 2 fuentes) se ignoran: las valida SCRUM-199.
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
    ): array {
        $origin = match (true) {
            $answer !== null && $sources !== [] => self::ORIGIN_COMMUNITY_CONTEXT,
            $sources !== [] => self::ORIGIN_SOURCES_ONLY,
            $answer !== null => self::ORIGIN_AI_ORIENTATION,
            default => self::ORIGIN_NONE,
        };
        // Rótulos de Laravel (SCRUM-169). Orden de presentación: notice → orientation_label
        // → answer → sources_label → sources → disclaimer.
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
            // Se completa en SCRUM-199.
            'unverified_warning' => null,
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
