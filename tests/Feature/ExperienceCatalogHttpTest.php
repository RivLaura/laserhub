
<?php

use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\Software;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('verified user receives active catalogs through HTTP', function () {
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

    WorkType::create([
        'name' => 'Grabado',
        'active' => true,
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
        'laser_technology_id' => $technology->id,
        'active' => true,
    ]);

    Machine::create([
        'name' => 'Máquina no disponible',
        'laser_technology_id' => $inactiveTechnology->id,
        'active' => true,
    ]);

    Software::create([
        'name' => 'LightBurn',
        'active' => true,
    ]);

    Software::create([
        'name' => 'Software inactivo',
        'active' => false,
    ]);

    $response = $this->actingAs($user)
        ->getJson(route('experiences.catalogs.index'));

    $response->assertOk()
        ->assertJsonStructure([
            'materials',
            'work_types',
            'laser_technologies',
            'machines',
            'software',
        ])
        ->assertJsonCount(1, 'materials')
        ->assertJsonCount(1, 'work_types')
        ->assertJsonCount(1, 'laser_technologies')
        ->assertJsonCount(1, 'machines')
        ->assertJsonCount(1, 'software')
        ->assertJsonPath('materials.0.id', $material->id)
        ->assertJsonPath('machines.0.id', $machine->id)
        ->assertJsonPath(
            'machines.0.laser_technology.id',
            $technology->id
        );

    $response->assertJsonMissing([
        'name' => 'Material inactivo',
    ]);
});

test('catalog endpoint allows direct technology selection without a machine', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $technology = LaserTechnology::create([
        'name' => 'CO2',
        'active' => true,
    ]);

    $this->actingAs($user)
        ->getJson(route('experiences.catalogs.index'))
        ->assertOk()
        ->assertJsonPath(
            'laser_technologies.0.id',
            $technology->id
        )
        ->assertJsonCount(0, 'machines');
});

test('catalog endpoint rejects unauthorized access', function () {
    $url = route('experiences.catalogs.index');

    $this->getJson($url)->assertUnauthorized();

    $unverified = User::factory()->unverified()->create();
    $unverified->assignRole('usuario');

    $this->actingAs($unverified)
        ->getJson($url)
        ->assertForbidden();

    $withoutPermissions = User::factory()->create();

    $this->actingAs($withoutPermissions)
        ->getJson($url)
        ->assertForbidden();
});
