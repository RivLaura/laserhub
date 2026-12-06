<?php

use App\Services\Ai\AiManager;
use App\Services\Ai\EvidenceStatus;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\RagService;
use App\Services\Ai\ResponseLabels;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeAiProvider;

/*
 * Tratamiento diferenciado de respuestas (SCRUM-169, RF20 y RNF09): los rótulos los pone
 * Laravel según el origen y el estado. Invariante: orientation_label !== null si y solo si
 * answer !== null.
 */

function responseLabel(?string $key): ?string
{
    return $key === null ? null : config("ai.messages.labels.{$key}");
}

test('ResponseLabels elige los rótulos según origin y status', function (string $origin, string $status, ?string $orientation, ?string $sources) {
    expect(app(ResponseLabels::class)->for($origin, $status))->toBe([
        'orientation_label' => responseLabel($orientation),
        'sources_label' => responseLabel($sources),
    ]);
})->with([
    'community_context + community' => [RagService::ORIGIN_COMMUNITY_CONTEXT, EvidenceStatus::COMMUNITY, 'community_answer', 'backing_sources'],
    'community_context + partial' => [RagService::ORIGIN_COMMUNITY_CONTEXT, EvidenceStatus::PARTIAL, 'partial_answer', 'backing_sources'],
    'sources_only + community' => [RagService::ORIGIN_SOURCES_ONLY, EvidenceStatus::COMMUNITY, null, 'matching_sources'],
    'sources_only + partial' => [RagService::ORIGIN_SOURCES_ONLY, EvidenceStatus::PARTIAL, null, 'matching_sources'],
    'none + insufficient' => [RagService::ORIGIN_NONE, EvidenceStatus::INSUFFICIENT, null, null],
    'none + out_of_scope' => [RagService::ORIGIN_NONE, RagService::OUT_OF_SCOPE, null, null],
    'ai_orientation + insufficient' => [RagService::ORIGIN_AI_ORIENTATION, EvidenceStatus::INSUFFICIENT, 'orientation_answer', null],
    'origin desconocido' => ['origen_inventado', EvidenceStatus::INSUFFICIENT, null, null],
]);

test('todos los rótulos están definidos en config', function () {
    foreach (['community_answer', 'partial_answer', 'backing_sources', 'matching_sources', 'orientation_answer'] as $key) {
        expect(config("ai.messages.labels.{$key}"))->toBeString()->not->toBeEmpty();
    }
});

test('los textos salen de config', function () {
    config(['ai.messages.labels.community_answer' => 'Rótulo de prueba']);

    expect(app(ResponseLabels::class)->for(RagService::ORIGIN_COMMUNITY_CONTEXT, EvidenceStatus::COMMUNITY)['orientation_label'])
        ->toBe('Rótulo de prueba');
});

describe('integración con RagService', function () {
    beforeEach(function () {
        Http::preventStrayRequests();
        Storage::fake('experience_photos');
        $this->seed(AiExperienceSeeder::class);
        config(['ai.fallback_provider' => null, 'ai.provider_cooldown_seconds' => 0]);
    });

    test('cada tipo de respuesta lleva sus rótulos y se cumple el invariante', function (string $question, string|Throwable|null $chat, string $status, string $origin, ?string $orientation, ?string $sources) {
        $fake = new FakeAiProvider(name: 'falso', chatResponse: $chat ?? json_encode([['community', 'E1', 'result', null, 'text', 'Excelente detalle en tonos medios. Las zonas oscuras se carbonizan ligeramente y dan contraste. Los blancos puros quedan sin marcar.', null]], JSON_THROW_ON_ERROR));
        app(AiManager::class)->extend('falso', fn (array $config) => $fake);
        config(['ai.provider' => 'falso']);

        $response = app(RagService::class)->query($question);

        expect($response['status'])->toBe($status)
            ->and($response['origin'])->toBe($origin)
            ->and($response['orientation_label'])->toBe(responseLabel($orientation))
            ->and($response['sources_label'])->toBe(responseLabel($sources))
            ->and($response['orientation_label'] !== null)->toBe($response['answer'] !== null)
            ->and($response['sources_label'] !== null)->toBe($response['sources'] !== []);
    })->with([
        'pino con diodo' => ['grabar madera de pino con diodo', null, EvidenceStatus::COMMUNITY, RagService::ORIGIN_COMMUNITY_CONTEXT, 'community_answer', 'backing_sources'],
        'madera genérica' => ['grabar madera', null, EvidenceStatus::PARTIAL, RagService::ORIGIN_COMMUNITY_CONTEXT, 'partial_answer', 'backing_sources'],
        'proveedor caído' => ['grabar madera de pino con diodo', AiProviderException::connection('Caído'), EvidenceStatus::COMMUNITY, RagService::ORIGIN_SOURCES_ONLY, null, 'matching_sources'],
        'corcho' => ['grabar corcho', 'No debería llamarse', EvidenceStatus::INSUFFICIENT, RagService::ORIGIN_NONE, null, null],
        'fuera de tema' => ['¿Cuál es la capital de Francia?', 'No debería llamarse', RagService::OUT_OF_SCOPE, RagService::ORIGIN_NONE, null, null],
    ]);
});
