<?php

use App\Actions\Experiences\StoreHatchConfigurations;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('it stores hatch configurations with their parameters', function () {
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
        'title' => 'Prueba Hatch',
        'description' => 'Descripción inicial',
        'result' => 'Resultado inicial',
    ]);

    $configurations = app(StoreHatchConfigurations::class)->execute($revision, [
        [
            'name' => 'Hatch principal',
            'observation' => 'Configuración base',
            'display_order' => 1,
            'parameters' => [
                [
                    'name' => 'Distancia',
                    'value' => 0.08,
                    'unit' => 'mm',
                    'value_type' => 'number',
                    'display_order' => 1,
                ],
                [
                    'name' => 'Ángulo',
                    'value' => 0,
                    'unit' => '°',
                    'value_type' => 'number',
                    'display_order' => 2,
                ],
            ],
        ],
        [
            'name' => 'Hatch cruzado',
            'observation' => 'Segunda pasada',
            'display_order' => 2,
            'parameters' => [
                [
                    'name' => 'Distancia',
                    'value' => 0.10,
                    'unit' => 'mm',
                    'value_type' => 'number',
                    'display_order' => 1,
                ],
                [
                    'name' => 'Ángulo',
                    'value' => 90,
                    'unit' => '°',
                    'value_type' => 'number',
                    'display_order' => 2,
                ],
            ],
        ],
    ]);

    expect($configurations)->toHaveCount(2)
        ->and($configurations[0]->name)->toBe('Hatch principal')
        ->and($configurations[0]->hatchParameters)->toHaveCount(2)
        ->and($configurations[0]->hatchParameters[0]->name)->toBe('Distancia')
        ->and($configurations[0]->hatchParameters[0]->value)->toBe('0.08')
        ->and($configurations[1]->name)->toBe('Hatch cruzado')
        ->and($configurations[1]->hatchParameters)->toHaveCount(2)
        ->and($configurations[1]->hatchParameters[1]->value)->toBe('90');

    $this->assertDatabaseHas('hatch_configurations', [
        'experience_revision_id' => $revision->id,
        'name' => 'Hatch principal',
    ]);

    $this->assertDatabaseHas('hatch_parameters', [
        'name' => 'Distancia',
        'value' => '0.08',
        'unit' => 'mm',
        'value_type' => 'number',
    ]);
});

test('it replaces hatch configurations of the same revision', function () {
    $user = User::factory()->create();

    $material = Material::create([
        'name' => 'MDF',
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
        'title' => 'Reemplazo Hatch',
        'description' => 'Descripción inicial',
        'result' => 'Resultado inicial',
    ]);

    app(StoreHatchConfigurations::class)->execute($revision, [
        [
            'name' => 'Hatch inicial',
            'parameters' => [
                [
                    'name' => 'Ángulo',
                    'value' => 0,
                    'unit' => '°',
                    'value_type' => 'number',
                ],
            ],
        ],
    ]);

    app(StoreHatchConfigurations::class)->execute($revision, [
        [
            'name' => 'Hatch reemplazado',
            'parameters' => [
                [
                    'name' => 'Ángulo',
                    'value' => 45,
                    'unit' => '°',
                    'value_type' => 'number',
                ],
            ],
        ],
    ]);

    expect($revision->hatchConfigurations()->count())->toBe(1);

    $this->assertDatabaseMissing('hatch_configurations', [
        'experience_revision_id' => $revision->id,
        'name' => 'Hatch inicial',
    ]);

    $this->assertDatabaseHas('hatch_configurations', [
        'experience_revision_id' => $revision->id,
        'name' => 'Hatch reemplazado',
    ]);

    $this->assertDatabaseHas('hatch_parameters', [
        'name' => 'Ángulo',
        'value' => '45',
    ]);
});

test('hatch configurations remain independent between revisions', function () {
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

    app(StoreHatchConfigurations::class)->execute($firstRevision, [
        [
            'name' => 'Hatch V1',
            'parameters' => [
                [
                    'name' => 'Distancia',
                    'value' => 0.08,
                    'unit' => 'mm',
                    'value_type' => 'number',
                ],
            ],
        ],
    ]);

    app(StoreHatchConfigurations::class)->execute($secondRevision, [
        [
            'name' => 'Hatch V2',
            'parameters' => [
                [
                    'name' => 'Distancia',
                    'value' => 0.12,
                    'unit' => 'mm',
                    'value_type' => 'number',
                ],
            ],
        ],
    ]);

    expect($firstRevision->hatchConfigurations()->count())->toBe(1)
        ->and($secondRevision->hatchConfigurations()->count())->toBe(1)
        ->and($firstRevision->hatchConfigurations()->first()->name)->toBe('Hatch V1')
        ->and($secondRevision->hatchConfigurations()->first()->name)->toBe('Hatch V2');
});
