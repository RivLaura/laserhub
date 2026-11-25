<?php

use App\Models\User;
use App\Services\Ai\AiManager;
use App\Services\Ai\EvidenceStatus;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\RagService;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeAiProvider;

/*
 * Origen de la respuesta (SCRUM-168, RF20): origin, cited y url de cada fuente.
 * "grabado con CO2" recupera más de una experiencia con los datos demo.
 */

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);
    config(['ai.fallback_provider' => null, 'ai.provider_cooldown_seconds' => 0]);
});

/** @return array<string, mixed> */
function originQuery(string $question, string|Throwable $chatResponse): array
{
    $fake = new FakeAiProvider(name: 'falso', chatResponse: $chatResponse);
    app(AiManager::class)->extend('falso', fn (array $config) => $fake);
    config(['ai.provider' => 'falso']);

    return app(RagService::class)->query($question);
}

test('respuesta del modelo con fuentes: community_context, cited según las citas y url relativa', function () {
    $response = originQuery('grabado con CO2', 'Usá estos valores [E1] según la experiencia.');

    expect($response['origin'])->toBe(RagService::ORIGIN_COMMUNITY_CONTEXT)
        ->and(count($response['sources']))->toBeGreaterThanOrEqual(2)
        ->and($response['sources'][0]['cited'])->toBeTrue()
        ->and($response['sources'][1]['cited'])->toBeFalse();

    foreach ($response['sources'] as $index => $source) {
        expect($source['ref'])->toBe('E'.($index + 1))
            ->and($source['url'])->toBe('/experiences/'.$source['experience_id']);
    }
});

test('con la validación apagada, las citas a refs inexistentes se ignoran al calcular cited', function () {
    // Prueba markCited() en sí: con la validación activa (SCRUM-199), [E9] hace descartar
    // la respuesta antes de llegar acá (lo cubre ValueValidationTest).
    config(['ai.validation.enabled' => false]);

    $response = originQuery('grabado con CO2', 'Según [E2], y también [E9].');

    expect($response['origin'])->toBe(RagService::ORIGIN_COMMUNITY_CONTEXT)
        ->and(array_column($response['sources'], 'cited'))
        ->toBe(array_map(fn (int $index): bool => $index === 1, array_keys($response['sources'])));
});

test('cited exige la ref exacta: [E01] o E1 sin corchetes no cuentan', function () {
    $response = originQuery('grabado con CO2', 'Ver [E01] y E1, o [ E2 ].');

    expect(array_column($response['sources'], 'cited'))->each->toBeFalse();
});

test('proveedor caído: sources_only, degradada, sin citas y con url', function () {
    $response = originQuery('grabado con CO2', AiProviderException::connection('Caído'));

    expect($response['origin'])->toBe(RagService::ORIGIN_SOURCES_ONLY)
        ->and($response['degraded'])->toBeTrue()
        ->and($response['answer'])->toBeNull()
        ->and($response['sources'])->not->toBeEmpty();

    foreach ($response['sources'] as $source) {
        expect($source['cited'])->toBeFalse()
            ->and($source['url'])->toBe('/experiences/'.$source['experience_id']);
    }
});

test('insufficient y out_of_scope: origin none y sin fuentes', function (string $question, string $status) {
    $response = originQuery($question, 'No debería llamarse [E1]');

    expect($response['status'])->toBe($status)
        ->and($response['origin'])->toBe(RagService::ORIGIN_NONE)
        ->and($response['sources'])->toBe([]);
})->with([
    'insufficient' => ['grabar corcho', EvidenceStatus::INSUFFICIENT],
    'out_of_scope' => ['¿Cuál es la capital de Francia?', RagService::OUT_OF_SCOPE],
]);

test('la url de la fuente abre el detalle de la experiencia citada', function () {
    $response = originQuery('grabar madera de pino con diodo', 'Valores [E1]');
    $source = $response['sources'][0];

    $this->actingAs(User::factory()->create())
        ->getJson($source['url'])
        ->assertOk()
        ->assertJsonPath('experience.id', $source['experience_id'])
        ->assertJsonPath('revision.id', $source['revision_id']);
});
