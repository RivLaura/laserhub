<?php

namespace App\Services\Ai;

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
 * @phpstan-import-type RagResponse from RagService
 * @phpstan-import-type Source from RagService
 *
 * @phpstan-type ChatbotResponse array{question: string, status: string, origin: string, backed_by_community: bool, notice: string, answer: ?string, orientation_label: ?string, disclaimer: string, unverified_warning: ?string, sources: list<Source>, sources_label: ?string, provider: ?string, degraded: bool, timestamp: string, response_time_ms: int}
 */
class ChatbotService
{
    public function __construct(private readonly RagService $rag) {}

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
