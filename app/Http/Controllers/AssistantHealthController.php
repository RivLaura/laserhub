<?php

namespace App\Http\Controllers;

use App\Services\Ai\ChatbotService;
use Illuminate\Http\JsonResponse;

/**
 * Disponibilidad del asistente de IA (SCRUM-201): GET /assistant/health, solo para
 * usuarios verificados. 200 con ok o degraded, 503 con unavailable. No consume el límite
 * de consultas. Contrato: docs/assistant-http-contract.md, "Disponibilidad del asistente".
 */
class AssistantHealthController extends Controller
{
    public function __invoke(ChatbotService $chatbot): JsonResponse
    {
        $health = $chatbot->health();

        return response()->json($health, $health['status'] === ChatbotService::HEALTH_UNAVAILABLE ? 503 : 200);
    }
}
