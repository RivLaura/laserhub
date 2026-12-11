<?php

use App\Models\User;
use App\Services\Ai\AiManager;
use App\Services\Ai\ChatbotService;
use App\Services\Ai\Conversation\ConversationState;
use App\Services\Ai\EvidenceStatus;
use App\Services\Ai\RagService;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeAiProvider;

/*
 * Asistente conversacional (laboratorio): ficha del trabajo, preguntas de aclaración,
 * interpretación con IA validada y sugerencia redactada con verificación de cifras.
 * Docs: docs/ai/asistente-conversacional.md.
 */

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);

    config([
        'ai.conversation.enabled' => true,
        'ai.conversation.interpreter' => 'rules',
        'ai.rag.answer_mode' => RagService::ANSWER_MODE_SUGGESTION,
        'ai.fallback_provider' => null,
        'ai.provider_cooldown_seconds' => 0,
    ]);

    // Redacta una sugerencia con el primer parámetro del primer bloque del contexto,
    // o devuelve la respuesta fija de $this->conversationFake->fixed si está definida.
    $this->conversationFake = new class(name: 'falso') extends FakeAiProvider
    {
        public ?string $fixed = null;

        /** @var list<string> */
        public array $interpreterReplies = [];

        public string $topicReply = '{"laser": true}';

        /** @var list<string> */
        public array $generalReplies = [];

        public function chat(string $system, array $messages): string
        {
            parent::chat($system, $messages);

            if (str_contains($system, 'intérprete')) {
                return array_shift($this->interpreterReplies) ?? '{}';
            }

            if (str_contains($system, 'clasificador de temas')) {
                return $this->topicReply;
            }

            if (str_contains($system, 'conocimiento general')) {
                return array_shift($this->generalReplies)
                    ?? 'Para limpiar la lente, apagá la máquina, esperá que se enfríe y usá un hisopo con alcohol isopropílico.';
            }

            if ($this->fixed !== null) {
                return $this->fixed;
            }

            $content = $messages[0]['content'];
            preg_match('/^\[(E\d+)\]$/m', $content, $ref);
            preg_match('/^Parámetros: ([^;\r\n]+)/m', $content, $parameter);

            $ref = $ref[1] ?? 'E1';

            return 'Luego de analizar las experiencias aprobadas de Comunidad Láser, la más cercana es ['.$ref.'].'
                ."\n- ".($parameter[1] ?? 'Consultá la descripción de la experiencia').' ['.$ref.']'
                ."\nTu láser es de 30 W y la experiencia usa uno de 20 W: probá primero en una pieza de descarte.";
        }
    };
    app(AiManager::class)->extend('falso', fn (array $config) => $this->conversationFake);
    config(['ai.provider' => 'falso']);
});

/** @return array{response: array<string, mixed>, state: array<string, mixed>} */
function converse(string $question, mixed $state = null): array
{
    return app(ChatbotService::class)->askInConversation($question, $state);
}

/** @param array<string, mixed> $response */
function clarificationSlots(array $response): array
{
    return array_column($response['clarification']['questions'] ?? [], 'slot');
}

test('una consulta vaga recibe preguntas antes de buscar, sin llamar a la IA', function () {
    $turn = converse('¿Qué parámetros puedo usar para grabar en un vaso de metal?');
    $response = $turn['response'];

    expect($response['status'])->toBe(RagService::CLARIFICATION)
        ->and($response['notice'])->toBe(config('ai.messages.clarification'))
        ->and(clarificationSlots($response))->toBe(['variant', 'coating'])
        ->and($response['clarification']['questions'][0]['text'])->toBe('¿Qué metal es?')
        ->and($response['clarification']['questions'][0]['options'])->toContain('Acero inoxidable')
        ->and($response['answer'])->toBeNull()
        ->and($response['sources'])->toBe([])
        ->and($response['backed_by_community'])->toBeFalse()
        ->and($response['disclaimer'])->toBe(config('ai.messages.disclaimer'))
        ->and($response['interpretation']['summary'])->toContain('Grabado')->toContain('Metal')->toContain('pieza cilíndrica (vaso)')
        ->and($turn['state']['pending'])->toBe(['variant', 'coating'])
        ->and($this->conversationFake->chatCalls)->toBe([]);
});

test('con las respuestas de la persona completa la ficha y sugiere parámetros de la comunidad', function () {
    $first = converse('¿Qué parámetros puedo usar para grabar en un vaso de metal?');
    $second = converse('Acero inoxidable, metal a la vista', $first['state']);

    expect($second['response']['status'])->toBe(RagService::CLARIFICATION)
        ->and(clarificationSlots($second['response']))->toBe(['technology', 'rotary']);

    $third = converse('Fibra 30 W, sí', $second['state']);
    $response = $third['response'];

    expect($response['status'])->toBe(EvidenceStatus::COMMUNITY)
        ->and($response['origin'])->toBe(RagService::ORIGIN_COMMUNITY_CONTEXT)
        ->and($response['answer'])->toStartWith('Luego de analizar las experiencias aprobadas de Comunidad Láser')
        ->and($response['answer'])->toContain('Potencia: 60 %')
        ->and($response['sources'])->not->toBeEmpty()
        ->and($response['sources'][0]['cited'])->toBeTrue()
        ->and($response['interpretation']['summary'])->toContain('láser Fibra 30 W')->toContain('con rotativo')
        ->and($response['interpretation']['notes'])->toContain(config('ai.conversation.equivalence_note'))
        ->and($third['state']['pending'])->toBe([]);

    // El modelo recibió la ficha y la consulta original, no el historial.
    $content = $this->conversationFake->chatCalls[0]['messages'][0]['content'];
    expect($this->conversationFake->chatCalls[0]['messages'])->toHaveCount(1)
        ->and($content)->toStartWith("FICHA DEL TRABAJO:\nTrabajo: Grabado")
        ->and($content)->toContain('Potencia de la máquina: 30 W')
        ->and($content)->toContain("CONSULTA:\n¿Qué parámetros puedo usar para grabar en un vaso de metal?")
        ->and($content)->not->toContain('Acero inoxidable, metal a la vista');
});

test('una consulta completa no recibe preguntas', function () {
    $response = converse('¿Cómo marcar acero inoxidable con láser de fibra?')['response'];

    expect($response['status'])->toBe(EvidenceStatus::COMMUNITY)
        ->and($response['clarification'])->toBeNull()
        ->and($response['answer'])->toContain('[E1]');
});

test('una cifra que no figura en la experiencia hace que Laravel arme la sugerencia con los valores reales', function () {
    $this->conversationFake->fixed = "Luego de analizar las experiencias aprobadas de Comunidad Láser te sugiero:\n- Potencia: 97 % [E1]";

    $response = converse('¿Cómo marcar acero inoxidable con láser de fibra?')['response'];

    expect($response['origin'])->toBe(RagService::ORIGIN_COMMUNITY_SUMMARY)
        ->and($response['answer'])->not->toContain('97')
        ->and($response['answer'])->toContain('Potencia: 60 %')->toContain('[E1]')
        ->and($response['orientation_label'])->toBe(config('ai.messages.labels.summary_answer'))
        ->and($response['unverified_warning'])->toBeNull()
        // La primera respuesta y una corrección, con la misma instrucción fija.
        ->and($this->conversationFake->chatCalls)->toHaveCount(2);
});

test('sin proveedor de IA la persona recibe igual la sugerencia con los valores registrados', function () {
    $this->conversationFake->fixed = null;
    config(['ai.simulate_unavailable' => ['falso']]);

    $response = converse('¿Cómo marcar acero inoxidable con láser de fibra?')['response'];

    expect($response['origin'])->toBe(RagService::ORIGIN_COMMUNITY_SUMMARY)
        ->and($response['degraded'])->toBeTrue()
        ->and($response['notice'])->toContain(config('ai.messages.community_without_ai'))
        ->and($response['answer'])->toContain('Potencia: 60 %');
});

test('si la persona no sabe un dato, no se lo vuelve a preguntar y se informa como sin confirmar', function () {
    $first = converse('Quiero grabar madera');
    expect(clarificationSlots($first['response']))->toBe(['technology']);

    $second = converse('no sé', $first['state']);

    expect($second['response']['status'])->not->toBe(RagService::CLARIFICATION)
        ->and($second['response']['interpretation']['unknown'])->toBe(['tipo de láser'])
        ->and($second['state']['asked'])->toContain('technology');
});

test('un trabajo nuevo empieza una ficha nueva', function () {
    $first = converse('¿Qué parámetros puedo usar para grabar en un vaso de metal?');
    $second = converse('¿Cómo cortar acrílico con láser CO2?', $first['state']);

    expect($second['response']['status'])->not->toBe(RagService::CLARIFICATION)
        ->and($second['state']['slots']['material'])->toBe('Acrílico')
        ->and($second['state']['slots']['shape'])->toBeNull()
        ->and($second['state']['origin_question'])->toBe('¿Cómo cortar acrílico con láser CO2?');
});

test('advierte cuando la combinación de material y láser no suele funcionar', function () {
    $response = converse('Quiero marcar acero inoxidable con un láser de diodo')['response'];

    expect($response['interpretation']['notes'])->toContain(config('ai.conversation.advisories.0.message'));
});

test('una consulta fuera de tema se responde como siempre y no abre una ficha', function () {
    $turn = converse('¿Quién ganó el partido de ayer?');

    expect($turn['response']['status'])->toBe(RagService::OUT_OF_SCOPE)
        ->and(ConversationState::hasTopic($turn['state']))->toBeFalse();
});

test('la interpretación con IA completa lo que las reglas no entienden y se valida contra el catálogo', function () {
    config(['ai.conversation.interpreter' => 'hybrid']);
    $this->conversationFake->interpreterReplies = ['```json
{"trabajo": "Marcado", "material": "Plutonio", "tecnologia": "Láser cuántico", "objeto": "termo", "nuevo_tema": false}
```'];

    $turn = converse('quiero personalizar un termo de acero quirúrgico');

    expect($turn['state']['slots']['work'])->toBe('Marcado')
        ->and($turn['state']['slots']['material'])->toBe('Metal')
        ->and($turn['state']['slots']['technology'])->toBeNull()
        ->and($turn['response']['status'])->toBe(RagService::CLARIFICATION)
        ->and(clarificationSlots($turn['response']))->toBe(['coating', 'technology']);
});

test('si la IA no devuelve un JSON válido, quedan las reglas', function () {
    config(['ai.conversation.interpreter' => 'hybrid']);
    $this->conversationFake->interpreterReplies = ['no entendí'];

    $turn = converse('¿Qué parámetros puedo usar para grabar en un vaso de metal?');

    expect(clarificationSlots($turn['response']))->toBe(['variant', 'coating']);
});

test('una pregunta de láser que no pide parámetros se responde con conocimiento general', function (string $question) {
    $response = converse($question)['response'];

    expect($response['status'])->toBe(RagService::GENERAL)
        ->and($response['origin'])->toBe(RagService::ORIGIN_AI_KNOWLEDGE)
        ->and($response['notice'])->toBe(config('ai.messages.general'))
        ->and($response['orientation_label'])->toBe(config('ai.messages.labels.general_answer'))
        ->and($response['answer'])->toContain('lente')
        ->and($response['sources'])->toBe([])
        ->and($response['backed_by_community'])->toBeFalse()
        ->and($response['disclaimer'])->toBe(config('ai.messages.disclaimer'));
})->with([
    'conceptual' => ['¿Qué es el láser?'],
    'mantenimiento' => ['¿Cómo limpio la lente de mi láser?'],
    'falla en un trabajo' => ['¿Por qué mi grabado en madera sale quemado?'],
]);

test('una pregunta general en medio de la conversación conserva la ficha y la pregunta pendiente', function () {
    $first = converse('¿Qué parámetros puedo usar para grabar en un vaso de metal?');
    $second = converse('¿Es peligroso usar el láser sin gafas de protección?', $first['state']);

    expect($second['response']['status'])->toBe(RagService::GENERAL)
        ->and($second['response']['interpretation']['summary'])->toContain('pieza cilíndrica (vaso)')
        ->and($second['state']['pending'])->toBe(['variant', 'coating'])
        ->and(end($this->conversationFake->chatCalls)['messages'][0]['content'])->toContain("TRABAJO EN CURSO:\nTrabajo: Grabado");
});

test('la respuesta general no puede traer valores de configuración', function () {
    $this->conversationFake->generalReplies = ['Usá la lente con 50 % de potencia.', 'Probá con 300 mm/s.'];

    $response = converse('¿Cómo limpio la lente de mi láser?')['response'];

    expect($response['status'])->not->toBe(RagService::GENERAL)
        ->and((string) $response['answer'])->not->toContain('50 %')->not->toContain('300 mm/s');
});

test('con interpretación híbrida, el modelo reconoce preguntas de láser escritas con otras palabras', function () {
    config(['ai.conversation.interpreter' => 'hybrid']);

    $response = converse('¿Me conviene comprar una máquina para arrancar un emprendimiento de llaveros?')['response'];

    expect($response['status'])->toBe(RagService::GENERAL);
});

test('con interpretación híbrida, una consulta sin relación con el láser sigue fuera de tema', function () {
    config(['ai.conversation.interpreter' => 'hybrid']);
    $this->conversationFake->topicReply = '{"laser": false}';

    $response = converse('¿Cómo está el clima hoy?')['response'];

    expect($response['status'])->toBe(RagService::OUT_OF_SCOPE)
        ->and(collect($this->conversationFake->chatCalls)->filter(fn (array $call): bool => str_contains($call['system'], 'conocimiento general')))->toBeEmpty();
});

test('el endpoint guarda la ficha en la sesión de cada usuario y reset la borra', function () {
    $laura = User::factory()->create();
    $otra = User::factory()->create();

    $this->actingAs($laura)->postJson(route('assistant.ask'), ['question' => '¿Qué parámetros puedo usar para grabar en un vaso de metal?'])
        ->assertOk()->assertJsonPath('status', RagService::CLARIFICATION);

    // Otra persona no hereda la ficha.
    $this->actingAs($otra)->postJson(route('assistant.ask'), ['question' => 'Acero inoxidable, metal a la vista'])
        ->assertOk()->assertJsonPath('interpretation.summary', 'Metal (acero inoxidable, a la vista, sin recubrimiento)');

    $this->actingAs($laura)->postJson(route('assistant.ask'), ['question' => 'Acero inoxidable, metal a la vista'])
        ->assertOk()->assertJsonPath('clarification.questions.0.slot', 'technology');

    $this->actingAs($laura)->postJson(route('assistant.ask'), ['question' => 'Fibra', 'reset' => true])
        ->assertOk()->assertJsonPath('interpretation.summary', 'láser Fibra');
});
