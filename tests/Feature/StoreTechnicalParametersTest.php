<?php

use App\Actions\Experiences\StoreTechnicalParameters;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('it stores variable technical parameters for a revision', function () {
    $user = User::factory()->create();

    $material = Material::create([
        'name' => 'Acrílico',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado',
        'active' => true,
    ]);

    $experience = Experience::create([
        'user_id' => $user->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $revision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Prueba de parámetros',
        'description' => 'Descripción inicial',
        'result' => 'Resultado inicial',
    ]);

    $parameters = app(StoreTechnicalParameters::class)->execute($revision, [
        [
            'name' => 'Potencia',
            'value' => 60,
            'unit' => '%',
            'value_type' => 'number',
            'display_order' => 2,
        ],
        [
            'name' => 'Velocidad',
            'value' => 300,
            'unit' => 'mm/s',
            'value_type' => 'number',
            'observation' => 'Velocidad utilizada para grabado.',
            'display_order' => 1,
        ],
        [
            'name' => 'Modo aire',
            'value' => true,
            'value_type' => 'boolean',
            'display_order' => 3,
        ],
    ]);

    expect($parameters)->toHaveCount(3)
        ->and($parameters[0]->name)->toBe('Velocidad')
        ->and($parameters[0]->value)->toBe('300')
        ->and($parameters[0]->unit)->toBe('mm/s')
        ->and($parameters[1]->name)->toBe('Potencia')
        ->and($parameters[1]->value)->toBe('60')
        ->and($parameters[1]->unit)->toBe('%')
        ->and($parameters[2]->name)->toBe('Modo aire')
        ->and($parameters[2]->value)->toBe('1')
        ->and($parameters[2]->unit)->toBeNull();

    $this->assertDatabaseHas('technical_parameters', [
        'experience_revision_id' => $revision->id,
        'name' => 'Potencia',
        'value' => '60',
        'unit' => '%',
        'value_type' => 'number',
    ]);

    $this->assertDatabaseHas('technical_parameters', [
        'experience_revision_id' => $revision->id,
        'name' => 'Velocidad',
        'value' => '300',
        'unit' => 'mm/s',
        'value_type' => 'number',
    ]);
});

test('it replaces the parameter set of the same revision', function () {
    $user = User::factory()->create();

    $material = Material::create([
        'name' => 'MDF',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Corte',
        'active' => true,
    ]);

    $experience = Experience::create([
        'user_id' => $user->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $revision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Prueba reemplazo',
        'description' => 'Descripción inicial',
        'result' => 'Resultado inicial',
    ]);

    app(StoreTechnicalParameters::class)->execute($revision, [
        [
            'name' => 'Potencia',
            'value' => 50,
            'unit' => '%',
            'value_type' => 'number',
        ],
        [
            'name' => 'Velocidad',
            'value' => 200,
            'unit' => 'mm/s',
            'value_type' => 'number',
        ],
    ]);

    app(StoreTechnicalParameters::class)->execute($revision, [
        [
            'name' => 'Frecuencia',
            'value' => 20,
            'unit' => 'kHz',
            'value_type' => 'number',
        ],
    ]);

    expect($revision->technicalParameters()->count())->toBe(1);

    $this->assertDatabaseMissing('technical_parameters', [
        'experience_revision_id' => $revision->id,
        'name' => 'Potencia',
    ]);

    $this->assertDatabaseMissing('technical_parameters', [
        'experience_revision_id' => $revision->id,
        'name' => 'Velocidad',
    ]);

    $this->assertDatabaseHas('technical_parameters', [
        'experience_revision_id' => $revision->id,
        'name' => 'Frecuencia',
        'value' => '20',
        'unit' => 'kHz',
    ]);
});

test('parameters remain independent between revisions', function () {
    $user = User::factory()->create();

    $material = Material::create([
        'name' => 'Madera',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado',
        'active' => true,
    ]);

    $experience = Experience::create([
        'user_id' => $user->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $firstRevision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Versión 1',
        'description' => 'Primera versión',
        'result' => 'Resultado inicial',
    ]);

    $secondRevision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 2,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Versión 2',
        'description' => 'Segunda versión',
        'result' => 'Resultado inicial',
    ]);

    app(StoreTechnicalParameters::class)->execute($firstRevision, [
        [
            'name' => 'Potencia',
            'value' => 40,
            'unit' => '%',
            'value_type' => 'number',
        ],
    ]);

    app(StoreTechnicalParameters::class)->execute($secondRevision, [
        [
            'name' => 'Potencia',
            'value' => 70,
            'unit' => '%',
            'value_type' => 'number',
        ],
        [
            'name' => 'Velocidad',
            'value' => 250,
            'unit' => 'mm/s',
            'value_type' => 'number',
        ],
    ]);

    expect($firstRevision->technicalParameters()->count())->toBe(1)
        ->and($secondRevision->technicalParameters()->count())->toBe(2)
        ->and($firstRevision->technicalParameters()->first()->value)->toBe('40')
        ->and($secondRevision->technicalParameters()->where('name', 'Potencia')->first()->value)->toBe('70');
});
