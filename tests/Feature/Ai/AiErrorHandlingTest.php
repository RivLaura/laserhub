<?php

use App\Services\Ai\AiManager;
use App\Services\Ai\Exceptions\AiProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Support\FakeAiProvider;

const AI_ERRORS_TEST_KEY = 'clave-secreta-errores-456';

beforeEach(function () {
    Http::preventStrayRequests();

    config([
        'ai.provider_cooldown_seconds' => 60,
        'ai.providers.ollama.url' => 'http://ollama-prueba.test:11434',
        'ai.providers.gemini' => [
            'url' => 'https://gemini-errores.test/v1beta/',
            'api_key' => AI_ERRORS_TEST_KEY,
            'api_revision' => '2026-05-20',
            'chat_model' => 'gemini-3.5-flash-lite',
            'embed_model' => 'gemini-embedding-2',
            'embed_dimensions' => 768,
        ],
    ]);
});

/** @return array<int, array{role: string, content: string}> */
function aiErrorsMessages(): array
{
    return [['role' => 'user', 'content' => 'Contenido confidencial de la consulta']];
}

function aiErrorsChat(string $provider): string
{
    return app(AiManager::class)->make($provider)->chat('Prompt de sistema secreto', aiErrorsMessages());
}

function catchAiFailure(Closure $call): AiProviderException
{
    try {
        $call();
    } catch (AiProviderException $e) {
        return $e;
    }

    throw new RuntimeException('Se esperaba una AiProviderException.');
}

/**
 * @param  array<int, FakeAiProvider>  $fakes
 */
function aiErrorsManager(array $fakes, string $primary, ?string $fallback = null): AiManager
{
    $manager = app(AiManager::class);

    foreach ($fakes as $fake) {
        $manager->extend($fake->name(), fn (array $config) => $fake);
    }

    config(['ai.provider' => $primary, 'ai.fallback_provider' => $fallback]);

    return $manager;
}

// --- Clasificación de fallas -------------------------------------------------

test('una falla de red se clasifica como conexión o tiempo agotado y es reintentable', function (string $provider, string $detail, string $reason) {
    Http::fake(fn () => throw new ConnectionException($detail));

    $e = catchAiFailure(fn () => aiErrorsChat($provider));

    expect($e->reason)->toBe($reason)
        ->and($e->retryable())->toBeTrue()
        ->and($e->status)->toBeNull()
        ->and($e->getMessage())->toContain('sin conexión o tiempo de espera agotado')
        ->not->toContain('.test');
})->with([
    'ollama, tiempo agotado' => ['ollama', 'cURL error 28: Operation timed out after 120001 milliseconds (see http://ollama-prueba.test)', AiProviderException::TIMEOUT],
    'ollama, conexión rechazada' => ['ollama', 'cURL error 7: Failed to connect to ollama-prueba.test port 11434', AiProviderException::CONNECTION],
    'gemini, tiempo agotado' => ['gemini', 'cURL error 28: Connection timed out after 5001 milliseconds', AiProviderException::TIMEOUT],
    'gemini, sin dns' => ['gemini', 'cURL error 6: Could not resolve host: gemini-errores.test', AiProviderException::CONNECTION],
]);

test('los errores http se clasifican por código', function (string $provider, int $status, string $reason, bool $retryable) {
    Http::fake(['*' => Http::response(['error' => ['message' => 'detalle '.AI_ERRORS_TEST_KEY]], $status)]);

    $e = catchAiFailure(fn () => aiErrorsChat($provider));

    expect($e->reason)->toBe($reason)
        ->and($e->status)->toBe($status)
        ->and($e->retryable())->toBe($retryable)
        ->and($e->getMessage())->not->toContain(AI_ERRORS_TEST_KEY);
})->with([
    'gemini 401' => ['gemini', 401, AiProviderException::AUTH, false],
    'gemini 403' => ['gemini', 403, AiProviderException::AUTH, false],
    'gemini 429' => ['gemini', 429, AiProviderException::RATE_LIMIT, true],
    'gemini 500' => ['gemini', 500, AiProviderException::HTTP, true],
    'gemini 400' => ['gemini', 400, AiProviderException::HTTP, false],
    'ollama 503' => ['ollama', 503, AiProviderException::HTTP, true],
    'ollama 404' => ['ollama', 404, AiProviderException::HTTP, false],
]);

test('una respuesta vacía o malformada es una respuesta inválida', function (string $provider, string $endpoint, mixed $body, Closure $call) {
    Http::fake([$endpoint => Http::response($body)]);

    $e = catchAiFailure($call);

    expect($e->reason)->toBe(AiProviderException::INVALID_RESPONSE)
        ->and($e->retryable())->toBeFalse();
})->with([
    'gemini chat json vacío' => ['gemini', '*/interactions', [], fn () => aiErrorsChat('gemini')],
    'gemini chat texto no json' => ['gemini', '*/interactions', 'esto no es json', fn () => aiErrorsChat('gemini')],
    'gemini embedding malformado' => ['gemini', '*:embedContent', ['embedding' => ['values' => 'x']], fn () => app(AiManager::class)->make('gemini')->embedQuery('pino')],
    'ollama chat json vacío' => ['ollama', '*/api/chat', [], fn () => aiErrorsChat('ollama')],
    'ollama chat sin contenido' => ['ollama', '*/api/chat', ['message' => ['role' => 'assistant', 'content' => '  ']], fn () => aiErrorsChat('ollama')],
    'ollama embedding malformado' => ['ollama', '*/api/embed', ['embeddings' => [['a', 'b']]], fn () => app(AiManager::class)->make('ollama')->embedQuery('pino')],
]);

test('gemini sin clave es una falla de configuración no reintentable', function () {
    config(['ai.providers.gemini.api_key' => '']);
    Http::fake();

    $e = catchAiFailure(fn () => aiErrorsChat('gemini'));

    expect($e->reason)->toBe(AiProviderException::NOT_CONFIGURED)
        ->and($e->retryable())->toBeFalse()
        ->and($e->getMessage())->toBe('Falta configurar la clave de Gemini.');

    Http::assertNothingSent();
});

test('el constructor mantiene la firma compatible', function () {
    $e = new AiProviderException('Sin conexión.');

    expect($e->getMessage())->toBe('Sin conexión.')
        ->and($e->reason)->toBe(AiProviderException::UNEXPECTED)
        ->and($e->status)->toBeNull()
        ->and($e->retryable())->toBeFalse();
});

// --- AiManager -----------------------------------------------------------------

test('un proveedor que lanza un TypeError no impide la contingencia', function () {
    Log::spy();
    $primary = new FakeAiProvider(name: 'principal', chatResponse: new TypeError('dato privado del usuario'));
    $fallback = new FakeAiProvider(name: 'alternativo', chatResponse: 'Respuesta del alternativo');

    $result = aiErrorsManager([$primary, $fallback], 'principal', 'alternativo')
        ->chat('Prompt de sistema secreto', aiErrorsMessages());

    expect($result)->toBe(['text' => 'Respuesta del alternativo', 'provider' => 'alternativo']);

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context): bool => $message === 'Fallo del proveedor de IA en chat'
            && $context === [
                'provider' => 'principal',
                'reason' => AiProviderException::UNEXPECTED,
                'status' => null,
                'exception' => TypeError::class,
            ])
        ->once();
});

test('si todos los proveedores fallan se lanza la excepción genérica con el motivo común', function () {
    config(['ai.provider' => 'gemini', 'ai.fallback_provider' => 'ollama']);
    Http::fake(fn () => throw new ConnectionException('cURL error 7: Failed to connect'));

    $e = catchAiFailure(fn () => app(AiManager::class)->chat('Prompt', aiErrorsMessages()));

    expect($e->getMessage())->toBe('Ningún proveedor de IA está disponible.')
        ->and($e->reason)->toBe(AiProviderException::CONNECTION);
});

test('si las fallas son de distinto tipo el motivo final es unexpected', function () {
    config(['ai.provider' => 'gemini', 'ai.fallback_provider' => 'ollama']);
    Http::fake([
        '*/interactions' => Http::response([], 401),
        '*/api/chat' => Http::response([], 503),
    ]);

    $e = catchAiFailure(fn () => app(AiManager::class)->chat('Prompt', aiErrorsMessages()));

    expect($e->getMessage())->toBe('Ningún proveedor de IA está disponible.')
        ->and($e->reason)->toBe(AiProviderException::UNEXPECTED);
});

test('el log de las fallas no contiene el prompt, los mensajes ni la clave', function () {
    Log::spy();
    config(['ai.provider' => 'gemini', 'ai.fallback_provider' => 'ollama']);
    Http::fake([
        '*/interactions' => Http::response(['error' => ['message' => 'clave '.AI_ERRORS_TEST_KEY]], 401),
        '*/api/chat' => fn () => throw new ConnectionException('cURL error 28 en http://ollama-prueba.test'),
    ]);

    catchAiFailure(fn () => app(AiManager::class)->chat('Prompt de sistema secreto', aiErrorsMessages()));

    $clean = function (string $message, array $context): bool {
        $logged = $message.json_encode($context, JSON_UNESCAPED_UNICODE);

        return ! str_contains($logged, 'Prompt de sistema secreto')
            && ! str_contains($logged, 'Contenido confidencial')
            && ! str_contains($logged, AI_ERRORS_TEST_KEY)
            && ! str_contains($logged, '.test');
    };

    Log::shouldHaveReceived('warning')->twice();
    Log::shouldHaveReceived('warning')->withArgs($clean)->twice();
    Log::shouldHaveReceived('warning')
        ->with('Fallo del proveedor de IA en chat', ['provider' => 'gemini', 'reason' => AiProviderException::AUTH, 'status' => 401])
        ->once();
    Log::shouldHaveReceived('warning')
        ->with('Fallo del proveedor de IA en chat', ['provider' => 'ollama', 'reason' => AiProviderException::TIMEOUT, 'status' => null])
        ->once();
});

// --- Pausa de proveedores caídos ---------------------------------------------

test('tras una falla reintentable el principal queda en pausa y responde primero el alternativo', function () {
    $primary = new FakeAiProvider(name: 'principal', chatResponse: AiProviderException::connection('Principal'));
    $fallback = new FakeAiProvider(name: 'alternativo', chatResponse: 'Respuesta del alternativo');
    $manager = aiErrorsManager([$primary, $fallback], 'principal', 'alternativo');

    expect($manager->chat('Prompt', aiErrorsMessages())['provider'])->toBe('alternativo')
        ->and($manager->isCoolingDown('principal'))->toBeTrue()
        ->and($manager->isCoolingDown('alternativo'))->toBeFalse()
        ->and(Cache::has('ai:cooldown:principal'))->toBeTrue();

    // Mientras dura la pausa, el principal no se llama.
    expect($manager->chat('Prompt', aiErrorsMessages())['provider'])->toBe('alternativo')
        ->and($primary->chatCalls)->toHaveCount(1)
        ->and($fallback->chatCalls)->toHaveCount(2)
        // providers() mantiene el orden configurado.
        ->and($manager->providers()[0]->name())->toBe('principal');
});

test('si todos están en pausa se intentan igual en orden normal', function () {
    $primary = new FakeAiProvider(name: 'principal', chatResponse: AiProviderException::timeout('Principal'));
    $fallback = new FakeAiProvider(name: 'alternativo', chatResponse: AiProviderException::http('Alternativo', 503));
    $manager = aiErrorsManager([$primary, $fallback], 'principal', 'alternativo');

    catchAiFailure(fn () => $manager->chat('Prompt', aiErrorsMessages()));

    expect($manager->isCoolingDown('principal'))->toBeTrue()
        ->and($manager->isCoolingDown('alternativo'))->toBeTrue();

    $e = catchAiFailure(fn () => $manager->chat('Prompt', aiErrorsMessages()));

    expect($e->getMessage())->toBe('Ningún proveedor de IA está disponible.')
        ->and($primary->chatCalls)->toHaveCount(2)
        ->and($fallback->chatCalls)->toHaveCount(2);
});

test('una respuesta exitosa borra la pausa del proveedor', function () {
    $primary = new FakeAiProvider(name: 'principal', chatResponse: 'Respuesta del principal');
    $manager = aiErrorsManager([$primary], 'principal');
    Cache::put('ai:cooldown:principal', true, 60);

    expect($manager->isCoolingDown('principal'))->toBeTrue()
        ->and($manager->chat('Prompt', aiErrorsMessages())['provider'])->toBe('principal')
        ->and($manager->isCoolingDown('principal'))->toBeFalse()
        ->and(Cache::has('ai:cooldown:principal'))->toBeFalse();
});

test('las fallas que no se arreglan esperando no generan pausa', function (Throwable $failure) {
    $primary = new FakeAiProvider(name: 'principal', chatResponse: $failure);
    $fallback = new FakeAiProvider(name: 'alternativo');
    $manager = aiErrorsManager([$primary, $fallback], 'principal', 'alternativo');

    $manager->chat('Prompt', aiErrorsMessages());
    $manager->chat('Prompt', aiErrorsMessages());

    expect($manager->isCoolingDown('principal'))->toBeFalse()
        ->and($primary->chatCalls)->toHaveCount(2);
})->with([
    'autenticación' => [AiProviderException::auth('Gemini', 401)],
    'sin configurar' => [AiProviderException::notConfigured('Gemini', 'la clave')],
    'respuesta inválida' => [AiProviderException::invalidResponse('Gemini', 'devolvió una respuesta sin texto.')],
    'http 400' => [AiProviderException::http('Ollama', 400)],
    'type error' => [new TypeError('fallo interno')],
]);

test('con AI_PROVIDER_COOLDOWN en 0 no hay pausa', function () {
    config(['ai.provider_cooldown_seconds' => 0]);
    $primary = new FakeAiProvider(name: 'principal', chatResponse: AiProviderException::connection('Principal'));
    $fallback = new FakeAiProvider(name: 'alternativo');
    $manager = aiErrorsManager([$primary, $fallback], 'principal', 'alternativo');

    $manager->chat('Prompt', aiErrorsMessages());
    $manager->chat('Prompt', aiErrorsMessages());

    expect($manager->isCoolingDown('principal'))->toBeFalse()
        ->and(Cache::has('ai:cooldown:principal'))->toBeFalse()
        ->and($primary->chatCalls)->toHaveCount(2);
});

test('la pausa con gemini real evita esperar su falla en la consulta siguiente', function () {
    config(['ai.provider' => 'gemini', 'ai.fallback_provider' => 'ollama']);
    $geminiCalls = 0;
    Http::fake([
        '*/interactions' => function () use (&$geminiCalls) {
            $geminiCalls++;

            throw new ConnectionException('cURL error 28: Operation timed out');
        },
        '*/api/chat' => Http::response(['message' => ['role' => 'assistant', 'content' => 'Respuesta de Ollama']]),
    ]);

    $manager = app(AiManager::class);

    expect($manager->chat('Prompt', aiErrorsMessages())['provider'])->toBe('ollama')
        ->and($manager->chat('Prompt', aiErrorsMessages())['provider'])->toBe('ollama')
        ->and($geminiCalls)->toBe(1);
});

// --- Mensaje para el usuario -------------------------------------------------

test('existe el mensaje de asistente no disponible', function () {
    expect(config('ai.messages.ai_unavailable'))
        ->toBeString()
        ->toContain('El resto de la plataforma sigue funcionando');
});
