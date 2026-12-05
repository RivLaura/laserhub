<?php

use App\Actions\Experiences\GetOwnExperienceDetail;
use App\Models\Experience;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function createScrum211OwnExperience(
    User $owner,
    string $title,
    string $status = Experience::STATUS_PENDING
): array {
    $material = Material::firstOrCreate(
        ['name' => 'MDF HTTP'],
        ['active' => true]
    );

    $workType = WorkType::firstOrCreate(
        ['name' => 'Grabado HTTP'],
        ['active' => true]
    );

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => $status,
    ]);

    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => $title,
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);

    return [$experience, $revision];
}

test('owner receives only own experiences with pagination and filters', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $other = User::factory()->create();
    $other->assignRole('usuario');

    [$first] = createScrum211OwnExperience(
        $owner,
        'Primera experiencia'
    );

    [$second] = createScrum211OwnExperience(
        $owner,
        'Segunda experiencia'
    );

    createScrum211OwnExperience(
        $owner,
        'Experiencia aprobada',
        Experience::STATUS_APPROVED
    );

    createScrum211OwnExperience(
        $other,
        'Experiencia ajena'
    );

    [$deleted] = createScrum211OwnExperience(
        $owner,
        'Experiencia eliminada'
    );

    $deleted->delete();

    $url = route('experiences.own.index')
        .'?status=pending&per_page=1&sort_by=id&sort_direction=desc';

    $this->actingAs($owner)
        ->getJson($url)
        ->assertOk()
        ->assertJsonPath('total', 2)
        ->assertJsonPath('per_page', 1)
        ->assertJsonPath('current_page', 1)
        ->assertJsonStructure(['data' => ['*' => ['can_create_correction', 'latest_rejection']]])
        ->assertJsonPath('data.0.id', $second->id)
        ->assertJsonPath('data.0.can_create_correction', false)
        ->assertJsonPath('data.0.latest_rejection', null)
        ->assertJsonPath(
            'data.0.latest_revision.title',
            'Segunda experiencia'
        );

    $this->getJson($url.'&page=2')
        ->assertOk()
        ->assertJsonPath('data.0.id', $first->id);
});

test('the own listing exposes only the authorized owner rejection summary', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $other = User::factory()->create();
    $other->assignRole('usuario');
    $moderator = User::factory()->create();
    $reviewedAt = now()->startOfSecond();
    [$experience, $revision] = createScrum211OwnExperience($owner, 'Rechazo propio', Experience::STATUS_REJECTED);
    [, $foreignRevision] = createScrum211OwnExperience($other, 'Rechazo ajeno', Experience::STATUS_REJECTED);

    $revision->moderations()->create([
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Falta detalle técnico',
        'observation' => null,
        'reviewed_at' => $reviewedAt,
    ]);
    $foreignRevision->moderations()->create([
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Motivo de otro propietario',
        'reviewed_at' => $reviewedAt,
    ]);

    $this->actingAs($owner)
        ->getJson(route('experiences.own.index', ['status' => Experience::STATUS_REJECTED]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $experience->id)
        ->assertJsonPath('data.0.latest_revision.id', $revision->id)
        ->assertJsonPath('data.0.can_edit', false)
        ->assertJsonPath('data.0.can_start_new_revision', false)
        ->assertJsonPath('data.0.can_create_correction', true)
        ->assertJsonPath('data.0.latest_rejection', [
            'revision_id' => $revision->id,
            'version_number' => 1,
            'decision' => Experience::STATUS_REJECTED,
            'reason' => 'Falta detalle técnico',
            'observation' => null,
            'reviewed_at' => $reviewedAt->toISOString(),
        ])
        ->assertJsonMissing(['reason' => 'Motivo de otro propietario']);
});

test('owner receives current and historical revision details', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    [$experience, $original] = createScrum211OwnExperience(
        $owner,
        'Versión original'
    );

    $current = $original->replicate();
    $current->version_number = 2;
    $current->title = 'Versión actual';
    $current->save();

    $url = route('experiences.own.show', $experience->id);

    $this->actingAs($owner)
        ->getJson($url)
        ->assertOk()
        ->assertJsonPath('experience.id', $experience->id)
        ->assertJsonPath('revision.id', $current->id)
        ->assertJsonPath('revision.title', 'Versión actual')
        ->assertJsonPath('is_latest_revision', true)
        ->assertJsonPath('can_edit', true)
        ->assertJsonCount(2, 'revision_history');

    $this->getJson($url.'?revision_id='.$original->id)
        ->assertOk()
        ->assertJsonPath('revision.id', $original->id)
        ->assertJsonPath('is_latest_revision', false)
        ->assertJsonPath('can_edit', false);
});

test('another user cannot access private experience endpoints', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $other = User::factory()->create();
    $other->assignRole('usuario');

    [$experience] = createScrum211OwnExperience(
        $owner,
        'Experiencia privada'
    );

    $this->actingAs($other)
        ->getJson(route('experiences.own.index'))
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->getJson(
        route('experiences.own.show', $experience->id)
    )->assertNotFound();
});

test('revision ID must belong to the requested experience', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    [$first] = createScrum211OwnExperience(
        $owner,
        'Primera experiencia'
    );

    [$second, $otherRevision] = createScrum211OwnExperience(
        $owner,
        'Segunda experiencia'
    );

    $this->actingAs($owner)
        ->getJson(
            route('experiences.own.show', $first->id)
            .'?revision_id='.$otherRevision->id
        )
        ->assertNotFound();
});

test('guest and unverified users cannot access own experiences', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    [$experience] = createScrum211OwnExperience(
        $owner,
        'Experiencia protegida'
    );

    $indexUrl = route('experiences.own.index');
    $showUrl = route('experiences.own.show', $experience->id);

    $this->getJson($indexUrl)->assertUnauthorized();
    $this->getJson($showUrl)->assertUnauthorized();

    $unverified = User::factory()->unverified()->create();
    $unverified->assignRole('usuario');

    $this->actingAs($unverified)
        ->getJson($indexUrl)
        ->assertForbidden();

    $this->getJson($showUrl)
        ->assertForbidden();
});

test('verified user without listing permission receives the localized forbidden response', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson(route('experiences.own.index'))
        ->assertForbidden()
        ->assertJsonPath('message', __('experiences.own_list_forbidden'));
});

test('invalid list filters and revision identifiers are rejected', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    [$experience] = createScrum211OwnExperience(
        $owner,
        'Experiencia de validación'
    );

    $this->actingAs($owner)
        ->getJson(route('experiences.own.index').'?status=invalid')
        ->assertUnprocessable();

    $this->getJson(
        route('experiences.own.show', $experience->id)
        .'?revision_id=invalid'
    )->assertUnprocessable();

    $this->getJson(
        route('experiences.own.show', $experience->id)
        .'?revision_id=-1'
    )->assertUnprocessable();
});

test('owner can update descriptive data of an editable revision', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    [$experience, $revision] = createScrum211OwnExperience(
        $owner,
        'Título original'
    );

    $url = route('experiences.own.revisions.update', [
        'experience' => $experience->id,
        'revision' => $revision->id,
    ]);

    $this->actingAs($owner)
        ->patchJson($url, [
            'title' => 'Título actualizado',
            'observations' => 'Observación nueva',
        ])
        ->assertOk()
        ->assertJsonPath('experience.status', Experience::STATUS_PENDING)
        ->assertJsonPath('revision.id', $revision->id)
        ->assertJsonPath('revision.version_number', 1)
        ->assertJsonPath('revision.title', 'Título actualizado')
        ->assertJsonPath('revision.observations', 'Observación nueva');

    $this->assertDatabaseHas('experience_revisions', [
        'id' => $revision->id,
        'title' => 'Título actualizado',
        'description' => 'Descripción de prueba',
        'observations' => 'Observación nueva',
    ]);

    expect($experience->revisions()->count())->toBe(1);
});

test('historical and submitted revisions cannot be edited', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    [$experience, $original] = createScrum211OwnExperience(
        $owner,
        'Versión original'
    );

    $current = $original->replicate();
    $current->version_number = 2;
    $current->title = 'Versión actual';
    $current->save();

    $base = [
        'experience' => $experience->id,
    ];

    $this->actingAs($owner)
        ->patchJson(
            route('experiences.own.revisions.update', [
                ...$base,
                'revision' => $original->id,
            ]),
            ['title' => 'Modificación indebida']
        )
        ->assertForbidden();

    $current->update(['submitted_at' => now()]);

    $this->patchJson(
        route('experiences.own.revisions.update', [
            ...$base,
            'revision' => $current->id,
        ]),
        ['title' => 'Cambio después del envío']
    )->assertForbidden();

    expect($original->fresh()->title)
        ->toBe('Versión original')
        ->and($current->fresh()->title)
        ->toBe('Versión actual');
});

test('revision must belong to the authorized experience', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    [$firstExperience] = createScrum211OwnExperience(
        $owner,
        'Primera experiencia'
    );

    [$secondExperience, $secondRevision] = createScrum211OwnExperience(
        $owner,
        'Segunda experiencia'
    );

    $this->actingAs($owner)
        ->patchJson(
            route('experiences.own.revisions.update', [
                'experience' => $firstExperience->id,
                'revision' => $secondRevision->id,
            ]),
            ['title' => 'Intento de modificación']
        )
        ->assertNotFound();

    expect($secondRevision->fresh()->title)
        ->toBe('Segunda experiencia');
});

test('another user cannot update an experience directly by URL', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $other = User::factory()->create();
    $other->assignRole('usuario');

    [$experience, $revision] = createScrum211OwnExperience(
        $owner,
        'Experiencia privada'
    );

    $this->actingAs($other)
        ->patchJson(
            route('experiences.own.revisions.update', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ]),
            ['title' => 'Título manipulado']
        )
        ->assertNotFound();

    expect($revision->fresh()->title)
        ->toBe('Experiencia privada');
});

test('invalid descriptive data does not modify the revision', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    [$experience, $revision] = createScrum211OwnExperience(
        $owner,
        'Título válido'
    );

    $this->actingAs($owner)
        ->patchJson(
            route('experiences.own.revisions.update', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ]),
            ['title' => '']
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('title');

    expect($revision->fresh()->title)
        ->toBe('Título válido');
});

test('descriptive update ignores unauthorized fields', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    [$experience, $revision] = createScrum211OwnExperience(
        $owner,
        'Título original'
    );

    $originalMaterialId = $revision->material_id;

    $this->actingAs($owner)
        ->patchJson(
            route('experiences.own.revisions.update', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ]),
            [
                'title' => 'Título permitido',
                'status' => Experience::STATUS_APPROVED,
                'version_number' => 99,
                'material_id' => 999999,
                'user_id' => 999999,
            ]
        )
        ->assertOk();

    expect($revision->fresh()->title)
        ->toBe('Título permitido')
        ->and($revision->fresh()->version_number)
        ->toBe(1)
        ->and($revision->fresh()->material_id)
        ->toBe($originalMaterialId)
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING)
        ->and($experience->fresh()->user_id)
        ->toBe($owner->id);
});

test('update endpoint requires authentication and verified owner', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    [$experience, $revision] = createScrum211OwnExperience(
        $owner,
        'Experiencia protegida'
    );

    $url = route('experiences.own.revisions.update', [
        'experience' => $experience->id,
        'revision' => $revision->id,
    ]);

    $this->patchJson($url, ['title' => 'Invitado'])
        ->assertUnauthorized();

    $owner->forceFill([
        'email_verified_at' => null,
    ])->save();

    $this->actingAs($owner)
        ->patchJson($url, ['title' => 'No verificado'])
        ->assertForbidden();

    expect($revision->fresh()->title)
        ->toBe('Experiencia protegida');
});

test('owner can soft delete an experience preserving its revisions', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    [$experience, $original] = createScrum211OwnExperience(
        $owner,
        'Experiencia para eliminar'
    );

    $secondRevision = $original->replicate();
    $secondRevision->version_number = 2;
    $secondRevision->title = 'Segunda versión';
    $secondRevision->save();

    $url = route(
        'experiences.own.destroy',
        $experience->id
    );

    $this->actingAs($owner)
        ->deleteJson($url)
        ->assertNoContent();

    // La experiencia queda eliminada lógicamente.
    $this->assertSoftDeleted('experiences', [
        'id' => $experience->id,
    ]);

    // Las dos revisiones permanecen almacenadas.
    $this->assertDatabaseHas('experience_revisions', [
        'id' => $original->id,
        'experience_id' => $experience->id,
        'version_number' => 1,
    ]);

    $this->assertDatabaseHas('experience_revisions', [
        'id' => $secondRevision->id,
        'experience_id' => $experience->id,
        'version_number' => 2,
    ]);

    // Ya no puede consultarse el detalle.
    $this->getJson(
        route('experiences.own.show', $experience->id)
    )->assertNotFound();

    // Tampoco aparece en el listado propio.
    $this->getJson(route('experiences.own.index'))
        ->assertOk()
        ->assertJsonCount(0, 'data');

    // No puede eliminarse nuevamente.
    $this->deleteJson($url)
        ->assertNotFound();
});

test('another user cannot delete an experience belonging to someone else', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $other = User::factory()->create();
    $other->assignRole('usuario');

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    [$experience] = createScrum211OwnExperience(
        $owner,
        'Experiencia privada'
    );

    $url = route(
        'experiences.own.destroy',
        $experience->id
    );

    $this->actingAs($other)
        ->deleteJson($url)
        ->assertNotFound();

    // La ruta de experiencias propias tampoco permite
    // que un administrador elimine las de otro autor.
    $this->actingAs($administrator)
        ->deleteJson($url)
        ->assertNotFound();

    $this->assertDatabaseHas('experiences', [
        'id' => $experience->id,
        'user_id' => $owner->id,
        'deleted_at' => null,
    ]);
});

test('deletion endpoint rejects guests and unverified owners', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    [$experience] = createScrum211OwnExperience(
        $owner,
        'Experiencia protegida'
    );

    $url = route(
        'experiences.own.destroy',
        $experience->id
    );

    $this->deleteJson($url)
        ->assertUnauthorized();

    $owner->forceFill([
        'email_verified_at' => null,
    ])->save();

    $this->actingAs($owner)
        ->deleteJson($url)
        ->assertForbidden();

    $this->assertDatabaseHas('experiences', [
        'id' => $experience->id,
        'deleted_at' => null,
    ]);
});

test('owner without delete permission cannot remove an experience', function () {
    $owner = User::factory()->create();

    // El usuario es propietario, pero no tiene rol
    // ni permiso para eliminar experiencias.
    [$experience] = createScrum211OwnExperience(
        $owner,
        'Experiencia sin permiso de eliminación'
    );

    $this->actingAs($owner)
        ->deleteJson(
            route('experiences.own.destroy', $experience->id)
        )
        ->assertForbidden();

    $this->assertDatabaseHas('experiences', [
        'id' => $experience->id,
        'user_id' => $owner->id,
        'deleted_at' => null,
    ]);
});

test('descriptive patch authorizes before validating content', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    [$experience, $revision] = createScrum211OwnExperience($owner, 'Título original');
    $revision->update(['submitted_at' => now()]);
    $url = route('experiences.own.revisions.update', [
        'experience' => $experience->id,
        'revision' => $revision->id,
    ]);

    $this->actingAs($owner)->patchJson($url, ['title' => null])->assertForbidden();
    $this->actingAs(User::factory()->create())->patchJson($url, ['title' => null])->assertNotFound();

    expect($revision->fresh()->title)->toBe('Título original');
});

test('the own detail exposes delete availability only to internal consumers', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    [$experience] = createScrum211OwnExperience($owner, 'Experiencia para comprobar el contrato');
    $detail = app(GetOwnExperienceDetail::class)->execute($owner, $experience->id);

    expect($detail['can_delete'])->toBeTrue();
    unset($detail['can_delete']);

    $this->actingAs($owner)->getJson(route('experiences.own.show', $experience))
        ->assertOk()
        ->assertJsonMissingPath('can_delete')
        ->assertExactJson($detail);
});
