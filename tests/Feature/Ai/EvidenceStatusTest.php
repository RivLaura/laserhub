<?php

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\LaserTechnology;
use App\Models\Material;
use App\Models\WorkType;
use App\Services\Ai\AiManager;
use App\Services\Ai\EvidenceEvaluator;
use App\Services\Ai\EvidenceNotice;
use App\Services\Ai\EvidenceStatus;
use App\Services\Ai\Retrieval\StructuredRetriever;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('experience_photos');
});

/** @return array<string, mixed> */
function classification(string $question): array
{
    return app(EvidenceStatus::class)->assess($question)['classification'];
}

test('clasifica el respaldo de las combinaciones detectadas', function (string $question, array $sources, string $status, array $reasons, ?bool $joint = null, ?string $alternative = null, array $expected = []) {
    config([
        'ai.retrieval.materials.Sustrato A' => ['alfa', 'varianteuno', 'variantedos', 'formatocircular'],
        'ai.retrieval.material_aliases.Sustrato A' => ['alfa'],
        'ai.retrieval.materials.Sustrato B' => ['beta'],
        'ai.retrieval.material_aliases.Sustrato B' => ['beta'],
        'ai.retrieval.object_forms.Sustrato A' => ['formatocircular'],
        'ai.retrieval.technologies.Técnica A' => ['ta'],
        'ai.retrieval.technologies.Técnica B' => ['tb'],
    ]);

    $results = array_map(function (array $source): array {
        [$material, $variant, $technology, $work] = $source;
        $revision = new ExperienceRevision([
            'material_variant' => $variant,
            'title' => $source[4] ?? null,
            'design_characteristics' => $source[5] ?? null,
        ]);
        $revision->setRelation('material', new Material(['name' => $material]));
        $revision->setRelation('machine', null);
        $revision->setRelation('laserTechnology', new LaserTechnology(['name' => $technology]));
        $revision->setRelation('workType', new WorkType(['name' => $work]));

        return [
            'experience' => new Experience,
            'revision' => $revision,
            'score' => 1.0,
            'matched' => ['materials' => [], 'work_types' => [], 'technologies' => [], 'keywords' => []],
        ];
    }, $sources);

    $evaluation = app(EvidenceEvaluator::class)->evaluate($question, $results);
    $classification = app(EvidenceStatus::class)->classify($evaluation);

    expect($classification['status'])->toBe($status)
        ->and($classification['partial_reasons'])->toBe($reasons)
        ->and($classification['details']['covered_alternative'])->toBe($alternative)
        ->and($evaluation['coverage_complete'])->toBe($status === EvidenceStatus::COMMUNITY)
        ->and($evaluation['joint_match'])->toBe(array_any($evaluation['hits'], fn (array $hit): bool => $hit['joint_match']))
        ->and(array_all($evaluation['hits'], fn (array $hit): bool => $hit['relevance'] !== EvidenceEvaluator::EXACT || $hit['joint_match']))->toBeTrue();

    if ($joint !== null) {
        expect($evaluation['joint_match'])->toBe($joint);
    }

    if ($expected !== []) {
        $actual = [
            'technology_matched' => $evaluation['technology_matched'],
            'work_matched' => $evaluation['work_matched'],
            'relevances' => array_column($evaluation['hits'], 'relevance'),
            'notice' => app(EvidenceNotice::class)->notice($classification),
        ];

        expect(array_intersect_key($actual, $expected))->toEqual($expected);
    }
})->with([
    'una fuente cumple todos los criterios' => [
        'cortar pino con diodo', [['Madera', 'Pino', 'Diodo', 'Corte']],
        EvidenceStatus::COMMUNITY, [],
    ],
    'tecnología y trabajo repartidos' => [
        'cortar pino con diodo', [['Madera', 'Pino', 'Diodo', 'Grabado'], ['Madera', 'Pino', 'CO2', 'Corte']],
        EvidenceStatus::PARTIAL, [EvidenceStatus::REASON_SPLIT_MATCH], false,
    ],
    'comparación con un material sin respaldo' => [
        'comparar corte de MDF y acrílico con CO2', [['MDF', null, 'CO2', 'Corte']],
        EvidenceStatus::PARTIAL, [EvidenceStatus::REASON_INCOMPLETE_COVERAGE],
    ],
    'comparación con evidencias para ambos materiales' => [
        'comparar corte de MDF y acrílico con CO2', [['MDF', null, 'CO2', 'Corte'], ['Acrílico', null, 'CO2', 'Corte']],
        EvidenceStatus::COMMUNITY, [],
    ],
    'ambos materiales aparecen pero solo uno reúne la combinación solicitada' => [
        'cortar MDF y acrílico con CO2', [['MDF', null, 'CO2', 'Corte'], ['Acrílico', null, 'Diodo', 'Corte']],
        EvidenceStatus::PARTIAL, [EvidenceStatus::REASON_INCOMPLETE_COVERAGE],
    ],
    'alternativa explícita con una opción cubierta' => [
        'cortar MDF o acrílico con CO2', [['MDF', null, 'CO2', 'Corte']],
        EvidenceStatus::COMMUNITY, [], true, 'cortar mdf con co2',
    ],
    'una variante no cubre toda la familia' => [
        'grabar pino y roble con diodo', [['Madera', 'Pino', 'Diodo', 'Grabado']],
        EvidenceStatus::PARTIAL, [EvidenceStatus::REASON_INCOMPLETE_COVERAGE],
    ],
    'ambas variantes están cubiertas' => [
        'grabar pino y roble con diodo', [['Madera', 'Pino', 'Diodo', 'Grabado'], ['Madera', 'Roble', 'Diodo', 'Grabado']],
        EvidenceStatus::COMMUNITY, [],
    ],
    'varias tecnologías sin atribución inequívoca' => [
        'cortar MDF con CO2 y diodo', [['MDF', null, 'CO2', 'Corte']],
        EvidenceStatus::PARTIAL, [EvidenceStatus::REASON_INCOMPLETE_COVERAGE],
    ],
    'corte y grabado con un solo trabajo documentado' => [
        'cortar y grabar cartón con diodo', [['Cartón', null, 'Diodo', 'Corte']],
        EvidenceStatus::PARTIAL, [EvidenceStatus::REASON_INCOMPLETE_COVERAGE], false,
    ],
    'fuente que documenta corte y grabado' => [
        'cortar y grabar cartón con diodo', [['Cartón', null, 'Diodo', 'Corte y grabado']],
        EvidenceStatus::COMMUNITY, [], true,
    ],
    'conceptual sin evidencia pertinente' => [
        '¿qué es el enfoque?', [['Madera', 'Pino', 'Diodo', 'Grabado']],
        EvidenceStatus::INSUFFICIENT, [],
    ],
    'ausencia completa de evidencia' => [
        'grabar con diodo', [],
        EvidenceStatus::INSUFFICIENT, [],
    ],
    'alternativa técnica de alcance ambiguo' => [
        'cortar alfa con ta o tb', [['Sustrato A', null, 'Técnica A', 'Corte']],
        EvidenceStatus::PARTIAL, [EvidenceStatus::REASON_INCOMPLETE_COVERAGE], false, null,
        ['relevances' => [EvidenceEvaluator::PARTIAL]],
    ],
    'una fuente para el criterio expresamente negado no da respaldo pleno' => [
        'no cortar alfa con ta', [['Sustrato A', null, 'Técnica A', 'Corte']],
        EvidenceStatus::PARTIAL, [EvidenceStatus::REASON_INCOMPLETE_COVERAGE], false, null,
        ['relevances' => [EvidenceEvaluator::PARTIAL]],
    ],
    'la exclusión evita respaldo pleno aunque todas las menciones coincidan' => [
        'cortar alfa y beta excepto beta con ta',
        [['Sustrato A', null, 'Técnica A', 'Corte'], ['Sustrato B', null, 'Técnica A', 'Corte']],
        EvidenceStatus::PARTIAL, [EvidenceStatus::REASON_INCOMPLETE_COVERAGE], false, null,
        ['relevances' => [EvidenceEvaluator::PARTIAL, EvidenceEvaluator::PARTIAL]],
    ],
    'comparación con criterios asociados a cada cláusula' => [
        'cortar alfa con ta frente a grabar beta con tb',
        [['Sustrato A', null, 'Técnica A', 'Corte'], ['Sustrato B', null, 'Técnica B', 'Grabado']],
        EvidenceStatus::COMMUNITY, [], true,
    ],
    'comparación con criterios invertidos en las fuentes' => [
        'cortar alfa con ta frente a grabar beta con tb',
        [['Sustrato A', null, 'Técnica B', 'Grabado'], ['Sustrato B', null, 'Técnica A', 'Corte']],
        EvidenceStatus::PARTIAL, [EvidenceStatus::REASON_INCOMPLETE_COVERAGE], false, null, [
            'technology_matched' => true,
            'work_matched' => true,
            'notice' => 'Respaldo parcial: las experiencias disponibles solo respaldan una parte de lo pedido o no permiten comprobar todas las combinaciones.',
        ],
    ],
    'comparación parcial conserva la fuente exacta y no anuncia ausencias globales' => [
        'cortar alfa con ta frente a grabar beta con tb',
        [['Sustrato A', null, 'Técnica A', 'Corte'], ['Sustrato B', null, 'Técnica A', 'Corte']],
        EvidenceStatus::PARTIAL, [EvidenceStatus::REASON_INCOMPLETE_COVERAGE], true, null, [
            'technology_matched' => true,
            'work_matched' => true,
            'relevances' => [EvidenceEvaluator::EXACT, EvidenceEvaluator::PARTIAL],
            'notice' => 'Respaldo parcial: las experiencias disponibles solo respaldan una parte de lo pedido o no permiten comprobar todas las combinaciones.',
        ],
    ],
    'los avisos usan fuentes recuperadas por una cláusula que la lectura plana descartaba' => [
        'cortar madera con ta frente a grabar roble con tb',
        [['Madera', 'Pino', 'Técnica A', 'Corte']],
        EvidenceStatus::PARTIAL, [EvidenceStatus::REASON_INCOMPLETE_COVERAGE], true, null, [
            'technology_matched' => true,
            'work_matched' => true,
            'relevances' => [EvidenceEvaluator::PARTIAL],
            'notice' => 'Respaldo parcial: las experiencias disponibles solo respaldan una parte de lo pedido o no permiten comprobar todas las combinaciones.',
        ],
    ],
    'comparación con ausencia global de ambas tecnologías solicitadas' => [
        'cortar alfa con ta frente a grabar beta con tb',
        [['Sustrato A', null, 'Técnica C', 'Corte'], ['Sustrato B', null, 'Técnica C', 'Grabado']],
        EvidenceStatus::PARTIAL, [EvidenceStatus::REASON_TECHNOLOGY, EvidenceStatus::REASON_INCOMPLETE_COVERAGE], false, null, [
            'technology_matched' => false,
            'work_matched' => true,
            'notice' => 'Respaldo parcial: hay experiencias relacionadas, pero ninguna indica usar técnica a y técnica b. Sus valores pueden no ser trasladables a tu máquina.',
        ],
    ],
    'comparación encubierta que carece de un segundo elemento' => [
        'comparar corte de alfa con ta', [['Sustrato A', null, 'Técnica A', 'Corte']],
        EvidenceStatus::PARTIAL, [EvidenceStatus::REASON_INCOMPLETE_COVERAGE], false,
    ],
    'variante faltante en la misma familia además de falta de trabajo' => [
        'cortar varianteuno y variantedos con ta', [['Sustrato A', 'varianteuno', 'Técnica A', 'Grabado']],
        EvidenceStatus::PARTIAL, [EvidenceStatus::REASON_WORK, EvidenceStatus::REASON_INCOMPLETE_COVERAGE], false,
    ],
    'forma confirmada por título y diseño con variante diferente' => [
        'grabar formatocircular con ta', [['Sustrato A', 'varianteuno', 'Técnica A', 'Grabado', 'Pieza formatocircular', 'Formatocircular']],
        EvidenceStatus::COMMUNITY, [], true,
    ],
    'forma presente solo en el título' => [
        'grabar formatocircular con ta', [['Sustrato A', 'varianteuno', 'Técnica A', 'Grabado', 'Pieza formatocircular']],
        EvidenceStatus::PARTIAL, [EvidenceStatus::REASON_INCOMPLETE_COVERAGE], true,
    ],
    'material explícito desconocido' => [
        'cortar una placa de zeta con ta', [['Sustrato A', null, 'Técnica A', 'Corte']],
        EvidenceStatus::INSUFFICIENT, [], false,
    ],
    'conceptual con criterios técnicos' => [
        '¿qué es el corte de alfa con ta?', [['Sustrato A', null, 'Técnica A', 'Corte']],
        EvidenceStatus::INSUFFICIENT, [], false,
    ],
    'consulta sin material conserva evidencia parcial' => [
        'cortar con ta', [['Sustrato A', null, 'Técnica A', 'Corte']],
        EvidenceStatus::PARTIAL, [EvidenceStatus::REASON_UNSPECIFIED_MATERIAL], true,
    ],
]);

test('pino con diodo: community', function () {
    $this->seed(AiExperienceSeeder::class);
    $result = classification('grabar madera de pino con diodo');

    expect($result['status'])->toBe(EvidenceStatus::COMMUNITY)
        ->and($result['evidence'])->toBeNull()
        ->and($result['partial_reasons'])->toBe([])
        ->and($result['primary_reason'])->toBeNull()
        ->and($result['details']['materials_found'])->toBe(['Madera (Pino, 3 mm)']);
});

test('madera genérica: partial por material genérico', function () {
    $this->seed(AiExperienceSeeder::class);
    $result = classification('grabar madera');

    expect($result['status'])->toBe(EvidenceStatus::PARTIAL)
        ->and($result['partial_reasons'])->toBe([EvidenceStatus::REASON_GENERIC_MATERIAL])
        ->and($result['details']['material'])->toBe('Madera')
        ->and($result['details']['materials_found'])->toContain('Madera (Pino, 3 mm)');
});

test('pino con CO2: partial por tecnología', function () {
    $this->seed(AiExperienceSeeder::class);
    $result = classification('grabar pino con CO2');

    expect($result['status'])->toBe(EvidenceStatus::PARTIAL)
        ->and($result['partial_reasons'])->toBe([EvidenceStatus::REASON_TECHNOLOGY])
        ->and($result['details']['technology'])->toBe('CO2');
});

test('cortar pino: partial por tipo de trabajo', function () {
    $this->seed(AiExperienceSeeder::class);
    $result = classification('cortar madera de pino');

    expect($result['status'])->toBe(EvidenceStatus::PARTIAL)
        ->and($result['partial_reasons'])->toBe([EvidenceStatus::REASON_WORK])
        ->and($result['details']['work_requested'])->toBe('Corte')
        ->and($result['details']['work_found'])->toBe('Grabado');
});

test('sin material: partial por material no indicado', function () {
    $this->seed(AiExperienceSeeder::class);

    expect(classification('parámetros para grabar con diodo')['partial_reasons'])->toBe([EvidenceStatus::REASON_UNSPECIFIED_MATERIAL]);
});

test('con varios motivos respeta la prioridad', function () {
    $this->seed(AiExperienceSeeder::class);
    $result = classification('cortar madera con CO2');

    expect($result['status'])->toBe(EvidenceStatus::PARTIAL)
        ->and($result['partial_reasons'])->toBe([
            EvidenceStatus::REASON_WORK,
            EvidenceStatus::REASON_TECHNOLOGY,
            EvidenceStatus::REASON_GENERIC_MATERIAL,
        ])
        ->and($result['primary_reason'])->toBe(EvidenceStatus::REASON_WORK);
});

test('hay publicables del material pero no respaldan lo pedido: insufficient', function (string $question, string $material) {
    $this->seed(AiExperienceSeeder::class);
    $result = classification($question);

    expect($result['status'])->toBe(EvidenceStatus::INSUFFICIENT)
        ->and($result['evidence'])->toBe(EvidenceStatus::EVIDENCE_INSUFFICIENT)
        ->and($result['details']['material'])->toBe($material)
        ->and($result['partial_reasons'])->toBe([]);
})->with([
    'roble (hay pino)' => ['grabar madera de roble', 'Madera'],
    'aluminio (hay acero)' => ['marcar aluminio', 'Metal'],
]);

test('no hay ninguna publicable del material: none', function (string $question, string $material) {
    $this->seed(AiExperienceSeeder::class);
    $result = classification($question);

    expect($result['status'])->toBe(EvidenceStatus::INSUFFICIENT)
        ->and($result['evidence'])->toBe(EvidenceStatus::EVIDENCE_NONE)
        ->and($result['details']['material'])->toBe($material);
})->with([
    'corcho' => ['grabar corcho', 'Corcho'],
    'tela' => ['grabar tela', 'Tela'],
    'goma (la única está rechazada)' => ['goma eva', 'Goma'],
]);

test('sin términos del dominio: insufficient', function () {
    $this->seed(AiExperienceSeeder::class);
    $result = classification('hola');

    expect($result['status'])->toBe(EvidenceStatus::INSUFFICIENT)
        ->and($result['evidence'])->toBe(EvidenceStatus::EVIDENCE_INSUFFICIENT)
        ->and($result['details']['material'])->toBeNull();
});

test('sin ninguna experiencia publicable siempre es insufficient', function (string $question) {
    $result = classification($question);

    expect($result['status'])->toBe(EvidenceStatus::INSUFFICIENT)
        ->and($result['evidence'])->toBeIn([EvidenceStatus::EVIDENCE_NONE, EvidenceStatus::EVIDENCE_INSUFFICIENT]);
})->with(['grabar madera de pino con diodo', 'cortar con CO2', 'hola']);

test('con todas las experiencias pendientes es insufficient y none para el material', function () {
    $this->seed(AiExperienceSeeder::class);
    DB::table('experiences')->update(['status' => Experience::STATUS_PENDING]);

    foreach (['grabar madera de pino con diodo', 'marcar acero inoxidable', 'cortar con CO2'] as $question) {
        expect(classification($question)['status'])->toBe(EvidenceStatus::INSUFFICIENT);
    }

    expect(classification('grabar madera')['evidence'])->toBe(EvidenceStatus::EVIDENCE_NONE);
});

test('solo experiencias no aprobadas de un material: none', function () {
    $this->seed(AiExperienceSeeder::class);
    // El pino pasa a pendiente: quedan solo no aprobadas de madera (bambú pendiente, haya modificada).
    DB::table('experiences')->where('id', Experience::whereHas('revisions', fn ($q) => $q->where('title', 'like', 'Grabado fotográfico en madera de pino%'))->value('id'))
        ->update(['status' => Experience::STATUS_PENDING]);

    $result = classification('grabar madera de bambú');

    expect($result['status'])->toBe(EvidenceStatus::INSUFFICIENT)
        ->and($result['evidence'])->toBe(EvidenceStatus::EVIDENCE_NONE)
        ->and($result['details']['material'])->toBe('Madera');
});

test('assess() no llama al modelo ni hace peticiones HTTP', function () {
    $this->seed(AiExperienceSeeder::class);
    Http::fake();
    $manager = $this->spy(AiManager::class);

    foreach (['grabar madera de pino con diodo', 'grabar corcho', 'grabar madera de roble', 'hola'] as $question) {
        app(EvidenceStatus::class)->assess($question);
    }

    Http::assertNothingSent();
    $manager->shouldNotHaveReceived('chat');
    $manager->shouldNotHaveReceived('embedQuery');
    $manager->shouldNotHaveReceived('embedDocument');
});

test('assess() devuelve la consulta, los resultados, la evaluación y la clasificación', function () {
    $this->seed(AiExperienceSeeder::class);
    $assessment = app(EvidenceStatus::class)->assess('grabar madera');

    expect(array_keys($assessment))->toBe(['question', 'results', 'evaluation', 'classification'])
        ->and($assessment['question'])->toBe('grabar madera')
        ->and($assessment['results'])->toHaveCount(1)
        ->and($assessment['evaluation']['hits'])->toHaveCount(1);
});

test('assess() hace como mucho una consulta más que el retriever', function (string $question) {
    $this->seed(AiExperienceSeeder::class);

    DB::flushQueryLog();
    DB::enableQueryLog();
    app(StructuredRetriever::class)->retrieve($question);
    $retrieverQueries = count(DB::getQueryLog());

    DB::flushQueryLog();
    app(EvidenceStatus::class)->assess($question);
    $assessQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($assessQueries)->toBeLessThanOrEqual($retrieverQueries + 1);
})->with(['grabar madera de pino con diodo', 'grabar corcho', 'grabar madera de roble', 'hola']);
