<?php

use App\Services\Ai\EvidenceNotice;
use App\Services\Ai\EvidenceStatus;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Support\Facades\Storage;

const NOTICE_KEYS = ['community', 'community_alternative', 'partial_work', 'partial_technology', 'partial_generic_material', 'partial_unspecified_material', 'partial_split_match', 'partial_incomplete_coverage', 'insufficient', 'no_experiences'];

/**
 * Clasificación armada a mano, con los campos de EvidenceStatus::classify().
 *
 * @param  array<string, mixed>  $details
 * @return array<string, mixed>
 */
function classificationFor(string $status, ?string $evidence = null, ?string $reason = null, array $details = []): array
{
    return [
        'status' => $status,
        'evidence' => $evidence,
        'partial_reasons' => $reason !== null ? [$reason] : [],
        'primary_reason' => $reason,
        'details' => [...['material' => null, 'materials_found' => [], 'technology' => null, 'work_requested' => null, 'work_found' => null], ...$details],
    ];
}

function noticeFor(array $classification): string
{
    return app(EvidenceNotice::class)->notice($classification);
}

test('todas las claves de los avisos existen y no están vacías', function () {
    foreach (NOTICE_KEYS as $key) {
        expect(config("ai.messages.{$key}"))->toBeString()->not->toBe('');
    }
});

test('community', function () {
    expect(noticeFor(classificationFor(EvidenceStatus::COMMUNITY)))->toBe(config('ai.messages.community'));
});

test('el aviso comunitario identifica la alternativa que tiene respaldo', function () {
    $classification = classificationFor(EvidenceStatus::COMMUNITY, details: ['covered_alternative' => 'cortar alfa']);

    expect(noticeFor($classification))->toBe('La comunidad tiene experiencias que respaldan esta opción: cortar alfa.');
});

test('partial por tipo de trabajo', function () {
    expect(noticeFor(classificationFor(EvidenceStatus::PARTIAL, reason: 'work', details: ['work_requested' => 'Corte', 'work_found' => 'Grabado'])))
        ->toBe('Respaldo parcial: hay experiencias de grabado, pero no de corte. Sus valores no son trasladables al trabajo que pediste.');
});

test('partial por tecnología', function () {
    expect(noticeFor(classificationFor(EvidenceStatus::PARTIAL, reason: 'technology', details: ['technology' => 'CO2'])))
        ->toContain('ninguna indica usar CO2.');
});

test('el aviso describe la limitación del respaldo', function (string $reason, string $expected) {
    $notice = noticeFor(classificationFor(EvidenceStatus::PARTIAL, reason: $reason));

    expect($notice)->toBe($expected);
})->with([
    'coincidencias repartidas' => [
        EvidenceStatus::REASON_SPLIT_MATCH,
        'Respaldo parcial: la tecnología y el tipo de trabajo pedidos aparecen en experiencias distintas. Ninguna reúne ambos criterios.',
    ],
    'cobertura incompleta' => [
        EvidenceStatus::REASON_INCOMPLETE_COVERAGE,
        'Respaldo parcial: las experiencias disponibles solo respaldan una parte de lo pedido o no permiten comprobar todas las combinaciones.',
    ],
]);

test('partial por material genérico', function () {
    expect(noticeFor(classificationFor(EvidenceStatus::PARTIAL, reason: 'generic_material', details: ['material' => 'Madera', 'materials_found' => ['Madera (Pino, 3 mm)']])))
        ->toBe('Respaldo parcial: preguntaste por madera en general y las experiencias son de madera (pino, 3 mm). Sus valores valen para ese material y pueden no servir para otro tipo de madera.');
});

test('partial por material no indicado', function () {
    expect(noticeFor(classificationFor(EvidenceStatus::PARTIAL, reason: 'unspecified_material', details: ['materials_found' => ['Madera (Pino, 3 mm)', 'Cartón (Ondulado, onda B, 4 mm)']])))
        ->toBe('Respaldo parcial: no indicaste el material. Las experiencias son de madera (pino, 3 mm) y cartón (ondulado, onda b, 4 mm) y sus valores valen solo para ese material.');
});

test('insufficient con evidence insufficient y con none', function () {
    expect(noticeFor(classificationFor(EvidenceStatus::INSUFFICIENT, EvidenceStatus::EVIDENCE_INSUFFICIENT, details: ['material' => 'Madera'])))
        ->toBe(config('ai.messages.insufficient'))
        ->and(noticeFor(classificationFor(EvidenceStatus::INSUFFICIENT, EvidenceStatus::EVIDENCE_NONE, details: ['material' => 'Corcho'])))
        ->toBe('La base de conocimiento no tiene experiencias aprobadas sobre corcho, por lo que no puedo proporcionar una configuración comprobada.');
});

test('une varios materiales en español', function (string $materials, string $expected) {
    expect(noticeFor(classificationFor(EvidenceStatus::INSUFFICIENT, EvidenceStatus::EVIDENCE_NONE, details: ['material' => $materials])))
        ->toContain("sobre {$expected},");
})->with([
    'uno' => ['Corcho', 'corcho'],
    'dos' => ['Corcho, Tela', 'corcho y tela'],
    'tres' => ['Corcho, Tela, Papel', 'corcho, tela y papel'],
    'siglas' => ['MDF, Cartón', 'MDF y cartón'],
]);

test('las siglas no pasan a minúscula', function () {
    expect(noticeFor(classificationFor(EvidenceStatus::PARTIAL, reason: 'unspecified_material', details: ['materials_found' => ['Metal (Acero inoxidable AISI 304, 1.5 mm)', 'MDF (Fibra de densidad media, 6 mm)']])))
        ->toContain('metal (acero inoxidable AISI 304, 1.5 mm) y MDF (fibra de densidad media, 6 mm)')
        ->and(noticeFor(classificationFor(EvidenceStatus::PARTIAL, reason: 'technology', details: ['technology' => 'UV'])))->toContain('usar UV.');
});

test('con datos faltantes no queda ningún marcador sin reemplazar', function (array $classification) {
    expect(noticeFor($classification))->not->toMatch('/:[a-z_]+/');
})->with([
    'work' => [classificationFor(EvidenceStatus::PARTIAL, reason: 'work')],
    'technology' => [classificationFor(EvidenceStatus::PARTIAL, reason: 'technology')],
    'generic' => [classificationFor(EvidenceStatus::PARTIAL, reason: 'generic_material')],
    'unspecified' => [classificationFor(EvidenceStatus::PARTIAL, reason: 'unspecified_material')],
    'none' => [classificationFor(EvidenceStatus::INSUFFICIENT, EvidenceStatus::EVIDENCE_NONE)],
    'insufficient' => [classificationFor(EvidenceStatus::INSUFFICIENT, EvidenceStatus::EVIDENCE_INSUFFICIENT)],
    'partial sin motivo' => [classificationFor(EvidenceStatus::PARTIAL)],
    'estado desconocido' => [classificationFor('otro')],
]);

test('los textos neutros reemplazan los datos faltantes', function () {
    expect(noticeFor(classificationFor(EvidenceStatus::PARTIAL, reason: 'work')))
        ->toContain('hay experiencias de otro tipo de trabajo, pero no de ese tipo de trabajo')
        ->and(noticeFor(classificationFor(EvidenceStatus::INSUFFICIENT, EvidenceStatus::EVIDENCE_NONE)))->toContain('sobre este material');
});

test('un partial sin motivo o un estado desconocido nunca afirma respaldo', function () {
    expect(noticeFor(classificationFor(EvidenceStatus::PARTIAL)))->toBe(config('ai.messages.insufficient'))
        ->and(noticeFor(classificationFor('otro')))->toBe(config('ai.messages.insufficient'));
});

test('la insuficiencia no usa el mensaje de IA no disponible', function () {
    $unavailable = config('ai.messages.ai_unavailable');

    expect(noticeFor(classificationFor(EvidenceStatus::INSUFFICIENT, EvidenceStatus::EVIDENCE_INSUFFICIENT)))->not->toBe($unavailable)
        ->and(noticeFor(classificationFor(EvidenceStatus::INSUFFICIENT, EvidenceStatus::EVIDENCE_NONE, details: ['material' => 'Corcho'])))->not->toBe($unavailable)
        ->and(config('ai.messages.insufficient'))->not->toBe($unavailable)
        ->and(config('ai.messages.no_experiences'))->not->toBe($unavailable);
});

describe('con los datos demo', function () {
    beforeEach(function () {
        Storage::fake('experience_photos');
        $this->seed(AiExperienceSeeder::class);
    });

    $assessNotice = fn (string $question): string => app(EvidenceNotice::class)->notice(app(EvidenceStatus::class)->assess($question)['classification']);

    test('pino con diodo: aviso community', function () use ($assessNotice) {
        expect($assessNotice('grabar madera de pino con diodo'))->toBe(config('ai.messages.community'));
    });

    test('madera genérica: menciona el pino', function () use ($assessNotice) {
        expect($assessNotice('grabar madera'))->toContain('preguntaste por madera en general')->toContain('pino');
    });

    test('pino con CO2: menciona CO2', function () use ($assessNotice) {
        expect($assessNotice('grabar pino con CO2'))->toContain('CO2');
    });

    test('cortar pino: menciona corte y grabado', function () use ($assessNotice) {
        expect($assessNotice('cortar madera de pino'))->toContain('de grabado, pero no de corte');
    });

    test('corcho: no tiene experiencias aprobadas sobre corcho', function () use ($assessNotice) {
        expect($assessNotice('grabar corcho'))->toContain('no tiene experiencias aprobadas sobre corcho')
            ->and($assessNotice('grabar corcho o tela'))->toContain('sobre corcho y tela');
    });

    test('roble: aviso insufficient', function () use ($assessNotice) {
        expect($assessNotice('grabar madera de roble'))->toBe(config('ai.messages.insufficient'));
    });

    test('ningún aviso presenta algo como certificado o garantizado', function () use ($assessNotice) {
        $questions = ['grabar madera de pino con diodo', 'grabar madera', 'grabar pino con CO2', 'cortar madera de pino',
            'parámetros para grabar con diodo', 'cortar madera con CO2', 'grabar corcho', 'grabar madera de roble', 'hola'];

        foreach ($questions as $question) {
            $notice = mb_strtolower($assessNotice($question));

            expect($notice)->not->toContain('garantiza', 'certificad', 'asegur', 'seguro que', 'comprobado')
                ->not->toMatch('/:[a-z_]+/');

            // "comprobada" solo aparece negada.
            if (str_contains($notice, 'comprobada')) {
                expect($notice)->toContain('no puedo proporcionar una configuración comprobada');
            }
        }
    });
});
