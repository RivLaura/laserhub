<?php

use App\Models\User;
use App\Services\Ai\ChatbotService;
use App\Services\Ai\Conversation\ConversationMemory;
use App\Services\Ai\EvidenceEvaluator;
use App\Services\Ai\RagService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

/*
 * SCRUM-162 — Widget flotante del asistente de IA (botón con el avatar animado + panel), portado de TifTEST
 * (partials/assistant-widget, partials/assistant-avatar y livewire/chatbot). Solo para usuarios autenticados con
 * el correo verificado, administradores incluidos: boot() lo exige en cada pedido, así que montar el componente
 * a mano no alcanza para usarlo. El layout además lo monta solo para verificados.
 *
 * SCRUM-163 — Conexión con ChatbotService, en dos pasos como TifTEST: ask() muestra la pregunta enseguida y
 * deja $pendingQuestion; el navegador llama solo a generateAnswer(), que consulta al servicio y agrega la
 * respuesta completa (el arreglo del contrato, docs/assistant-http-contract.md). El límite de consultas es el
 * mismo de POST /assistant/ask (limitador 'assistant'), con las mismas claves: cuentan juntas.
 *
 * Una consulta por vez: al servicio solo le llega la pregunta, nunca $messages (RFC05 quedó fuera del MVP).
 * Los mensajes se guardan en la sesión del usuario (los últimos 20) para no perderlos al recargar; con
 * wire:navigate no hace falta, porque el layout monta el widget dentro de @persist('assistant').
 *
 * SCRUM-195 — Bienvenida (ChatbotService::welcome()) como primer mensaje del asistente, siempre visible, y las
 * preguntas sugeridas (ChatbotService::suggestions()) como chips mientras no haya consultas, como en TifTEST.
 * Tocar una pasa por ask(): misma validación y mismo límite que una consulta escrita. Con Limpiar vuelven.
 *
 * SCRUM-167 — Cada respuesta abre con una banda de estado según status (título corto + el notice del backend),
 * como en TifTEST. Con insufficient la banda es ámbar y va siempre antes del answer y de cualquier orientación.
 * Al abrir el panel por primera vez en la sesión, checkHealth() consulta ChatbotService::health() (con su
 * propia caché); con degraded o unavailable su notice queda arriba del panel, sin bloquear la consulta.
 *
 * SCRUM-197 — Experiencias de respaldo (sources) como en el bloque de fuentes de TifTEST, sin autor ni similitud
 * (el contrato no los trae): título con enlace a la experiencia aprobada (community.experiences.show), datos,
 * relevancia y parámetros. Primero las citadas y aparte las demás ("También consultadas"). Las citas [E1]… del
 * answer enlazan a su tarjeta dentro del panel (citedAnswerHtml()).
 *
 * Asistente conversacional (laboratorio): generateAnswer() usa ChatbotService::askInConversation() con la ficha
 * del trabajo de ConversationMemory (la misma sesión que POST /assistant/ask). Una respuesta con status
 * clarification muestra las preguntas con opciones rápidas, que se agregan al campo de consulta; toda respuesta
 * puede traer interpretation (lo que entendió el asistente y las advertencias). "Limpiar" borra también la ficha.
 *
 * Uso (layouts/app/sidebar): @persist('assistant') <livewire:assistant /> @endpersist
 *
 * @phpstan-import-type ChatbotResponse from ChatbotService
 * @phpstan-import-type Source from RagService
 */
new class extends Component
{
    /** Mensajes que se guardan en la sesión. */
    private const MAX_STORED_MESSAGES = 20;

    /** Nombre del limitador de POST /assistant/ask (AppServiceProvider::configureAssistantRateLimit). */
    private const RATE_LIMITER = 'assistant';

    /** SCRUM-171: únicas etiquetas que puede tener el answer ya convertido de Markdown (ver answerHtml()). */
    private const ANSWER_TAGS = ['p', 'ul', 'ol', 'li', 'strong', 'em', 'code', 'pre', 'br'];

    /** SCRUM-197: forma del ref de una fuente que el answer puede citar ([E1], [E2]…). */
    private const CITATION_REF = '/^E[1-9][0-9]*$/';

    public string $question = '';

    /**
     * Mensajes del panel, en orden: la pregunta del usuario o la respuesta completa del servicio.
     * Locked: los agrega solo el servidor.
     *
     * @var list<array{role: 'user', content: string}|array{role: 'assistant', result: ChatbotResponse}>
     */
    #[Locked]
    public array $messages = [];

    /**
     * Pregunta que espera respuesta. Locked: si el cliente pudiera fijarla, llamaría a generateAnswer()
     * sin pasar por ask(), es decir, sin validación ni límite de consultas.
     */
    #[Locked]
    public ?string $pendingQuestion = null;

    /**
     * SCRUM-167: disponibilidad del asistente, verificada una vez por sesión (null: todavía no se verificó).
     * Locked: el aviso lo decide el servidor.
     *
     * @var array{status: string, notice: string}|null
     */
    #[Locked]
    public ?array $health = null;

    public function boot(): void
    {
        $user = Auth::user();

        abort_unless($user instanceof User && $user->hasVerifiedEmail(), 403);
    }

    public function mount(): void
    {
        $stored = session($this->sessionKey());
        $this->messages = is_array($stored) ? array_values($stored) : [];

        $health = session($this->healthKey());
        $this->health = is_array($health) && is_string($health['status'] ?? null) && is_string($health['notice'] ?? null)
            ? ['status' => $health['status'], 'notice' => $health['notice']]
            : null;
    }

    /**
     * SCRUM-167: el navegador la llama al abrir el panel. Solo la primera vez en la sesión consulta
     * ChatbotService::health(), que nunca lanza y tiene su propia caché; después no hace nada.
     */
    public function checkHealth(ChatbotService $chatbot): void
    {
        if ($this->health !== null) {
            return;
        }

        $health = $chatbot->health();
        $this->health = ['status' => $health['status'], 'notice' => $health['notice']];
        session()->put($this->healthKey(), $this->health);
    }

    /** Primer paso: valida, aplica el límite y muestra la pregunta; la respuesta la pide el navegador. */
    public function ask(): void
    {
        if ($this->pendingQuestion !== null) {
            return;
        }

        $this->question = trim($this->question);

        $this->validate(
            ['question' => ['required', 'string', 'max:'.$this->maxQuestionLength()]],
            [],
            ['question' => 'consulta'],
        );

        $retryAfter = $this->hitRateLimit();

        if ($retryAfter !== null) {
            $this->addError('question', sprintf(
                '%s Podés volver a consultar en %d %s.',
                config('ai.messages.rate_limited'),
                $retryAfter,
                $retryAfter === 1 ? 'segundo' : 'segundos',
            ));

            return;
        }

        $this->pendingQuestion = $this->question;
        $this->messages[] = ['role' => 'user', 'content' => $this->pendingQuestion];
        $this->question = '';
        $this->remember();

        $this->dispatch('chat-updated');
        $this->dispatch('assistant-state', state: 'thinking');
        $this->js('$wire.generateAnswer()');
    }

    /**
     * Segundo paso: consulta al servicio, que nunca lanza (una falla de la IA llega como status unavailable o
     * degraded). Sin set_time_limit: con artisan serve, max_execution_time (30 s) cuenta tiempo de CPU en Linux,
     * no la espera de red, así que una respuesta lenta de Ollama con CPU no lo agota; el endpoint HTTP tampoco lo
     * cambia. El tope real de la espera son los timeouts de cada proveedor (config/ai.php).
     */
    public function generateAnswer(ChatbotService $chatbot, ConversationMemory $memory): void
    {
        if ($this->pendingQuestion === null) {
            return;
        }

        $question = $this->pendingQuestion;

        try {
            $turn = $chatbot->askInConversation($question, $memory->get());
            $memory->put($turn['state']);
            $this->messages[] = ['role' => 'assistant', 'result' => $turn['response']];
        } finally {
            // Aunque algo fallara fuera del servicio, el envío no queda deshabilitado para siempre.
            $this->pendingQuestion = null;
            $this->remember();
            $this->dispatch('chat-updated');
            $this->dispatch('assistant-state', state: 'answered');
        }
    }

    /**
     * SCRUM-195: consulta la sugerencia $index como si el usuario la hubiera escrito. El índice viene del
     * cliente, así que el texto sale siempre del servicio: el cliente no puede mandar otra cosa por acá.
     */
    public function useSuggestion(int $index): void
    {
        if ($this->pendingQuestion !== null || $this->messages !== []) {
            return;
        }

        $suggestion = $this->suggestions()[$index] ?? null;

        if ($suggestion === null) {
            return;
        }

        $this->question = $suggestion;
        $this->ask();
    }

    public function welcome(): string
    {
        return app(ChatbotService::class)->welcome();
    }

    /**
     * @return list<string>
     */
    public function suggestions(): array
    {
        return app(ChatbotService::class)->suggestions();
    }

    /**
     * Vacía el panel, la sesión y la ficha de la conversación (botón "Limpiar" de la cabecera). Funciona siempre,
     * también con una consulta pendiente: si la respuesta no llegó (por ejemplo, el pedido se cortó), el panel no
     * queda bloqueado. Livewire procesa los pedidos de un componente en orden, así que un generateAnswer() en curso
     * termina antes y el siguiente ya no encuentra consulta pendiente.
     */
    public function clearChat(): void
    {
        session()->forget($this->sessionKey());
        app(ConversationMemory::class)->forget();
        $this->resetValidation();
        $this->question = '';
        $this->messages = [];
        $this->pendingQuestion = null;
        $this->dispatch('assistant-state', state: 'idle');
    }

    public function maxQuestionLength(): int
    {
        return (int) config('ai.assistant.max_question_length');
    }

    /**
     * Aplica los Limit del limitador 'assistant' con las mismas claves que ThrottleRequests le da a un limitador
     * con nombre (md5 del nombre + la clave del Limit), así las consultas por el widget y por POST /assistant/ask
     * suman en el mismo contador. Devuelve los segundos que faltan si algún tope está agotado (y no cuenta el
     * intento), o null si se puede consultar (y lo cuenta en todos los topes).
     *
     * A diferencia del endpoint, que cuenta también los pedidos inválidos (422), acá se cuenta después de
     * validar: una consulta vacía del widget no llega al servidor como consulta.
     */
    private function hitRateLimit(): ?int
    {
        $limiter = RateLimiter::limiter(self::RATE_LIMITER);

        if ($limiter === null) {
            return null;
        }

        // Como ThrottleRequests: el limitador puede devolver un Limit o una lista. Otro resultado (Unlimited o
        // una respuesta) no limita.
        $result = $limiter(request());
        $limits = array_filter(
            is_array($result) ? $result : [$result],
            fn (mixed $limit): bool => $limit instanceof Limit,
        );

        $retryAfter = null;

        foreach ($limits as $limit) {
            $key = md5(self::RATE_LIMITER.$limit->key);

            if (RateLimiter::tooManyAttempts($key, $limit->maxAttempts)) {
                $retryAfter = max($retryAfter ?? 0, max(1, RateLimiter::availableIn($key)));
            }
        }

        if ($retryAfter !== null) {
            return $retryAfter;
        }

        foreach ($limits as $limit) {
            RateLimiter::hit(md5(self::RATE_LIMITER.$limit->key), $limit->decaySeconds);
        }

        return null;
    }

    private function remember(): void
    {
        session()->put($this->sessionKey(), array_slice($this->messages, -self::MAX_STORED_MESSAGES));
    }

    private function sessionKey(): string
    {
        return 'assistant.messages.'.Auth::id();
    }

    /**
     * SCRUM-171: HTML del answer. Markdown con el HTML del modelo escapado (html_input escape) y los saltos de línea
     * simples como <br>, y después solo las etiquetas de ANSWER_TAGS: CommonMark no les pone atributos peligrosos
     * (a lo sumo class en code o start en ol). Así un enlace Markdown queda como su texto y una imagen desaparece:
     * el answer viene del modelo y nunca debe traer enlaces ni cargar nada de afuera.
     */
    protected function answerHtml(string $answer): string
    {
        $html = Str::markdown($answer, [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'renderer' => ['soft_break' => "<br>\n"],
        ]);

        return strip_tags($html, self::ANSWER_TAGS);
    }

    /**
     * SCRUM-197: id de la tarjeta de cada fuente visible, por ref. El índice del mensaje los hace únicos en el panel
     * (varias respuestas pueden tener su [E1]). Solo refs con la forma E1, E2…: son las únicas que se citan.
     *
     * @param  list<Source>  $sources
     * @return array<string, string>
     */
    protected function sourceAnchors(int $index, array $sources): array
    {
        $anchors = [];

        foreach ($sources as $source) {
            if (preg_match(self::CITATION_REF, $source['ref']) === 1) {
                $anchors[$source['ref']] = 'assistant-source-'.$index.'-'.$source['ref'];
            }
        }

        return $anchors;
    }

    /**
     * SCRUM-197: answerHtml() con las citas [E1], [E2]… como enlaces a su tarjeta (#id de sourceAnchors()). Se aplica
     * después de answerHtml(), solo en el texto entre etiquetas (nunca dentro de un atributo) y solo a las refs de
     * $anchors, es decir, de las fuentes visibles de esa respuesta. El enlace lo arma el servidor, con el ref y el id
     * escapados: el modelo no puede agregar otros enlaces.
     *
     * @param  array<string, string>  $anchors
     */
    protected function citedAnswerHtml(string $answer, array $anchors): string
    {
        $html = $this->answerHtml($answer);
        // Con PREG_SPLIT_DELIM_CAPTURE las posiciones impares son las etiquetas; las pares, texto ya escapado.
        $parts = $anchors === [] ? false : preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($parts === false) {
            return $html;
        }

        foreach ($parts as $position => $part) {
            if ($position % 2 === 0) {
                $parts[$position] = preg_replace_callback(
                    '/\[(E[1-9][0-9]*)\]/',
                    fn (array $match): string => isset($anchors[$match[1]])
                        ? sprintf(
                            '<a href="#%s" class="font-medium text-[#3156a3] underline decoration-dotted underline-offset-2 hover:decoration-solid dark:text-[#c4b5fd]" data-assistant-citation="%s">[%s]</a>',
                            e($anchors[$match[1]]), e($match[1]), e($match[1]),
                        )
                        : $match[0],
                    $part,
                ) ?? $part;
            }
        }

        return implode('', $parts);
    }

    private function healthKey(): string
    {
        return 'assistant.health.'.Auth::id();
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
        {{-- SCRUM-167: disponibilidad, una vez por sesión (el servidor lo vuelve a controlar). --}}
        healthChecked: @js($health !== null),
        checkHealth() {
            if (this.healthChecked) return;
            this.healthChecked = true;
            this.$wire.checkHealth();
        },
    }"
    x-init="$watch('open', value => {
        if (! value) return;
        checkHealth();
        showGreeting = false;
        $nextTick(() => {
            window.dispatchEvent(new CustomEvent('chat-updated'));
            $refs.question?.focus();
        });
    });
    if (open) { checkHealth(); $nextTick(() => window.dispatchEvent(new CustomEvent('chat-updated'))); }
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
            <button type="button" wire:click="clearChat" wire:loading.attr="disabled" wire:target="clearChat" class="text-sm font-medium text-zinc-500 hover:text-zinc-700 disabled:opacity-50 dark:text-zinc-400 dark:hover:text-zinc-200" data-assistant-clear>Limpiar</button>
            <button type="button" x-on:click="close()" aria-label="Cerrar el asistente" class="p-1 text-2xl leading-none text-zinc-500 hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200">&times;</button>
        </div>

        {{-- SCRUM-167: aviso de disponibilidad (notice de ChatbotService::health()). Solo informa: la consulta sigue habilitada. --}}
        @if ($health !== null && $health['status'] !== ChatbotService::HEALTH_OK)
            @php
                $healthUnavailable = $health['status'] === ChatbotService::HEALTH_UNAVAILABLE;
            @endphp
            <div @class([
                    'shrink-0 border-b px-4 py-2 text-sm',
                    'border-red-200 bg-red-50 text-red-800 dark:border-red-800/60 dark:bg-red-950/40 dark:text-red-200' => $healthUnavailable,
                    'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-700/60 dark:bg-amber-950/40 dark:text-amber-200' => ! $healthUnavailable,
                ])
                role="{{ $healthUnavailable ? 'alert' : 'status' }}"
                data-assistant-health="{{ $health['status'] }}">
                <p><span aria-hidden="true">⚠️ </span>{{ $health['notice'] }}</p>
            </div>
        @endif

        {{-- Mensajes. Lleva al inicio del último: el aviso de respaldo de la respuesta (SCRUM-163) tiene que verse antes que el texto. --}}
        <div class="relative flex-1 space-y-4 overflow-y-auto p-4" id="assistant-messages"
            x-on:chat-updated.window="setTimeout(() => $el.scrollTop = $el.lastElementChild.offsetTop - 12, 50)">
            {{-- SCRUM-195: bienvenida como primer mensaje del asistente. --}}
            <div class="chat-enter flex justify-start" data-assistant-message="welcome">
                <div class="max-w-[90%] rounded-2xl rounded-bl-md bg-zinc-100 px-4 py-3 text-[#172554] dark:bg-zinc-800 dark:text-zinc-100">{{ $this->welcome() }}</div>
            </div>

            @foreach ($messages as $index => $message)
                @if ($message['role'] === 'user')
                    <div class="chat-enter flex justify-end" wire:key="assistant-message-{{ $index }}" data-assistant-message="user">
                        <div class="max-w-[85%] whitespace-pre-wrap break-words rounded-2xl rounded-br-md bg-[#3156a3] px-4 py-3 text-white">{{ $message['content'] }}</div>
                    </div>
                @else
                    {{--
                        SCRUM-163: respuesta en el orden del contrato (notice → answer → disclaimer). Cada bloque lleva
                        data-assistant-block para crecer sin reordenar: el orientation_label antes del answer (SCRUM-171)
                        y sources_label / sources antes del disclaimer (SCRUM-197). Todo se escapa con {{ }}, salvo el
                        answer, que desde la SCRUM-171 pasa por Markdown con el HTML escapado.

                        SCRUM-167: la banda de estado es lo primero de la tarjeta, con el color y el título de su status
                        (como el match $style de TifTEST) y el notice del backend debajo. Así la falta de evidencia
                        (insufficient, ámbar) se informa antes del answer y de cualquier orientación, y se entiende sola.

                        SCRUM-171: la diferencia por origin va en el bloque del answer (borde, ícono y orientation_label),
                        nunca en la banda. community_context: respaldada (borde sólido, ícono de comunidad); ai_orientation:
                        orientación general (borde ámbar punteado, ícono de IA) y nunca fuentes; sources_only y none no
                        traen answer. El rótulo sale solo si viene (hay orientation_label si y solo si hay answer).

                        SCRUM-197: fuentes visibles solo con sources_label y nunca con ai_orientation (regla de la 171).
                        Sus anclas se calculan acá porque las usan el answer (citas) y el bloque de fuentes (ids).
                    --}}
                    @php
                        $result = $message['result'];
                        $sourcesVisible = $result['origin'] !== 'ai_orientation' && $result['sources_label'] !== null && $result['sources'] !== [];
                        $sourceAnchors = $sourcesVisible ? $this->sourceAnchors($index, $result['sources']) : [];
                        // [clases, título, role, ícono de advertencia]. Cualquier otro status se trata como unavailable.
                        [$bandClasses, $bandTitle, $bandRole, $bandWarning] = $result['notice'] === config('ai.messages.conceptual') ? ['border-sky-200 bg-sky-50 text-sky-900 dark:border-sky-800/60 dark:bg-sky-950/40 dark:text-sky-100', 'Explicación general', 'status', false] : match ($result['status']) {
                            'community' => ['border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-200', 'Respaldada por la comunidad', 'status', false],
                            'partial' => ['border-blue-200 bg-blue-50 text-blue-800 dark:border-blue-800/60 dark:bg-blue-950/40 dark:text-blue-200', 'Respaldo parcial', 'status', false],
                            'general' => ['border-sky-200 bg-sky-50 text-sky-900 dark:border-sky-800/60 dark:bg-sky-950/40 dark:text-sky-100', 'Respuesta general', 'status', false],
                            'clarification' => ['border-indigo-200 bg-indigo-50 text-indigo-900 dark:border-indigo-800/60 dark:bg-indigo-950/40 dark:text-indigo-100', 'Necesito algunos datos más', 'status', false],
                            'insufficient' => ['border-amber-300 border-l-4 border-l-amber-500 bg-amber-50 text-amber-900 dark:border-amber-700/60 dark:border-l-amber-400 dark:bg-amber-950/50 dark:text-amber-100', 'Sin evidencia suficiente', 'status', true],
                            // SCRUM-171: en modo claro, borde izquierdo y gris más marcado para separarla del fondo de la tarjeta.
                            'out_of_scope' => ['border-zinc-300 border-l-4 border-l-zinc-500 bg-zinc-200 text-zinc-800 dark:border-zinc-700 dark:border-l-zinc-400 dark:bg-zinc-700/60 dark:text-zinc-100', 'Fuera de tema', 'status', false],
                            default => ['border-red-200 bg-red-50 text-red-800 dark:border-red-800/60 dark:bg-red-950/40 dark:text-red-200', 'Asistente no disponible', 'alert', true],
                        };
                    @endphp
                    <div class="chat-enter flex justify-start" wire:key="assistant-message-{{ $index }}" data-assistant-message="assistant">
                        <article class="w-full overflow-hidden rounded-2xl rounded-bl-md bg-zinc-100 text-[#172554] dark:bg-zinc-800 dark:text-zinc-100"
                            data-status="{{ $result['status'] }}" data-origin="{{ $result['origin'] }}" @if ($result['degraded']) data-degraded @endif
                            aria-label="Respuesta del asistente">
                            {{-- Banda de estado: título por status + notice del backend, siempre visible y siempre primero. --}}
                            <div class="border-b px-4 py-3 text-sm {{ $bandClasses }}"
                                role="{{ $bandRole }}"
                                data-assistant-block="notice">
                                <p class="font-semibold" data-assistant-status-title>@if ($bandWarning)<span aria-hidden="true">⚠️ </span>@endif{{ $bandTitle }}</p>
                                <p class="mt-0.5">{{ $result['notice'] }}</p>
                            </div>

                            {{--
                                Asistente conversacional: lo que entendió el asistente (interpretation.summary), los datos sin
                                confirmar y las advertencias por material y láser. Todo texto de Laravel, escapado.
                            --}}
                            @php
                                $interpretation = $result['interpretation'] ?? null;
                                $clarification = $result['clarification'] ?? null;
                            @endphp
                            @if (is_array($interpretation) && (($interpretation['summary'] ?? '') !== '' || ($interpretation['unknown'] ?? []) !== [] || ($interpretation['notes'] ?? []) !== []))
                                <div class="mx-4 mt-3 space-y-1 text-xs text-zinc-600 dark:text-zinc-300" data-assistant-block="interpretation">
                                    @if (($interpretation['summary'] ?? '') !== '')
                                        <p><span class="font-semibold">Entendí:</span> {{ $interpretation['summary'] }}</p>
                                    @endif
                                    @if (($interpretation['unknown'] ?? []) !== [])
                                        <p><span class="font-semibold">Sin confirmar:</span> {{ implode(', ', $interpretation['unknown']) }}</p>
                                    @endif
                                    @foreach ($interpretation['notes'] ?? [] as $note)
                                        <p class="rounded-md bg-sky-50 px-2 py-1 text-sky-900 dark:bg-sky-950/40 dark:text-sky-100" data-assistant-note><span aria-hidden="true">ℹ️ </span>{{ $note }}</p>
                                    @endforeach
                                </div>
                            @endif

                            {{-- Asistente conversacional: preguntas de aclaración. Las opciones se agregan al campo de consulta. --}}
                            @if (is_array($clarification) && ($clarification['questions'] ?? []) !== [])
                                @php
                                    $isLastMessage = $index === array_key_last($messages);
                                @endphp
                                <div class="m-3 space-y-3 rounded-xl border-2 border-indigo-200 bg-white p-3 dark:border-indigo-800/60 dark:bg-zinc-900/60" data-assistant-block="clarification">
                                    @foreach ($clarification['questions'] as $clarificationQuestion)
                                        <div data-assistant-clarification="{{ $clarificationQuestion['slot'] }}">
                                            <p class="font-medium text-[#172554] dark:text-zinc-100">{{ $clarificationQuestion['text'] }}</p>
                                            @if ($isLastMessage && $pendingQuestion === null && ($clarificationQuestion['options'] ?? []) !== [])
                                                <div class="mt-2 flex flex-wrap gap-1.5" role="group" aria-label="Opciones de respuesta">
                                                    @foreach ($clarificationQuestion['options'] as $option)
                                                        <button type="button"
                                                            x-on:click="$wire.question = ($wire.question ? $wire.question + ', ' : '') + @js($option); $nextTick(() => $refs.question?.focus())"
                                                            class="rounded-full border border-indigo-200 bg-indigo-50 px-3 py-1 text-xs text-indigo-900 transition-colors hover:bg-indigo-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050c7] dark:border-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-100 dark:hover:bg-indigo-900/60"
                                                            data-assistant-option>{{ $option }}</button>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach
                                    @if ($isLastMessage && $pendingQuestion === null)
                                        <p class="text-xs text-zinc-500 dark:text-zinc-400">Podés tocar las opciones o responder con tus palabras, y después tocá Enviar. Si no sabés algún dato, decímelo.</p>
                                    @endif
                                </div>
                            @endif

                            {{--
                                SCRUM-171: answer con su orientation_label arriba, como en TifTEST (rótulo en negrita y
                                Markdown con listas), armado por answerHtml(): el HTML que traiga el modelo se escapa, los
                                saltos simples se conservan y solo quedan p, ul, ol, li, strong, em, code, pre y br. Sin
                                enlaces ni imágenes: un enlace queda como su texto y una imagen desaparece (las fuentes
                                tienen sus propios links, SCRUM-197). Un origin desconocido con answer se muestra neutro.
                                SCRUM-197: después, citedAnswerHtml() convierte las citas [En] de las fuentes visibles en
                                enlaces a su tarjeta; es el único enlace que puede tener el answer.
                            --}}
                            @if ($result['answer'] !== null)
                                @php
                                    $isOrientation = in_array($result['origin'], ['ai_orientation', 'ai_knowledge'], true);
                                    $isCommunity = in_array($result['origin'], ['community_context', 'community_summary'], true);
                                @endphp
                                <div @class([
                                        'm-3 space-y-2 break-words rounded-xl border-2 bg-white p-3 dark:bg-zinc-900/60',
                                        '[&_ol]:list-decimal [&_ol]:pl-5 [&_ul]:list-disc [&_ul]:pl-5 [&_li]:mt-0.5',
                                        'border-dashed border-amber-400 dark:border-amber-500/70' => $isOrientation,
                                        'border-emerald-300 dark:border-emerald-700/70' => $isCommunity && $result['status'] !== 'partial',
                                        'border-blue-300 dark:border-blue-700/70' => $isCommunity && $result['status'] === 'partial',
                                        'border-zinc-200 dark:border-zinc-700' => ! $isOrientation && ! $isCommunity,
                                    ])
                                    data-assistant-block="answer"
                                    data-answer-origin="{{ $result['origin'] }}">
                                    @if ($result['orientation_label'] !== null)
                                        <p @class([
                                                'flex items-start gap-2 text-sm font-semibold',
                                                'rounded-lg bg-amber-50 p-2 text-amber-900 dark:bg-amber-950/50 dark:text-amber-100' => $isOrientation,
                                                'text-emerald-800 dark:text-emerald-200' => $isCommunity && $result['status'] !== 'partial',
                                                'text-blue-800 dark:text-blue-200' => $isCommunity && $result['status'] === 'partial',
                                                'text-zinc-700 dark:text-zinc-300' => ! $isOrientation && ! $isCommunity,
                                            ])
                                            data-assistant-block="orientation-label">
                                            @if ($isOrientation)
                                                <flux:icon.sparkles variant="mini" class="mt-0.5 size-4 shrink-0" aria-hidden="true" data-assistant-icon="ai" />
                                            @elseif ($isCommunity)
                                                <flux:icon.user-group variant="mini" class="mt-0.5 size-4 shrink-0" aria-hidden="true" data-assistant-icon="community" />
                                            @endif
                                            <span>{{ $result['orientation_label'] }}</span>
                                        </p>
                                    @endif
                                    <div class="text-[#172554] dark:text-zinc-100" data-assistant-answer-text>{!! $this->citedAnswerHtml($result['answer'], $sourceAnchors) !!}</div>
                                </div>
                            @endif

                            {{-- SCRUM-167: texto de la IA descartado; aviso visible, siempre antes de las fuentes. --}}
                            @if ($result['unverified_warning'] !== null)
                                <p class="mx-4 my-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm font-medium text-amber-800 dark:border-amber-700/60 dark:bg-amber-950/40 dark:text-amber-200" role="status" data-assistant-block="unverified-warning"><span aria-hidden="true">⚠️ </span>{{ $result['unverified_warning'] }}</p>
                            @endif

                            {{--
                                SCRUM-197: experiencias de respaldo, como el bloque de fuentes de TifTEST, sin autor ni
                                similitud (el contrato no los trae). sources_label como título; cada fuente es una tarjeta
                                con [ref] + título enlazado a la experiencia aprobada (la pantalla, no sources[].url, que
                                es el detalle JSON), material · tipo de trabajo · tecnología · máquina (sin los null), la
                                relevancia con su motivo y los parámetros como etiquetas, salvo con relevancia indirecta
                                (no aplican a la consulta). Primero las citadas; las demás aparte, bajo "También
                                consultadas" (si no hay citadas, como en sources_only, van todas sin ese subtítulo).
                            --}}
                            @if ($sourcesVisible)
                                @php
                                    $sourceGroups = [
                                        'cited' => array_values(array_filter($result['sources'], fn (array $source): bool => $source['cited'])),
                                        'other' => array_values(array_filter($result['sources'], fn (array $source): bool => ! $source['cited'])),
                                    ];
                                @endphp
                                <div class="px-4 pb-4" data-assistant-block="sources">
                                    <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ $result['sources_label'] }}</p>
                                    @foreach ($sourceGroups as $group => $groupSources)
                                        @continue($groupSources === [])
                                        @if ($group === 'other' && $sourceGroups['cited'] !== [])
                                            <p class="mt-3 mb-2 text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400" data-assistant-sources-title="other">También consultadas</p>
                                        @endif
                                        <ul class="space-y-2" data-assistant-sources="{{ $group }}">
                                            @foreach ($groupSources as $source)
                                                @php
                                                    $sourceDetails = array_filter(
                                                        [$source['material'], $source['work_type'], $source['technology'], $source['machine']],
                                                        fn (?string $value): bool => $value !== null && trim($value) !== '',
                                                    );
                                                    // [clases, título] por relevancia, como en TifTEST: verde exacta, ámbar parcial, gris indirecta.
                                                    [$relevanceClasses, $relevanceTitle] = match ($source['relevance']) {
                                                        EvidenceEvaluator::EXACT => ['text-green-700 dark:text-green-400', 'Coincidencia exacta'],
                                                        EvidenceEvaluator::PARTIAL => ['text-amber-700 dark:text-amber-400', 'Coincidencia parcial'],
                                                        EvidenceEvaluator::INDIRECT => ['text-zinc-500 dark:text-zinc-400', 'Referencia indirecta'],
                                                        default => ['text-zinc-500 dark:text-zinc-400', null],
                                                    };
                                                @endphp
                                                <li @if (isset($sourceAnchors[$source['ref']])) id="{{ $sourceAnchors[$source['ref']] }}" @endif
                                                    class="scroll-mt-2 rounded-lg border border-zinc-200 bg-white p-3 text-sm target:ring-2 target:ring-[#3156a3] dark:border-zinc-700 dark:bg-zinc-900/60 dark:target:ring-[#8050c7]"
                                                    wire:key="assistant-source-{{ $index }}-{{ $source['ref'] }}"
                                                    data-assistant-source="{{ $source['ref'] }}">
                                                    <a href="{{ route('community.experiences.show', $source['experience_id']) }}" wire:navigate
                                                        class="font-medium text-[#3156a3] hover:underline dark:text-[#c4b5fd]">[{{ $source['ref'] }}] {{ $source['title'] }}</a>
                                                    @if ($sourceDetails !== [])
                                                        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">{{ implode(' · ', $sourceDetails) }}</p>
                                                    @endif
                                                    <p class="mt-1 text-xs {{ $relevanceClasses }}" data-relevance="{{ $source['relevance'] }}">
                                                        @if ($relevanceTitle !== null)<span class="font-semibold">{{ $relevanceTitle }}.</span>@endif
                                                        {{ $source['relevance_reason'] }}
                                                    </p>
                                                    @if ($source['relevance'] !== EvidenceEvaluator::INDIRECT && $source['parameters'] !== [])
                                                        <ul class="mt-2 flex flex-wrap gap-1" aria-label="Parámetros">
                                                            @foreach ($source['parameters'] as $parameter)
                                                                <li class="rounded bg-zinc-100 px-2 py-0.5 text-xs text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $parameter }}</li>
                                                            @endforeach
                                                        </ul>
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endforeach
                                </div>
                            @endif

                            {{-- Advertencia permanente: siempre visible, nunca en un tooltip. --}}
                            <p class="border-t border-zinc-200 px-4 py-3 text-xs text-zinc-600 dark:border-zinc-700 dark:text-zinc-400" data-assistant-block="disclaimer">⚠️ {{ $result['disclaimer'] }}</p>

                            {{-- SCRUM-171: el proveedor es informativo, nunca respaldo: en gris, junto al tiempo de respuesta. --}}
                            <p class="px-4 pb-2 text-xs text-zinc-400 dark:text-zinc-500" data-assistant-block="meta">{{ $result['provider'] !== null ? 'Generado con '.$result['provider'].' · ' : '' }}{{ $result['response_time_ms'] }} ms</p>
                        </article>
                    </div>
                @endif
            @endforeach

            @if ($pendingQuestion !== null)
                <div class="chat-enter flex items-center justify-start gap-2" role="status" data-assistant-pending>
                    @include('partials.assistant-avatar', ['class' => 'size-8 shrink-0', 'id' => 'loading'])
                    <div class="animate-pulse rounded-2xl rounded-bl-md bg-zinc-100 px-4 py-3 text-sm text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">Buscando en las experiencias de la comunidad…</div>
                </div>
            @endif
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
                    autocomplete="off"
                    @disabled($pendingQuestion !== null)>
                <button type="submit"
                    wire:loading.attr="disabled"
                    wire:target="ask"
                    @disabled($pendingQuestion !== null)
                    class="rounded-lg bg-[#3156a3] px-4 py-2 font-semibold text-white transition-colors hover:bg-[#2a4a8c] disabled:cursor-not-allowed disabled:opacity-50">
                    Enviar
                </button>
            </form>
            @error('question') <p id="assistant-question-error" class="mt-2 text-sm text-red-600 dark:text-red-400" role="alert">{{ $message }}</p> @enderror

            {{-- SCRUM-195: sugerencias solo mientras no haya consultas; en un panel chico le quitarían lugar a la conversación. --}}
            @if ($messages === [] && $pendingQuestion === null && ($suggestions = $this->suggestions()) !== [])
                <div class="mt-3 flex flex-wrap gap-2" role="group" aria-label="Preguntas sugeridas" data-assistant-suggestions>
                    @foreach ($suggestions as $index => $suggestion)
                        <button type="button"
                            wire:click="useSuggestion({{ $index }})"
                            wire:loading.attr="disabled"
                            wire:key="assistant-suggestion-{{ $index }}"
                            class="rounded-full bg-zinc-100 px-3 py-1 text-left text-xs text-zinc-700 transition-colors hover:bg-[#3156a3]/10 hover:text-[#3156a3] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050c7] disabled:opacity-50 dark:bg-zinc-700 dark:text-zinc-200 dark:hover:bg-[#8050c7]/25 dark:hover:text-[#c4b5fd]">{{ $suggestion }}</button>
                    @endforeach
                </div>
            @endif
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
