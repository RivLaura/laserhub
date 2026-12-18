<?php

use App\Models\User;
use App\Services\Ai\AiManager;
use App\Services\Ai\EvidenceStatus;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\RagService;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeAiProvider;

const CONTINGENCY_TEST_KEY = 'clave-secreta-contingencia-789';
const CONTINGENCY_GEMINI_HOST = 'gemini-contingencia.test';
const CONTINGENCY_OLLAMA_HOST = 'ollama-contingencia.test';

beforeEach(function () {
    Http::preventStrayRequests();

    config([
        'ai.provider' => 'gemini',
        'ai.fallback_provider' => 'ollama',
        'ai.provider_cooldown_seconds' => 60,
        'ai.simulate_unavailable' => [],
        'ai.providers.ollama.url' => 'http://'.CONTINGENCY_OLLAMA_HOST.':11434',
        'ai.providers.ollama.embed_model' => 'nomic-embed-text',
        'ai.providers.gemini' => [
            'url' => 'https://'.CONTINGENCY_GEMINI_HOST.'/v1beta/',
            'api_key' => CONTINGENCY_TEST_KEY,
            'api_revision' => '2026-05-20',
            'chat_model' => 'gemini-3.5-flash-lite',
            'embed_model' => 'gemini-embedding-2',
            'embed_dimensions' => 3,
        ],
    ]);
});

/**
 * @param  array<int, FakeAiProvider>  $fakes
 */
function contingencyManager(array $fakes, string $primary, ?string $fallback = null): AiManager
{
    $manager = app(AiManager::class);

    foreach ($fakes as $fake) {
        $manager->extend($fake->name(), fn (array $config) => $fake);
    }

    config(['ai.provider' => $primary, 'ai.fallback_provider' => $fallback]);

    return $manager;
}

/** @return array<string, mixed> */
function contingencyGeminiAnswer(string $text): array
{
    return ['steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => $text]]]]];
}

/** @return array<string, mixed> */
function contingencyOllamaAnswer(string $text): array
{
    return ['message' => ['role' => 'assistant', 'content' => $text]];
}

function sentToGemini(Request $request): bool
{
    return str_contains($request->url(), CONTINGENCY_GEMINI_HOST);
}

// --- Embeddings con respaldo -------------------------------------------------

test('embedQuery usa el principal y devuelve el vector con su proveedor, modelo y clave', function () {
    $primary = new FakeAiProvider(name: 'principal', embedding: [0.1, 0.2, 0.3], embeddingModel: 'modelo-principal');
    $fallback = new FakeAiProvider(name: 'alternativo', embeddingModel: 'modelo-alternativo');

    $result = contingencyManager([$primary, $fallback], 'principal', 'alternativo')->embedQuery('madera de pino');

    expect($result)->toBe([
        'vector' => [0.1, 0.2, 0.3],
        'provider' => 'principal',
        'model' => 'modelo-principal',
        'key' => 'principal:modelo-principal:3',
    ])
        ->and($primary->embedCalls)->toHaveCount(1)
        ->and($fallback->embedCalls)->toBeEmpty();
});

test('si el principal no puede vectorizar responde el alternativo con su propio modelo', function () {
    $primary = new FakeAiProvider(name: 'principal', embedFailure: AiProviderException::timeout('Principal'));
    $fallback = new FakeAiProvider(name: 'alternativo', embedding: [0.5, 0.5], embeddingModel: 'modelo-alternativo');
    $manager = contingencyManager([$primary, $fallback], 'principal', 'alternativo');

    expect($manager->embedQuery('madera de pino'))->toBe([
        'vector' => [0.5, 0.5],
        'provider' => 'alternativo',
        'model' => 'modelo-alternativo',
        'key' => 'alternativo:modelo-alternativo:2',
    ])
        // La falla reintentable pone en pausa al principal, igual que en chat().
        ->and($manager->isCoolingDown('principal'))->toBeTrue();
});

test('embedQuery con proveedores reales usa el modelo de ollama si gemini falla', function () {
    Http::fake([
        '*:embedContent' => Http::response(['error' => []], 503),
        '*/api/embed' => Http::response(['embeddings' => [[0.1, 0.2, 0.3]]]),
    ]);

    $result = app(AiManager::class)->embedQuery('madera de pino');

    expect($result['provider'])->toBe('ollama')
        ->and($result['model'])->toBe('nomic-embed-text')
        ->and($result['key'])->toBe('ollama:nomic-embed-text')
        ->and($result['vector'])->toBe([0.1, 0.2, 0.3]);
});

test('si ningún proveedor puede vectorizar lanza la excepción de embeddings', function () {
    Log::spy();
    $manager = contingencyManager([
        new FakeAiProvider(name: 'principal', embedFailure: AiProviderException::connection('Principal')),
        new FakeAiProvider(name: 'alternativo', embedFailure: AiProviderException::connection('Alternativo')),
    ], 'principal', 'alternativo');

    try {
        $manager->embedQuery('texto confidencial de la consulta');
        $this->fail('Se esperaba una AiProviderException.');
    } catch (AiProviderException $e) {
        expect($e->getMessage())->toBe('Ningún proveedor de embeddings está disponible.')
            ->and($e->reason)->toBe(AiProviderException::CONNECTION);
    }

    Log::shouldHaveReceived('warning')
        ->with('Fallo del proveedor de IA en embeddings', ['provider' => 'principal', 'reason' => 'connection', 'status' => null])
        ->once();
    // Las dos advertencias existen y ninguna incluye el texto vectorizado.
    Log::shouldHaveReceived('warning')->twice();
    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context): bool => ! str_contains((string) json_encode($context), 'confidencial'))
        ->twice();
});

test('embedQuery con only usa solo los proveedores admitidos', function () {
    $primary = new FakeAiProvider(name: 'principal');
    $fallback = new FakeAiProvider(name: 'alternativo');
    $manager = contingencyManager([$primary, $fallback], 'principal', 'alternativo');

    expect($manager->embedQuery('pino', ['alternativo'])['provider'])->toBe('alternativo')
        ->and($primary->embedCalls)->toBeEmpty();

    expect(fn () => $manager->embedQuery('pino', ['sin-indice']))
        ->toThrow(AiProviderException::class, 'Ningún proveedor de embeddings está disponible.');
});

test('un proveedor en pausa pasa al final para vectorizar', function () {
    $primary = new FakeAiProvider(name: 'principal');
    $fallback = new FakeAiProvider(name: 'alternativo');
    $manager = contingencyManager([$primary, $fallback], 'principal', 'alternativo');
    Cache::put('ai:cooldown:principal', true, 60);

    expect(array_map(fn ($provider) => $provider->name(), $manager->embeddingProviders()))->toBe(['alternativo', 'principal'])
        ->and(array_map(fn ($provider) => $provider->name(), $manager->providers()))->toBe(['principal', 'alternativo'])
        ->and($manager->embedQuery('pino')['provider'])->toBe('alternativo')
        ->and($primary->embedCalls)->toBeEmpty();
});

// --- Simulación de caída -----------------------------------------------------

test('con gemini simulado caído responde ollama sin llamar a gemini', function () {
    Log::spy();
    config(['ai.simulate_unavailable' => ['gemini']]);
    Http::fake(['*/api/chat' => Http::response(contingencyOllamaAnswer('Respuesta de Ollama'))]);

    $manager = app(AiManager::class);

    expect($manager->chat('Prompt', [['role' => 'user', 'content' => 'ping']]))
        ->toBe(['text' => 'Respuesta de Ollama', 'provider' => 'ollama'])
        // La simulación no pone a Gemini en pausa: al desactivarla vuelve enseguida.
        ->and($manager->isCoolingDown('gemini'))->toBeFalse();

    Http::assertNotSent(fn (Request $request): bool => sentToGemini($request));

    Log::shouldHaveReceived('info')->with('Caída simulada del proveedor de IA', ['provider' => 'gemini'])->once();
    Log::shouldHaveReceived('warning')
        ->with('Fallo del proveedor de IA en chat', ['provider' => 'gemini', 'reason' => 'connection', 'status' => null])
        ->once();
});

test('la simulación también aplica a los embeddings y acepta una lista separada por comas', function () {
    config(['ai.simulate_unavailable' => ' gemini , ']);
    Http::fake(['*/api/embed' => Http::response(['embeddings' => [[0.1, 0.2, 0.3]]])]);

    expect(app(AiManager::class)->simulatedUnavailable())->toBe(['gemini'])
        ->and(app(AiManager::class)->embedQuery('madera de pino')['provider'])->toBe('ollama');

    Http::assertNotSent(fn (Request $request): bool => sentToGemini($request));
});

test('en producción la simulación se ignora y se avisa una sola vez', function () {
    Log::spy();
    app()->detectEnvironment(fn () => 'production');
    config(['ai.simulate_unavailable' => ['gemini']]);
    Http::fake(['*/interactions' => Http::response(contingencyGeminiAnswer('Respuesta de Gemini'))]);

    $manager = app(AiManager::class);

    expect($manager->chat('Prompt', [['role' => 'user', 'content' => 'ping']])['provider'])->toBe('gemini')
        ->and($manager->chat('Prompt', [['role' => 'user', 'content' => 'ping']])['provider'])->toBe('gemini')
        ->and($manager->simulatedUnavailable())->toBe([]);

    Log::shouldHaveReceived('warning')
        ->with('Simulación de caída de IA ignorada en producción', ['providers' => ['gemini']])
        ->once();
    Log::shouldNotHaveReceived('info', ['Caída simulada del proveedor de IA', ['provider' => 'gemini']]);
});

test('config lee AI_SIMULATE_UNAVAILABLE como lista sin espacios ni vacíos', function () {
    $_ENV['AI_SIMULATE_UNAVAILABLE'] = ' gemini, ,ollama ';
    $_SERVER['AI_SIMULATE_UNAVAILABLE'] = ' gemini, ,ollama ';
    putenv('AI_SIMULATE_UNAVAILABLE= gemini, ,ollama ');

    try {
        $config = require config_path('ai.php');
    } finally {
        unset($_ENV['AI_SIMULATE_UNAVAILABLE'], $_SERVER['AI_SIMULATE_UNAVAILABLE']);
        putenv('AI_SIMULATE_UNAVAILABLE');
    }

    expect($config['simulate_unavailable'])->toBe(['gemini', 'ollama']);
});

// --- ai:ping en modo cadena --------------------------------------------------

test('ai:ping sin provider muestra la cadena y quién respondió', function () {
    Http::fake([
        '*/interactions' => Http::response(contingencyGeminiAnswer('OK')),
        '*:embedContent' => Http::response(['embedding' => ['values' => [0.1, 0.2, 0.3]]]),
    ]);

    $this->artisan('ai:ping', ['--embed' => true])
        ->expectsOutputToContain('Principal: gemini')
        ->expectsOutputToContain('Alternativo: ollama')
        ->expectsOutputToContain('Simulación de caída: no')
        ->expectsOutputToContain('- gemini: configurado sí, en pausa no, simulado no')
        ->expectsOutputToContain('- ollama: configurado sí, en pausa no, simulado no')
        ->expectsOutputToContain('Chat: respondió gemini')
        ->expectsOutputToContain('Embeddings: respondió gemini con gemini-embedding-2, dimensión 3')
        ->doesntExpectOutputToContain(CONTINGENCY_TEST_KEY)
        ->doesntExpectOutputToContain(CONTINGENCY_GEMINI_HOST)
        ->doesntExpectOutputToContain(CONTINGENCY_OLLAMA_HOST)
        ->assertExitCode(0);
});

test('ai:ping con gemini simulado caído responde ollama y termina con código 0', function () {
    config(['ai.simulate_unavailable' => ['gemini']]);
    Http::fake([
        '*/api/chat' => Http::response(contingencyOllamaAnswer('OK')),
        '*/api/embed' => Http::response(['embeddings' => [[0.1, 0.2, 0.3, 0.4]]]),
    ]);

    $this->artisan('ai:ping', ['--embed' => true])
        ->expectsOutputToContain('Simulación de caída: gemini')
        ->expectsOutputToContain('- gemini: configurado sí, en pausa no, simulado sí')
        ->expectsOutputToContain('Chat: respondió ollama')
        ->expectsOutputToContain('Embeddings: respondió ollama con nomic-embed-text, dimensión 4')
        ->doesntExpectOutputToContain(CONTINGENCY_TEST_KEY)
        ->doesntExpectOutputToContain(CONTINGENCY_GEMINI_HOST)
        ->doesntExpectOutputToContain(CONTINGENCY_OLLAMA_HOST)
        ->assertExitCode(0);

    Http::assertNotSent(fn (Request $request): bool => sentToGemini($request));
});

test('ai:ping con todos caídos muestra el motivo y termina con código 1', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 7: Failed to connect to '.CONTINGENCY_GEMINI_HOST.' '.CONTINGENCY_TEST_KEY));

    $this->artisan('ai:ping')
        ->expectsOutputToContain('Chat: ningún proveedor respondió (motivo: connection)')
        ->doesntExpectOutputToContain(CONTINGENCY_TEST_KEY)
        ->doesntExpectOutputToContain(CONTINGENCY_GEMINI_HOST)
        ->doesntExpectOutputToContain(CONTINGENCY_OLLAMA_HOST)
        ->assertExitCode(1);
});

test('ai:ping muestra los proveedores en pausa', function () {
    Cache::put('ai:cooldown:gemini', true, 60);
    Http::fake(['*/api/chat' => Http::response(contingencyOllamaAnswer('OK'))]);

    $this->artisan('ai:ping')
        ->expectsOutputToContain('- gemini: configurado sí, en pausa sí, simulado no')
        ->expectsOutputToContain('Chat: respondió ollama')
        ->assertExitCode(0);
});

// --- RNF10 -------------------------------------------------------------------

/**
 * Corre la misma consulta por POST /assistant/ask con un solo proveedor en la cadena, y
 * también como invitado y como usuario sin verificar.
 *
 * @return array{guest: int, unverified: int, json: array<string, mixed>}
 */
function contingencyAskWith(string $provider, string $question): array
{
    config(['ai.provider' => $provider, 'ai.fallback_provider' => null]);
    app()->forgetInstance(AiManager::class);

    $payload = ['question' => $question];

    // El actingAs de la vuelta anterior queda en el guard: el invitado empieza sin usuario.
    Auth::forgetGuards();
    $guest = test()->postJson(route('assistant.ask'), $payload)->status();
    $unverified = test()->actingAs(User::factory()->unverified()->create())->postJson(route('assistant.ask'), $payload)->status();
    $json = test()->actingAs(User::factory()->create())->postJson(route('assistant.ask'), $payload)->assertOk()->json();

    return ['guest' => $guest, 'unverified' => $unverified, 'json' => $json];
}

test('las reglas de acceso no cambian según el proveedor', function (string $question, string $status, string $origin) {
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);
    config(['ai.provider_cooldown_seconds' => 0]);

    $answer = json_encode([['community', 'E1', 'result', null, 'text', 'Excelente detalle en tonos medios. Las zonas oscuras se carbonizan ligeramente y dan contraste. Los blancos puros quedan sin marcar.', null]], JSON_THROW_ON_ERROR);

    Http::fake([
        '*/interactions' => Http::response(contingencyGeminiAnswer($answer)),
        '*/api/chat' => Http::response(contingencyOllamaAnswer($answer)),
    ]);

    $gemini = contingencyAskWith('gemini', $question);
    $ollama = contingencyAskWith('ollama', $question);

    // Sin la parte que puede cambiar (quién redactó) ni la que cambia en cada pedido.
    $comparable = fn (array $json): array => Arr::except($json, ['provider', 'timestamp', 'response_time_ms']);
    $sourceKeys = fn (array $json): array => array_map(
        fn (array $source): array => [$source['ref'], $source['experience_id'], $source['revision_id']],
        $json['sources'],
    );

    expect([$gemini['guest'], $gemini['unverified']])->toBe([401, 403])
        ->and([$ollama['guest'], $ollama['unverified']])->toBe([401, 403])
        ->and($gemini['json']['status'])->toBe($status)
        ->and($gemini['json']['origin'])->toBe($origin)
        ->and($ollama['json']['status'])->toBe($gemini['json']['status'])
        ->and($ollama['json']['origin'])->toBe($gemini['json']['origin'])
        ->and($sourceKeys($ollama['json']))->toBe($sourceKeys($gemini['json']))
        ->and($comparable($ollama['json']))->toBe($comparable($gemini['json']));

    if ($origin === RagService::ORIGIN_COMMUNITY_CONTEXT) {
        expect($gemini['json']['provider'])->toBe('gemini')
            ->and($ollama['json']['provider'])->toBe('ollama')
            ->and($gemini['json']['sources'])->not->toBeEmpty();
    }
})->with([
    'community' => ['grabar madera de pino con diodo', EvidenceStatus::COMMUNITY, RagService::ORIGIN_COMMUNITY_CONTEXT],
    'partial' => ['grabar madera', EvidenceStatus::PARTIAL, RagService::ORIGIN_COMMUNITY_CONTEXT],
    'insufficient' => ['¿cómo grabar corcho?', EvidenceStatus::INSUFFICIENT, RagService::ORIGIN_NONE],
]);
