<?php

use App\Models\User;
use App\Services\Ai\AiManager;
use App\Services\Ai\ChatbotService;
use App\Services\Ai\Exceptions\AiProviderException;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeAiProvider;

/*
 * Disponibilidad del asistente (SCRUM-201): GET /assistant/health informa el estado de
 * cada proveedor de la cadena y el general (ok, degraded, unavailable). 200 o 503, con
 * caché, sin datos sensibles y sin consumir el límite de consultas.
 */

const HEALTH_FAKE_KEY = 'clave-falsa-de-test';
const HEALTH_LIMITED_NOTICE = 'El asistente de Inteligencia Artificial presenta una disponibilidad limitada. Algunas consultas podrían no completarse en este momento.';
const HEALTH_FALLBACK_NOTICE = 'El proveedor principal presenta inconvenientes. El asistente dispone de un proveedor alternativo para atender las consultas.';

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'ai.provider' => 'gemini',
        'ai.fallback_provider' => 'ollama',
        'ai.providers.gemini.api_key' => HEALTH_FAKE_KEY,
        'ai.provider_cooldown_seconds' => 60,
        'ai.simulate_unavailable' => [],
        'ai.health.cache_seconds' => 0,
    ]);
});

/** Respuestas de salud: Gemini en /models/{modelo} y Ollama en /api/tags. */
function healthFake(bool $gemini = true, bool $ollama = true): void
{
    $tags = ['models' => [
        ['name' => config('ai.providers.ollama.chat_model').':latest'],
        ['name' => config('ai.providers.ollama.embed_model').':latest'],
    ]];

    Http::fake([
        '*/models/*' => $gemini ? Http::response(['name' => 'models/gemini-embedding-2']) : Http::response(['error' => ['message' => 'falla con '.HEALTH_FAKE_KEY]], 503),
        '*/api/tags' => $ollama ? Http::response($tags) : Http::response([], 500),
    ]);
}

function healthGet(?User $user = null): TestResponse
{
    return test()->actingAs($user ?? User::factory()->create())->getJson(route('assistant.health'));
}

function healthSentTo(string $fragment): int
{
    return Http::recorded(fn (HttpRequest $request): bool => str_contains($request->url(), $fragment))->count();
}

test('principal y alternativo responden: ok, 200', function () {
    healthFake();

    $response = healthGet()->assertOk();

    expect($response->json('status'))->toBe(ChatbotService::HEALTH_OK)
        ->and($response->json('notice'))->toBe(config('ai.messages.health.ok'))
        ->and($response->json('sources_available'))->toBeTrue()
        ->and($response->json('providers.0'))->toMatchArray(['name' => 'gemini', 'role' => 'primary', 'configured' => true, 'reachable' => true, 'cooling_down' => false, 'simulated' => false])
        ->and($response->json('providers.1'))->toMatchArray(['name' => 'ollama', 'role' => 'fallback', 'configured' => true, 'reachable' => true]);
});

test('el principal falla y el alternativo responde: degraded, 200', function () {
    healthFake(gemini: false);

    $response = healthGet()->assertOk();

    expect($response->json('status'))->toBe(ChatbotService::HEALTH_DEGRADED)
        ->and($response->json('notice'))->toBe(HEALTH_FALLBACK_NOTICE)
        ->and($response->json('providers.0.reachable'))->toBeFalse()
        ->and($response->json('providers.0.detail'))->toBe('Gemini respondió HTTP 503.')
        ->and($response->json('providers.1.reachable'))->toBeTrue();
});

test('con el principal alcanzable pero en pausa el aviso refleja la disponibilidad del alternativo', function (?bool $fallbackReachable, bool $fallbackCoolingDown, string $notice) {
    $this->freezeTime();
    config(['ai.fallback_provider' => $fallbackReachable === null ? null : 'ollama']);
    healthFake(ollama: $fallbackReachable ?? false);
    Http::fake([
        '*/interactions' => Http::response([], 503),
        '*/api/chat' => Http::response([], 503),
    ]);

    $manager = app(AiManager::class);
    expect($manager->isCoolingDown('gemini'))->toBeFalse()
        ->and($manager->isCoolingDown('ollama'))->toBeFalse();

    $messages = [['role' => 'user', 'content' => 'hola']];
    expect(fn () => $manager->chat('sistema', $messages, ['gemini']))->toThrow(AiProviderException::class);
    if ($fallbackCoolingDown) {
        expect(fn () => $manager->chat('sistema', $messages, ['ollama']))->toThrow(AiProviderException::class);
    }

    $response = healthGet()->assertOk();

    expect($response->json('status'))->toBe(ChatbotService::HEALTH_DEGRADED)
        ->and($response->json('notice'))->toBe($notice)
        ->and($response->json('providers'))->toHaveCount($fallbackReachable === null ? 1 : 2)
        ->and($response->json('providers.0.reachable'))->toBeTrue()
        ->and($response->json('providers.0.cooling_down'))->toBeTrue();

    if ($fallbackReachable !== null) {
        expect($response->json('providers.1'))->toMatchArray([
            'role' => 'fallback',
            'configured' => true,
            'reachable' => $fallbackReachable,
            'cooling_down' => $fallbackCoolingDown,
        ]);
    }
})->with([
    'sin alternativo configurado' => [null, false, HEALTH_LIMITED_NOTICE],
    'con alternativo inalcanzable' => [false, false, HEALTH_LIMITED_NOTICE],
    'con alternativo alcanzable y sin pausa' => [true, false, HEALTH_FALLBACK_NOTICE],
    'con alternativo alcanzable pero en pausa' => [true, true, HEALTH_LIMITED_NOTICE],
]);

test('ninguno responde: unavailable, 503, con fuentes disponibles', function () {
    healthFake(gemini: false, ollama: false);

    $response = healthGet()->assertStatus(503);

    expect($response->json('status'))->toBe(ChatbotService::HEALTH_UNAVAILABLE)
        ->and($response->json('notice'))->toBe(config('ai.messages.health.unavailable'))
        ->and($response->json('sources_available'))->toBeTrue();
});

test('sin proveedores en la cadena: unavailable', function () {
    config(['ai.provider' => '', 'ai.fallback_provider' => null]);
    Http::fake();

    $response = healthGet()->assertStatus(503);

    expect($response->json('status'))->toBe(ChatbotService::HEALTH_UNAVAILABLE)
        ->and($response->json('providers'))->toBe([]);

    Http::assertNothingSent();
});

test('un proveedor simulado como caído no hace la llamada HTTP', function () {
    healthFake();
    config(['ai.simulate_unavailable' => ['gemini']]);

    $response = healthGet()->assertOk();

    expect($response->json('status'))->toBe(ChatbotService::HEALTH_DEGRADED)
        ->and($response->json('providers.0'))->toMatchArray(['simulated' => true, 'reachable' => false, 'configured' => true])
        ->and(healthSentTo('/models/'))->toBe(0)
        ->and(healthSentTo('/api/tags'))->toBe(1);
});

test('Gemini sin clave: configured y reachable en false, sin llamada HTTP', function () {
    healthFake();
    config(['ai.providers.gemini.api_key' => null]);

    $response = healthGet()->assertOk();

    expect($response->json('providers.0'))->toMatchArray(['name' => 'gemini', 'configured' => false, 'reachable' => false])
        ->and($response->json('status'))->toBe(ChatbotService::HEALTH_DEGRADED)
        ->and(healthSentTo('/models/'))->toBe(0);
});

test('la respuesta nunca contiene la clave ni la URL del proveedor', function (bool $geminiUp) {
    healthFake(gemini: $geminiUp);

    $content = healthGet()->getContent();

    expect($content)->not->toContain(HEALTH_FAKE_KEY)
        ->and($content)->not->toContain((string) config('ai.providers.gemini.url'))
        ->and($content)->not->toContain((string) config('ai.providers.ollama.url'));
})->with([
    'Gemini disponible' => [true],
    'Gemini con error' => [false],
]);

test('un detalle con URL o clave se reemplaza por un texto fijo', function (string $detail) {
    $fake = new class($detail) extends FakeAiProvider
    {
        public function __construct(private string $detail)
        {
            parent::__construct(name: 'detallista');
        }

        public function health(): array
        {
            return ['reachable' => false, 'detail' => $this->detail];
        }
    };
    app(AiManager::class)->extend('detallista', fn (array $config) => $fake);
    config(['ai.provider' => 'detallista', 'ai.fallback_provider' => null]);

    expect(healthGet()->json('providers.0.detail'))->toBe('Detalle no disponible.');
})->with([
    'URL' => ['Falló https://servidor.interno:8080/api'],
    'clave' => ['Rechazada la clave '.HEALTH_FAKE_KEY],
    'mensaje crudo de varias líneas' => ["Error\n#0 /var/www/html/app/Algo.php(12)"],
]);

test('la caché evita la segunda llamada HTTP, y con 0 segundos no se cachea', function () {
    healthFake();
    config(['ai.health.cache_seconds' => 30]);

    healthGet()->assertOk();
    healthGet()->assertOk();

    expect(healthSentTo('/models/'))->toBe(1);

    config(['ai.health.cache_seconds' => 0]);

    healthGet()->assertOk();
    healthGet()->assertOk();

    expect(healthSentTo('/models/'))->toBe(3);
});

test('si un proveedor lanza en health(): unavailable y no 500', function () {
    $broken = new class extends FakeAiProvider
    {
        public function __construct()
        {
            parent::__construct(name: 'roto');
        }

        public function health(): array
        {
            throw new RuntimeException('detalle interno con '.HEALTH_FAKE_KEY);
        }
    };
    app(AiManager::class)->extend('roto', fn (array $config) => $broken);
    config(['ai.provider' => 'roto', 'ai.fallback_provider' => null]);

    $response = healthGet()->assertStatus(503);

    expect($response->json('status'))->toBe(ChatbotService::HEALTH_UNAVAILABLE)
        ->and($response->json('providers.0.reachable'))->toBeFalse()
        ->and($response->json('providers.0.detail'))->toBe('No se pudo verificar el proveedor.')
        ->and($response->getContent())->not->toContain('detalle interno');
});

test('si falla la verificación entera: unavailable y no 500', function () {
    $this->mock(AiManager::class, function ($mock) {
        $mock->shouldReceive('chainNames')->andThrow(new RuntimeException('falla general'));
    });

    $response = healthGet()->assertStatus(503);

    expect($response->json('status'))->toBe(ChatbotService::HEALTH_UNAVAILABLE)
        ->and($response->json('providers'))->toBe([])
        ->and($response->json('sources_available'))->toBeTrue();
});

test('las claves de la respuesta y de cada proveedor están en el orden documentado', function () {
    healthFake();

    $json = healthGet()->json();

    expect(array_keys($json))->toBe(['status', 'notice', 'sources_available', 'providers', 'checked_at'])
        ->and(strtotime($json['checked_at']))->not->toBeFalse();

    foreach ($json['providers'] as $provider) {
        expect(array_keys($provider))->toBe(['name', 'role', 'configured', 'reachable', 'cooling_down', 'simulated', 'indexed_experiences', 'detail'])
            ->and($provider['indexed_experiences'])->toBeInt();
    }
});

test('invitado: 401; sin verificar: 403', function () {
    Http::fake();

    $this->getJson(route('assistant.health'))->assertUnauthorized();
    $this->actingAs(User::factory()->unverified()->create())->getJson(route('assistant.health'))->assertForbidden();

    Http::assertNothingSent();
});

test('no consume el límite de consultas del asistente', function () {
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);
    $fake = new FakeAiProvider(name: 'falso', chatResponse: 'Respuesta sin cifras [E1]');
    app(AiManager::class)->extend('falso', fn (array $config) => $fake);
    config(['ai.provider' => 'falso', 'ai.fallback_provider' => null, 'ai.provider_cooldown_seconds' => 0, 'ai.assistant.rate_limit_per_minute' => 1]);
    $user = User::factory()->create();

    foreach (range(1, 5) as $attempt) {
        healthGet($user)->assertOk();
    }

    $this->actingAs($user)
        ->postJson(route('assistant.ask'), ['question' => 'grabar madera de pino con diodo'])
        ->assertOk();
});
