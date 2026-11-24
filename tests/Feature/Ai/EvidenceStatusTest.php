<?php

use App\Models\Experience;
use App\Services\Ai\AiManager;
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
