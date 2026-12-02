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

function createScrum211TechnicalHttpFixture(): array
{
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $material = Material::firstOrCreate(
        ['name' => 'MDF información técnica HTTP'],
        ['active' => true]
    );

    $workType = WorkType::firstOrCreate(
        ['name' => 'Grabado información técnica HTTP'],
        ['active' => true]
    );

    $technology = LaserTechnology::firstOrCreate(
        ['name' => 'CO2 información técnica HTTP'],
        ['active' => true]
    );

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'laser_technology_id' => $technology->id,
        'title' => 'Experiencia técnica',
        'description' => 'Descripción original',
        'result' => 'Resultado original',
    ]);

    return [
        $owner,
        $experience,
        $revision,
        $material,
        $workType,
        $technology,
    ];
}

test('owner updates technical information using direct laser technology', function () {
    [
        $owner,
        $experience,
        $revision,
        $material,
        $workType,
        $technology,
    ] = createScrum211TechnicalHttpFixture();

    $this->actingAs($owner)
        ->putJson(
            route('experiences.own.revisions.technical.update', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ]),
            [
                'material_id' => $material->id,
                'material_color' => 'Negro',
                'material_thickness' => 3,
                'material_thickness_unit' => 'mm',
                'work_type_id' => $workType->id,
                'laser_technology_id' => $technology->id,
                'machine_id' => null,
                'observations' => 'Prueba técnica HTTP',
            ]
        )
        ->assertOk()
        ->assertJsonPath('revision.id', $revision->id)
        ->assertJsonPath('revision.material_color', 'Negro')
        ->assertJsonPath('revision.machine_id', null)
        ->assertJsonPath(
            'revision.laser_technology_id',
            $technology->id
        );

    $this->assertDatabaseHas('experience_revisions', [
        'id' => $revision->id,
        'material_color' => 'Negro',
        'laser_technology_id' => $technology->id,
        'machine_id' => null,
    ]);

    expect($revision->fresh()->title)
        ->toBe('Experiencia técnica');
});

test('machine selection uses its associated laser technology', function () {
    [
        $owner,
        $experience,
        $revision,
        $material,
        $workType,
        $technology,
    ] = createScrum211TechnicalHttpFixture();

    $machine = Machine::create([
        'name' => 'Máquina CO2 técnica HTTP',
        'laser_technology_id' => $technology->id,
        'active' => true,
    ]);

    $this->actingAs($owner)
        ->putJson(
            route('experiences.own.revisions.technical.update', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ]),
            [
                'material_id' => $material->id,
                'work_type_id' => $workType->id,
                'machine_id' => $machine->id,
            ]
        )
        ->assertOk()
        ->assertJsonPath('revision.machine_id', $machine->id)
        ->assertJsonPath('revision.laser_technology_id', null);

    $this->assertDatabaseHas('experience_revisions', [
        'id' => $revision->id,
        'machine_id' => $machine->id,
        'laser_technology_id' => null,
    ]);
});

test('invalid catalog cannot modify technical information', function () {
    [
        $owner,
        $experience,
        $revision,
        $material,
        $workType,
        $technology,
    ] = createScrum211TechnicalHttpFixture();

    $inactiveMaterial = Material::create([
        'name' => 'Material técnico inactivo',
        'active' => false,
    ]);

    $this->actingAs($owner)
        ->putJson(
            route('experiences.own.revisions.technical.update', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ]),
            [
                'material_id' => $inactiveMaterial->id,
                'work_type_id' => $workType->id,
                'laser_technology_id' => $technology->id,
            ]
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('material_id');

    expect($revision->fresh()->material_id)
        ->toBe($material->id);
});

test('technical update requires mandatory catalog selections', function () {
    [$owner, $experience, $revision] =
        createScrum211TechnicalHttpFixture();

    $this->actingAs($owner)
        ->putJson(
            route('experiences.own.revisions.technical.update', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ]),
            ['material_color' => 'Azul']
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'material_id',
            'work_type_id',
        ]);

    expect($revision->fresh()->material_color)
        ->toBeNull();
});

test('foreign users and mismatched revisions cannot update technical data', function () {
    [$owner, $experience, $revision] =
        createScrum211TechnicalHttpFixture();

    $other = User::factory()->create();
    $other->assignRole('usuario');

    $url = route('experiences.own.revisions.technical.update', [
        'experience' => $experience->id,
        'revision' => $revision->id,
    ]);

    $this->actingAs($other)
        ->putJson($url, ['material_color' => 'Cambio ajeno'])
        ->assertNotFound();

    $secondExperience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $this->actingAs($owner)
        ->putJson(
            route('experiences.own.revisions.technical.update', [
                'experience' => $secondExperience->id,
                'revision' => $revision->id,
            ]),
            ['material_color' => 'Cambio indebido']
        )
        ->assertNotFound();

    expect($revision->fresh()->material_color)
        ->toBeNull();
});

test('historical and submitted revisions reject technical updates', function () {
    [
        $owner,
        $experience,
        $original,
        $material,
        $workType,
        $technology,
    ] = createScrum211TechnicalHttpFixture();

    $current = $original->replicate();
    $current->version_number = 2;
    $current->save();

    $payload = [
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'laser_technology_id' => $technology->id,
        'material_color' => 'Cambio no permitido',
    ];

    $this->actingAs($owner)
        ->putJson(
            route('experiences.own.revisions.technical.update', [
                'experience' => $experience->id,
                'revision' => $original->id,
            ]),
            $payload
        )
        ->assertForbidden();

    $current->update(['submitted_at' => now()]);

    $this->putJson(
        route('experiences.own.revisions.technical.update', [
            'experience' => $experience->id,
            'revision' => $current->id,
        ]),
        $payload
    )->assertForbidden();

    expect($original->fresh()->material_color)
        ->toBeNull()
        ->and($current->fresh()->material_color)
        ->toBeNull();
});

test('technical endpoint requires authentication and verification', function () {
    [$owner, $experience, $revision] =
        createScrum211TechnicalHttpFixture();

    $url = route('experiences.own.revisions.technical.update', [
        'experience' => $experience->id,
        'revision' => $revision->id,
    ]);

    $this->putJson($url, [])
        ->assertUnauthorized();

    $owner->forceFill([
        'email_verified_at' => null,
    ])->save();

    $this->actingAs($owner)
        ->putJson($url, [])
        ->assertForbidden();
});

test('technical update ignores identity and descriptive fields', function () {
    [
        $owner,
        $experience,
        $revision,
        $material,
        $workType,
        $technology,
    ] = createScrum211TechnicalHttpFixture();

    $this->actingAs($owner)
        ->putJson(
            route('experiences.own.revisions.technical.update', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ]),
            [
                'material_id' => $material->id,
                'work_type_id' => $workType->id,
                'laser_technology_id' => $technology->id,
                'title' => 'Título manipulado',
                'status' => Experience::STATUS_APPROVED,
                'version_number' => 99,
                'user_id' => 999999,
            ]
        )
        ->assertOk();

    expect($revision->fresh()->title)
        ->toBe('Experiencia técnica')
        ->and($revision->fresh()->version_number)
        ->toBe(1)
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING)
        ->and($experience->fresh()->user_id)
        ->toBe($owner->id);
});

test('technical put clears omitted shared content and keeps descriptive fields', function () {
    [$owner, $experience, $revision, $material, $workType, $technology] = createScrum211TechnicalHttpFixture();
    $revision->update(['observations' => 'Observación previa', 'design_characteristics' => 'Diseño previo']);

    $this->actingAs($owner)->putJson(route('experiences.own.revisions.technical.update', [
        'experience' => $experience->id,
        'revision' => $revision->id,
    ]), [
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'laser_technology_id' => $technology->id,
    ])->assertOk()
        ->assertJsonPath('revision.observations', null)
        ->assertJsonPath('revision.design_characteristics', null);

    expect($revision->fresh()->title)->toBe('Experiencia técnica');
});
