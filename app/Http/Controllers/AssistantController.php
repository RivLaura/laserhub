<?php

namespace App\Http\Controllers;

use App\Services\Ai\ChatbotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoint del asistente de IA (SCRUM-194): POST /assistant/ask, solo para usuarios
 * verificados. Valida la consulta y delega en ChatbotService::ask(), que nunca lanza.
 * Responde 200 en todos los casos, también con status unavailable: el estado va en el
 * JSON, no en el código HTTP. Una consulta por vez: los campos extra (por ejemplo
 * history) se ignoran. Contrato: docs/assistant-http-contract.md.
 */
class AssistantController extends Controller
{
    public function __invoke(Request $request, ChatbotService $chatbot): JsonResponse
    {
        // TrimStrings ya recortó: una consulta de solo espacios llega null y da 422.
        $validated = $request->validate([
            'question' => ['required', 'string', 'max:'.(int) config('ai.assistant.max_question_length', 1000)],
        ]);

        return response()->json($chatbot->ask((string) $validated['question']));
    }
}
