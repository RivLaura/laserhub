<?php

use App\Services\Ai\AiManager;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\Providers\OllamaProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();

    config(['ai.providers.ollama' => [
        'url' => 'http://ollama-prueba:11434/',
        'timeout' => 120,
        'connect_timeout' => 3,
        'chat_model' => 'llama3.2',
        'embed_model' => 'nomic-embed-text',
        'max_output_tokens' => 500,
        'query_prefix' => 'search_query: ',
        'document_prefix' => 'search_document: ',
        'similarity_threshold' => 0.6,
        'think' => false,
        'warmup_timeout' => 300,
        'keep_alive' => '30m',
    ]]);
});

function ollamaProvider(): OllamaProvider
{
    $provider = app(AiManager::class)->make('ollama');

    assert($provider instanceof OllamaProvider);

    return $provider;
}

/** @return array<string, mixed> */
function ollamaTags(string ...$names): array
{
    return ['models' => array_map(fn (string $name) => ['name' => $name], $names)];
}

test('chat envía el modelo, el prompt de sistema y las opciones, y devuelve el contenido', function () {
    Http::fake(['*/api/chat' => Http::response(['message' => ['role' => 'assistant', 'content' => "  Respuesta de Ollama \n"]])]);

    $answer = ollamaProvider()->chat('Prompt de sistema', [['role' => 'user', 'content' => '¿Cómo grabo MDF?']]);

    expect($answer)->toBe('Respuesta de Ollama');

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'http://ollama-prueba:11434/api/chat'
            && $request['model'] === 'llama3.2'
            && $request['messages'] === [
                ['role' => 'system', 'content' => 'Prompt de sistema'],
                ['role' => 'user', 'content' => '¿Cómo grabo MDF?'],
            ]
            && $request['stream'] === false
            && $request['think'] === false
            && $request['options'] === ['temperature' => 0.1, 'num_predict' => 500];
    });
});

test('chat con respuesta vacía lanza una excepción', function () {
    Http::fake(['*/api/chat' => Http::response(['message' => ['role' => 'assistant', 'content' => '   ']])]);

    ollamaProvider()->chat('Prompt de sistema', []);
})->throws(AiProviderException::class, 'Ollama devolvió una respuesta vacía.');

test('un error http lanza una excepción sin la url ni el prompt', function () {
    Http::fake(['*/api/chat' => Http::response(['error' => 'fallo interno'], 500)]);

    try {
        ollamaProvider()->chat('Prompt de sistema secreto', [['role' => 'user', 'content' => 'Mensaje privado']]);
        $this->fail('Se esperaba una AiProviderException.');
    } catch (AiProviderException $e) {
        expect($e->getMessage())->toBe('Ollama respondió HTTP 500.')
            ->not->toContain('ollama-prueba')
            ->not->toContain('Prompt de sistema secreto')
            ->not->toContain('Mensaje privado');
    }
});

test('una conexión rechazada lanza una excepción sin la url', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 7: Failed to connect to ollama-prueba port 11434'));

    try {
        ollamaProvider()->chat('Prompt de sistema', []);
        $this->fail('Se esperaba una AiProviderException.');
    } catch (AiProviderException $e) {
        expect($e->getMessage())->not->toContain('ollama-prueba')
            ->and($e->getPrevious())->toBeInstanceOf(ConnectionException::class);
    }
});

test('embedQuery aplica el prefijo de consulta y devuelve el vector', function () {
    Http::fake(['*/api/embed' => Http::response(['embeddings' => [[0.1, 0.2, 0.3]]])]);

    expect(ollamaProvider()->embedQuery('madera de pino'))->toBe([0.1, 0.2, 0.3]);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://ollama-prueba:11434/api/embed'
        && $request['model'] === 'nomic-embed-text'
        && $request['input'] === 'search_query: madera de pino');
});

test('embedDocument aplica el prefijo de documento y devuelve el vector', function () {
    Http::fake(['*/api/embed' => Http::response(['embeddings' => [[1, 0.5]]])]);

    expect(ollamaProvider()->embedDocument('Grabado en cuero', 'Título'))->toBe([1.0, 0.5]);

    Http::assertSent(fn (Request $request): bool => $request['input'] === 'search_document: Grabado en cuero');
});

test('rechaza una redirección de documento antes de interpretar el vector', function (int $status) {
    Http::fake(['*' => Http::response(['embeddings' => [[1.0, 0.0]]], $status)]);

    try {
        ollamaProvider()->embedDocument('Documento sin datos reales');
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
        '*/api/chat' => Http::response(['message' => ['content' => 'OK']]),
        '*/api/tags' => Http::response(ollamaTags('llama3.2', 'nomic-embed-text')),
        '*' => Http::response(['embeddings' => [[1.0, 0.0]]]),
    ]);

    ollamaProvider()->embedDocument('Documento');
    ollamaProvider()->embedQuery('Consulta');
    ollamaProvider()->chat('Sistema', [['role' => 'user', 'content' => 'Consulta']]);
    ollamaProvider()->health();
    ollamaProvider()->warmUp();

    expect($redirectsDisabled)->toBe([true, false, false, false, false, false]);
});

test('un embedding vacío o inválido lanza una excepción', function (array $body) {
    Http::fake(['*/api/embed' => Http::response($body)]);

    ollamaProvider()->embedQuery('madera');
})->with([
    'sin embeddings' => [[]],
    'vector vacío' => [['embeddings' => [[]]]],
    'valores no numéricos' => [['embeddings' => [['a', 'b']]]],
])->throws(AiProviderException::class);

test('health está disponible con los dos modelos instalados', function (array $tags) {
    Http::fake(['*/api/tags' => Http::response($tags)]);

    expect(ollamaProvider()->health())->toBe(['reachable' => true, 'detail' => 'Modelos disponibles.']);
})->with([
    'nombres exactos' => [ollamaTags('llama3.2', 'nomic-embed-text')],
    'con sufijo latest' => [ollamaTags('llama3.2:latest', 'nomic-embed-text:latest')],
]);

test('health informa los modelos faltantes', function () {
    Http::fake(['*/api/tags' => Http::response(ollamaTags('llama3.2:latest'))]);

    expect(ollamaProvider()->health())->toBe(['reachable' => false, 'detail' => 'Faltan modelos: nomic-embed-text']);
});

test('health sin conexión no expone la url', function () {
    Http::fake(fn () => throw new ConnectionException('Failed to connect to ollama-prueba'));

    $health = ollamaProvider()->health();

    expect($health)->toBe(['reachable' => false, 'detail' => 'Sin conexión con el servidor.'])
        ->and($health['detail'])->not->toContain('ollama-prueba');
});

test('warmUp precarga el modelo de chat y el de embeddings', function () {
    Http::fake([
        '*/api/generate' => Http::response(['done' => true]),
        '*/api/embed' => Http::response(['embeddings' => [[0.1]]]),
    ]);

    ollamaProvider()->warmUp();

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/api/generate')
        && $request->data() === ['model' => 'llama3.2', 'keep_alive' => '30m']);
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/api/embed')
        && $request['model'] === 'nomic-embed-text');
});

test('expone el modelo y la clave de embeddings', function () {
    $provider = ollamaProvider();

    expect($provider->name())->toBe('ollama')
        ->and($provider->embeddingModel())->toBe('nomic-embed-text')
        ->and($provider->embeddingKey())->toBe('ollama:nomic-embed-text')
        ->and($provider->similarityThreshold())->toBe(0.6)
        ->and($provider->isConfigured())->toBeTrue();
});

test('sin url el proveedor no está configurado', function () {
    config(['ai.providers.ollama.url' => '']);

    expect(ollamaProvider()->isConfigured())->toBeFalse();
});

test('el manager devuelve ollama con la configuración por defecto', function () {
    config(['ai.provider' => 'ollama', 'ai.fallback_provider' => null]);

    $providers = app(AiManager::class)->providers();

    expect($providers)->toHaveCount(1)
        ->and($providers[0])->toBeInstanceOf(OllamaProvider::class);
});

test('ai:ping responde OK y termina con código 0', function () {
    Http::fake([
        '*/api/tags' => Http::response(ollamaTags('llama3.2:latest', 'nomic-embed-text:latest')),
        '*/api/chat' => Http::response(['message' => ['role' => 'assistant', 'content' => 'OK']]),
    ]);

    $this->artisan('ai:ping', ['--provider' => 'ollama'])
        ->expectsOutputToContain('Disponible: sí')
        ->expectsOutputToContain('Chat: OK')
        ->doesntExpectOutputToContain('ollama-prueba')
        ->assertExitCode(0);
});

test('ai:ping con warm precarga los modelos', function () {
    Http::fake([
        '*/api/tags' => Http::response(ollamaTags('llama3.2', 'nomic-embed-text')),
        '*/api/generate' => Http::response(['done' => true]),
        '*/api/embed' => Http::response(['embeddings' => [[0.1]]]),
        '*/api/chat' => Http::response(['message' => ['role' => 'assistant', 'content' => 'OK']]),
    ]);

    $this->artisan('ai:ping', ['--warm' => true])
        ->expectsOutputToContain('Precarga de modelos:')
        ->assertExitCode(0);
});

test('ai:ping con ollama caído termina con código 1', function () {
    Http::fake(fn () => throw new ConnectionException('Failed to connect to ollama-prueba'));

    // Con --provider: sin él, ai:ping prueba la cadena completa (SCRUM-175).
    $this->artisan('ai:ping', ['--provider' => 'ollama'])
        ->expectsOutputToContain('Disponible: no (Sin conexión con el servidor.)')
        ->doesntExpectOutputToContain('ollama-prueba')
        ->assertExitCode(1);
});

test('ai:ping con un proveedor desconocido termina con código 1 sin excepción', function () {
    $this->artisan('ai:ping', ['--provider' => 'inexistente'])
        ->expectsOutputToContain('Proveedor de IA desconocido: inexistente')
        ->assertExitCode(1);
});
