<?php

use App\Actions\Experiences\CreateExperience;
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

test('it creates an experience with its first revision', function () {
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

    $experience = app(CreateExperience::class)->execute($user, [
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'laser_technology_id' => $laserTechnology->id,
        'title' => 'Grabado sobre acrílico',
        'description' => 'Primera experiencia creada desde la acción.',
        'result' => 'Resultado satisfactorio.',
    ]);

    expect($experience)
        ->toBeInstanceOf(Experience::class)
        ->and($experience->user->is($user))->toBeTrue()
        ->and($experience->status)->toBe('pending')
        ->and($experience->revisions)->toHaveCount(1);

    $revision = $experience->revisions->first();

    expect($revision)
        ->toBeInstanceOf(ExperienceRevision::class)
        ->and($revision->experience->is($experience))->toBeTrue()
        ->and($revision->version_number)->toBe(1)
        ->and($revision->title)->toBe('Grabado sobre acrílico')
        ->and($revision->material->is($material))->toBeTrue()
        ->and($revision->workType->is($workType))->toBeTrue()
        ->and($revision->laserTechnology->is($laserTechnology))->toBeTrue();

    $this->assertDatabaseHas('experiences', [
        'id' => $experience->id,
        'user_id' => $user->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $this->assertDatabaseHas('experience_revisions', [
        'experience_id' => $experience->id,
        'version_number' => 1,
        'title' => 'Grabado sobre acrílico',
    ]);
});

test('it rejects an invalid technology without creating an experience', function () {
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

    expect(fn () => app(CreateExperience::class)->execute($user, [
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'laser_technology_id' => 999999,
        'title' => 'Experiencia inválida',
        'description' => 'Debe fallar por FK inexistente.',
        'result' => 'No debe persistirse.',
    ]))->toThrow(ValidationException::class);

    expect(Experience::query()->count())->toBe(0)
        ->and(ExperienceRevision::query()->count())->toBe(0);
});

test('users without permission cannot create experiences', function () {
    $user = User::factory()->create();

    expect(
        fn () => app(CreateExperience::class)->execute(
            $user,
            []
        )
    )->toThrow(AuthorizationException::class);

    $this->assertDatabaseCount('experiences', 0);
    $this->assertDatabaseCount('experience_revisions', 0);
});

test('unverified users cannot create experiences', function () {
    $user = User::factory()->unverified()->create();
    $user->assignRole('usuario');

    expect(
        fn () => app(CreateExperience::class)->execute(
            $user,
            []
        )
    )->toThrow(AuthorizationException::class);

    $this->assertDatabaseCount('experiences', 0);
    $this->assertDatabaseCount('experience_revisions', 0);
});

test('creation uses the selected machine without duplicating its technology', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $material = Material::create([
        'name' => 'MDF',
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

    $experience = app(CreateExperience::class)->execute($user, [
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'machine_id' => $machine->id,
        'title' => 'Grabado en MDF',
        'description' => 'Experiencia con máquina registrada.',
        'result' => 'Resultado satisfactorio.',
    ]);

    $revision = $experience->revisions()->firstOrFail();

    expect($revision->machine_id)->toBe($machine->id)
        ->and($revision->laser_technology_id)->toBeNull()
        ->and($revision->machine->laserTechnology->id)
        ->toBe($technology->id);
});

test('creation rejects an inactive material without persisting records', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $material = Material::create([
        'name' => 'Material inactivo',
        'active' => false,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado',
        'active' => true,
    ]);

    $technology = LaserTechnology::create([
        'name' => 'CO2',
        'active' => true,
    ]);

    try {
        app(CreateExperience::class)->execute($user, [
            'material_id' => $material->id,
            'work_type_id' => $workType->id,
            'laser_technology_id' => $technology->id,
            'title' => 'Experiencia inválida',
            'description' => 'Material inactivo.',
            'result' => 'No debe guardarse.',
        ]);

        $this->fail('Se esperaba un error de validación.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('material_id');
    }

    $this->assertDatabaseCount('experiences', 0);
    $this->assertDatabaseCount('experience_revisions', 0);
});

test('creation rejects missing descriptive content', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $material = Material::create([
        'name' => 'Acrílico',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Corte',
        'active' => true,
    ]);

    $technology = LaserTechnology::create([
        'name' => 'CO2',
        'active' => true,
    ]);

    try {
        app(CreateExperience::class)->execute($user, [
            'material_id' => $material->id,
            'work_type_id' => $workType->id,
            'laser_technology_id' => $technology->id,
            'description' => 'Descripción válida.',
            'result' => 'Resultado válido.',
        ]);

        $this->fail('Se esperaba un error de validación.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('title');
    }

    $this->assertDatabaseCount('experiences', 0);
    $this->assertDatabaseCount('experience_revisions', 0);
});

test('creation reports independent errors together and only compares valid equipment references', function (string $reference, string $equipmentField, bool $incompatible) {
    $user = User::factory()->create()->assignRole('usuario');
    $workType = WorkType::create(['name' => 'Corte', 'active' => true]);
    $machineTechnology = LaserTechnology::create(['name' => 'CO2', 'active' => true]);
    $selectedTechnology = LaserTechnology::create(['name' => 'Fibra', 'active' => true]);
    $machine = Machine::create([
        'name' => 'Máquina CO2',
        'laser_technology_id' => $machineTechnology->id,
        'active' => true,
    ]);

    $data = [
        'description' => '',
        'result' => '',
        'work_type_id' => $workType->id,
        'machine_id' => $reference === 'machine' ? 'invalid' : $machine->id,
        'laser_technology_id' => $reference === 'technology' ? $selectedTechnology->id + 1000 : $selectedTechnology->id,
    ];

    try {
        app(CreateExperience::class)->execute($user, $data);

        $this->fail('Se esperaba un error de validación.');
    } catch (ValidationException $exception) {
        $errors = $exception->errors();
        $compatibilityMessage = 'La tecnología láser seleccionada no corresponde a la tecnología de la máquina.';
        expect(array_keys($errors))->toEqualCanonicalizing(['title', 'description', 'result', 'material_id', $equipmentField]);
        expect($errors[$equipmentField])->toHaveCount(1);
        expect(in_array($compatibilityMessage, $errors[$equipmentField], true))->toBe($incompatible);
    }

    $this->assertDatabaseCount('experiences', 0);
    $this->assertDatabaseCount('experience_revisions', 0);
})->with([
    'valid incompatible references' => ['valid', 'laser_technology_id', true],
    'invalid machine identifier' => ['machine', 'machine_id', false],
    'nonexistent technology' => ['technology', 'laser_technology_id', false],
]);
