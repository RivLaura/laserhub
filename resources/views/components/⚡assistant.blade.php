<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/*
 * SCRUM-162 — Widget flotante del asistente de IA (botón con el avatar animado + panel), portado de TifTEST
 * (partials/assistant-widget, partials/assistant-avatar y livewire/chatbot). Solo para usuarios autenticados con
 * el correo verificado, administradores incluidos: boot() lo exige en cada pedido, así que montar el componente
 * a mano no alcanza para usarlo. El layout además lo monta solo para verificados.
 *
 * Una consulta por vez: la lista de mensajes es solo visual y no se le manda al modelo como historial (RFC05
 * quedó fuera del MVP). En esta tarea ask() solo muestra la pregunta; la respuesta la conecta SCRUM-163.
 *
 * Uso (layouts/app/sidebar): @persist('assistant') <livewire:assistant /> @endpersist
 */
new class extends Component
{
    public string $question = '';

    /**
     * Mensajes del panel, en orden. Locked: los agrega solo el servidor.
     *
     * @var list<array{role: 'user', content: string}>
     */
    #[Locked]
    public array $messages = [];

    public function boot(): void
    {
        $user = Auth::user();

        abort_unless($user instanceof User && $user->hasVerifiedEmail(), 403);
    }

    public function ask(): void
    {
        $this->question = trim($this->question);

        $this->validate(
            ['question' => ['required', 'string', 'max:'.$this->maxQuestionLength()]],
            [],
            ['question' => 'consulta'],
        );

        $question = $this->question;
        $this->messages[] = ['role' => 'user', 'content' => $question];
        $this->question = '';

        // SCRUM-163: punto de conexión con el backend. Acá va ChatbotService::ask($question): se avisa
        // al widget con $this->dispatch('assistant-state', state: 'thinking'), se agrega la respuesta a
        // $messages (con role 'assistant') y se cierra con state 'answered'. Solo se le pasa $question,
        // nunca $messages: una consulta por vez, sin historial para el modelo.

        $this->dispatch('chat-updated');
    }

    /** Vacía el panel (botón "Limpiar" de la cabecera). */
    public function clearChat(): void
    {
        $this->resetValidation();
        $this->reset('question', 'messages');
    }

    public function maxQuestionLength(): int
    {
        return (int) config('ai.assistant.max_question_length');
    }
};
?>

{{-- Estado del widget en Alpine (abierto, saludo y data-state). Livewire no lo pisa al actualizar el componente. --}}
<div class="fixed bottom-4 right-4 z-[60] flex flex-col items-end gap-3 sm:bottom-6 sm:right-6"
    id="assistant-widget"
    x-data="{
        open: $persist(false).as('assistant-open').using(sessionStorage),
        greeted: $persist(false).as('assistant-greeted').using(sessionStorage),
        state: 'idle',
        showGreeting: false,
        setState(state) {
            this.state = state;
            if (state === 'answered') setTimeout(() => { if (this.state === 'answered') this.state = 'idle'; }, 1400);
        },
        greet() {
            if (this.greeted || this.open) return;
            this.greeted = true;
            this.showGreeting = true;
            this.state = 'greeting';
            setTimeout(() => { this.showGreeting = false; if (this.state === 'greeting') this.state = 'idle'; }, 6000);
        },
        close() {
            this.open = false;
            this.$refs.toggle.focus();
        },
    }"
    x-init="$watch('open', value => {
        if (! value) return;
        showGreeting = false;
        $nextTick(() => {
            window.dispatchEvent(new CustomEvent('chat-updated'));
            $refs.question?.focus();
        });
    });
    if (open) $nextTick(() => window.dispatchEvent(new CustomEvent('chat-updated')));
    setTimeout(() => greet(), 1800)"
    x-bind:data-state="state"
    x-bind:data-open="open.toString()"
    data-state="idle"
    data-open="false"
    x-on:open-assistant.window="open = true"
    x-on:assistant-state.window="setState($event.detail.state)"
    x-on:keydown.escape.window="if (open) close()">

    <div x-show="open" x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 translate-y-3 scale-95"
        x-transition:enter-end="opacity-100 translate-y-0 scale-100"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        role="dialog"
        aria-label="Asistente IA"
        id="assistant-panel"
        class="assistant-panel flex h-[calc(100dvh-7rem)] w-[calc(100vw-2rem)] origin-bottom-right flex-col overflow-hidden rounded-2xl border border-zinc-200 bg-white text-[#172554] sm:h-[640px] sm:max-h-[calc(100dvh-8rem)] sm:w-[420px] dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">

        {{-- Cabecera --}}
        <div class="flex shrink-0 items-center gap-3 border-b border-zinc-100 bg-zinc-50 px-4 py-3 dark:border-zinc-700 dark:bg-zinc-800">
            @include('partials.assistant-avatar', ['class' => 'size-9 shrink-0', 'id' => 'header'])
            <div class="min-w-0 flex-1">
                <h2 class="font-semibold text-[#172554] dark:text-zinc-100">Asistente Láser</h2>
                <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">Prioriza experiencias de la comunidad</p>
            </div>
            <button type="button" wire:click="clearChat" class="text-sm font-medium text-zinc-500 hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200">Limpiar</button>
            <button type="button" x-on:click="close()" aria-label="Cerrar el asistente" class="p-1 text-2xl leading-none text-zinc-500 hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200">&times;</button>
        </div>

        {{-- Mensajes. Lleva al inicio del último: el aviso de respaldo de la respuesta (SCRUM-163) tiene que verse antes que el texto. --}}
        <div class="relative flex-1 space-y-4 overflow-y-auto p-4" id="assistant-messages"
            x-on:chat-updated.window="setTimeout(() => $el.scrollTop = $el.lastElementChild.offsetTop - 12, 50)">
            <div class="chat-enter flex justify-start">
                <div class="max-w-[90%] rounded-2xl rounded-bl-md bg-zinc-100 px-4 py-3 text-[#172554] dark:bg-zinc-800 dark:text-zinc-100">
                    ¡Hola! Soy el asistente de Comunidad Láser. Contame qué material, máquina o trabajo querés consultar y te respondo a partir de las experiencias aprobadas de la comunidad.
                </div>
            </div>

            @foreach ($messages as $index => $message)
                <div class="chat-enter flex justify-end" wire:key="assistant-message-{{ $index }}" data-assistant-message="{{ $message['role'] }}">
                    <div class="max-w-[85%] whitespace-pre-wrap break-words rounded-2xl rounded-br-md bg-[#3156a3] px-4 py-3 text-white">{{ $message['content'] }}</div>
                </div>
            @endforeach
        </div>

        {{-- Consulta --}}
        <div class="shrink-0 border-t border-zinc-100 bg-zinc-50 px-4 py-3 dark:border-zinc-700 dark:bg-zinc-800">
            <form wire:submit="ask" class="flex gap-2">
                <input type="text"
                    x-ref="question"
                    wire:model="question"
                    aria-label="Tu consulta"
                    @error('question') aria-invalid="true" aria-describedby="assistant-question-error" @enderror
                    maxlength="{{ $this->maxQuestionLength() }}"
                    placeholder="Escribí tu consulta…"
                    class="min-w-0 flex-1 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-[#172554] placeholder:text-zinc-400 focus:border-[#3156a3] focus:outline-none focus:ring-2 focus:ring-[#3156a3] dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-100 dark:placeholder:text-zinc-500 dark:focus:border-[#8050c7] dark:focus:ring-[#8050c7]"
                    autocomplete="off">
                <button type="submit"
                    wire:loading.attr="disabled"
                    wire:target="ask"
                    class="rounded-lg bg-[#3156a3] px-4 py-2 font-semibold text-white transition-colors hover:bg-[#2a4a8c] disabled:cursor-not-allowed disabled:opacity-50">
                    Enviar
                </button>
            </form>
            @error('question') <p id="assistant-question-error" class="mt-2 text-sm text-red-600 dark:text-red-400" role="alert">{{ $message }}</p> @enderror
        </div>
    </div>

    <div class="flex items-center gap-3">
        <p x-show="showGreeting" x-cloak
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 translate-x-2"
            x-transition:enter-end="opacity-100 translate-x-0"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-end="opacity-0"
            id="assistant-greeting"
            class="assistant-greeting max-w-[15rem] rounded-2xl rounded-br-sm border border-zinc-200 bg-white px-4 py-2 text-sm font-medium text-[#172554] dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100">
            ¡Hola! ¿Te ayudo con tus parámetros?
        </p>

        <button type="button" id="assistant-toggle"
            x-ref="toggle"
            x-on:click="open = ! open"
            x-bind:aria-expanded="open.toString()"
            aria-expanded="false"
            aria-controls="assistant-panel"
            aria-label="Abrir o cerrar el asistente IA"
            title="Asistente IA"
            class="assistant-toggle shrink-0">
            @include('partials.assistant-avatar', ['class' => 'block size-14 sm:size-16', 'id' => 'toggle'])
        </button>
    </div>
</div>
