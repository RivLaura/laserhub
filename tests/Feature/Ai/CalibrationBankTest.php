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
 * sus expected_titles. SCRUM-229 exige que los casos históricos de policarbonato y de
 * definición de grabado también coincidan con el estado y los títulos esperados.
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

test('el banco es válido y tiene 56 preguntas de todas las categorías', function () {
    $entries = app(CalibrationBank::class)->load();
    $questions = array_column($entries, 'question');

    expect(count($entries))->toBe(56)
        ->and(array_unique($questions))->toHaveCount(count($questions))
        ->and(array_values(array_unique(array_column($entries, 'category'))))->toEqualCanonicalizing(CalibrationBank::CATEGORIES);

    foreach ($entries as $entry) {
        expect($entry['category'])->toBeIn(CalibrationBank::CATEGORIES);

        if (in_array($entry['expected_status'], ['community', 'partial'], true)) {
            expect($entry['expected_titles'])->not->toBeEmpty("{$entry['question']}: faltan expected_titles");
        } else {
            expect($entry['expected_titles'])->toBe([], "{$entry['question']}: sin evidencia no lleva expected_titles");
        }

        expect($entry['known_gap'])->toBeFalse("{$entry['question']}: discrepancia marcada");
    }
});

test('mayólica da partial por material genérico con la cerámica como evidencia', function () {
    $classification = app(EvidenceStatus::class)->assess('grabar mayólicas con CO2')['classification'];

    expect($classification['status'])->toBe(EvidenceStatus::PARTIAL)
        ->and($classification['partial_reasons'])->toBe([EvidenceStatus::REASON_GENERIC_MATERIAL])
        ->and($classification['details']['material'])->toBe('Cerámica');
});

test('cada pregunta da el estado y la evidencia esperados', function (array $entry) {
    $outcome = calibrationBankOutcome($entry['question']);
    expect($outcome['status'])->toBe($entry['expected_status'])
        ->and(CalibrationBank::titlesMatch($entry['expected_titles'], $outcome['titles']))
        ->toBeTrue('Evidencia: '.implode(' | ', $outcome['titles']));
})->with(calibrationBankDataset());
