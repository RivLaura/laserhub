<?php

use App\Models\Experience;
use App\Models\LaserTechnology;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

/**
 * @return array<int, mixed>
 */
function createScrum211ApprovedVersionFixture(): array
{
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $material = Material::firstOrCreate(
        ['name' => 'MDF versión aprobada HTTP'],
        ['active' => true]
    );

    $workType = WorkType::firstOrCreate(
        ['name' => 'Grabado versión aprobada HTTP'],
        ['active' => true]
    );

    $technology = LaserTechnology::firstOrCreate(
        ['name' => 'CO2 versión aprobada HTTP'],
        ['active' => true]
    );

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_APPROVED,
    ]);

    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'laser_technology_id' => $technology->id,
        'title' => 'Versión aprobada',
        'description' => 'Descripción original',
        'result' => 'Resultado original',
        'submitted_at' => now(),
    ]);

    $revision->moderations()->create([
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);

    return [$owner, $experience, $revision];
}

test('owner creates a new editable version of an approved experience', function () {
    [$owner, $experience, $original] =
        createScrum211ApprovedVersionFixture();

    $url = route('experiences.own.revisions.versions.store', [
        'experience' => $experience->id,
        'revision' => $original->id,
    ]);

    $response = $this->actingAs($owner)
        ->postJson($url, [
            'title' => 'Versión actualizada',
        ]);

    $response->assertCreated()
        ->assertJsonPath('created', true)
        ->assertJsonPath('experience.status', 'pending')
        ->assertJsonPath('revision.version_number', 2)
        ->assertJsonPath('revision.submitted_at', null);

    $newId = $response->json('revision.id');

    $response->assertHeader(
        'Location',
        route('experiences.own.show', $experience->id)
            .'?revision_id='.$newId
    );

    $this->assertDatabaseHas('experience_revisions', [
        'id' => $original->id,
        'title' => 'Versión aprobada',
    ]);

    $this->assertDatabaseHas('experience_revisions', [
        'id' => $newId,
        'experience_id' => $experience->id,
        'version_number' => 2,
        'title' => 'Versión actualizada',
        'submitted_at' => null,
    ]);

    expect($experience->revisions()->count())
        ->toBe(2)
        ->and($original->moderations()->count())
        ->toBe(1)
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING);

    $this->getJson(
        route('experiences.own.show', $experience->id)
    )
        ->assertOk()
        ->assertJsonPath('revision.id', $newId)
        ->assertJsonPath('can_edit', true)
        ->assertJsonCount(2, 'revision_history');
});

test('no new version is created when there are no relevant changes', function () {
    [$owner, $experience, $revision] =
        createScrum211ApprovedVersionFixture();

    $this->actingAs($owner)
        ->postJson(
            route('experiences.own.revisions.versions.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ]),
            ['title' => 'Versión aprobada']
        )
        ->assertOk()
        ->assertJsonPath('created', false)
        ->assertJsonPath('revision.id', $revision->id)
        ->assertJsonPath('experience.status', 'approved');

    expect($experience->revisions()->count())
        ->toBe(1);
});

test('invalid descriptive data cannot generate a new version', function () {
    [$owner, $experience, $revision] =
        createScrum211ApprovedVersionFixture();

    $this->actingAs($owner)
        ->postJson(
            route('experiences.own.revisions.versions.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ]),
            ['title' => '']
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('title');

    expect($experience->revisions()->count())
        ->toBe(1)
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_APPROVED);
});

test('new version cannot select an inactive material', function () {
    [$owner, $experience, $revision] =
        createScrum211ApprovedVersionFixture();

    $inactive = Material::create([
        'name' => 'Material inactivo nueva versión',
        'active' => false,
    ]);

    $this->actingAs($owner)
        ->postJson(
            route('experiences.own.revisions.versions.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ]),
            ['material_id' => $inactive->id]
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('material_id');

    expect($experience->revisions()->count())
        ->toBe(1);
});

test('historical approved revision cannot generate a new version', function () {
    [$owner, $experience, $original] =
        createScrum211ApprovedVersionFixture();

    $current = $original->replicate();
    $current->version_number = 2;
    $current->save();

    $this->actingAs($owner)
        ->postJson(
            route('experiences.own.revisions.versions.store', [
                'experience' => $experience->id,
                'revision' => $original->id,
            ]),
            ['title' => 'Cambio histórico indebido']
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('revision');

    expect($experience->revisions()->count())
        ->toBe(2)
        ->and($original->fresh()->title)
        ->toBe('Versión aprobada');
});

test('version creation rejects foreign experiences and revisions', function () {
    [$owner, $experience, $revision] =
        createScrum211ApprovedVersionFixture();

    $otherOwner = User::factory()->create();
    $otherOwner->assignRole('usuario');

    $this->actingAs($otherOwner)
        ->postJson(
            route('experiences.own.revisions.versions.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ]),
            ['title' => 'Cambio ajeno']
        )
        ->assertNotFound();

    $secondExperience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_APPROVED,
    ]);

    $this->actingAs($owner)
        ->postJson(
            route('experiences.own.revisions.versions.store', [
                'experience' => $secondExperience->id,
                'revision' => $revision->id,
            ]),
            ['title' => 'Revisión equivocada']
        )
        ->assertNotFound();

    expect($experience->revisions()->count())
        ->toBe(1);
});

test('non approved experience cannot create approved version', function () {
    [$owner, $experience, $revision] =
        createScrum211ApprovedVersionFixture();

    $experience->update([
        'status' => Experience::STATUS_PENDING,
    ]);

    $this->actingAs($owner)
        ->postJson(
            route('experiences.own.revisions.versions.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ]),
            ['title' => 'Cambio no permitido']
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('experience');

    expect($experience->revisions()->count())
        ->toBe(1);
});

test('version endpoint rejects guests and unverified owners', function () {
    [$owner, $experience, $revision] =
        createScrum211ApprovedVersionFixture();

    $url = route('experiences.own.revisions.versions.store', [
        'experience' => $experience->id,
        'revision' => $revision->id,
    ]);

    $this->postJson($url, ['title' => 'Nuevo título'])
        ->assertUnauthorized();

    $owner->forceFill([
        'email_verified_at' => null,
    ])->save();

    $this->actingAs($owner)
        ->postJson($url, ['title' => 'Nuevo título'])
        ->assertForbidden();

    expect($experience->revisions()->count())
        ->toBe(1);
});

test('version creation ignores unauthorized identity and state fields', function () {
    [$owner, $experience, $revision] =
        createScrum211ApprovedVersionFixture();

    $otherUser = User::factory()->create();

    $response = $this->actingAs($owner)
        ->postJson(
            route('experiences.own.revisions.versions.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ]),
            [
                'title' => 'Nuevo título válido',
                'user_id' => $otherUser->id,
                'status' => Experience::STATUS_APPROVED,
                'version_number' => 99,
                'submitted_at' => now()->toIso8601String(),
            ]
        );

    $response->assertCreated()
        ->assertJsonPath('revision.version_number', 2)
        ->assertJsonPath('experience.status', 'pending');

    $this->assertDatabaseHas('experiences', [
        'id' => $experience->id,
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $this->assertDatabaseHas('experience_revisions', [
        'id' => $response->json('revision.id'),
        'version_number' => 2,
        'submitted_at' => null,
    ]);
});

test('version requests keep ownership and shape error precedence', function () {
    [$owner, $experience, $revision] = createScrum211ApprovedVersionFixture();
    $url = route('experiences.own.revisions.versions.store', [
        'experience' => $experience->id,
        'revision' => $revision->id,
    ]);
    $foreign = User::factory()->create();
    $foreign->assignRole('usuario');
    $owner->removeRole('usuario');

    $this->actingAs($foreign)->postJson($url, ['title' => null])->assertNotFound();
    $this->actingAs($owner)->postJson($url, ['title' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('title');
    $this->actingAs($owner)->postJson($url, ['title' => 'Nuevo título'])->assertForbidden();

    expect($experience->fresh()->status)->toBe(Experience::STATUS_APPROVED)
        ->and($experience->revisions()->count())->toBe(1);
});
