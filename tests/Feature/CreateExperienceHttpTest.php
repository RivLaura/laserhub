<?php

use App\Models\Experience;
use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

/**
 * @return array<string, mixed>
 */
function scrum211CreationPayload(): array
{
    $material = Material::firstOrCreate(
        ['name' => 'MDF HTTP creación'],
        ['active' => true]
    );

    $workType = WorkType::firstOrCreate(
        ['name' => 'Grabado HTTP creación'],
        ['active' => true]
    );

    $technology = LaserTechnology::firstOrCreate(
        ['name' => 'CO2 HTTP creación'],
        ['active' => true]
    );

    return [
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'laser_technology_id' => $technology->id,
        'title' => 'Grabado sobre MDF',
        'description' => 'Experiencia creada mediante HTTP.',
        'result' => 'Grabado realizado correctamente.',
    ];
}

test('verified user creates an experience through HTTP', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $response = $this->actingAs($user)
        ->postJson(
            route('experiences.own.store'),
            scrum211CreationPayload()
        );

    $response->assertCreated()
        ->assertJsonPath('experience.status', 'pending')
        ->assertJsonPath('revision.version_number', 1);

    $experienceId = $response->json('experience.id');
    $revisionId = $response->json('revision.id');

    $response->assertHeader(
        'Location',
        route('experiences.own.show', $experienceId)
    );

    $this->assertDatabaseHas('experiences', [
        'id' => $experienceId,
        'user_id' => $user->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $this->assertDatabaseHas('experience_revisions', [
        'id' => $revisionId,
        'experience_id' => $experienceId,
        'version_number' => 1,
        'title' => 'Grabado sobre MDF',
        'submitted_at' => null,
    ]);
});

test('creation uses machine technology without duplicating it', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $payload = scrum211CreationPayload();

    $machine = Machine::create([
        'name' => 'Máquina CO2 HTTP',
        'laser_technology_id' => $payload['laser_technology_id'],
        'active' => true,
    ]);

    unset($payload['laser_technology_id']);

    $payload['machine_id'] = $machine->id;

    $response = $this->actingAs($user)
        ->postJson(
            route('experiences.own.store'),
            $payload
        );

    $response->assertCreated();

    $this->assertDatabaseHas('experience_revisions', [
        'id' => $response->json('revision.id'),
        'machine_id' => $machine->id,
        'laser_technology_id' => null,
    ]);
});

test('invalid creation data returns validation errors without persisting', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $payload = scrum211CreationPayload();

    unset($payload['title']);

    $this->actingAs($user)
        ->postJson(route('experiences.own.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('title');

    $this->assertDatabaseCount('experiences', 0);
    $this->assertDatabaseCount('experience_revisions', 0);
});

test('inactive catalogs cannot be used for creation', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $payload = scrum211CreationPayload();

    Material::findOrFail($payload['material_id'])
        ->update(['active' => false]);

    $this->actingAs($user)
        ->postJson(route('experiences.own.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('material_id');

    $this->assertDatabaseCount('experiences', 0);
    $this->assertDatabaseCount('experience_revisions', 0);
});

test('request cannot spoof the owner or approval status', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $otherUser = User::factory()->create();

    $payload = scrum211CreationPayload();

    $payload['user_id'] = $otherUser->id;
    $payload['status'] = Experience::STATUS_APPROVED;
    $payload['version_number'] = 99;

    $response = $this->actingAs($owner)
        ->postJson(route('experiences.own.store'), $payload);

    $response->assertCreated()
        ->assertJsonPath('experience.status', 'pending')
        ->assertJsonPath('revision.version_number', 1);

    $this->assertDatabaseHas('experiences', [
        'id' => $response->json('experience.id'),
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $this->assertDatabaseHas('experience_revisions', [
        'id' => $response->json('revision.id'),
        'version_number' => 1,
    ]);
});

test('creation endpoint rejects guests and unauthorized users', function () {
    $payload = scrum211CreationPayload();
    $url = route('experiences.own.store');

    $this->postJson($url, $payload)
        ->assertUnauthorized();

    $unverified = User::factory()
        ->unverified()
        ->create();

    $unverified->assignRole('usuario');

    $this->actingAs($unverified)
        ->postJson($url, $payload)
        ->assertForbidden();

    $withoutPermissions = User::factory()->create();

    $this->actingAs($withoutPermissions)
        ->postJson($url, $payload)
        ->assertForbidden();

    $this->assertDatabaseCount('experiences', 0);
    $this->assertDatabaseCount('experience_revisions', 0);
});

test('creation returns descriptive and technical errors in one JSON response', function () {
    $user = User::factory()->create()->assignRole('usuario');

    $this->actingAs($user)
        ->postJson(route('experiences.own.store'), ['title' => ' ', 'material_id' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'title' => 'El campo título es obligatorio.',
            'description' => 'El campo descripción es obligatorio.',
            'result' => 'El campo resultado es obligatorio.',
            'material_id' => 'Debe seleccionar un material.',
            'work_type_id' => 'Debe seleccionar un tipo de trabajo.',
            'laser_technology_id' => 'Debe indicar una tecnología láser cuando no se selecciona una máquina.',
        ])
        ->assertJsonPath('message', 'Debe seleccionar un material. (y 5 errores más)');

    $this->assertDatabaseCount('experiences', 0);
    $this->assertDatabaseCount('experience_revisions', 0);
});
