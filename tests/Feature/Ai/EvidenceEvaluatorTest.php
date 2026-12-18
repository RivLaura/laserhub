<?php

use App\Services\Ai\EvidenceEvaluator;
use App\Services\Ai\Retrieval\StructuredRetriever;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);
});

/** @return array<string, mixed> */
function evaluateQuestion(string $question): array
{
    return app(EvidenceEvaluator::class)->evaluate($question, app(StructuredRetriever::class)->retrieve($question));
}

/**
 * @param  list<array<string, mixed>>  $results
 * @return list<string>
 */
function evidenceTitles(array $results): array
{
    return array_map(fn (array $result) => (string) $result['revision']->title, $results);
}

const PINE = 'Grabado fotográfico en madera de pino 3 mm - Retrato familiar';
const STEEL = 'Marcado láser en acero inoxidable 304 - Códigos QR industriales';

test('pino con diodo: hit exacto', function () {
    $evaluation = evaluateQuestion('grabar madera de pino con diodo');

    expect(evidenceTitles($evaluation['hits']))->toBe([PINE])
        ->and($evaluation['hits'][0]['relevance'])->toBe(EvidenceEvaluator::EXACT)
        ->and($evaluation['hits'][0]['relevance_reason'])->toBe('mismo material, misma tecnología, mismo tipo de trabajo')
        ->and($evaluation['material_scope'])->toBe('exact')
        ->and($evaluation['materials_requested'])->toBe(['Madera'])
        ->and($evaluation['materials_found'])->toBe(['Madera'])
        ->and($evaluation['technology_matched'])->toBeTrue()
        ->and($evaluation['work_matched'])->toBeTrue()
        ->and($evaluation['joint_match'])->toBeTrue()
        ->and($evaluation['uncovered_material_terms'])->toBe([]);
});

test('una variante incompatible sigue siendo indirecta aunque el texto mencione la solicitada', function () {
    $results = app(StructuredRetriever::class)->retrieve('grabar pino con diodo');
    $results[0]['revision']->description = 'En otra prueba se usó roble.';

    $evaluation = app(EvidenceEvaluator::class)->evaluate('grabar roble con diodo', $results);

    expect($evaluation['hits'])->toBe([])
        ->and($evaluation['related'][0]['relevance'])->toBe(EvidenceEvaluator::INDIRECT)
        ->and($evaluation['related'][0]['matched_material_terms'])->toBe([])
        ->and($evaluation['uncovered_material_terms'])->toBe(['Madera' => ['roble']]);
});

test('roble: el pino no es evidencia, queda como relacionada', function () {
    $evaluation = evaluateQuestion('grabar madera de roble');

    expect($evaluation['hits'])->toBe([])
        ->and(evidenceTitles($evaluation['related']))->toBe([PINE])
        ->and($evaluation['related'][0]['relevance'])->toBe(EvidenceEvaluator::INDIRECT)
        ->and($evaluation['related'][0]['relevance_reason'])->toBe('otro material específico: se pidió roble y la experiencia es de Pino')
        ->and($evaluation['material_scope'])->toBe('exact');
});

test('madera genérica: el pino es evidencia parcial con scope generic', function () {
    $evaluation = evaluateQuestion('grabar madera');

    expect(evidenceTitles($evaluation['hits']))->toBe([PINE])
        ->and($evaluation['hits'][0]['relevance'])->toBe(EvidenceEvaluator::PARTIAL)
        ->and($evaluation['hits'][0]['relevance_reason'])->toBe('material genérico: la experiencia es de Pino')
        ->and($evaluation['material_scope'])->toBe('generic');
});

test('pino con CO2: otra tecnología, sigue siendo hit parcial', function () {
    $evaluation = evaluateQuestion('grabar pino con CO2');

    expect(evidenceTitles($evaluation['hits']))->toBe([PINE])
        ->and($evaluation['hits'][0]['relevance'])->toBe(EvidenceEvaluator::PARTIAL)
        ->and($evaluation['hits'][0]['relevance_reason'])->toBe('otra tecnología: Diodo')
        ->and($evaluation['technologies_requested'])->toBe(['CO2'])
        ->and($evaluation['technology_matched'])->toBeFalse()
        ->and($evaluation['work_matched'])->toBeTrue();
});

test('cortar pino: otro tipo de trabajo, hit parcial', function () {
    $evaluation = evaluateQuestion('cortar madera de pino');

    expect(evidenceTitles($evaluation['hits']))->toBe([PINE])
        ->and($evaluation['hits'][0]['relevance'])->toBe(EvidenceEvaluator::PARTIAL)
        ->and($evaluation['hits'][0]['relevance_reason'])->toBe('otro tipo de trabajo: Grabado')
        ->and($evaluation['work_types_requested'])->toBe(['Corte'])
        ->and($evaluation['work_types_found'])->toBe(['Grabado'])
        ->and($evaluation['work_matched'])->toBeFalse();
});

test('marcar acero inoxidable: hit exacto', function () {
    $evaluation = evaluateQuestion('marcar acero inoxidable');

    expect(evidenceTitles($evaluation['hits']))->toBe([STEEL])
        ->and($evaluation['hits'][0]['relevance'])->toBe(EvidenceEvaluator::EXACT)
        ->and($evaluation['material_scope'])->toBe('exact');
});

test('marcar metal: el acero es hit con scope generic', function () {
    $evaluation = evaluateQuestion('marcar metal');

    expect(evidenceTitles($evaluation['hits']))->toBe([STEEL])
        ->and($evaluation['hits'][0]['relevance'])->toBe(EvidenceEvaluator::PARTIAL)
        ->and($evaluation['material_scope'])->toBe('generic');
});

test('el texto del material no cuenta como tecnología láser: MDF "Fibra de densidad media" no respalda un láser de fibra', function () {
    $mdf = 'Corte de MDF 6 mm - Caja con uniones finger joint';

    // La variante del seeder dice "Fibra de densidad media" y la máquina es CO2.
    $fiber = evaluateQuestion('cortar MDF con láser de fibra');

    expect(evidenceTitles($fiber['hits']))->toBe([$mdf])
        ->and($fiber['hits'][0]['relevance'])->toBe(EvidenceEvaluator::PARTIAL)
        ->and($fiber['hits'][0]['relevance_reason'])->toBe('otra tecnología: CO2')
        ->and($fiber['technologies_requested'])->not->toContain('CO2')
        ->and($fiber['technology_matched'])->toBeFalse();

    $co2 = evaluateQuestion('cortar MDF con CO2');

    expect(evidenceTitles($co2['hits']))->toBe([$mdf])
        ->and($co2['hits'][0]['relevance'])->toBe(EvidenceEvaluator::EXACT)
        ->and($co2['technology_matched'])->toBeTrue();
});

test('marcar aluminio: sin evidencia y el acero como relacionada', function () {
    $evaluation = evaluateQuestion('marcar aluminio');

    expect($evaluation['hits'])->toBe([])
        ->and(evidenceTitles($evaluation['related']))->toBe([STEEL])
        ->and($evaluation['related'][0]['relevance'])->toBe(EvidenceEvaluator::INDIRECT);
});

test('sin material, grabar con diodo: el pino y el cartón, ninguno de CO2', function () {
    $evaluation = evaluateQuestion('parámetros para grabar con diodo');

    expect($evaluation['material_scope'])->toBe('none')
        ->and(evidenceTitles($evaluation['hits']))->toBe([PINE, 'Corte y grabado en cartón ondulado 4 mm - Prototipos de packaging'])
        ->and($evaluation['technology_matched'])->toBeTrue()
        ->and($evaluation['work_matched'])->toBeTrue();

    foreach ($evaluation['hits'] as $hit) {
        expect($hit['relevance'])->toBe(EvidenceEvaluator::PARTIAL)
            ->and($hit['relevance_reason'])->toStartWith('la consulta no nombra material');
    }

    foreach ($evaluation['related'] as $related) {
        expect($related['relevance_reason'])->toContain('otra tecnología');
    }
});

test('sin material, cortar con CO2: solo cortes con CO2', function () {
    $evaluation = evaluateQuestion('cortar con CO2');

    expect($evaluation['material_scope'])->toBe('none')
        ->and(evidenceTitles($evaluation['hits']))->toBe([
            'Corte limpio de acrílico transparente 3 mm - Señalética',
            'Corte de MDF 6 mm - Caja con uniones finger joint',
        ])
        ->and($evaluation['work_types_found'])->toBe(['Corte']);

    // Las demás (grabados con CO2, el cartón con diodo) quedan como relacionadas.
    expect($evaluation['related'])->not->toBeEmpty();

    foreach ($evaluation['related'] as $related) {
        expect(str_contains($related['relevance_reason'], 'otro tipo de trabajo') || str_contains($related['relevance_reason'], 'otra tecnología'))->toBeTrue();
    }
});

test('los hits del tipo de trabajo pedido van primero', function () {
    $evaluator = app(EvidenceEvaluator::class);
    $results = app(StructuredRetriever::class)->retrieve('vidrio', 10);

    // Vidrio genérico y grabar: el grabado CO2 antes que el marcado UV, aunque el retriever los ordene al revés.
    $evaluation = $evaluator->evaluate('grabar vidrio', array_reverse($results));

    expect(array_map(fn (array $hit) => $hit['revision']->workType?->name, $evaluation['hits']))->toBe(['Grabado', 'Marcado'])
        ->and($evaluation['hits'][1]['relevance'])->toBe(EvidenceEvaluator::PARTIAL);
});

test('sin términos del dominio no hay evidencia', function (string $question) {
    $evaluation = evaluateQuestion($question);

    expect($evaluation['hits'])->toBe([])
        ->and($evaluation['material_scope'])->toBe('none');
})->with(['hola, ¿qué tal?', '¿qué es el láser?']);

test('sin material ni técnica todo lo recuperado queda como relacionado', function () {
    $evaluator = app(EvidenceEvaluator::class);
    $results = app(StructuredRetriever::class)->retrieve('grabado', 3);

    $evaluation = $evaluator->evaluate('¿qué es LightBurn?', $results);

    expect($evaluation['hits'])->toBe([])
        ->and($evaluation['related'])->toHaveCount(3)
        ->and($evaluation['related'][0]['relevance_reason'])->toBe('la experiencia no acredita evidencia para esta consulta');
});

test('marca de láser no pide un marcado', function () {
    expect(evaluateQuestion('¿qué marca de láser me conviene?')['work_types_requested'])->not->toContain('Marcado');
});

test('cada hit y cada relacionada trae relevancia y razón', function () {
    foreach (['grabar madera de pino con diodo', 'grabar madera de roble', 'grabar madera', 'cortar con CO2', 'marcar aluminio', 'grabar vidrio con UV'] as $question) {
        $evaluation = evaluateQuestion($question);

        foreach ($evaluation['hits'] as $hit) {
            expect($hit['relevance'])->toBeIn([EvidenceEvaluator::EXACT, EvidenceEvaluator::PARTIAL])
                ->and($hit['relevance_reason'])->not->toBe('');
        }

        foreach ($evaluation['related'] as $related) {
            expect($related['relevance'])->toBe(EvidenceEvaluator::INDIRECT)
                ->and($related['relevance_reason'])->not->toBe('');
        }
    }
});

test('es determinista', function () {
    expect(evaluateQuestion('grabar madera'))->toEqual(evaluateQuestion('grabar madera'));
});

test('evaluate() no consulta la base', function () {
    $questions = ['grabar madera de pino con diodo', 'grabar madera de roble', 'cortar con CO2', 'marcar metal', 'hola'];
    $retrieved = array_map(fn (string $q) => [$q, app(StructuredRetriever::class)->retrieve($q)], $questions);

    DB::flushQueryLog();
    DB::enableQueryLog();

    foreach ($retrieved as [$question, $results]) {
        app(EvidenceEvaluator::class)->evaluate($question, $results);
    }

    expect(DB::getQueryLog())->toBe([]);
    DB::disableQueryLog();
});
