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
function originQuery(string $question, string|Throwable|Closure $chatResponse): array
{
    $fake = $chatResponse instanceof Closure ? new class($chatResponse) extends FakeAiProvider
    {
        public function __construct(private Closure $reply)
        {
            parent::__construct(name: 'falso');
        }

        public function chat(string $system, array $messages): string
        {
            return ($this->reply)($messages[0]['content']);
        }
    } : new FakeAiProvider(name: 'falso', chatResponse: $chatResponse);
    app(AiManager::class)->extend('falso', fn (array $config) => $fake);
    config(['ai.provider' => 'falso']);

    return app(RagService::class)->query($question);
}

function originFact(): Closure
{
    return function (string $content): string {
        $block = explode("\n\n", $content, 2)[0];
        preg_match('/^Resultado: ([^\r\n]+)/m', $block, $result);

        return json_encode([['community', 'E1', 'result', null, 'text', $result[1] ?? '', null]], JSON_THROW_ON_ERROR);
    };
}

test('respuesta del modelo con fuentes: community_context, cited según las citas y url relativa', function () {
    $response = originQuery('grabado con CO2', originFact());

    expect($response['origin'])->toBe(RagService::ORIGIN_COMMUNITY_CONTEXT)
        ->and(count($response['sources']))->toBeGreaterThanOrEqual(2)
        ->and($response['sources'][0]['cited'])->toBeTrue()
        ->and($response['sources'][1]['cited'])->toBeFalse();

    foreach ($response['sources'] as $index => $source) {
        expect($source['ref'])->toBe('E'.($index + 1))
            ->and($source['url'])->toBe('/experiences/'.$source['experience_id']);
    }
});

test('con la validación opcional apagada una ref inexistente invalida toda la respuesta comunitaria', function () {
    config(['ai.validation.enabled' => false]);

    $reply = json_encode([
        ['community', 'E2', 'work_type', null, 'text', 'Grabado', null],
        ['community', 'E9', 'work_type', null, 'text', 'Grabado', null],
    ], JSON_THROW_ON_ERROR);
    $response = originQuery('grabado con CO2', $reply);

    expect($response['origin'])->toBe(RagService::ORIGIN_SOURCES_ONLY)
        ->and($response['answer'])->toBeNull()
        ->and(array_column($response['sources'], 'cited'))->each->toBeFalse();
});

test('cited exige la ref exacta: [E01] o E1 sin corchetes no cuentan', function () {
    $response = originQuery('grabado con CO2', '[["community","E01","result",null,"text","Resultado sintético",null]]');

    expect($response['origin'])->toBe(RagService::ORIGIN_SOURCES_ONLY)
        ->and(array_column($response['sources'], 'cited'))->each->toBeFalse();
});

test('proveedor caído: sources_only, degradada, sin citas y con url', function () {
    $response = originQuery('grabado con CO2', AiProviderException::connection('Caído'));

    expect($response['origin'])->toBe(RagService::ORIGIN_SOURCES_ONLY)
        ->and($response['status'])->toBe(EvidenceStatus::PARTIAL)
        ->and($response['notice'])->toContain(config('ai.messages.community_without_ai'), 'Respaldo parcial')
        ->and($response['backed_by_community'])->toBeTrue()
        ->and($response['degraded'])->toBeTrue()
        ->and($response['answer'])->toBeNull()
        ->and($response['sources'])->not->toBeEmpty();

    foreach ($response['sources'] as $index => $source) {
        expect($source['cited'])->toBeFalse()
            ->and($source['ref'])->toBe('E'.($index + 1))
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
    $response = originQuery('grabar madera de pino con diodo', originFact());
    $source = $response['sources'][0];

    $this->actingAs(User::factory()->create())
        ->getJson($source['url'])
        ->assertOk()
        ->assertJsonPath('experience.id', $source['experience_id'])
        ->assertJsonPath('revision.id', $source['revision_id']);
});
