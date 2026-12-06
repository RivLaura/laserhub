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

test('reconoce solo las intenciones explícitas admitidas para evaluar evidencia', function (string $question, string $mode, array $clauses = [], bool $combined = false) {
    config([
        'ai.retrieval.materials.Sustrato A' => ['alfa'],
        'ai.retrieval.materials.Sustrato B' => ['beta'],
        'ai.retrieval.technologies.Técnica A' => ['ta'],
        'ai.retrieval.technologies.Técnica B' => ['tb'],
        'ai.retrieval.unrecognized_material_terms' => ['sustanciazeta'],
    ]);

    expect(termsRetriever()->evidenceIntent($question))->toBe([
        'mode' => $mode,
        'clauses' => $clauses,
        'combined_work' => $combined,
    ]);
})->with([
    'simple' => ['cortar alfa con ta', 'simple'],
    'solicitud conjunta' => ['cortar alfa y beta con ta', 'joint'],
    'comparación compartida' => ['comparar corte de alfa y beta con ta', 'comparison'],
    'comparación de cláusulas completas' => [
        'cortar alfa con ta frente a grabar beta con tb',
        'comparison',
        ['cortar alfa con ta', 'grabar beta con tb'],
    ],
    'comparación sin criterios claros del segundo lado' => ['cortar alfa con ta frente a beta', 'ambiguous'],
    'alternativa de materiales con criterio compartido' => [
        'cortar alfa o beta con ta',
        'alternative',
        ['cortar alfa con ta', 'cortar beta con ta'],
    ],
    'alternativa de alcance incierto' => ['cortar alfa con ta o tb', 'ambiguous'],
    'trabajos alternativos no se detectan como trabajo combinado' => ['cortar o grabar alfa con ta', 'ambiguous'],
    'trabajo combinado explícito' => ['cortar y grabar alfa con ta', 'joint', [], true],
    'negación en consulta simple' => ['no cortar alfa con ta', 'ambiguous'],
    'exclusión en consulta conjunta' => ['cortar alfa y beta excepto beta con ta', 'ambiguous'],
    'tecnología explícitamente excluida' => ['cortar alfa sin usar ta', 'ambiguous'],
    'condición sin criterio técnico excluido' => ['cortar alfa sin apuro con ta', 'simple'],
    'conceptual con términos técnicos' => ['¿qué significa corte con ta?', 'conceptual'],
    'material explícito fuera del léxico' => ['cortar una lámina de zeta con ta', 'unknown_material'],
    'material conocido sin categoría' => ['cortar sustanciazeta con ta', 'unknown_material'],
    'palabra desconocida sin marcador de material' => ['cortar suavemente con ta', 'unspecified_material'],
]);
