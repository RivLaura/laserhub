<?php

use App\Actions\Experiences\ListExperienceFormCatalogs;
use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\Software;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('returns only active and valid catalogs', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $material = Material::create([
        'name' => 'MDF',
        'active' => true,
    ]);

    Material::create([
        'name' => 'Material inactivo',
        'active' => false,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado',
        'active' => true,
    ]);

    WorkType::create([
        'name' => 'Trabajo inactivo',
        'active' => false,
    ]);

    $technology = LaserTechnology::create([
        'name' => 'Fibra',
        'active' => true,
    ]);

    $inactiveTechnology = LaserTechnology::create([
        'name' => 'Tecnología inactiva',
        'active' => false,
    ]);

    $machine = Machine::create([
        'name' => 'Máquina de fibra',
        'brand' => 'Marca de prueba',
        'nominal_power' => '30W',
        'laser_technology_id' => $technology->id,
        'active' => true,
    ]);

    Machine::create([
        'name' => 'Máquina inactiva',
        'laser_technology_id' => $technology->id,
        'active' => false,
    ]);

    Machine::create([
        'name' => 'Máquina con tecnología inactiva',
        'laser_technology_id' => $inactiveTechnology->id,
        'active' => true,
    ]);

    $software = Software::create([
        'name' => 'LightBurn',
        'version' => '1.0',
        'active' => true,
    ]);

    Software::create([
        'name' => 'Software inactivo',
        'active' => false,
    ]);

    $catalogs = app(ListExperienceFormCatalogs::class)
        ->execute($user);

    expect($catalogs)->toHaveKeys([
        'materials',
        'work_types',
        'laser_technologies',
        'machines',
        'software',
    ]);

    expect($catalogs['materials']->modelKeys())
        ->toBe([$material->id])
        ->and($catalogs['work_types']->modelKeys())
        ->toBe([$workType->id])
        ->and($catalogs['laser_technologies']->modelKeys())
        ->toBe([$technology->id])
        ->and($catalogs['machines']->modelKeys())
        ->toBe([$machine->id])
        ->and($catalogs['software']->modelKeys())
        ->toBe([$software->id]);

    $selectedMachine = $catalogs['machines']->first();

    expect($selectedMachine)->not->toBeNull()
        ->and($selectedMachine->relationLoaded('laserTechnology'))
        ->toBeTrue()
        ->and($selectedMachine->laserTechnology->id)
        ->toBe($technology->id)
        ->and($selectedMachine->brand)
        ->toBe('Marca de prueba')
        ->and($selectedMachine->nominal_power)
        ->toBe('30W');
});

test('allows selecting an active technology without a machine', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $technology = LaserTechnology::create([
        'name' => 'CO2',
        'active' => true,
    ]);

    $catalogs = app(ListExperienceFormCatalogs::class)
        ->execute($user);

    expect($catalogs['laser_technologies']->modelKeys())
        ->toBe([$technology->id])
        ->and($catalogs['machines'])
        ->toBeEmpty();
});

test('returns catalogs ordered alphabetically', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    Material::create([
        'name' => 'Vidrio',
        'active' => true,
    ]);

    Material::create([
        'name' => 'Acrílico',
        'active' => true,
    ]);

    Material::create([
        'name' => 'MDF',
        'active' => true,
    ]);

    $catalogs = app(ListExperienceFormCatalogs::class)
        ->execute($user);

    expect($catalogs['materials']->pluck('name')->all())
        ->toBe([
            'Acrílico',
            'MDF',
            'Vidrio',
        ]);
});

test('catalog access requires verification and appropriate permissions', function () {
    $action = app(ListExperienceFormCatalogs::class);

    $verifiedUser = User::factory()->create();
    $verifiedUser->assignRole('usuario');

    $editOnlyUser = User::factory()->create();
    $editOnlyUser->givePermissionTo('experiences.update-own');

    $unverifiedUser = User::factory()->unverified()->create();
    $unverifiedUser->assignRole('usuario');

    $withoutPermissions = User::factory()->create();

    expect($action->execute($verifiedUser))
        ->toHaveKey('materials');

    expect($action->execute($editOnlyUser))
        ->toHaveKey('materials');

    expect(
        fn () => $action->execute($unverifiedUser)
    )->toThrow(AuthorizationException::class);

    expect(
        fn () => $action->execute($withoutPermissions)
    )->toThrow(AuthorizationException::class);
});
