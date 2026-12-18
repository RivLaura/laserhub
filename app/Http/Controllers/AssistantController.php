<?php

namespace App\Http\Controllers;

use App\Services\Ai\ChatbotService;
use App\Services\Ai\Conversation\ConversationMemory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoint del asistente de IA (SCRUM-194): POST /assistant/ask, solo para usuarios
 * verificados. Valida la consulta y delega en ChatbotService, que nunca lanza. Responde 200
 * en todos los casos, también con status unavailable: el estado va en el JSON, no en el
 * código HTTP. Contrato: docs/assistant-http-contract.md.
 *
 * Asistente conversacional (laboratorio): la ficha del trabajo se guarda en la sesión del
 * usuario (ConversationMemory), compartida con el widget; el cliente no la envía ni la
 * recibe. reset: true empieza una conversación nueva. Los campos extra (por ejemplo history)
 * se siguen ignorando: el historial nunca se reenvía al proveedor.
 */
class AssistantController extends Controller
{
    public function __invoke(Request $request, ChatbotService $chatbot, ConversationMemory $memory): JsonResponse
    {
        // TrimStrings ya recortó: una consulta de solo espacios llega null y da 422.
        $validated = $request->validate([
            'question' => ['required', 'string', 'max:'.(int) config('ai.assistant.max_question_length', 1000)],
            'reset' => ['sometimes', 'boolean'],
        ]);

        if ((bool) ($validated['reset'] ?? false)) {
            $memory->forget();
        }

        $turn = $chatbot->askInConversation((string) $validated['question'], $memory->get());
        $memory->put($turn['state']);

        return response()->json($turn['response']);
    }
}
