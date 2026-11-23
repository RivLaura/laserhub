<?php

use App\Models\Experience;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

/**
 * Prepara una experiencia realmente rechazada por moderación.
 *
 * @return array<int, mixed>
 */
function createScrum211CorrectionHttpFixture(): array
{
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $material = Material::firstOrCreate(
        ['name' => 'MDF corrección HTTP'],
        ['active' => true]
    );

    $workType = WorkType::firstOrCreate(
        ['name' => 'Grabado corrección HTTP'],
        ['active' => true]
    );

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_REJECTED,
    ]);

    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Experiencia rechazada',
        'description' => 'Descripción original',
        'result' => 'Resultado original',
        'submitted_at' => now(),
    ]);

    $revision->moderations()->create([
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Corregir los parámetros técnicos.',
        'reviewed_at' => now(),
    ]);

    return [$owner, $experience, $revision];
}

test('owner creates a correction through HTTP preserving history', function () {
    [$owner, $experience, $revision] =
        createScrum211CorrectionHttpFixture();

    $revision->technicalParameters()->create([
        'name' => 'Potencia',
        'value' => '80',
        'value_type' => 'number',
        'unit' => '%',
        'display_order' => 1,
    ]);

    $configuration = $revision->hatchConfigurations()->create([
        'name' => 'Hatch principal',
        'display_order' => 1,
    ]);

    $configuration->hatchParameters()->create([
        'name' => 'Distancia',
        'value' => '0.05',
        'value_type' => 'number',
        'unit' => 'mm',
        'display_order' => 1,
    ]);

    $url = route('experiences.own.revisions.corrections.store', [
        'experience' => $experience->id,
        'revision' => $revision->id,
    ]);

    $response = $this->actingAs($owner)
        ->postJson($url);

    $response->assertCreated()
        ->assertJsonPath(
            'experience.status',
            Experience::STATUS_REJECTED
        )
        ->assertJsonPath('revision.version_number', 2)
        ->assertJsonPath('revision.submitted_at', null);

    $newRevisionId = $response->json('revision.id');

    $response->assertHeader(
        'Location',
        route('experiences.own.show', $experience->id)
            .'?revision_id='.$newRevisionId
    );

    $this->assertDatabaseHas('experience_revisions', [
        'id' => $newRevisionId,
        'experience_id' => $experience->id,
        'version_number' => 2,
        'title' => 'Experiencia rechazada',
        'submitted_at' => null,
    ]);

    $this->assertDatabaseHas('experience_revisions', [
        'id' => $revision->id,
        'version_number' => 1,
    ]);

    expect($experience->revisions()->count())
        ->toBe(2)
        ->and($revision->moderations()->count())
        ->toBe(1);

    $detail = $this->getJson(
        route('experiences.own.show', $experience->id)
    );

    $detail->assertOk()
        ->assertJsonPath('revision.id', $newRevisionId)
        ->assertJsonPath('can_edit', true)
        ->assertJsonPath('can_create_correction', false)
        ->assertJsonCount(2, 'revision_history')
        ->assertJsonCount(1, 'revision.technical_parameters')
        ->assertJsonCount(1, 'revision.hatch_configurations')
        ->assertJsonCount(
            1,
            'revision.hatch_configurations.0.parameters'
        );
});

test('another user cannot create a correction', function () {
    [$owner, $experience, $revision] =
        createScrum211CorrectionHttpFixture();

    $other = User::factory()->create();
    $other->assignRole('usuario');

    $this->actingAs($other)
        ->postJson(
            route('experiences.own.revisions.corrections.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ])
        )
        ->assertNotFound();

    expect($experience->revisions()->count())
        ->toBe(1);
});

test('correction cannot use a revision from another experience', function () {
    [$owner, $experience, $revision] =
        createScrum211CorrectionHttpFixture();

    $otherExperience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_REJECTED,
    ]);

    $this->actingAs($owner)
        ->postJson(
            route('experiences.own.revisions.corrections.store', [
                'experience' => $otherExperience->id,
                'revision' => $revision->id,
            ])
        )
        ->assertNotFound();

    expect($experience->revisions()->count())
        ->toBe(1)
        ->and($otherExperience->revisions()->count())
        ->toBe(0);
});

test('correction requires a rejected experience', function () {
    [$owner, $experience, $revision] =
        createScrum211CorrectionHttpFixture();

    $experience->update([
        'status' => Experience::STATUS_PENDING,
    ]);

    $this->actingAs($owner)
        ->postJson(
            route('experiences.own.revisions.corrections.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ])
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('experience');

    expect($experience->revisions()->count())
        ->toBe(1);
});

test('correction requires an actual rejection decision', function () {
    [$owner, $experience, $revision] =
        createScrum211CorrectionHttpFixture();

    $revision->moderations()->delete();

    $this->actingAs($owner)
        ->postJson(
            route('experiences.own.revisions.corrections.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ])
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('revision');

    expect($experience->revisions()->count())
        ->toBe(1);
});

test('same rejected revision cannot generate multiple corrections', function () {
    [$owner, $experience, $revision] =
        createScrum211CorrectionHttpFixture();

    $url = route('experiences.own.revisions.corrections.store', [
        'experience' => $experience->id,
        'revision' => $revision->id,
    ]);

    $this->actingAs($owner)
        ->postJson($url)
        ->assertCreated();

    $this->postJson($url)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('revision');

    expect($experience->revisions()->count())
        ->toBe(2);
});

test('correction endpoint requires authentication and verification', function () {
    [$owner, $experience, $revision] =
        createScrum211CorrectionHttpFixture();

    $url = route('experiences.own.revisions.corrections.store', [
        'experience' => $experience->id,
        'revision' => $revision->id,
    ]);

    $this->postJson($url)
        ->assertUnauthorized();

    $owner->forceFill([
        'email_verified_at' => null,
    ])->save();

    $this->actingAs($owner)
        ->postJson($url)
        ->assertForbidden();

    expect($experience->revisions()->count())
        ->toBe(1);
});

test('deleted experiences cannot generate corrections', function () {
    [$owner, $experience, $revision] =
        createScrum211CorrectionHttpFixture();

    $experience->delete();

    $this->actingAs($owner)
        ->postJson(
            route('experiences.own.revisions.corrections.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ])
        )
        ->assertNotFound();

    expect($experience->revisions()->count())
        ->toBe(1);
});
