<?php

use App\Services\Ai\EvidenceStatus;
use App\Services\Ai\Retrieval\StructuredRetriever;
use App\Services\Ai\TopicGuard;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/*
 * Listas de términos ampliadas en la calibración (SCRUM-203, fase 2): alias de material
 * (trupán, fibropanel, perspex, mayólica, vaqueta), algarrobo como término específico de
 * Madera y la expansión "inox" → "inoxidable" (docs/ai/calibracion.md).
 */

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('experience_photos');
});

function termsRetriever(): StructuredRetriever
{
    return app(StructuredRetriever::class);
}

/** @return array<string, mixed> */
function termsClassification(string $question): array
{
    return app(EvidenceStatus::class)->assess($question)['classification'];
}

test('inox se expande a inoxidable solo como palabra completa', function (string $question, string $expected) {
    expect(termsRetriever()->normalizeQuestion($question))->toBe($expected);
})->with([
    'sola' => ['Marcar INOX', 'marcar inoxidable'],
    'plural' => ['placas de inox, con fibra', 'placas de inoxidable, con fibra'],
    'ya completa' => ['acero inoxidable', 'acero inoxidable'],
    'dentro de otra palabra' => ['inoxidables e inoxx', 'inoxidables e inoxx'],
]);

test('las expansiones salen de config', function () {
    config(['ai.retrieval.term_expansions' => []]);

    expect(termsRetriever()->normalizeQuestion('marcar inox'))->toBe('marcar inox')
        ->and(termsRetriever()->detect('marcar inox')['materials'])->toBe([]);
});

test('los términos nuevos se detectan con su material', function (string $question, string $material) {
    expect(array_keys(termsRetriever()->detect($question)['materials']))->toBe([$material]);
})->with([
    ['cortar trupán', 'MDF'],
    ['cortar fibropanel', 'MDF'],
    ['cortar perspex', 'Acrílico'],
    ['grabar mayólicas', 'Cerámica'],
    ['grabar vaqueta', 'Cuero'],
    ['grabar algarrobo', 'Madera'],
    ['marcar inox', 'Metal'],
]);

test('los alias nuevos son genéricos y algarrobo es específico', function () {
    expect(termsRetriever()->genericTerms('MDF'))->toContain('trupan', 'fibropanel')
        ->and(termsRetriever()->genericTerms('Acrílico'))->toContain('perspex')
        ->and(termsRetriever()->genericTerms('Cerámica'))->toContain('mayolica')
        ->and(termsRetriever()->genericTerms('Cuero'))->toContain('vaqueta')
        ->and(termsRetriever()->genericTerms('Madera'))->not->toContain('algarrobo');
});

test('marcar inox con fibra es community igual que marcar acero inoxidable', function () {
    $this->seed(AiExperienceSeeder::class);

    $inox = termsClassification('marcar placas de inox con fibra');
    $full = termsClassification('marcar placas de acero inoxidable con fibra');

    expect($inox['status'])->toBe(EvidenceStatus::COMMUNITY)
        ->and($inox['details']['materials_found'])->toBe($full['details']['materials_found']);
});

test('algarrobo, como roble, no se respalda con pino', function () {
    $this->seed(AiExperienceSeeder::class);

    $classification = termsClassification('grabar tablas de algarrobo con diodo');

    expect($classification['status'])->toBe(EvidenceStatus::INSUFFICIENT)
        ->and($classification['evidence'])->toBe(EvidenceStatus::EVIDENCE_INSUFFICIENT);
});

test('TopicGuard usa la misma normalización', function () {
    expect(app(TopicGuard::class)->check('¿cómo marco inox?')['topic'])->toBe(TopicGuard::IN_SCOPE);
});
