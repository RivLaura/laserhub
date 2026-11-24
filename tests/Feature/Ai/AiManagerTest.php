<?php

use App\Services\Ai\AiManager;
use App\Services\Ai\Exceptions\AiProviderException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Support\FakeAiProvider;

beforeEach(function () {
    // Ollama ya está registrado: ninguna prueba debe salir a la red.
    Http::preventStrayRequests();
});

/**
 * Registra proveedores falsos en el AiManager y los configura como principal y alternativo.
 *
 * @param  array<int, FakeAiProvider>  $fakes
 */
function registerFakeProviders(array $fakes, ?string $primary, ?string $fallback = null): AiManager
{
    $manager = app(AiManager::class);

    foreach ($fakes as $fake) {
        $manager->extend($fake->name(), fn (array $config) => $fake);
    }

    config(['ai.provider' => $primary, 'ai.fallback_provider' => $fallback]);

    return $manager;
}

/** @return array<int, array{role: string, content: string}> */
function sampleMessages(): array
{
    return [['role' => 'user', 'content' => 'Mensaje confidencial del usuario sobre MDF']];
}

test('usa el proveedor principal y devuelve su nombre', function () {
    $primary = new FakeAiProvider(name: 'principal', chatResponse: 'Respuesta del principal');
    $fallback = new FakeAiProvider(name: 'alternativo', chatResponse: 'Respuesta del alternativo');
    $manager = registerFakeProviders([$primary, $fallback], 'principal', 'alternativo');

    $result = $manager->chat('Prompt de sistema', sampleMessages());

    expect($result)->toBe(['text' => 'Respuesta del principal', 'provider' => 'principal'])
        ->and($primary->chatCalls)->toHaveCount(1)
        ->and($primary->chatCalls[0]['system'])->toBe('Prompt de sistema')
        ->and($fallback->chatCalls)->toBeEmpty();
});

test('si el principal falla responde el alternativo', function () {
    $primary = new FakeAiProvider(name: 'principal', chatResponse: new AiProviderException('Sin conexión.'));
    $fallback = new FakeAiProvider(name: 'alternativo', chatResponse: 'Respuesta del alternativo');
    $manager = registerFakeProviders([$primary, $fallback], 'principal', 'alternativo');

    expect($manager->chat('Prompt de sistema', sampleMessages()))
        ->toBe(['text' => 'Respuesta del alternativo', 'provider' => 'alternativo'])
        ->and($primary->chatCalls)->toHaveCount(1);
});

test('si todos los proveedores fallan lanza una excepción genérica', function () {
    $manager = registerFakeProviders([
        new FakeAiProvider(name: 'principal', chatResponse: new AiProviderException('Error 500.')),
        new FakeAiProvider(name: 'alternativo', chatResponse: new AiProviderException('Tiempo agotado.')),
    ], 'principal', 'alternativo');

    $manager->chat('Prompt de sistema', sampleMessages());
})->throws(AiProviderException::class, 'Ningún proveedor de IA está disponible.');

test('omite los proveedores no configurados', function () {
    $primary = new FakeAiProvider(name: 'principal', configured: false);
    $fallback = new FakeAiProvider(name: 'alternativo', chatResponse: 'Respuesta del alternativo');
    $manager = registerFakeProviders([$primary, $fallback], 'principal', 'alternativo');

    expect($manager->providers())->toHaveCount(1)
        ->and($manager->providers()[0]->name())->toBe('alternativo')
        ->and($manager->chat('Prompt de sistema', sampleMessages())['provider'])->toBe('alternativo')
        ->and($primary->chatCalls)->toBeEmpty();
});

test('un proveedor desconocido se registra como advertencia y se omite', function () {
    Log::spy();
    $fallback = new FakeAiProvider(name: 'alternativo');
    $manager = registerFakeProviders([$fallback], 'desconocido', 'alternativo');

    $providers = $manager->providers();

    expect($providers)->toHaveCount(1)
        ->and($providers[0]->name())->toBe('alternativo');

    Log::shouldHaveReceived('warning')
        ->with('Proveedor de IA desconocido', ['provider' => 'desconocido'])
        ->once();
});

test('crear un proveedor inexistente lanza una excepción', function () {
    app(AiManager::class)->make('inexistente');
})->throws(InvalidArgumentException::class, 'Proveedor de IA desconocido: inexistente');

test('make entrega la configuración del proveedor a la factory', function () {
    config(['ai.providers.principal' => ['chat_model' => 'modelo-de-prueba']]);
    $received = null;

    app(AiManager::class)->extend('principal', function (array $config) use (&$received) {
        $received = $config;

        return new FakeAiProvider(name: 'principal');
    });

    app(AiManager::class)->make('principal');

    expect($received)->toBe(['chat_model' => 'modelo-de-prueba']);
});

test('only limita los proveedores que pueden responder', function () {
    $primary = new FakeAiProvider(name: 'principal', chatResponse: 'Respuesta del principal');
    $fallback = new FakeAiProvider(name: 'alternativo', chatResponse: 'Respuesta del alternativo');
    $manager = registerFakeProviders([$primary, $fallback], 'principal', 'alternativo');

    expect($manager->chat('Prompt de sistema', sampleMessages(), ['alternativo'])['provider'])->toBe('alternativo')
        ->and($primary->chatCalls)->toBeEmpty()
        ->and($manager->chat('Prompt de sistema', sampleMessages(), [])['provider'])->toBe('principal');
});

test('only sin proveedores admitidos disponibles lanza la excepción genérica', function () {
    $manager = registerFakeProviders([new FakeAiProvider(name: 'principal')], 'principal');

    $manager->chat('Prompt de sistema', sampleMessages(), ['otro']);
})->throws(AiProviderException::class, 'Ningún proveedor de IA está disponible.');

test('el log de una falla no incluye el prompt ni los mensajes', function () {
    Log::spy();
    $manager = registerFakeProviders([
        new FakeAiProvider(name: 'principal', chatResponse: new AiProviderException('Error 500.')),
        new FakeAiProvider(name: 'alternativo', chatResponse: 'Respuesta del alternativo'),
    ], 'principal', 'alternativo');

    $manager->chat('Prompt de sistema secreto', sampleMessages());

    Log::shouldHaveReceived('warning')
        ->withArgs(function (string $message, array $context): bool {
            $logged = $message.json_encode($context, JSON_UNESCAPED_UNICODE);

            return $message === 'Fallo del proveedor de IA en chat'
                && $context === ['provider' => 'principal', 'reason' => AiProviderException::UNEXPECTED, 'status' => null]
                && ! str_contains($logged, 'Prompt de sistema secreto')
                && ! str_contains($logged, 'Mensaje confidencial');
        })
        ->once();
});

test('si principal y alternativo coinciden no se duplica', function () {
    $primary = new FakeAiProvider(name: 'principal', chatResponse: new AiProviderException('Error 500.'));
    $manager = registerFakeProviders([$primary], 'principal', 'principal');

    expect($manager->providers())->toHaveCount(1);

    expect(fn () => $manager->chat('Prompt de sistema', sampleMessages()))
        ->toThrow(AiProviderException::class, 'Ningún proveedor de IA está disponible.');

    expect($primary->chatCalls)->toHaveCount(1);
});

test('el manager se registra como singleton', function () {
    expect(app(AiManager::class))->toBe(app(AiManager::class));
});
