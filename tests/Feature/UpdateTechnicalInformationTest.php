<?php

use App\Actions\Experiences\UpdateTechnicalInformation;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('it persists technical information in the experience revision', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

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

    $updatedRevision = app(UpdateTechnicalInformation::class)->execute($user, $revision, [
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

test('it rejects a laser technology that does not match the selected machine', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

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

    try {
        app(UpdateTechnicalInformation::class)->execute($user, $revision, [
            'material_id' => $material->id,
            'work_type_id' => $workType->id,
            'machine_id' => $machine->id,
            'laser_technology_id' => $differentTechnology->id,
        ]);

        $this->fail('Se esperaba una excepción de validación.');
    } catch (ValidationException $exception) {
        expect($exception->errors())
            ->toHaveKey('laser_technology_id')
            ->and($exception->errors()['laser_technology_id'][0])
            ->toBe('La tecnología láser seleccionada no corresponde a la tecnología de la máquina.');
    }

    expect($revision->refresh()->machine_id)->toBeNull()
        ->and($revision->laser_technology_id)->toBeNull();
});

test('updating one revision does not modify another revision of the same experience', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $material = Material::create([
        'name' => 'MDF',
        'active' => true,
    ]);

    $laserTechnology = LaserTechnology::create([
        'name' => 'CO2',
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

    app(UpdateTechnicalInformation::class)->execute($user, $secondRevision, [
        'material_id' => $material->id,
        'material_color' => 'Negro',
        'material_thickness' => 5,
        'material_thickness_unit' => 'mm',
        'work_type_id' => $workType->id,
        'laser_technology_id' => $laserTechnology->id,
    ]);

    expect($firstRevision->refresh()->material_color)->toBe('Natural')
        ->and($firstRevision->material_thickness)->toBeNull()
        ->and($secondRevision->refresh()->material_color)->toBe('Negro')
        ->and($secondRevision->material_thickness)->toBe('5.000');
});

test('it requires a laser technology when no machine is selected', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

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
        'title' => 'Prueba sin tecnología',
        'description' => 'Descripción inicial',
        'result' => 'Resultado inicial',
    ]);

    try {
        app(UpdateTechnicalInformation::class)->execute($user, $revision, [
            'material_id' => $material->id,
            'work_type_id' => $workType->id,
        ]);

        $this->fail('Se esperaba una excepción de validación.');
    } catch (ValidationException $exception) {
        expect($exception->errors())
            ->toHaveKey('laser_technology_id')
            ->and($exception->errors()['laser_technology_id'][0])
            ->toBe('Debe indicar una tecnología láser cuando no se selecciona una máquina.');
    }
});

test('it rejects an invalid material', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $material = Material::create([
        'name' => 'Madera',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Corte',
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
        'title' => 'Prueba material inválido',
        'description' => 'Descripción inicial',
        'result' => 'Resultado inicial',
    ]);

    try {
        app(UpdateTechnicalInformation::class)->execute($user, $revision, [
            'material_id' => 999999,
            'work_type_id' => $workType->id,
            'laser_technology_id' => $laserTechnology->id,
        ]);

        $this->fail('Se esperaba una excepción de validación.');
    } catch (ValidationException $exception) {
        expect($exception->errors())
            ->toHaveKey('material_id')
            ->and($exception->errors()['material_id'][0])
            ->toBe('El material seleccionado no existe o está inactivo.');
    }
});

function createRevisionForTechnicalAuthorizationTest(
    User $owner
): ExperienceRevision {
    $material = Material::create([
        'name' => 'Material para autorización técnica',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Trabajo para autorización técnica',
        'active' => true,
    ]);

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    return $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Experiencia técnica',
        'description' => 'Descripción inicial',
        'result' => 'Resultado inicial',
    ]);
}

test('another user cannot update technical information', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $otherUser = User::factory()->create();
    $otherUser->assignRole('usuario');

    $revision = createRevisionForTechnicalAuthorizationTest($owner);

    expect(
        fn () => app(UpdateTechnicalInformation::class)->execute(
            $otherUser,
            $revision,
            ['material_color' => 'Cambio indebido']
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->fresh()->material_color)->toBeNull();
});

test('historical revision technical information cannot be modified', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $historicalRevision = createRevisionForTechnicalAuthorizationTest($owner);

    $currentRevision = $historicalRevision->replicate();
    $currentRevision->version_number = 2;
    $currentRevision->save();

    expect(
        fn () => app(UpdateTechnicalInformation::class)->execute(
            $owner,
            $historicalRevision,
            ['material_color' => 'Modificación histórica']
        )
    )->toThrow(AuthorizationException::class);

    expect($historicalRevision->fresh()->material_color)->toBeNull();
});

test('submitted revision technical information cannot be modified', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $revision = createRevisionForTechnicalAuthorizationTest($user);

    $technology = LaserTechnology::create([
        'name' => 'CO2 para revisión enviada',
        'active' => true,
    ]);

    $revision->update([
        'submitted_at' => now(),
    ]);

    expect(
        fn () => app(UpdateTechnicalInformation::class)->execute(
            $user,
            $revision,
            [
                'material_id' => $revision->material_id,
                'work_type_id' => $revision->work_type_id,
                'laser_technology_id' => $technology->id,
                'material_color' => 'Cambio indebido',
            ]
        )
    )->toThrow(AuthorizationException::class);

    $revision->refresh();

    expect($revision->material_color)->toBeNull()
        ->and($revision->laser_technology_id)->toBeNull()
        ->and($revision->submitted_at)->not->toBeNull();
});
