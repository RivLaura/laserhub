<?php

namespace App\Services\Ai;

use App\Services\Ai\Conversation\ConversationalAssistant;
use App\Services\Ai\Conversation\ConversationState;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Punto de entrada del asistente para el endpoint (SCRUM-194, RNF10). Envuelve a
 * RagService::query() y NUNCA lanza excepciones: una falla inesperada se responde con
 * status unavailable (RagService::unavailable()), así el frontend nunca recibe un 500
 * por la IA. Una consulta por vez: no hay historial (MVP).
 *
 * Agrega response_time_ms (tiempo total, en milisegundos) al final de la respuesta y
 * registra cada consulta sin datos del usuario: nunca la consulta, el answer, el mensaje
 * ni la traza de una excepción. Guía: docs/assistant-http-contract.md.
 *
 * health() (SCRUM-201) informa la disponibilidad de los proveedores de la cadena, para
 * que el frontend avise antes de consultar. También nunca lanza.
 *
 * welcome() y suggestions() (SCRUM-195) dan la bienvenida y las preguntas sugeridas del widget, desde
 * config('ai.assistant').
 *
 * @phpstan-import-type RagResponse from RagService
 * @phpstan-import-type Source from RagService
 *
 * askInConversation() (asistente conversacional, laboratorio) recibe además la ficha del trabajo
 * de la persona y devuelve la ficha actualizada; con ai.conversation.enabled en false se
 * comporta como ask().
 *
 * @phpstan-import-type Clarification from RagService
 * @phpstan-import-type Interpretation from RagService
 * @phpstan-import-type State from ConversationState
 *
 * @phpstan-type ChatbotResponse array{question: string, status: string, origin: string, backed_by_community: bool, notice: string, answer: ?string, orientation_label: ?string, disclaimer: string, unverified_warning: ?string, sources: list<Source>, sources_label: ?string, provider: ?string, degraded: bool, timestamp: string, clarification: ?Clarification, interpretation: ?Interpretation, response_time_ms: int}
 * @phpstan-type ProviderHealth array{name: string, role: string, configured: bool, reachable: bool, cooling_down: bool, simulated: bool, indexed_experiences: int, detail: ?string}
 * @phpstan-type HealthResponse array{status: string, notice: string, sources_available: bool, providers: list<ProviderHealth>, checked_at: string}
 */
class ChatbotService
{
    public const HEALTH_OK = 'ok';

    public const HEALTH_DEGRADED = 'degraded';

    public const HEALTH_UNAVAILABLE = 'unavailable';

    /** Clave de caché del resultado de health(). */
    public const HEALTH_CACHE_KEY = 'ai:health';

    /** Detalle fijo cuando el del proveedor podría exponer datos sensibles. */
    private const UNSAFE_DETAIL = 'Detalle no disponible.';

    public function __construct(
        private readonly RagService $rag,
        private readonly AiManager $ai,
        private readonly EmbeddingService $embeddings,
        private readonly ConversationalAssistant $conversation,
    ) {}

    /**
     * @return ChatbotResponse
     */
    public function ask(string $question): array
    {
        $start = hrtime(true);

        try {
            $result = $this->rag->query($question);
        } catch (Throwable $e) {
            // Solo la clase: el mensaje y la traza pueden contener datos del usuario.
            $this->log('error', 'Error inesperado en el asistente', ['exception' => $e::class]);
            $result = $this->unavailable($question);
        }

        return $this->finish($result, $start);
    }

    /**
     * Consulta dentro de una conversación (asistente conversacional). Nunca lanza: ante una
     * falla inesperada responde unavailable y conserva la ficha anterior.
     *
     * @return array{response: ChatbotResponse, state: State}
     */
    public function askInConversation(string $question, mixed $state): array
    {
        $state = ConversationState::normalize($state);

        if (! (bool) config('ai.conversation.enabled', false)) {
            return ['response' => $this->ask($question), 'state' => $state];
        }

        $start = hrtime(true);

        try {
            $turn = $this->conversation->turn($question, $state);
            $result = $turn['response'];
            $state = $turn['state'];
        } catch (Throwable $e) {
            $this->log('error', 'Error inesperado en el asistente', ['exception' => $e::class]);
            $result = $this->unavailable($question);
        }

        return ['response' => $this->finish($result, $start), 'state' => $state];
    }

    /**
     * Agrega el tiempo de respuesta y registra la consulta, sin datos del usuario.
     *
     * @param  RagResponse  $result
     * @return ChatbotResponse
     */
    private function finish(array $result, int $start): array
    {
        $result['response_time_ms'] = max(0, intdiv(hrtime(true) - $start, 1_000_000));

        $this->log('info', 'Consulta al asistente', [
            'status' => $result['status'],
            'origin' => $result['origin'],
            'provider' => $result['provider'],
            'sources' => count($result['sources']),
            'degraded' => $result['degraded'],
            'response_time_ms' => $result['response_time_ms'],
            'unverified_warning' => $result['unverified_warning'] !== null,
        ]);

        return $result;
    }

    /**
     * Mensaje de bienvenida del widget (SCRUM-195), de config('ai.assistant.welcome').
     */
    public function welcome(): string
    {
        $welcome = config('ai.assistant.welcome');

        return is_string($welcome) ? trim($welcome) : '';
    }

    /**
     * Preguntas sugeridas del widget (SCRUM-195), de config('ai.assistant.suggestions'). Descarta las que no
     * son texto o quedan vacías. El largo no se controla acá: el widget las envía como si el usuario las
     * hubiera escrito, con la misma validación.
     *
     * @return list<string>
     */
    public function suggestions(): array
    {
        $suggestions = config('ai.assistant.suggestions');

        if (! is_array($suggestions)) {
            return [];
        }

        $valid = [];

        foreach ($suggestions as $suggestion) {
            if (is_string($suggestion) && ($suggestion = trim($suggestion)) !== '') {
                $valid[] = $suggestion;
            }
        }

        return $valid;
    }

    /**
     * Disponibilidad del asistente (SCRUM-201). Nunca lanza: ante cualquier falla
     * devuelve unavailable. Se cachea ai.health.cache_seconds segundos (0: sin caché).
     *
     * - ok: el principal responde y no está en pausa;
     * - degraded: solo responde el alternativo, o el principal responde pero está en pausa;
     * - unavailable: no responde ninguno, o no hay proveedores.
     *
     * sources_available es siempre true: la búsqueda de experiencias no depende de la IA,
     * así que aun sin proveedores el asistente devuelve las fuentes (sources_only).
     *
     * @return HealthResponse
     */
    public function health(): array
    {
        try {
            $seconds = (int) config('ai.health.cache_seconds', 30);

            return $seconds > 0
                ? Cache::remember(self::HEALTH_CACHE_KEY, $seconds, fn (): array => $this->checkHealth())
                : $this->checkHealth();
        } catch (Throwable $e) {
            $this->log('error', 'Error inesperado al verificar el asistente', ['exception' => $e::class]);

            return $this->healthResponse([]);
        }
    }

    /**
     * @return HealthResponse
     */
    private function checkHealth(): array
    {
        $providers = [];

        foreach (array_values($this->ai->chainNames()) as $index => $name) {
            $providers[] = $this->providerHealth($name, $index === 0 ? 'primary' : 'fallback');
        }

        return $this->healthResponse($providers);
    }

    /**
     * Estado de un proveedor. Si está simulado como caído o no está configurado, no se
     * llama a su health() (sin HTTP). Una falla del proveedor se informa como no
     * disponible, sin el mensaje de la excepción.
     *
     * @return ProviderHealth
     */
    private function providerHealth(string $name, string $role): array
    {
        $health = [
            'name' => $name,
            'role' => $role,
            'configured' => false,
            'reachable' => false,
            'cooling_down' => false,
            'simulated' => false,
            'indexed_experiences' => 0,
            'detail' => null,
        ];

        try {
            $health['cooling_down'] = $this->ai->isCoolingDown($name);
            $health['simulated'] = $this->ai->isSimulatedUnavailable($name);
            $provider = $this->ai->make($name);
            $health['configured'] = $provider->isConfigured();
            $health['indexed_experiences'] = $health['configured'] ? $this->indexedExperiences($name, $provider->embeddingModel()) : 0;

            if ($health['simulated']) {
                $health['detail'] = 'Caída simulada (AI_SIMULATE_UNAVAILABLE).';
            } elseif (! $health['configured']) {
                $health['detail'] = 'El proveedor no está configurado.';
            } else {
                $result = $provider->health();
                $health['reachable'] = $result['reachable'];
                $health['detail'] = $this->safeDetail($result['detail']);
            }
        } catch (Throwable $e) {
            $this->log('error', 'Error inesperado al verificar un proveedor de IA', ['provider' => $name, 'exception' => $e::class]);
            $health['reachable'] = false;
            $health['detail'] = 'No se pudo verificar el proveedor.';
        }

        return $health;
    }

    /**
     * Experiencias indexadas con ese proveedor + modelo (SCRUM-192). Una falla de la base
     * no marca al proveedor como caído: se informa 0.
     */
    private function indexedExperiences(string $name, string $model): int
    {
        try {
            return $this->embeddings->indexedCount($name, $model);
        } catch (Throwable $e) {
            $this->log('error', 'Error inesperado al contar el índice de embeddings', ['provider' => $name, 'exception' => $e::class]);

            return 0;
        }
    }

    /**
     * @param  list<ProviderHealth>  $providers
     * @return HealthResponse
     */
    private function healthResponse(array $providers): array
    {
        $primary = $providers[0] ?? null;
        $anyReachable = array_filter($providers, fn (array $provider): bool => $provider['reachable']) !== [];

        $status = match (true) {
            $primary !== null && $primary['reachable'] && ! $primary['cooling_down'] => self::HEALTH_OK,
            $anyReachable => self::HEALTH_DEGRADED,
            default => self::HEALTH_UNAVAILABLE,
        };

        $noticeKey = $status;
        if ($status === self::HEALTH_DEGRADED && array_any($providers, fn (array $provider): bool => $provider['role'] === 'fallback'
            && $provider['configured'] && $provider['reachable'] && ! $provider['cooling_down'])) {
            $noticeKey = 'degraded_fallback';
        }

        $notice = config("ai.messages.health.{$noticeKey}");

        return [
            'status' => $status,
            'notice' => is_string($notice) && $notice !== '' ? $notice : (string) config('ai.messages.ai_unavailable'),
            'sources_available' => true,
            'providers' => $providers,
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /**
     * El detalle de health() de cada proveedor es un texto fijo, pero un proveedor nuevo
     * podría incluir una URL, una clave o un mensaje crudo: en ese caso se reemplaza.
     */
    private function safeDetail(?string $detail): ?string
    {
        if ($detail === null || trim($detail) === '') {
            return null;
        }

        $unsafe = mb_strlen($detail) > 200
            || preg_match('/[\r\n]|https?:\/\/|www\./i', $detail) === 1;

        foreach ((array) config('ai.providers', []) as $provider) {
            $key = is_array($provider) ? ($provider['api_key'] ?? null) : null;

            if (is_string($key) && $key !== '' && str_contains($detail, $key)) {
                $unsafe = true;
            }
        }

        return $unsafe ? self::UNSAFE_DETAIL : $detail;
    }

    /**
     * Respuesta unavailable de RagService. Si también fallara, un mínimo armado acá con
     * las mismas claves, sin depender de nada que pueda lanzar.
     *
     * @return RagResponse
     */
    private function unavailable(string $question): array
    {
        try {
            return $this->rag->unavailable($question);
        } catch (Throwable $e) {
            $this->log('error', 'Error inesperado en el asistente', ['exception' => $e::class]);
        }

        $notice = config('ai.messages.ai_unavailable');
        $disclaimer = config('ai.messages.disclaimer');

        return [
            'question' => $question,
            'status' => RagService::UNAVAILABLE,
            'origin' => RagService::ORIGIN_NONE,
            'backed_by_community' => false,
            'notice' => is_string($notice) && $notice !== '' ? $notice : 'El asistente de IA no está disponible en este momento.',
            'answer' => null,
            'orientation_label' => null,
            'disclaimer' => is_string($disclaimer) && trim($disclaimer) !== '' ? $disclaimer : RagService::FALLBACK_DISCLAIMER,
            'unverified_warning' => null,
            'sources' => [],
            'sources_label' => null,
            'provider' => null,
            'degraded' => true,
            'timestamp' => date(DATE_ATOM),
            'clarification' => null,
            'interpretation' => null,
        ];
    }

    /**
     * Un log que falla no puede romper la respuesta.
     *
     * @param  array<string, mixed>  $context
     */
    private function log(string $level, string $message, array $context): void
    {
        try {
            Log::log($level, $message, $context);
        } catch (Throwable) {
            // Sin log: la respuesta sigue.
        }
    }
}
