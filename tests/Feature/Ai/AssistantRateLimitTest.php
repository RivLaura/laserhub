<?php

use App\Models\User;
use App\Services\Ai\AiManager;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeAiProvider;

/*
 * Límite de consultas al asistente por usuario (SCRUM-200): throttle:assistant sobre
 * POST /assistant/ask, con un tope por minuto y otro por día. Al pasarse, 429 JSON con
 * messages.rate_limited, retry_after y Retry-After. Contrato:
 * docs/assistant-http-contract.md, "Límite de consultas".
 */

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);
    config([
        'ai.fallback_provider' => null,
        'ai.provider_cooldown_seconds' => 0,
        'ai.assistant.rate_limit_per_minute' => 3,
        'ai.assistant.rate_limit_per_day' => 200,
    ]);

    $this->rateLimitFake = new FakeAiProvider(name: 'falso', chatResponse: 'Respuesta sin cifras [E1]');
    app(AiManager::class)->extend('falso', fn (array $config) => $this->rateLimitFake);
    config(['ai.provider' => 'falso']);
});

function rateLimitAsk(User $user, array $payload = ['question' => 'grabar madera de pino con diodo']): TestResponse
{
    return test()->actingAs($user)->postJson(route('assistant.ask'), $payload);
}

function expectRateLimited(TestResponse $response): void
{
    $response->assertTooManyRequests()
        ->assertHeader('Retry-After')
        ->assertJsonPath('message', config('ai.messages.rate_limited'));

    expect($response->json('retry_after'))->toBeInt()->toBeGreaterThan(0)
        ->and((int) $response->headers->get('Retry-After'))->toBe($response->json('retry_after'))
        ->and(array_keys($response->json()))->toBe(['message', 'retry_after']);
}

test('después de N consultas por minuto responde 429 con el mensaje y Retry-After', function () {
    $user = User::factory()->create();

    foreach (range(1, 3) as $attempt) {
        rateLimitAsk($user)->assertOk();
    }

    $response = rateLimitAsk($user);

    expectRateLimited($response);
    expect($response->json('retry_after'))->toBeLessThanOrEqual(60);
});

test('con el 429 no se llama al modelo', function () {
    $user = User::factory()->create();

    foreach (range(1, 3) as $attempt) {
        rateLimitAsk($user)->assertOk();
    }

    $calls = count($this->rateLimitFake->chatCalls);

    rateLimitAsk($user)->assertTooManyRequests();

    expect($this->rateLimitFake->chatCalls)->toHaveCount($calls);
});

test('el límite es por usuario: otro usuario sigue pudiendo consultar', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();

    foreach (range(1, 3) as $attempt) {
        rateLimitAsk($first)->assertOk();
    }

    rateLimitAsk($first)->assertTooManyRequests();
    rateLimitAsk($second)->assertOk();
});

test('pasado el minuto se puede volver a consultar', function () {
    $user = User::factory()->create();

    foreach (range(1, 3) as $attempt) {
        rateLimitAsk($user)->assertOk();
    }

    rateLimitAsk($user)->assertTooManyRequests();

    $this->travel(61)->seconds();

    rateLimitAsk($user)->assertOk();
});

test('el tope diario corta aunque no se pase el límite por minuto', function () {
    config(['ai.assistant.rate_limit_per_minute' => 10, 'ai.assistant.rate_limit_per_day' => 2]);
    $user = User::factory()->create();

    rateLimitAsk($user)->assertOk();
    $this->travel(61)->seconds();
    rateLimitAsk($user)->assertOk();
    $this->travel(61)->seconds();

    $response = rateLimitAsk($user);

    expectRateLimited($response);
    // Espera hasta que venza el día, no un minuto.
    expect($response->json('retry_after'))->toBeGreaterThan(60);
});

test('un pedido inválido (422) también cuenta para el límite', function () {
    $user = User::factory()->create();

    rateLimitAsk($user, [])->assertUnprocessable();
    rateLimitAsk($user, ['question' => '   '])->assertUnprocessable();
    rateLimitAsk($user)->assertOk();

    rateLimitAsk($user)->assertTooManyRequests();
});

test('un valor 0 o negativo no bloquea todo: el mínimo es 1', function () {
    config(['ai.assistant.rate_limit_per_minute' => 0, 'ai.assistant.rate_limit_per_day' => -5]);
    $user = User::factory()->create();

    rateLimitAsk($user)->assertOk();
    rateLimitAsk($user)->assertTooManyRequests();
});

test('un invitado sigue recibiendo 401, también después de muchos intentos', function () {
    foreach (range(1, 5) as $attempt) {
        $this->postJson(route('assistant.ask'), ['question' => 'grabar madera de pino con diodo'])->assertUnauthorized();
    }

    expect($this->rateLimitFake->chatCalls)->toBe([]);
});
