
<?php

use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\Software;
use App\Models\WorkType;
use App\Validators\ExperienceTechnicalDataValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/**
 * Prepara catálogos válidos para las pruebas.
 *
 * @return array<string, mixed>
 */
function makeScrum208TechnicalFixture(): array
{
    $material = Material::create([
        'name' => 'Acrílico',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado',
        'active' => true,
    ]);

    $technology = LaserTechnology::create([
        'name' => 'CO2',
        'active' => true,
    ]);

    $machine = Machine::create([
        'name' => 'Máquina CO2',
        'laser_technology_id' => $technology->id,
        'active' => true,
    ]);

    $software = Software::create([
        'name' => 'LightBurn',
        'active' => true,
    ]);

    return [
        'material' => $material,
        'workType' => $workType,
        'technology' => $technology,
        'machine' => $machine,
        'software' => $software,
        'data' => [
            'material_id' => $material->id,
            'work_type_id' => $workType->id,
            'laser_technology_id' => $technology->id,
        ],
    ];
}

/**
 * Comprueba que una validación rechace el campo esperado.
 *
 * @param  array<string, mixed>  $data
 */
function assertScrum208ValidationError(
    array $data,
    string $field
): void {
    try {
        app(ExperienceTechnicalDataValidator::class)
            ->validate($data);

        throw new RuntimeException(
            "Se esperaba un error de validación en {$field}."
        );
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
    }
}

test('accepts an active laser technology without a machine', function () {
    $fixture = makeScrum208TechnicalFixture();

    $validated = app(ExperienceTechnicalDataValidator::class)
        ->validate($fixture['data']);

    expect($validated['material_id'])->toBe($fixture['material']->id)
        ->and($validated['work_type_id'])->toBe($fixture['workType']->id)
        ->and($validated['laser_technology_id'])
        ->toBe($fixture['technology']->id)
        ->and($validated['machine_id'] ?? null)->toBeNull();
});

test('uses the machine as the technology source without redundancy', function () {
    $fixture = makeScrum208TechnicalFixture();

    $validated = app(ExperienceTechnicalDataValidator::class)
        ->validate([
            ...$fixture['data'],
            'machine_id' => $fixture['machine']->id,
        ]);

    expect($validated['machine_id'])->toBe($fixture['machine']->id)
        ->and($validated['laser_technology_id'])->toBeNull();
});

test('rejects a laser technology incompatible with the machine', function () {
    $fixture = makeScrum208TechnicalFixture();

    $differentTechnology = LaserTechnology::create([
        'name' => 'Fibra',
        'active' => true,
    ]);

    assertScrum208ValidationError([
        ...$fixture['data'],
        'machine_id' => $fixture['machine']->id,
        'laser_technology_id' => $differentTechnology->id,
    ], 'laser_technology_id');
});

test('requires laser technology when no machine is selected', function () {
    $fixture = makeScrum208TechnicalFixture();

    $data = $fixture['data'];

    unset($data['laser_technology_id']);

    assertScrum208ValidationError(
        $data,
        'laser_technology_id'
    );
});

test('rejects inactive technical catalogs', function (
    string $field,
    string $modelKey
) {
    $fixture = makeScrum208TechnicalFixture();

    $fixture[$modelKey]->update(['active' => false]);

    $data = $fixture['data'];

    if ($field === 'machine_id') {
        $data['machine_id'] = $fixture['machine']->id;
    }

    if ($field === 'software_id') {
        $data['software_id'] = $fixture['software']->id;
    }

    assertScrum208ValidationError($data, $field);
})->with([
    'inactive material' => ['material_id', 'material'],
    'inactive work type' => ['work_type_id', 'workType'],
    'inactive technology' => ['laser_technology_id', 'technology'],
    'inactive machine' => ['machine_id', 'machine'],
    'inactive software' => ['software_id', 'software'],
]);

test('rejects a machine with an inactive laser technology', function () {
    $fixture = makeScrum208TechnicalFixture();

    $fixture['technology']->update(['active' => false]);

    assertScrum208ValidationError([
        ...$fixture['data'],
        'machine_id' => $fixture['machine']->id,
    ], 'laser_technology_id');
});

test('rejects invalid material thickness', function (
    array $changes,
    string $field
) {
    $fixture = makeScrum208TechnicalFixture();

    assertScrum208ValidationError([
        ...$fixture['data'],
        ...$changes,
    ], $field);
})->with([
    'negative thickness' => [
        [
            'material_thickness' => -2,
            'material_thickness_unit' => 'mm',
        ],
        'material_thickness',
    ],
    'missing thickness unit' => [
        [
            'material_thickness' => 3,
        ],
        'material_thickness_unit',
    ],
    'too many decimal places' => [
        [
            'material_thickness' => '3.1234',
            'material_thickness_unit' => 'mm',
        ],
        'material_thickness',
    ],
]);
