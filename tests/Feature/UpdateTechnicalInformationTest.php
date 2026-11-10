<?php

use App\Actions\Experiences\UpdateTechnicalInformation;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('it persists technical information in the experience revision', function () {
    $user = User::factory()->create();

    $material = Material::create([
        'name' => 'Acrílico',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado',
        'active' => true,
    ]);

    $laserTechnology = LaserTechnology::create([
        'name' => 'CO2',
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
        'title' => 'Prueba técnica',
        'description' => 'Descripción inicial',
        'result' => 'Resultado inicial',
    ]);

    $updatedRevision = app(UpdateTechnicalInformation::class)->execute($revision, [
        'material_id' => $material->id,
        'material_color' => 'Rojo',
        'material_variant' => 'Transparente',
        'material_thickness' => 3,
        'material_thickness_unit' => 'mm',
        'work_type_id' => $workType->id,
        'laser_technology_id' => $laserTechnology->id,
        'observations' => 'Prueba realizada con baja potencia.',
        'design_characteristics' => 'Diseño vectorial simple.',
    ]);

    expect($updatedRevision->material_id)->toBe($material->id)
        ->and($updatedRevision->material_color)->toBe('Rojo')
        ->and($updatedRevision->material_variant)->toBe('Transparente')
        ->and($updatedRevision->material_thickness)->toBe('3.000')
        ->and($updatedRevision->material_thickness_unit)->toBe('mm')
        ->and($updatedRevision->work_type_id)->toBe($workType->id)
        ->and($updatedRevision->laser_technology_id)->toBe($laserTechnology->id)
        ->and($updatedRevision->machine_id)->toBeNull()
        ->and($updatedRevision->observations)->toBe('Prueba realizada con baja potencia.')
        ->and($updatedRevision->design_characteristics)->toBe('Diseño vectorial simple.');

    expect(Material::query()->count())->toBe(1);

    $this->assertDatabaseHas('experience_revisions', [
        'id' => $revision->id,
        'material_id' => $material->id,
        'material_color' => 'Rojo',
        'material_variant' => 'Transparente',
        'material_thickness_unit' => 'mm',
        'laser_technology_id' => $laserTechnology->id,
        'machine_id' => null,
    ]);
});

test('it derives laser technology from the selected machine', function () {
    $user = User::factory()->create();

    $material = Material::create([
        'name' => 'Madera',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Corte',
        'active' => true,
    ]);

    $machineTechnology = LaserTechnology::create([
        'name' => 'CO2',
        'active' => true,
    ]);

    $differentTechnology = LaserTechnology::create([
        'name' => 'Fibra',
        'active' => true,
    ]);

    $machine = Machine::create([
        'laser_technology_id' => $machineTechnology->id,
        'name' => 'Máquina CO2',
        'brand' => 'Test',
        'nominal_power' => 60,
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
        'title' => 'Prueba con máquina',
        'description' => 'Descripción inicial',
        'result' => 'Resultado inicial',
    ]);

    $updatedRevision = app(UpdateTechnicalInformation::class)->execute($revision, [
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'machine_id' => $machine->id,
        'laser_technology_id' => $differentTechnology->id,
    ]);

    expect($updatedRevision->machine_id)->toBe($machine->id)
        ->and($updatedRevision->laser_technology_id)->toBe($machineTechnology->id)
        ->and($updatedRevision->laser_technology_id)->not->toBe($differentTechnology->id);

    $this->assertDatabaseHas('experience_revisions', [
        'id' => $revision->id,
        'machine_id' => $machine->id,
        'laser_technology_id' => $machineTechnology->id,
    ]);
});

test('updating one revision does not modify another revision of the same experience', function () {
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

    $firstRevision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'material_color' => 'Natural',
        'work_type_id' => $workType->id,
        'title' => 'Versión 1',
        'description' => 'Primera versión',
        'result' => 'Resultado inicial',
    ]);

    $secondRevision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 2,
        'material_id' => $material->id,
        'material_color' => 'Natural',
        'work_type_id' => $workType->id,
        'title' => 'Versión 2',
        'description' => 'Segunda versión',
        'result' => 'Resultado inicial',
    ]);

    app(UpdateTechnicalInformation::class)->execute($secondRevision, [
        'material_id' => $material->id,
        'material_color' => 'Negro',
        'material_thickness' => 5,
        'material_thickness_unit' => 'mm',
        'work_type_id' => $workType->id,
    ]);

    expect($firstRevision->refresh()->material_color)->toBe('Natural')
        ->and($firstRevision->material_thickness)->toBeNull()
        ->and($secondRevision->refresh()->material_color)->toBe('Negro')
        ->and($secondRevision->material_thickness)->toBe('5.000');
});
