<?php

use App\Services\Ai\Calibration\CalibrationBank;
use App\Services\Ai\EvidenceStatus;
use App\Services\Ai\TopicGuard;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/*
 * Banco de calibración (SCRUM-203): con la búsqueda vectorial apagada (phpunit.xml), cada
 * pregunta da su expected_status (out_of_scope lo decide TopicGuard, como en RagService) y
 * sus expected_titles. Las marcadas known_gap no coinciden con el comportamiento actual: se
 * verifica que sigan sin coincidir, así una mejora obliga a revisar el banco. Son la línea de
 * base de la calibración (docs/ai/criterio-de-relevancia.md, "Calibración").
 */

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);
    config(['ai.fallback_provider' => null, 'ai.provider_cooldown_seconds' => 0]);
});

/** @return array<string, array{0: array<string, mixed>}> */
function calibrationBankDataset(): array
{
    $dataset = [];

    // Sin base_path(): los datasets se arman antes de levantar la aplicación.
    foreach ((new CalibrationBank)->load(__DIR__.'/../../Fixtures/ai/banco-calibracion.json') as $entry) {
        $dataset[$entry['category'].': '.$entry['question']] = [$entry];
    }

    return $dataset;
}

/** @return array{status: string, titles: list<string>} */
function calibrationBankOutcome(string $question): array
{
    if (app(TopicGuard::class)->check($question)['topic'] !== TopicGuard::IN_SCOPE) {
        return ['status' => 'out_of_scope', 'titles' => []];
    }

    $assessment = app(EvidenceStatus::class)->assess($question);

    return [
        'status' => $assessment['classification']['status'],
        'titles' => array_map(fn (array $hit): string => (string) $hit['revision']->title, $assessment['evaluation']['hits']),
    ];
}

test('el banco es válido y tiene entre 40 y 60 preguntas de todas las categorías', function () {
    $entries = app(CalibrationBank::class)->load();
    $questions = array_column($entries, 'question');

    expect(count($entries))->toBeGreaterThanOrEqual(40)->toBeLessThanOrEqual(60)
        ->and(array_unique($questions))->toHaveCount(count($questions))
        ->and(array_values(array_unique(array_column($entries, 'category'))))->toEqualCanonicalizing(CalibrationBank::CATEGORIES);

    foreach ($entries as $entry) {
        expect($entry['category'])->toBeIn(CalibrationBank::CATEGORIES);

        if (in_array($entry['expected_status'], ['community', 'partial'], true)) {
            expect($entry['expected_titles'])->not->toBeEmpty("{$entry['question']}: faltan expected_titles");
        } else {
            expect($entry['expected_titles'])->toBe([], "{$entry['question']}: sin evidencia no lleva expected_titles");
        }

        if ($entry['known_gap']) {
            expect($entry['note'])->not->toBeNull("{$entry['question']}: known_gap sin note");
        }
    }

    // Después de ampliar las listas (SCRUM-203, fase 2) quedan dos limitaciones documentadas.
    expect(array_column(array_filter($entries, fn (array $entry): bool => $entry['known_gap']), 'question'))
        ->toEqualCanonicalizing(['cortar policarbonato con CO2', '¿qué es el grabado láser?']);
});

test('mayólica da partial por material genérico con la cerámica como evidencia', function () {
    $classification = app(EvidenceStatus::class)->assess('grabar mayólicas con CO2')['classification'];

    expect($classification['status'])->toBe(EvidenceStatus::PARTIAL)
        ->and($classification['partial_reasons'])->toBe([EvidenceStatus::REASON_GENERIC_MATERIAL])
        ->and($classification['details']['material'])->toBe('Cerámica');
});

test('cada pregunta da el estado y la evidencia esperados', function (array $entry) {
    $outcome = calibrationBankOutcome($entry['question']);
    $matches = $outcome['status'] === $entry['expected_status']
        && CalibrationBank::titlesMatch($entry['expected_titles'], $outcome['titles']);

    if ($entry['known_gap']) {
        expect($matches)->toBeFalse("Brecha conocida que ya coincide: revisar el banco ({$entry['question']})");

        return;
    }

    expect($outcome['status'])->toBe($entry['expected_status'])
        ->and(CalibrationBank::titlesMatch($entry['expected_titles'], $outcome['titles']))
        ->toBeTrue('Evidencia: '.implode(' | ', $outcome['titles']));
})->with(calibrationBankDataset());
