<?php

use App\Models\User;
use App\Services\Ai\AiManager;
use App\Services\Ai\EvidenceStatus;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeAiProvider;

/*
 * Endpoint del asistente (SCRUM-194): POST /assistant/ask, solo usuarios verificados
 * (matriz 4.4.1). Responde 200 con el estado en el JSON. Contrato:
 * docs/assistant-http-contract.md.
 */

const ASSISTANT_CONTRACT_KEYS = ['question', 'status', 'origin', 'backed_by_community', 'notice', 'answer', 'orientation_label',
    'disclaimer', 'unverified_warning', 'sources', 'sources_label', 'provider', 'degraded', 'timestamp', 'clarification', 'interpretation', 'response_time_ms'];

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);
    config(['ai.fallback_provider' => null, 'ai.provider_cooldown_seconds' => 0]);

    $this->assistantFake = new FakeAiProvider(name: 'falso', chatResponse: json_encode([['community', 'E1', 'result', null, 'text', 'Excelente detalle en tonos medios. Las zonas oscuras se carbonizan ligeramente y dan contraste. Los blancos puros quedan sin marcar.', null]], JSON_THROW_ON_ERROR));
    app(AiManager::class)->extend('falso', fn (array $config) => $this->assistantFake);
    config(['ai.provider' => 'falso']);
});

test('visitante: 401', function () {
    $this->postJson(route('assistant.ask'), ['question' => 'grabar madera de pino con diodo'])->assertUnauthorized();

    expect($this->assistantFake->chatCalls)->toBe([]);
});

test('usuario sin verificar: 403', function () {
    $this->actingAs(User::factory()->unverified()->create())
        ->postJson(route('assistant.ask'), ['question' => 'grabar madera de pino con diodo'])
        ->assertForbidden();

    expect($this->assistantFake->chatCalls)->toBe([]);
});

test('usuario verificado: 200 con el contrato completo, en orden', function () {
    $response = $this->actingAs(User::factory()->create())
        ->postJson(route('assistant.ask'), ['question' => 'grabar madera de pino con diodo'])
        ->assertOk();

    $json = $response->json();

    expect(array_keys($json))->toBe(ASSISTANT_CONTRACT_KEYS)
        ->and($json['status'])->toBe(EvidenceStatus::COMMUNITY)
        ->and($json['answer'])->toBe('Resultado: Excelente detalle en tonos medios. Las zonas oscuras se carbonizan ligeramente y dan contraste. Los blancos puros quedan sin marcar. [E1]')
        ->and($json['sources'])->not->toBeEmpty()
        ->and($json['disclaimer'])->toBe(config('ai.messages.disclaimer'))
        ->and($json['response_time_ms'])->toBeInt()->toBeGreaterThanOrEqual(0);
});

test('consulta inválida: 422', function (array $payload) {
    config(['ai.assistant.max_question_length' => 20]);

    $this->actingAs(User::factory()->create())
        ->postJson(route('assistant.ask'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['question']);

    expect($this->assistantFake->chatCalls)->toBe([]);
})->with([
    'ausente' => [[]],
    'solo espacios' => [['question' => '   ']],
    'no es string' => [['question' => ['grabar pino']]],
    'número' => [['question' => 123]],
    'más larga que el máximo' => [['question' => str_repeat('a', 21)]],
]);

test('la consulta en el máximo exacto se acepta', function () {
    config(['ai.assistant.max_question_length' => 20]);

    $this->actingAs(User::factory()->create())
        ->postJson(route('assistant.ask'), ['question' => str_pad('grabar corcho', 20, '.')])
        ->assertOk();
});

test('un history extra se ignora: el modelo recibe un solo mensaje', function () {
    $this->actingAs(User::factory()->create())
        ->postJson(route('assistant.ask'), [
            'question' => 'grabar madera de pino con diodo',
            'history' => [['role' => 'user', 'content' => 'consulta anterior'], ['role' => 'assistant', 'content' => 'respuesta anterior']],
        ])
        ->assertOk();

    expect($this->assistantFake->chatCalls)->toHaveCount(1)
        ->and($this->assistantFake->chatCalls[0]['messages'])->toHaveCount(1)
        ->and($this->assistantFake->chatCalls[0]['messages'][0]['content'])->not->toContain('anterior');
});

test('GET: 405', function () {
    $this->actingAs(User::factory()->create())
        ->getJson('/assistant/ask')
        ->assertMethodNotAllowed();
});

test('la ruta existe con los middleware auth y verified', function () {
    $route = Route::getRoutes()->getByName('assistant.ask');

    expect($route)->not->toBeNull()
        ->and($route->uri())->toBe('assistant/ask')
        ->and($route->methods())->toBe(['POST'])
        ->and($route->gatherMiddleware())->toContain('auth', 'verified');
});
