<?php

namespace App\Services\Ai\Conversation;

use Illuminate\Support\Facades\Auth;

/**
 * Ficha del trabajo de cada usuario, en su sesión (asistente conversacional). La comparten
 * el widget y POST /assistant/ask, igual que el límite de consultas. Cada usuario tiene su
 * propia clave, así una conversación nunca influye en la de otra persona; "Limpiar" o el
 * campo reset del endpoint la borran, y vence sola después de ai.conversation.ttl_minutes.
 *
 * @phpstan-import-type State from ConversationState
 */
class ConversationMemory
{
    /** @return State */
    public function get(): array
    {
        $key = $this->key();

        return ConversationState::normalize($key === null ? null : session($key));
    }

    /** @param State $state */
    public function put(array $state): void
    {
        $key = $this->key();

        if ($key !== null) {
            session()->put($key, $state);
        }
    }

    public function forget(): void
    {
        $key = $this->key();

        if ($key !== null) {
            session()->forget($key);
        }
    }

    private function key(): ?string
    {
        $id = Auth::id();

        return $id === null ? null : 'assistant.conversation.'.$id;
    }
}
