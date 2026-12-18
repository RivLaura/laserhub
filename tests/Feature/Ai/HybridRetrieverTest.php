<?php

use App\Models\Experience;
use App\Models\ExperienceEmbedding;
use App\Services\Ai\AiManager;
use App\Services\Ai\EvidenceStatus;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\Knowledge\RevisionTechnicalText;
use App\Services\Ai\RagService;
use App\Services\Ai\Retrieval\HybridRetriever;
use App\Services\Ai\Retrieval\StructuredRetriever;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeAiProvider;

/*
 * Recuperación híbrida (SCRUM-203): apagada es exactamente StructuredRetriever; encendida
 * suma los resultados del índice que superan el umbral del proveedor que vectorizó, sin
 * duplicados y dentro del límite. Sin índice o si falla la vectorización, cae a la
 * estructurada sin lanzar. El proveedor falso devuelve siempre el mismo vector de consulta,
 * así que la similitud la fija el vector guardado de cada experiencia.
 */

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);
    config([
        'ai.provider' => 'uno',
        'ai.fallback_provider' => null,
        'ai.provider_cooldown_seconds' => 0,
    ]);
});

function hybridFake(string $name, string $model = 'modelo-uno', float $threshold = 0.6, ?Throwable $failure = null): FakeAiProvider
{
    $fake = new FakeAiProvider(name: $name, embedding: [1.0, 0.0, 0.0], embeddingModel: $model, threshold: $threshold, embedFailure: $failure);
    app(AiManager::class)->extend($name, fn (array $config) => $fake);

    return $fake;
}

function hybridExperience(string $titleStart): Experience
{
    return Experience::query()
        ->whereHas('revisions', fn ($query) => $query->where('title', 'like', $titleStart.'%'))
        ->firstOrFail();
}

/**
 * Guarda el embedding de la revisión vigente con la similitud pedida respecto de la
 * consulta [1, 0, 0].
 */
function hybridIndex(string $titleStart, float $similarity, string $provider = 'uno', string $model = 'modelo-uno'): int
{
    $experience = hybridExperience($titleStart);
    $vector = [$similarity, sqrt(max(0.0, 1 - $similarity ** 2)), 0.0];

    $revision = $experience->latestRevision()->with(RevisionTechnicalText::eagerLoads())->firstOrFail();
    $document = app(AiManager::class)->prepareEmbeddingDocument(
        app(RevisionTechnicalText::class)->technical($revision),
        $revision->title,
    );
    expect($document)->not->toBeNull();

    ExperienceEmbedding::query()->create([
        'experience_revision_id' => $revision->id,
        'provider' => $provider,
        'model' => $model,
        'dimensions' => 3,
        'vector' => $vector,
        'content_hash' => $document['hash'],
    ]);

    return (int) $experience->id;
}

function hybrid(): HybridRetriever
{
    return app(HybridRetriever::class);
}

/** @return list<string> */
function hybridTitles(array $results): array
{
    return array_map(fn (array $result): string => (string) $result['revision']->title, $results);
}

/** @return list<array{id: int, revision: int, score: float, matched: array<string, list<string>>, keys: list<string>}> */
function hybridComparable(array $results): array
{
    return array_map(fn (array $result): array => [
        'id' => (int) $result['experience']->id,
        'revision' => (int) $result['revision']->id,
        'score' => $result['score'],
        'matched' => $result['matched'],
        'keys' => array_keys($result),
    ], $results);
}

test('apagada, devuelve exactamente lo de StructuredRetriever y no vectoriza', function (string $question) {
    $fake = hybridFake('uno');
    hybridIndex('Grabado profundo en cuero', 0.99);

    expect(config('ai.retrieval.vector.enabled'))->toBeFalse()
        ->and(hybridComparable(hybrid()->retrieve($question)))
        ->toBe(hybridComparable(app(StructuredRetriever::class)->retrieve($question)))
        ->and(hybridComparable(hybrid()->retrieve($question, 2)))
        ->toBe(hybridComparable(app(StructuredRetriever::class)->retrieve($question, 2)))
        ->and($fake->embedCalls)->toBe([]);
})->with([
    'grabar madera de pino con diodo',
    'cortar con CO2',
    'grabar corcho',
    '¿qué es LightBurn?',
]);

test('apagada, EvidenceStatus da el mismo resultado que con la recuperación estructurada', function () {
    hybridFake('uno');
    hybridIndex('Grabado profundo en cuero', 0.99);

    $assessment = app(EvidenceStatus::class)->assess('parámetros para grabar con diodo');

    expect(hybridComparable($assessment['results']))
        ->toBe(hybridComparable(app(StructuredRetriever::class)->retrieve('parámetros para grabar con diodo')))
        ->and($assessment['classification']['status'])->toBe(EvidenceStatus::PARTIAL);
});

test('encendida, agrega el resultado vectorial sobre el umbral y descarta los de abajo', function () {
    config(['ai.retrieval.vector.enabled' => true]);
    $fake = hybridFake('uno', threshold: 0.6);
    $leather = hybridIndex('Grabado profundo en cuero', 0.9);
    hybridIndex('Grabado en pizarra', 0.5);

    $results = hybrid()->retrieve('grabar madera de pino con diodo');
    $vector = array_values(array_filter($results, fn (array $r): bool => $r['origin'] === HybridRetriever::ORIGIN_VECTOR));

    expect(hybridTitles($results))->toBe([
        'Grabado fotográfico en madera de pino 3 mm - Retrato familiar',
        'Grabado profundo en cuero vegetal curtido - Cartera personalizada',
    ])
        ->and($results[0]['origin'])->toBe(HybridRetriever::ORIGIN_STRUCTURED)
        ->and($results[0]['similarity'])->toBeNull()
        ->and($vector)->toHaveCount(1)
        ->and($vector[0]['experience']->id)->toBe($leather)
        ->and($vector[0]['similarity'])->toEqualWithDelta(0.9, 0.0001)
        ->and($vector[0]['score'])->toEqualWithDelta(0.9 * StructuredRetriever::MATERIAL_SCORE, 0.0001)
        ->and($vector[0]['matched'])->toBe(['materials' => [], 'work_types' => ['Grabado'], 'technologies' => [], 'keywords' => []])
        ->and($fake->embedCalls)->toHaveCount(1)
        ->and($fake->embedCalls[0]['type'])->toBe('query');
});

test('un resultado vectorial nunca supera a uno estructurado con material', function () {
    config(['ai.retrieval.vector.enabled' => true]);
    hybridFake('uno', threshold: 0.1);
    hybridIndex('Grabado profundo en cuero', 1.0);

    // El pino suma solo material (3) y una palabra clave; el cuero, similitud 1.
    $results = hybrid()->retrieve('madera');

    expect(hybridTitles($results)[0])->toStartWith('Grabado fotográfico en madera de pino')
        ->and($results[1]['origin'])->toBe(HybridRetriever::ORIGIN_VECTOR)
        ->and($results[1]['score'])->toBeLessThanOrEqual(StructuredRetriever::MATERIAL_SCORE)
        ->and($results[0]['score'])->toBeGreaterThanOrEqual(StructuredRetriever::MATERIAL_SCORE);
});

test('no duplica una experiencia que trae también la estructurada', function () {
    config(['ai.retrieval.vector.enabled' => true]);
    hybridFake('uno');
    $pine = hybridIndex('Grabado fotográfico en madera de pino', 0.95);

    $results = hybrid()->retrieve('grabar madera de pino con diodo');
    $ids = array_map(fn (array $r): int => (int) $r['experience']->id, $results);

    expect($ids)->toBe([$pine])
        ->and($results[0]['origin'])->toBe(HybridRetriever::ORIGIN_BOTH)
        ->and($results[0]['similarity'])->toEqualWithDelta(0.95, 0.0001)
        ->and($results[0]['score'])->toBe(app(StructuredRetriever::class)->retrieve('grabar madera de pino con diodo')[0]['score']);
});

test('respeta el límite total y el de la parte vectorial', function () {
    config(['ai.retrieval.vector.enabled' => true]);
    hybridFake('uno', threshold: 0.5);
    hybridIndex('Grabado profundo en cuero', 0.9);
    hybridIndex('Grabado en pizarra', 0.8);
    hybridIndex('Corte de MDF', 0.7);

    expect(hybrid()->retrieve('grabar madera de pino con diodo', 2))->toHaveCount(2);

    config(['ai.retrieval.max_results' => 3]);
    expect(hybrid()->retrieve('grabar madera de pino con diodo'))->toHaveCount(3);

    config(['ai.retrieval.max_results' => 10, 'ai.retrieval.vector.max_results' => 1]);
    $vector = array_filter(hybrid()->retrieve('grabar madera de pino con diodo'), fn (array $r): bool => $r['origin'] === HybridRetriever::ORIGIN_VECTOR);

    expect(hybridTitles(array_values($vector)))->toBe(['Grabado profundo en cuero vegetal curtido - Cartera personalizada']);
});

test('sin índice, cae a la estructurada sin vectorizar y registra un warning sin la consulta', function () {
    config(['ai.retrieval.vector.enabled' => true]);
    $fake = hybridFake('uno');
    $logs = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logs) {
        $logs[] = $event;
    });

    $question = 'grabar madera de pino con diodo para un regalo';
    $results = hybrid()->retrieve($question);

    expect(array_map(fn (array $r): int => (int) $r['experience']->id, $results))
        ->toBe(array_map(fn (array $r): int => (int) $r['experience']->id, app(StructuredRetriever::class)->retrieve($question)))
        ->and(array_column($results, 'origin'))->each->toBe(HybridRetriever::ORIGIN_STRUCTURED)
        ->and($fake->embedCalls)->toBe([]);

    $warnings = array_values(array_filter($logs, fn (MessageLogged $log): bool => $log->level === 'warning'));

    expect($warnings)->not->toBeEmpty();

    foreach ($warnings as $warning) {
        expect($warning->message.json_encode($warning->context))->not->toContain('regalo');
    }
});

test('si embedQuery falla, cae a la estructurada sin lanzar y registra el motivo sin la consulta', function () {
    config(['ai.retrieval.vector.enabled' => true]);
    hybridFake('uno', failure: AiProviderException::timeout('Uno'));
    hybridIndex('Grabado profundo en cuero', 0.9);
    $logs = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logs) {
        $logs[] = $event;
    });

    $question = 'grabar madera de pino con diodo para un regalo';
    $results = hybrid()->retrieve($question);

    expect(hybridTitles($results))->toBe(hybridTitles(app(StructuredRetriever::class)->retrieve($question)));

    $warnings = array_values(array_filter($logs, fn (MessageLogged $log): bool => $log->message === 'No se pudo vectorizar la consulta: se usa solo la recuperación estructurada'));

    expect($warnings)->toHaveCount(1)
        ->and($warnings[0]->context)->toBe(['providers' => ['uno'], 'reason' => AiProviderException::TIMEOUT]);

    foreach ($logs as $log) {
        expect($log->message.json_encode($log->context))->not->toContain('regalo');
    }
});

test('si falla cualquier otra cosa de la parte vectorial, tampoco lanza', function () {
    config(['ai.retrieval.vector.enabled' => true]);
    hybridFake('uno', failure: new RuntimeException('falla inesperada'));
    hybridIndex('Grabado profundo en cuero', 0.9);

    expect(hybridTitles(hybrid()->retrieve('grabar madera de pino con diodo')))
        ->toBe(['Grabado fotográfico en madera de pino 3 mm - Retrato familiar']);
});

test('usa el umbral y el modelo del proveedor que vectorizó', function () {
    config(['ai.retrieval.vector.enabled' => true, 'ai.fallback_provider' => 'dos']);
    // "uno" tiene índice pero falla al vectorizar; "dos" responde, con otro modelo y otro umbral.
    $uno = hybridFake('uno', 'modelo-uno', 0.95, AiProviderException::connection('Uno'));
    $dos = hybridFake('dos', 'modelo-dos', 0.3);
    hybridIndex('Grabado en pizarra', 0.99, 'uno', 'modelo-uno');
    $leather = hybridIndex('Grabado profundo en cuero', 0.4, 'dos', 'modelo-dos');

    $results = hybrid()->retrieve('grabar madera de pino con diodo');
    $vector = array_values(array_filter($results, fn (array $r): bool => $r['origin'] === HybridRetriever::ORIGIN_VECTOR));

    expect(array_map(fn (array $r): int => (int) $r['experience']->id, $vector))->toBe([$leather])
        ->and($vector[0]['similarity'])->toEqualWithDelta(0.4, 0.0001)
        ->and($uno->embedCalls)->toHaveCount(1)
        ->and($dos->embedCalls)->toHaveCount(1);
});

test('solo vectoriza con los proveedores que tienen índice', function () {
    config(['ai.retrieval.vector.enabled' => true, 'ai.fallback_provider' => 'dos']);
    $uno = hybridFake('uno', 'modelo-uno', 0.6);
    $dos = hybridFake('dos', 'modelo-dos', 0.6);
    hybridIndex('Grabado profundo en cuero', 0.9, 'dos', 'modelo-dos');

    $results = hybrid()->retrieve('grabar madera de pino con diodo');

    expect(hybridTitles($results))->toContain('Grabado profundo en cuero vegetal curtido - Cartera personalizada')
        ->and($uno->embedCalls)->toBe([])
        ->and($dos->embedCalls)->toHaveCount(1);
});

test('un índice de otro modelo del mismo proveedor no cuenta', function () {
    config(['ai.retrieval.vector.enabled' => true]);
    $fake = hybridFake('uno', 'modelo-nuevo');
    hybridIndex('Grabado profundo en cuero', 0.9, 'uno', 'modelo-viejo');

    expect(hybridTitles(hybrid()->retrieve('grabar madera de pino con diodo')))
        ->toBe(['Grabado fotográfico en madera de pino 3 mm - Retrato familiar'])
        ->and($fake->embedCalls)->toBe([]);
});

test('un resultado vectorial de otro material no se convierte en evidencia', function () {
    config(['ai.retrieval.vector.enabled' => true]);
    hybridFake('uno', threshold: 0.5);
    hybridIndex('Grabado profundo en cuero', 0.95);

    $assessment = app(EvidenceStatus::class)->assess('grabar madera de pino con diodo');
    $related = array_map(fn (array $r): string => (string) $r['revision']->title, $assessment['evaluation']['related']);

    expect(hybridTitles($assessment['evaluation']['hits']))->toBe(['Grabado fotográfico en madera de pino 3 mm - Retrato familiar'])
        ->and($related)->toBe(['Grabado profundo en cuero vegetal curtido - Cartera personalizada'])
        ->and($assessment['evaluation']['related'][0]['relevance_reason'])->toBe('otro material: Cuero')
        ->and($assessment['classification']['status'])->toBe(EvidenceStatus::COMMUNITY);
});

test('sin material, un resultado vectorial de otra tecnología y otro trabajo queda como relacionado', function () {
    config(['ai.retrieval.vector.enabled' => true]);
    hybridFake('uno', threshold: 0.5);
    hybridIndex('Marcado láser en acero inoxidable', 0.95);

    $assessment = app(EvidenceStatus::class)->assess('parámetros para grabar con diodo');
    $steel = array_values(array_filter(
        $assessment['evaluation']['related'],
        fn (array $r): bool => str_starts_with((string) $r['revision']->title, 'Marcado láser en acero inoxidable'),
    ));

    expect(hybridTitles($assessment['evaluation']['hits']))->not->toContain('Marcado láser en acero inoxidable 304 - Códigos QR industriales')
        ->and($steel)->toHaveCount(1)
        ->and($steel[0]['origin'])->toBe(HybridRetriever::ORIGIN_VECTOR)
        ->and($assessment['classification']['status'])->toBe(EvidenceStatus::PARTIAL);
});

test('encendida, un embedding sobrante de una no publicable no llega a los resultados ni al contexto', function () {
    config(['ai.retrieval.vector.enabled' => true]);
    $fake = new FakeAiProvider(name: 'uno', chatResponse: 'Respuesta sin cifras [E1]', embedding: [1.0, 0.0, 0.0], embeddingModel: 'modelo-uno', threshold: 0.1);
    app(AiManager::class)->extend('uno', fn (array $config) => $fake);

    $excluded = [];

    foreach (['Corte de papel kraft', 'Corte de acrílico 5 mm', 'Grabado en goma EVA', 'Grabado en madera de haya', 'Corte de acrílico espejado'] as $titleStart) {
        $experience = Experience::withTrashed()
            ->whereHas('revisions', fn ($query) => $query->where('title', 'like', $titleStart.'%'))
            ->firstOrFail();
        $excluded[(int) $experience->id] = $titleStart;

        foreach ($experience->revisions()->pluck('id') as $revisionId) {
            ExperienceEmbedding::query()->create([
                'experience_revision_id' => $revisionId,
                'provider' => 'uno',
                'model' => 'modelo-uno',
                'dimensions' => 3,
                'vector' => [1.0, 0.0, 0.0],
                'content_hash' => str_repeat('0', 64),
            ]);
        }
    }

    // Una publicable en el índice, para que la parte vectorial efectivamente busque.
    hybridIndex('Grabado profundo en cuero', 0.9);

    $results = hybrid()->retrieve('grabar madera de pino con diodo');
    $ids = array_map(fn (array $r): int => (int) $r['experience']->id, $results);

    expect($fake->embedCalls)->toHaveCount(1)
        ->and(hybridTitles($results))->toContain('Grabado profundo en cuero vegetal curtido - Cartera personalizada')
        ->and(array_intersect($ids, array_keys($excluded)))->toBe([]);

    $response = app(RagService::class)->query('grabar madera de pino con diodo');
    $context = json_encode($fake->chatCalls, JSON_UNESCAPED_UNICODE);

    expect($response['sources'])->not->toBeEmpty();

    foreach ($excluded as $titleStart) {
        expect($context)->not->toContain($titleStart);
    }
});

test('la similitud no llega a la respuesta del asistente', function () {
    config(['ai.retrieval.vector.enabled' => true]);
    hybridFake('uno', threshold: 0.5);
    hybridIndex('Grabado fotográfico en madera de pino', 0.95);

    $response = app(RagService::class)->query('grabar madera de pino con diodo');

    expect($response['sources'])->not->toBeEmpty()
        ->and($response)->not->toHaveKey('similarity');

    foreach ($response['sources'] as $source) {
        expect($source)->not->toHaveKey('similarity')
            ->and($source)->not->toHaveKey('origin');
    }
});
