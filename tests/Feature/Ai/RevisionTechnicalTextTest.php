<?php

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\LaserTechnology;
use App\Models\Material;
use App\Models\Moderation;
use App\Models\Photo;
use App\Models\User;
use App\Models\WorkType;
use App\Services\Ai\Knowledge\RevisionTechnicalText;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);
});

function technicalText(): RevisionTechnicalText
{
    return app(RevisionTechnicalText::class);
}

/** Revisión del seeder por el comienzo del título (la de mayor versión), con sus relaciones. */
function technicalRevision(string $titleStart, ?int $version = null): ExperienceRevision
{
    return ExperienceRevision::with(RevisionTechnicalText::eagerLoads())
        ->where('title', 'like', $titleStart.'%')
        ->when($version !== null, fn ($query) => $query->where('version_number', $version))
        ->orderByDesc('version_number')
        ->firstOrFail();
}

/** @return list<string> */
function technicalLines(ExperienceRevision $revision): array
{
    return explode("\n", technicalText()->technical($revision));
}

test('la revisión del acero inoxidable genera las líneas esperadas con máquina y Hatch', function () {
    $revision = technicalRevision('Marcado láser en acero inoxidable');

    expect($revision->laser_technology_id)->toBeNull()
        ->and(technicalLines($revision))->toBe([
            'Título: Marcado láser en acero inoxidable 304 - Códigos QR industriales',
            'Descripción: Marcado negro (annealing) de códigos QR sobre placas de acero inoxidable.',
            'Material: Metal (Acero inoxidable AISI 304, 1.5 mm)',
            'Tipo de trabajo: Marcado',
            'Tecnología: Fibra',
            'Máquina: Raycus 20W Fibra (JPT MOPA)',
            'Software: EzCad2',
            'Características del diseño: Código QR de 20 × 20 mm',
            'Parámetros: Potencia: 60 %; Velocidad: 800 mm/s; Frecuencia: 30 kHz; Ancho de pulso: 100 ns; Pasadas: 1; Enfoque: Superficie; Aire asistido: no',
            'Hatch Relleno principal (Define el contraste del QR.): Ángulo: 45°; Intervalo: 0.03 mm; Patrón: Bidireccional',
            'Hatch Pasada cruzada: Ángulo: 135°; Intervalo: 0.03 mm; Patrón: Bidireccional',
            'Resultado: Marcado negro de alto contraste (annealing), sin relieve, resistente a la corrosión. QR legible con un teléfono.',
            'Observaciones: Solo con láser de fibra o MOPA: el CO2 no marca acero sin recubrimiento. La frecuencia y el ancho de pulso son críticos. Desengrasar con alcohol antes.',
        ]);
});

test('sin máquina la tecnología sale de la revisión', function (string $title, string $technology) {
    $revision = technicalRevision($title);
    $lines = technicalLines($revision);

    expect($revision->machine_id)->toBeNull()
        ->and($lines)->toContain("Tecnología: {$technology}")
        ->and(collect($lines)->first(fn (string $line) => str_starts_with($line, 'Máquina:')))->toBeNull()
        ->and(technicalText()->machineLabel($revision))->toBeNull()
        ->and(technicalText()->technologyName($revision))->toBe($technology);
})->with([
    'cartón con diodo' => ['Corte y grabado en cartón', 'Diodo'],
    'vidrio con UV' => ['Marcado UV en vidrio', 'UV'],
]);

test('con máquina la tecnología sale de la máquina', function () {
    $revision = technicalRevision('Grabado fotográfico en madera de pino');

    expect(technicalText()->technologyName($revision))->toBe('Diodo')
        ->and(technicalText()->machineLabel($revision))->toBe('xTool D1 10W');
});

test('el material sin detalles no lleva paréntesis y el espesor no tiene ceros sobrantes', function () {
    $revision = technicalRevision('Grabado fotográfico en madera de pino');

    expect((string) $revision->material_thickness)->toBe('3.000')
        ->and(technicalText()->materialLabel($revision))->toBe('Madera (Pino, 3 mm)')
        ->and(technicalText()->materialLabel(technicalRevision('Grabado profundo en cuero')))->toBe('Cuero (Curtido vegetal, 2.5 mm)');

    // Sin variante, color ni espesor (en memoria, sin guardar).
    $revision->material_variant = null;
    $revision->material_color = null;
    $revision->material_thickness = null;

    expect(technicalText()->materialLabel($revision))->toBe('Madera');
});

test('los booleanos salen como sí o no y la observación del parámetro entre paréntesis', function () {
    expect(technicalText()->technical(technicalRevision('Grabado fotográfico en madera de pino')))
        ->toContain('Aire asistido: sí (Baja presión)')
        ->and(technicalText()->technical(technicalRevision('Marcado láser en acero inoxidable')))
        ->toContain('Aire asistido: no')
        ->not->toContain('Aire asistido: 0');
});

test('los parámetros y los bloques Hatch respetan display_order', function () {
    $revision = technicalRevision('Marcado láser en acero inoxidable');
    $expected = technicalText()->parameterLines($revision);

    // Las mismas colecciones en orden inverso: el texto no cambia.
    $revision->setRelation('technicalParameters', $revision->technicalParameters->reverse()->values());
    $revision->setRelation('hatchConfigurations', $revision->hatchConfigurations->reverse()->values());
    $revision->hatchConfigurations->each(fn ($block) => $block->setRelation('hatchParameters', $block->hatchParameters->reverse()->values()));

    expect(technicalText()->parameterLines($revision))->toBe($expected)
        ->and($expected[0])->toStartWith('Parámetros: Potencia: 60 %; Velocidad: 800 mm/s')
        ->and($expected[1])->toStartWith('Hatch Relleno principal');
});

test('omite las líneas vacías', function () {
    $lines = technicalLines(technicalRevision('Corte de papel kraft'));

    expect($lines)->not->toContain('')
        ->and(collect($lines)->filter(fn (string $line) => str_starts_with($line, 'Observaciones:')))->toBeEmpty()
        ->and(collect($lines)->filter(fn (string $line) => str_starts_with($line, 'Características del diseño:')))->toBeEmpty()
        ->and(collect($lines)->filter(fn (string $line) => str_starts_with($line, 'Hatch')))->toBeEmpty();
});

test('el texto no contiene datos personales, fotos, moderaciones, estados, fechas ni IDs', function () {
    $forbidden = [];

    foreach (User::all() as $user) {
        array_push($forbidden, $user->name, $user->last_name, $user->email);
    }
    foreach (Photo::all() as $photo) {
        array_push($forbidden, $photo->path, $photo->file_name, $photo->alt_text);
    }
    foreach (Moderation::all() as $moderation) {
        array_push($forbidden, $moderation->reason, $moderation->observation);
    }
    $forbidden = array_values(array_filter($forbidden, fn ($value) => is_string($value) && $value !== ''));

    $labels = ['Título', 'Descripción', 'Material', 'Tipo de trabajo', 'Tecnología', 'Máquina', 'Software',
        'Características del diseño', 'Parámetros', 'Hatch ', 'Resultado', 'Observaciones'];

    $revisions = ExperienceRevision::with(RevisionTechnicalText::eagerLoads())->get();

    expect($forbidden)->not->toBeEmpty()
        ->and($revisions->count())->toBeGreaterThan(15);

    foreach ($revisions as $revision) {
        $text = technicalText()->technical($revision);

        foreach ($forbidden as $value) {
            expect($text)->not->toContain($value);
        }

        // Solo líneas técnicas conocidas: ningún ID, estado, fecha ni dato ajeno.
        foreach (explode("\n", $text) as $line) {
            expect(collect($labels)->contains(fn (string $label) => str_starts_with($line, $label)))->toBeTrue();
        }

        expect($text)->not->toContain('approved', 'pending', 'rejected', '_id', (string) $revision->created_at);
    }
});

test('la revisión corregida usa las observaciones de la versión 2', function () {
    $first = technicalText()->technical(technicalRevision('Grabado en cerámica', 1));
    $second = technicalText()->technical(technicalRevision('Grabado en cerámica', 2));

    expect($second)->toContain('mascarilla FFP3')
        ->and($first)->not->toContain('mascarilla FFP3')
        ->and(Experience::whereHas('revisions', fn ($query) => $query->where('title', 'like', 'Grabado en cerámica%'))
            ->firstOrFail()->latestRevision?->version_number)->toBe(2);
});

test('con eagerLoads() technical() y summary() no hacen consultas adicionales', function () {
    $revisions = Experience::where('status', Experience::STATUS_APPROVED)
        ->with(['latestRevision' => fn ($query) => $query->with(RevisionTechnicalText::eagerLoads())])
        ->get()
        ->map(fn (Experience $experience) => $experience->latestRevision);

    expect($revisions)->toHaveCount(10);

    DB::flushQueryLog();
    DB::enableQueryLog();

    foreach ($revisions as $revision) {
        technicalText()->technical($revision);
        technicalText()->summary($revision);
    }

    expect(DB::getQueryLog())->toBe([]);
    DB::disableQueryLog();
});

test('summary() devuelve las claves esperadas y los mismos parámetros que parameterLines()', function () {
    $revision = technicalRevision('Marcado láser en acero inoxidable');
    $summary = technicalText()->summary($revision);

    expect(array_keys($summary))->toBe(['title', 'material', 'work_type', 'technology', 'machine', 'software', 'parameters'])
        ->and($summary)->toMatchArray([
            'title' => 'Marcado láser en acero inoxidable 304 - Códigos QR industriales',
            'material' => 'Metal (Acero inoxidable AISI 304, 1.5 mm)',
            'work_type' => 'Marcado',
            'technology' => 'Fibra',
            'machine' => 'Raycus 20W Fibra (JPT MOPA)',
            'software' => 'EzCad2',
        ])
        ->and($summary['parameters'])->toBe(technicalText()->parameterLines($revision))
        ->and($summary['parameters'])->toHaveCount(3);
});

test('la proyección de cobertura solo conserva componentes presentes en los campos seleccionados', function () {
    $revision = new ExperienceRevision([
        'title' => 'Ficha de objeto sintético', 'description' => 'Descripción sintética',
        'material_variant' => 'Variante A', 'design_characteristics' => 'Forma A',
    ]);
    $revision->setRelation('material', new Material(['name' => 'Sustrato A']));
    $revision->setRelation('workType', new WorkType(['name' => 'Corte']));
    $revision->setRelation('laserTechnology', new LaserTechnology(['name' => 'Técnica A']));
    $revision->setRelation('machine', null);
    $revision->setRelation('software', null);
    $revision->setRelation('technicalParameters', collect());
    $revision->setRelation('hatchConfigurations', collect());
    $technical = technicalText();
    $fields = $technical->contextFields($revision);
    $selected = array_intersect_key($fields, array_flip(['material', 'work_type']));

    expect($technical->coverageFacts($revision, $selected))->toMatchArray([
        'material' => 'Sustrato A', 'variant' => 'Variante A', 'work_type' => 'Corte',
        'technology' => null, 'description' => '', 'title' => '', 'design' => '',
    ])->and($technical->technical($revision))->toBe(implode("\n", array_map($technical->fieldLine(...), $fields)));

    $selected['material']['value'] = 'Sustrato A ([correo omitido])';

    expect($technical->coverageFacts($revision, $selected))->toMatchArray(['variant' => '', 'variant_unavailable' => true]);
});

test('es determinista', function () {
    $revision = technicalRevision('Grabado en cerámica');

    expect(technicalText()->technical($revision))->toBe(technicalText()->technical($revision))
        ->and(technicalText()->technical(technicalRevision('Grabado en cerámica')))->toBe(technicalText()->technical($revision));
});
