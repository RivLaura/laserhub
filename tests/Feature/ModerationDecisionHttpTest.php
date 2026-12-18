<?php

use App\Models\Experience;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    Storage::fake('experience_photos');
});

function createScrum212DecisionRevision(
    bool $submitted = true
): array {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $material = Material::firstOrCreate(
        ['name' => 'MDF decisión HTTP'],
        ['active' => true]
    );

    $workType = WorkType::firstOrCreate(
        ['name' => 'Grabado decisión HTTP'],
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
        'title' => 'Grabado láser de prueba',
        'description' => 'Descripción técnica completa',
        'result' => 'Resultado satisfactorio',
        'submitted_at' => $submitted ? now() : null,
    ]);

    $file = UploadedFile::fake()->image('resultado.jpg');

    $path = Storage::disk('experience_photos')->putFileAs(
        "experiences/{$experience->id}/revisions/{$revision->id}",
        $file,
        'resultado.jpg'
    );

    $revision->photos()->create([
        'path' => $path,
        'file_name' => 'resultado.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => $file->getSize(),
        'alt_text' => 'Resultado del grabado',
        'display_order' => 1,
    ]);

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    return [$owner, $experience, $revision, $administrator];
}

function scrum212DecisionUrl(
    Experience $experience,
    int $revisionId,
    string $decision
): string {
    return route("moderation.revisions.{$decision}", [
        'experience' => $experience->id,
        'revision' => $revisionId,
    ]);
}

test('administrator approves a submitted revision through HTTP', function () {
    [, $experience, $revision, $administrator] =
        createScrum212DecisionRevision();

    $url = scrum212DecisionUrl(
        $experience,
        $revision->id,
        'approve'
    );

    $this->actingAs($administrator)
        ->postJson($url, [
            'observation' => 'Experiencia correctamente documentada.',
        ])
        ->assertOk()
        ->assertJsonPath(
            'experience.status',
            Experience::STATUS_APPROVED
        )
        ->assertJsonPath('revision.id', $revision->id)
        ->assertJsonPath(
            'moderation.decision',
            Experience::STATUS_APPROVED
        )
        ->assertJsonPath(
            'moderation.moderator_id',
            $administrator->id
        )
        ->assertJsonPath('moderation.reason', null)
        ->assertJsonPath(
            'moderation.observation',
            'Experiencia correctamente documentada.'
        )
        ->assertJsonStructure([
            'moderation' => ['id', 'reviewed_at'],
        ]);

    $this->assertDatabaseHas('moderations', [
        'experience_revision_id' => $revision->id,
        'moderator_id' => $administrator->id,
        'decision' => Experience::STATUS_APPROVED,
    ]);

    expect($experience->fresh()->status)
        ->toBe(Experience::STATUS_APPROVED)
        ->and($experience->revisions()->count())
        ->toBe(1);
});

test('administrator rejects a revision with reason and observation', function () {
    [, $experience, $revision, $administrator] =
        createScrum212DecisionRevision();

    $url = scrum212DecisionUrl(
        $experience,
        $revision->id,
        'reject'
    );

    $this->actingAs($administrator)
        ->postJson($url, [
            'reason' => 'Los parámetros requieren correcciones.',
            'observation' => 'Revisar la potencia utilizada.',
        ])
        ->assertOk()
        ->assertJsonPath(
            'experience.status',
            Experience::STATUS_REJECTED
        )
        ->assertJsonPath(
            'moderation.decision',
            Experience::STATUS_REJECTED
        )
        ->assertJsonPath(
            'moderation.reason',
            'Los parámetros requieren correcciones.'
        )
        ->assertJsonPath(
            'moderation.observation',
            'Revisar la potencia utilizada.'
        );

    $this->assertDatabaseHas('moderations', [
        'experience_revision_id' => $revision->id,
        'moderator_id' => $administrator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Los parámetros requieren correcciones.',
    ]);

    expect($experience->fresh()->status)
        ->toBe(Experience::STATUS_REJECTED)
        ->and($experience->revisions()->count())
        ->toBe(1);
});

test('rejection requires a valid reason', function () {
    [, $experience, $revision, $administrator] =
        createScrum212DecisionRevision();

    $url = scrum212DecisionUrl(
        $experience,
        $revision->id,
        'reject'
    );

    $this->actingAs($administrator)
        ->postJson($url, [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reason');

    $this->postJson($url, [
        'reason' => '   ',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reason');

    expect($experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING)
        ->and($revision->moderations()->count())
        ->toBe(0);
});

test('guests and unauthorized users cannot moderate', function () {
    [, $experience, $revision] =
        createScrum212DecisionRevision();

    $approveUrl = scrum212DecisionUrl(
        $experience,
        $revision->id,
        'approve'
    );

    $rejectUrl = scrum212DecisionUrl(
        $experience,
        $revision->id,
        'reject'
    );

    $this->postJson($approveUrl)->assertUnauthorized();

    $regularUser = User::factory()->create();
    $regularUser->assignRole('usuario');

    $this->actingAs($regularUser)
        ->postJson($approveUrl)
        ->assertForbidden();

    $this->postJson($rejectUrl, [
        'reason' => 'Intento no autorizado',
    ])->assertForbidden();

    $unverifiedAdmin = User::factory()
        ->unverified()
        ->create();

    $unverifiedAdmin->assignRole('administrador');

    $this->actingAs($unverifiedAdmin)
        ->postJson($approveUrl)
        ->assertForbidden();

    expect($revision->moderations()->count())
        ->toBe(0);
});

test('revision from another experience cannot be moderated', function () {
    [, $firstExperience, , $administrator] =
        createScrum212DecisionRevision();

    [, , $otherRevision] =
        createScrum212DecisionRevision();

    $url = scrum212DecisionUrl(
        $firstExperience,
        $otherRevision->id,
        'approve'
    );

    $this->actingAs($administrator)
        ->postJson($url)
        ->assertNotFound();

    expect($otherRevision->moderations()->count())
        ->toBe(0);
});

test('historical revision cannot be approved or rejected', function () {
    [, $experience, $revision, $administrator] =
        createScrum212DecisionRevision();

    $newRevision = $revision->replicate();
    $newRevision->version_number = 2;
    $newRevision->submitted_at = null;
    $newRevision->save();

    $this->actingAs($administrator)
        ->postJson(scrum212DecisionUrl(
            $experience,
            $revision->id,
            'approve'
        ))
        ->assertUnprocessable();

    $this->postJson(scrum212DecisionUrl(
        $experience,
        $revision->id,
        'reject'
    ), [
        'reason' => 'Intento sobre revisión histórica',
    ])
        ->assertUnprocessable();

    expect($revision->moderations()->count())
        ->toBe(0)
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING);
});

test('revision not submitted cannot be moderated', function () {
    [, $experience, $revision, $administrator] =
        createScrum212DecisionRevision(false);

    $this->actingAs($administrator)
        ->postJson(scrum212DecisionUrl(
            $experience,
            $revision->id,
            'approve'
        ))
        ->assertUnprocessable();

    $this->postJson(scrum212DecisionUrl(
        $experience,
        $revision->id,
        'reject'
    ), [
        'reason' => 'Intento sobre borrador',
    ])
        ->assertUnprocessable();

    expect($revision->moderations()->count())
        ->toBe(0);
});

test('administrator cannot moderate the same revision twice', function () {
    [, $experience, $revision, $administrator] =
        createScrum212DecisionRevision();

    $approveUrl = scrum212DecisionUrl(
        $experience,
        $revision->id,
        'approve'
    );

    $this->actingAs($administrator)
        ->postJson($approveUrl)
        ->assertOk();

    $this->postJson($approveUrl)
        ->assertUnprocessable();

    $this->postJson(scrum212DecisionUrl(
        $experience,
        $revision->id,
        'reject'
    ), [
        'reason' => 'Intento de sobrescritura',
    ])
        ->assertUnprocessable();

    expect($revision->moderations()->count())
        ->toBe(1)
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_APPROVED);
});

test('approval fails if the photograph file does not exist', function () {
    [, $experience, $revision, $administrator] =
        createScrum212DecisionRevision();

    $photo = $revision->photos()->firstOrFail();

    Storage::disk('experience_photos')
        ->delete($photo->path);

    $this->actingAs($administrator)
        ->postJson(scrum212DecisionUrl(
            $experience,
            $revision->id,
            'approve'
        ))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photos');

    expect($experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING)
        ->and($revision->moderations()->count())
        ->toBe(0);
});

test('deleted experience cannot be moderated', function () {
    [, $experience, $revision, $administrator] =
        createScrum212DecisionRevision();

    $experience->delete();

    $this->actingAs($administrator)
        ->postJson(scrum212DecisionUrl(
            $experience,
            $revision->id,
            'approve'
        ))
        ->assertNotFound();

    expect($revision->moderations()->count())
        ->toBe(0);
});

test('moderation inputs respect maximum text length', function () {
    [, $experience, $revision, $administrator] =
        createScrum212DecisionRevision();

    $this->actingAs($administrator)
        ->postJson(scrum212DecisionUrl(
            $experience,
            $revision->id,
            'approve'
        ), [
            'observation' => str_repeat('A', 2001),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('observation');

    $this->postJson(scrum212DecisionUrl(
        $experience,
        $revision->id,
        'reject'
    ), [
        'reason' => str_repeat('B', 2001),
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reason');

    expect($revision->moderations()->count())
        ->toBe(0);
});

test('approval rejects submitted revisions with incomplete required data', function () {
    foreach (['title', 'description', 'result'] as $field) {
        [, $experience, $revision, $administrator] =
            createScrum212DecisionRevision();

        // Simular una revisión enviada cuyos datos
        // quedaron inconsistentes.
        $revision->update([
            $field => '   ',
        ]);

        $this->actingAs($administrator)
            ->postJson(scrum212DecisionUrl(
                $experience,
                $revision->id,
                'approve'
            ))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        expect($experience->fresh()->status)
            ->toBe(Experience::STATUS_PENDING)
            ->and($revision->moderations()->count())
            ->toBe(0);
    }
});
