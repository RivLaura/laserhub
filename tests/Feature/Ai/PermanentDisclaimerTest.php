<?php

use App\Services\Ai\AiManager;
use App\Services\Ai\EvidenceStatus;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\RagService;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeAiProvider;

/*
 * Advertencia permanente (SCRUM-170, RNF09): todas las respuestas traen el disclaimer, que
 * pone Laravel desde config y nunca el modelo.
 */

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);
    config(['ai.fallback_provider' => null, 'ai.provider_cooldown_seconds' => 0]);
});

function disclaimerFake(string|Throwable|null $chat = null): FakeAiProvider
{
    $fake = new FakeAiProvider(name: 'falso', chatResponse: $chat ?? json_encode([['community', 'E1', 'result', null, 'text', 'Excelente detalle en tonos medios. Las zonas oscuras se carbonizan ligeramente y dan contraste. Los blancos puros quedan sin marcar.', null]], JSON_THROW_ON_ERROR));
    app(AiManager::class)->extend('falso', fn (array $config) => $fake);
    config(['ai.provider' => 'falso']);

    return $fake;
}

test('todas las respuestas traen el disclaimer de config', function (string $question, string|Throwable|null $chat, string $status, string $origin) {
    disclaimerFake($chat);

    $response = app(RagService::class)->query($question);

    expect($response['status'])->toBe($status)
        ->and($response['origin'])->toBe($origin)
        ->and($response['disclaimer'])->toBe(config('ai.messages.disclaimer'))
        ->and($response['disclaimer'])->toBeString()->not->toBeEmpty();
})->with([
    'pino con diodo (community)' => ['grabar madera de pino con diodo', null, EvidenceStatus::COMMUNITY, RagService::ORIGIN_COMMUNITY_CONTEXT],
    'madera genérica (partial)' => ['grabar madera', null, EvidenceStatus::PARTIAL, RagService::ORIGIN_COMMUNITY_CONTEXT],
    'proveedor caído (sources_only)' => ['grabar madera de pino con diodo', AiProviderException::connection('Caído'), EvidenceStatus::COMMUNITY, RagService::ORIGIN_SOURCES_ONLY],
    'corcho (insufficient)' => ['grabar corcho', 'No debería llamarse', EvidenceStatus::INSUFFICIENT, RagService::ORIGIN_NONE],
    'fuera de tema' => ['¿Cuál es la capital de Francia?', 'No debería llamarse', RagService::OUT_OF_SCOPE, RagService::ORIGIN_NONE],
    'pregunta vacía' => ['   ', 'No debería llamarse', RagService::OUT_OF_SCOPE, RagService::ORIGIN_NONE],
]);

test('el texto del disclaimer sale de config', function () {
    disclaimerFake();
    config(['ai.messages.disclaimer' => 'Advertencia de prueba']);

    expect(app(RagService::class)->query('grabar madera de pino con diodo')['disclaimer'])->toBe('Advertencia de prueba');
});

test('si el texto de config falta o está vacío se usa el respaldo mínimo', function (?string $configured) {
    disclaimerFake();
    config(['ai.messages.disclaimer' => $configured]);

    foreach (['grabar madera de pino con diodo', '¿Cuál es la capital de Francia?'] as $question) {
        expect(app(RagService::class)->query($question)['disclaimer'])
            ->toBe(RagService::FALLBACK_DISCLAIMER)
            ->not->toBeEmpty();
    }
})->with([
    'vacío' => [''],
    'null' => [null],
]);

test('el disclaimer no se envía al modelo', function (string $question) {
    $fake = disclaimerFake();
    $disclaimer = (string) config('ai.messages.disclaimer');

    app(RagService::class)->query($question);

    expect($fake->chatCalls)->not->toBeEmpty();

    foreach ($fake->chatCalls as $call) {
        expect($call['system'])->not->toContain($disclaimer);

        foreach ($call['messages'] as $message) {
            expect($message['content'])->not->toContain($disclaimer);
        }
    }
})->with([
    'community' => ['grabar madera de pino con diodo'],
    'partial' => ['grabar madera'],
]);

test('el disclaimer no promete resultados', function (string $text) {
    // "no garantiza" o "ni garantiza" ("No es una configuración certificada ni garantiza…").
    expect($text)
        ->toContain('orientativa')
        ->toMatch('/\b(no|ni) garantiza\b/iu');
})->with([
    'texto de config' => fn () => (string) config('ai.messages.disclaimer'),
    'respaldo mínimo' => [RagService::FALLBACK_DISCLAIMER],
]);
