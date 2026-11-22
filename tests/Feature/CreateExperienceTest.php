<?php

use App\Actions\Experiences\CreateExperience;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\LaserTechnology;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;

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

test('it rolls back the experience when the first revision cannot be created', function () {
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
    ]))->toThrow(QueryException::class);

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
