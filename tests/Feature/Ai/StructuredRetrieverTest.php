<?php

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Services\Ai\Retrieval\StructuredRetriever;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);
});

/** @return list<array{experience: Experience, revision: ExperienceRevision, score: float, matched: array<string, list<string>>}> */
function retrieve(string $question, ?int $limit = null): array
{
    return app(StructuredRetriever::class)->retrieve($question, $limit);
}

/** @return list<string> */
function retrievedTitles(string $question, ?int $limit = null): array
{
    return array_map(fn (array $result) => (string) $result['revision']->title, retrieve($question, $limit));
}

function retrievalExperience(string $titleStart): Experience
{
    return Experience::withTrashed()
        ->whereHas('revisions', fn ($query) => $query->where('title', 'like', $titleStart.'%'))
        ->firstOrFail();
}

test('grabar madera de pino con diodo trae primero el pino con diodo y su revisión vigente', function () {
    $results = retrieve('parámetros para grabar madera de pino con diodo');
    $first = $results[0];
    $expected = retrievalExperience('Grabado fotográfico en madera de pino');

    expect($first['experience']->id)->toBe($expected->id)
        ->and($first['revision']->id)->toBe($expected->latestRevision?->id)
        ->and($first['matched']['materials'])->toBe(['Madera'])
        ->and($first['matched']['technologies'])->toBe(['Diodo'])
        ->and($first['matched']['work_types'])->toBe(['Grabado'])
        ->and($first['score'])->toBe(3.0 + 1.0 + 2.0 + 2.0 + 1.5);
});

test('marcar acero inoxidable con láser de fibra trae primero el acero inoxidable', function () {
    $results = retrieve('marcar acero inoxidable con láser de fibra');

    expect($results[0]['revision']->title)->toStartWith('Marcado láser en acero inoxidable')
        ->and($results[0]['matched']['technologies'])->toBe(['Fibra']);
});

test('vidrio con UV trae el borosilicato UV antes que el vidrio CO2', function () {
    expect(retrievedTitles('vidrio con UV'))->toBe([
        'Marcado UV en vidrio borosilicato - Frascos de laboratorio',
        'Grabado en vidrio (vaso cervecero) - Efecto esmerilado',
    ]);
});

test('si la consulta nombra un material solo trae ese material', function () {
    $results = retrieve('cortar acrílico');

    expect($results)->not->toBeEmpty();

    foreach ($results as $result) {
        expect($result['revision']->material?->name)->toBe('Acrílico');
    }
});

test('no trae nada para materiales sin aprobadas', function (string $question) {
    expect(retrieve($question))->toBe([]);
})->with(['grabar corcho', 'grabar tela', 'goma eva']);

test('la aprobada y luego modificada nunca aparece', function () {
    $haya = retrievalExperience('Grabado en madera de haya')->id;

    foreach (['madera de haya', 'grabar madera', 'posavasos personalizados de haya'] as $question) {
        expect(array_map(fn (array $r) => $r['experience']->id, retrieve($question, 50)))->not->toContain($haya);
    }
});

test('la eliminada nunca aparece', function () {
    $deleted = retrievalExperience('Corte de acrílico espejado')->id;

    foreach (['acrílico espejado', 'cortar acrílico', 'espejos decorativos'] as $question) {
        expect(array_map(fn (array $r) => $r['experience']->id, retrieve($question, 50)))->not->toContain($deleted);
    }
});

test('la cerámica devuelve la revisión versión 2', function () {
    $results = retrieve('grabar cerámica');

    expect($results)->toHaveCount(1)
        ->and($results[0]['revision']->version_number)->toBe(2)
        ->and($results[0]['revision']->id)->toBe(retrievalExperience('Grabado en cerámica')->latestRevision?->id);
});

test('una consulta sin términos del dominio no trae nada', function () {
    expect(retrieve('hola, ¿cómo estás?'))->toBe([]);
});

test('respeta max_results y el orden es determinista', function () {
    config(['ai.retrieval.max_results' => 3]);

    $results = retrieve('grabado');
    $scores = array_map(fn (array $r) => $r['score'], $results);

    expect($results)->toHaveCount(3)
        ->and(retrieve('grabado', 2))->toHaveCount(2)
        ->and(retrieve('grabado', 0))->toBe([])
        ->and(retrievedTitles('grabado'))->toBe(retrievedTitles('grabado'));

    // Puntaje descendente y, ante empate, experience_id ascendente.
    $all = retrieve('grabado', 50);
    for ($i = 1; $i < count($all); $i++) {
        $previous = $all[$i - 1];
        $current = $all[$i];

        expect($previous['score'] > $current['score']
            || ($previous['score'] === $current['score'] && $previous['experience']->id < $current['experience']->id))->toBeTrue();
    }

    expect($scores)->toBe(array_slice(array_map(fn (array $r) => $r['score'], $all), 0, 3));
});

test('uva no se detecta como UV', function () {
    $retriever = app(StructuredRetriever::class);

    expect($retriever->detectTechnologies($retriever->fold('grabar uvas en una tabla')))->toBe([])
        ->and($retriever->detectTechnologies($retriever->fold('marcado UV')))->toBe(['UV']);

    foreach (retrieve('grabar uva', 50) as $result) {
        expect($result['matched']['technologies'])->toBe([]);
    }
});

test('encuentra igual con tildes y mayúsculas', function () {
    expect(retrievedTitles('CERÁMICA'))->toBe(retrievedTitles('ceramica'))
        ->and(retrievedTitles('CERÁMICA'))->toHaveCount(1);
});

test('corte y grabado coincide cuando aparecen las dos raíces', function () {
    $retriever = app(StructuredRetriever::class);

    expect($retriever->detectWorkTypes('cortar y grabar carton'))->toBe(['Grabado', 'Corte', 'Corte y grabado'])
        ->and(retrieve('cortar y grabar cartón')[0]['matched']['work_types'])->toBe(['Corte y grabado']);
});

test('los candidatos se cargan en pocas consultas, sin N+1', function () {
    DB::flushQueryLog();
    DB::enableQueryLog();

    $results = retrieve('grabado', 50);

    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    // Una consulta de candidatos más una por relación precargada, sin importar cuántos resultados haya.
    expect(count($results))->toBeGreaterThan(5)
        ->and($queries)->toBe(count(retrievalEagerLoadQueries()));
});

/** Consulta de candidatos + latestRevision + cada relación precargada (incluidas las anidadas) + moderaciones. */
function retrievalEagerLoadQueries(): array
{
    return ['experiences', 'latestRevision', 'material', 'workType', 'laserTechnology', 'machine', 'machine.laserTechnology',
        'software', 'technicalParameters', 'hatchConfigurations', 'hatchConfigurations.hatchParameters', 'moderations'];
}

test('marca o marcas de máquina no se detectan como Marcado', function () {
    $retriever = app(StructuredRetriever::class);

    expect($retriever->detectWorkTypes($retriever->fold('¿Qué marca de láser me conviene?')))->toBe([])
        ->and($retriever->detectWorkTypes($retriever->fold('comparé varias marcas')))->toBe([])
        ->and($retriever->detectWorkTypes($retriever->fold('marcar una placa de la marca xTool')))->toBe(['Marcado'])
        ->and($retriever->detectWorkTypes($retriever->fold('marcado de acero')))->toBe(['Marcado']);
});

test('corte y grabado coincide con Corte y con Grabado', function () {
    $retriever = app(StructuredRetriever::class);

    expect($retriever->workTypeMatches('Corte y grabado', ['Grabado']))->toBeTrue()
        ->and($retriever->workTypeMatches('Corte y grabado', ['Corte']))->toBeTrue()
        ->and($retriever->workTypeMatches('Corte y grabado', ['Marcado']))->toBeFalse()
        ->and($retriever->workTypeMatches('Grabado', ['Corte']))->toBeFalse()
        ->and($retriever->workTypeMatches(null, ['Corte']))->toBeFalse();
});
