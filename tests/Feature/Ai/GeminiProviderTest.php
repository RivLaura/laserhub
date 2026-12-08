<?php

use App\Services\Ai\AiManager;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\Providers\GeminiProvider;
use App\Services\Ai\Providers\OllamaProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const GEMINI_TEST_KEY = 'clave-de-prueba-123';
const GEMINI_TEST_HOST = 'gemini-prueba.test';

beforeEach(function () {
    Http::preventStrayRequests();

    config(['ai.providers.gemini' => [
        'url' => 'https://'.GEMINI_TEST_HOST.'/v1beta/',
        'api_key' => GEMINI_TEST_KEY,
        'api_revision' => '2026-05-20',
        'timeout' => 30,
        'connect_timeout' => 5,
        'chat_model' => 'gemini-3.5-flash-lite',
        'embed_model' => 'gemini-embedding-2',
        'embed_dimensions' => 768,
        'max_output_tokens' => 1024,
        'similarity_threshold' => 0.6,
    ]]);
});

function geminiProvider(): GeminiProvider
{
    $provider = app(AiManager::class)->make('gemini');

    assert($provider instanceof GeminiProvider);

    return $provider;
}

/** @return array<string, mixed> */
function geminiInteraction(string $text): array
{
    return [
        'id' => 'interaccion-1',
        'status' => 'completed',
        'steps' => [
            ['type' => 'user_input', 'content' => [['type' => 'text', 'text' => 'Consulta']]],
            ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => $text]]],
        ],
    ];
}

/** @return array<string, mixed> */
function geminiEmbedding(int $dimensions = 768): array
{
    return ['embedding' => ['values' => array_fill(0, $dimensions, 0.01)]];
}

test('la clave viaja en la cabecera y nunca en la url', function () {
    Http::fake(['*/interactions' => Http::response(geminiInteraction('OK'))]);

    geminiProvider()->chat('Prompt de sistema', [['role' => 'user', 'content' => 'ping']]);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://'.GEMINI_TEST_HOST.'/v1beta/interactions'
        && $request->hasHeader('x-goog-api-key', GEMINI_TEST_KEY)
        && $request->hasHeader('Api-Revision', '2026-05-20')
        && ! str_contains($request->url(), GEMINI_TEST_KEY)
        && ! str_contains($request->url(), 'key='));
});

test('chat envía el sistema separado del usuario y extrae el texto', function () {
    Http::fake(['*/interactions' => Http::response(geminiInteraction("  Respuesta de Gemini \n"))]);

    $answer = geminiProvider()->chat('Prompt de sistema', [['role' => 'user', 'content' => '¿Cómo grabo cuero?']]);

    expect($answer)->toBe('Respuesta de Gemini');

    Http::assertSent(fn (Request $request): bool => $request['model'] === 'gemini-3.5-flash-lite'
        && $request['system_instruction'] === 'Prompt de sistema'
        && $request['store'] === false
        && $request['generation_config'] === ['max_output_tokens' => 1024]
        && $request['input'] === [[
            'type' => 'user_input',
            'content' => [['type' => 'text', 'text' => '¿Cómo grabo cuero?']],
        ]]);
});

test('chat convierte varios mensajes en un único texto', function () {
    Http::fake(['*/interactions' => Http::response(geminiInteraction('Corregido'))]);

    geminiProvider()->chat('Prompt de sistema', [
        ['role' => 'user', 'content' => 'Pregunta original'],
        ['role' => 'assistant', 'content' => 'Respuesta anterior'],
        ['role' => 'user', 'content' => 'Corregí la respuesta'],
    ]);

    Http::assertSent(fn (Request $request): bool => $request['input'][0]['content'][0]['text'] ===
        "Conversación previa:\nUsuario: Pregunta original\nAsistente: Respuesta anterior\n\nConsulta actual:\nCorregí la respuesta");
});

test('una respuesta sin texto lanza una excepción', function (array $body) {
    Http::fake(['*/interactions' => Http::response($body)]);

    geminiProvider()->chat('Prompt de sistema', [['role' => 'user', 'content' => 'ping']]);
})->with([
    'sin pasos' => [['id' => 'x', 'steps' => []]],
    'texto vacío' => [geminiInteraction('   ')],
])->throws(AiProviderException::class, 'Gemini devolvió una respuesta sin texto.');

test('los errores http lanzan excepciones sin la clave ni la url', function (int $status, string $message) {
    Http::fake(['*/interactions' => Http::response(['error' => ['message' => 'detalle '.GEMINI_TEST_KEY]], $status)]);

    try {
        geminiProvider()->chat('Prompt de sistema secreto', [['role' => 'user', 'content' => 'ping']]);
        $this->fail('Se esperaba una AiProviderException.');
    } catch (AiProviderException $e) {
        expect($e->getMessage())->toBe($message)
            ->not->toContain(GEMINI_TEST_KEY)
            ->not->toContain(GEMINI_TEST_HOST)
            ->not->toContain('Prompt de sistema secreto');
    }
})->with([
    [401, 'Gemini rechazó la autenticación (clave inválida o sin permisos).'],
    [403, 'Gemini rechazó la autenticación (clave inválida o sin permisos).'],
    [429, 'Gemini alcanzó el límite de uso. Intentá más tarde.'],
    [500, 'Gemini respondió HTTP 500.'],
]);

test('una conexión fallida lanza una excepción sin la clave ni la url', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 28 en https://'.GEMINI_TEST_HOST));

    try {
        geminiProvider()->chat('Prompt de sistema', [['role' => 'user', 'content' => 'ping']]);
        $this->fail('Se esperaba una AiProviderException.');
    } catch (AiProviderException $e) {
        expect($e->getMessage())->toBe('No se pudo conectar con Gemini (sin conexión o tiempo de espera agotado).')
            ->and($e->getPrevious())->toBeInstanceOf(ConnectionException::class);
    }
});

test('sin clave no está configurado y el manager lo omite', function () {
    config([
        'ai.providers.gemini.api_key' => '',
        'ai.provider' => 'gemini',
        'ai.fallback_provider' => 'ollama',
    ]);

    $providers = app(AiManager::class)->providers();

    expect(geminiProvider()->isConfigured())->toBeFalse()
        ->and(geminiProvider()->health())->toBe(['reachable' => false, 'detail' => 'Falta configurar la clave de Gemini.'])
        ->and($providers)->toHaveCount(1)
        ->and($providers[0])->toBeInstanceOf(OllamaProvider::class);
});

test('sin clave chat falla sin hacer peticiones', function () {
    config(['ai.providers.gemini.api_key' => null]);
    Http::fake();

    expect(fn () => geminiProvider()->chat('Prompt', [['role' => 'user', 'content' => 'ping']]))
        ->toThrow(AiProviderException::class, 'Falta configurar la clave de Gemini.');

    Http::assertNothingSent();
});

test('embedQuery envía la dimensión y el prefijo de consulta y devuelve 768 valores', function () {
    Http::fake(['*:embedContent' => Http::response(geminiEmbedding())]);

    $vector = geminiProvider()->embedQuery('madera de pino');

    expect($vector)->toHaveCount(768)
        ->and($vector[0])->toBe(0.01);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://'.GEMINI_TEST_HOST.'/v1beta/models/gemini-embedding-2:embedContent'
        && $request['output_dimensionality'] === 768
        && $request['content'] === ['parts' => [['text' => 'task: search result | query: madera de pino']]]
        && $request->hasHeader('x-goog-api-key', GEMINI_TEST_KEY));
});

test('embedDocument usa el título o none', function (?string $title, string $expected) {
    Http::fake(['*:embedContent' => Http::response(geminiEmbedding())]);

    geminiProvider()->embedDocument('Grabado en cuero', $title);

    Http::assertSent(fn (Request $request): bool => $request['content']['parts'][0]['text'] === $expected);
})->with([
    'con título' => ['Cuero vacuno', 'title: Cuero vacuno | text: Grabado en cuero'],
    'sin título' => [null, 'title: none | text: Grabado en cuero'],
]);

test('rechaza una redirección de documento antes de interpretar el vector', function (int $status) {
    Http::fake(['*' => Http::response(geminiEmbedding(), $status)]);

    try {
        geminiProvider()->embedDocument('Documento sin datos reales');
        test()->fail('La respuesta 3xx no debe producir un vector.');
    } catch (AiProviderException $exception) {
        expect($exception->reason)->toBe('http')
            ->and($exception->getMessage())->toContain((string) $status)
            ->not->toContain('Documento sin datos reales');
    }

    Http::assertSentCount(1);
})->with([302, 307]);

test('la opción de redirecciones cambia solo para documentos', function () {
    $redirectsDisabled = [];
    Http::globalMiddleware(function (callable $handler) use (&$redirectsDisabled): Closure {
        return function ($request, array $options) use ($handler, &$redirectsDisabled) {
            $redirectsDisabled[] = ($options['allow_redirects'] ?? null) === false;

            return $handler($request, $options);
        };
    });
    Http::fake([
        '*/interactions' => Http::response(geminiInteraction('OK')),
        '*/models/*:embedContent' => Http::response(geminiEmbedding()),
        '*/models/*' => Http::response([]),
    ]);

    geminiProvider()->embedDocument('Documento');
    geminiProvider()->embedQuery('Consulta');
    geminiProvider()->chat('Sistema', [['role' => 'user', 'content' => 'Consulta']]);
    geminiProvider()->health();

    expect($redirectsDisabled)->toBe([true, false, false, false]);
});

test('rechaza embeddings vacíos, inválidos o de otra dimensión', function (array $body) {
    Http::fake(['*:embedContent' => Http::response($body)]);

    geminiProvider()->embedQuery('madera');
})->with([
    'sin embedding' => [[]],
    'vector vacío' => [['embedding' => ['values' => []]]],
    'otra dimensión' => [geminiEmbedding(3072)],
    'valores no numéricos' => [['embedding' => ['values' => array_fill(0, 768, 'x')]]],
])->throws(AiProviderException::class);

test('expone el modelo y la clave de embeddings', function () {
    $provider = geminiProvider();

    expect($provider->name())->toBe('gemini')
        ->and($provider->isConfigured())->toBeTrue()
        ->and($provider->embeddingModel())->toBe('gemini-embedding-2')
        ->and($provider->embeddingKey())->toBe('gemini:gemini-embedding-2:768')
        ->and($provider->similarityThreshold())->toBe(0.6);
});

test('health informa la disponibilidad sin la clave ni la url', function () {
    Http::fake([
        '*/models/gemini-embedding-2' => Http::sequence()
            ->push(['name' => 'models/gemini-embedding-2'])
            ->push(['error' => []], 403),
    ]);

    expect(geminiProvider()->health())->toBe(['reachable' => true, 'detail' => 'API disponible.']);

    $failed = geminiProvider()->health();

    expect($failed['reachable'])->toBeFalse()
        ->and($failed['detail'])->toBe('Gemini rechazó la autenticación (clave inválida o sin permisos).');

    Http::assertSent(fn (Request $request): bool => ! str_contains($request->url(), GEMINI_TEST_KEY));
});

test('__debugInfo del proveedor oculta la clave', function () {
    $provider = geminiProvider();

    // Solo se inspecciona el array que devuelve __debugInfo(), que es lo que usan
    // print_r, var_dump y dump(); no se serializa el objeto completo.
    $debug = $provider->__debugInfo();

    expect($debug['config']['api_key'])->toBe('***')
        ->and(var_export($debug, true))->not->toContain(GEMINI_TEST_KEY);
});

test('la configuración del constructor está marcada como sensible', function () {
    $parameter = (new ReflectionMethod(GeminiProvider::class, '__construct'))->getParameters()[0];

    expect($parameter->getName())->toBe('config')
        ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
});

test('las excepciones no exponen la clave en el trace', function () {
    $previous = ini_get('zend.exception_ignore_args');
    ini_set('zend.exception_ignore_args', '0');

    try {
        // Un error dentro de un marco que recibe la configuración: el argumento se reemplaza.
        $exception = null;

        try {
            new class(config('ai.providers.gemini')) extends GeminiProvider
            {
                public function __construct(#[SensitiveParameter] array $config)
                {
                    parent::__construct($config);

                    throw new RuntimeException('Fallo al construir el proveedor.');
                }
            };
        } catch (RuntimeException $e) {
            $exception = $e;
        }

        expect($exception)->not->toBeNull()
            ->and((string) $exception)->not->toContain(GEMINI_TEST_KEY);

        // Se recorre el trace sin convertirlo a texto: serializarlo arrastra el
        // contenedor de Laravel y agota la memoria.
        $constructorArgs = collect($exception->getTrace())
            ->filter(fn (array $frame): bool => ($frame['function'] ?? null) === '__construct'
                && is_a($frame['class'] ?? '', GeminiProvider::class, true))
            ->map(fn (array $frame): array => $frame['args'] ?? [])
            ->values();

        expect($constructorArgs)->not->toBeEmpty();

        foreach ($constructorArgs as $args) {
            expect($args[0] ?? null)->toBeInstanceOf(SensitiveParameterValue::class);
        }

        // Un error durante chat(): ni el mensaje ni el trace incluyen la clave.
        Http::fake(fn () => throw new ConnectionException('Sin conexión'));

        try {
            geminiProvider()->chat('Prompt', [['role' => 'user', 'content' => 'ping']]);
        } catch (AiProviderException $e) {
            expect((string) $e)->not->toContain(GEMINI_TEST_KEY)
                ->and($e->getTraceAsString())->not->toContain(GEMINI_TEST_KEY);
        }
    } finally {
        ini_set('zend.exception_ignore_args', (string) $previous);
    }
});

test('si gemini falla responde ollama como contingencia', function () {
    config([
        'ai.provider' => 'gemini',
        'ai.fallback_provider' => 'ollama',
        'ai.providers.ollama.url' => 'http://ollama-prueba:11434',
    ]);

    Http::fake([
        '*/interactions' => Http::response(['error' => ['message' => 'no disponible']], 503),
        '*/api/chat' => Http::response(['message' => ['role' => 'assistant', 'content' => 'Respuesta de Ollama']]),
    ]);

    $result = app(AiManager::class)->chat('Prompt de sistema', [['role' => 'user', 'content' => 'ping']]);

    expect($result)->toBe(['text' => 'Respuesta de Ollama', 'provider' => 'ollama']);
});

test('ai:ping con gemini informa que la precarga no aplica y no muestra la clave', function () {
    Http::fake([
        '*/models/gemini-embedding-2' => Http::response(['name' => 'models/gemini-embedding-2']),
        '*/interactions' => Http::response(geminiInteraction('OK')),
    ]);

    $this->artisan('ai:ping', ['--provider' => 'gemini', '--warm' => true])
        ->expectsOutputToContain('Disponible: sí (API disponible.)')
        ->expectsOutputToContain('Precarga de modelos: no aplica a este proveedor.')
        ->expectsOutputToContain('Chat: OK')
        ->doesntExpectOutputToContain(GEMINI_TEST_KEY)
        ->doesntExpectOutputToContain(GEMINI_TEST_HOST)
        ->assertExitCode(0);
});

test('ai:ping con gemini sin clave termina con código 1', function () {
    config(['ai.providers.gemini.api_key' => '']);

    $this->artisan('ai:ping', ['--provider' => 'gemini'])
        ->expectsOutputToContain('Configurado: no')
        ->assertExitCode(1);
});

test('un 307 de Gemini activa la contingencia de documentos hacia Ollama', function () {
    config([
        'ai.provider' => 'gemini',
        'ai.fallback_provider' => 'ollama',
        'ai.providers.ollama.url' => 'http://ollama-prueba:11434',
    ]);
    Http::fake([
        '*/models/*:embedContent' => Http::response(geminiEmbedding(), 307),
        '*/api/embed' => Http::response(['embeddings' => [[1.0, 0.0]]]),
    ]);

    $result = app(AiManager::class)->embedDocument('Corte de acrílico con una lente de dos pulgadas.');

    expect($result['provider'])->toBe('ollama')
        ->and($result['vector'])->toBe([1.0, 0.0]);
    Http::assertSentCount(2);
});
