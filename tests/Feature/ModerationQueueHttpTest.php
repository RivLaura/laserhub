
<?php

use App\Models\Category;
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

function createScrum212QueueRevision(
    string $title,
    string $status = Experience::STATUS_PENDING,
    bool $submitted = true,
    int $version = 1,
): array {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $material = Material::firstOrCreate(
        ['name' => 'MDF moderación HTTP'],
        ['active' => true]
    );

    $workType = WorkType::firstOrCreate(
        ['name' => 'Grabado moderación HTTP'],
        ['active' => true]
    );

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => $status,
    ]);

    $revision = $experience->revisions()->create([
        'version_number' => $version,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => $title,
        'description' => 'Descripción completa',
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
        'alt_text' => 'Resultado del trabajo',
        'display_order' => 1,
    ]);

    return [$owner, $experience, $revision];
}

test('administrator can view the moderation queue through HTTP', function () {
    [$owner, $experience, $revision] =
        createScrum212QueueRevision('Experiencia pendiente');

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $this->actingAs($administrator)
        ->getJson(route('moderation.revisions.index'))
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.experience_id', $experience->id)
        ->assertJsonPath('data.0.revision_id', $revision->id)
        ->assertJsonPath('data.0.title', 'Experiencia pendiente')
        ->assertJsonPath('data.0.author.id', $owner->id)
        ->assertJsonPath('data.0.material', 'MDF moderación HTTP')
        ->assertJsonPath('data.0.work_type', 'Grabado moderación HTTP')
        ->assertJsonPath('data.0.photo_count', 1)
        ->assertJsonMissingPath('data.0.path')
        ->assertJsonMissingPath('data.0.photos');
});

test('a submitted revision and its history remain accessible after category deactivation', function () {
    [$owner, $experience, $current] = createScrum212QueueRevision('Revisión enviada', version: 2);
    $administrator = User::factory()->create()->assignRole('administrador');
    $historical = $experience->revisions()->create([
        ...$current->only(['material_id', 'work_type_id', 'description', 'result']),
        'title' => 'Revisión histórica',
        'version_number' => 1,
        'submitted_at' => now()->subDays(2),
    ])->refresh();
    $rejection = $historical->moderations()->create([
        'moderator_id' => $administrator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Se requieren correcciones.',
        'reviewed_at' => now()->subDay(),
    ])->refresh();

    $experience->refresh();
    $current->refresh();
    $photo = $current->photos()->sole();
    $material = $current->material()->firstOrFail();
    $workType = $current->workType()->firstOrFail();
    $materialCategory = Category::create(['name' => 'Maderas', 'type' => 'material', 'active' => true]);
    $workCategory = Category::create(['name' => 'Técnicas', 'type' => 'work_type', 'active' => true]);
    $materialCategory->materials()->attach($material);
    $workCategory->workTypes()->attach($workType);

    $this->actingAs($administrator);
    foreach ([$materialCategory, $workCategory] as $category) {
        $this->patchJson(route('admin.categories.status.update', $category), ['active' => false])
            ->assertOk()
            ->assertJsonPath('category.active', false);
        $this->assertDatabaseHas('categories', ['id' => $category->id, 'active' => false]);
    }

    $this->getJson(route('moderation.revisions.index'))
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.experience_id', $experience->id)
        ->assertJsonPath('data.0.revision_id', $current->id);

    $this->getJson(route('moderation.revisions.show', ['experience' => $experience, 'revision' => $current]))
        ->assertOk()
        ->assertJsonPath('experience.status', Experience::STATUS_PENDING)
        ->assertJsonPath('revision.id', $current->id)
        ->assertJsonPath('revision.version_number', 2)
        ->assertJsonPath('revision.material.id', $material->id)
        ->assertJsonPath('revision.work_type.id', $workType->id)
        ->assertJsonPath('revision.photos.0.id', $photo->id);

    $this->actingAs($owner)
        ->getJson(route('experiences.own.show', ['experience' => $experience, 'revision_id' => $historical->id]))
        ->assertOk()
        ->assertJsonPath('experience.id', $experience->id)
        ->assertJsonPath('experience.status', Experience::STATUS_PENDING)
        ->assertJsonPath('revision.id', $historical->id)
        ->assertJsonPath('revision.version_number', 1)
        ->assertJsonPath('revision.material.id', $material->id)
        ->assertJsonPath('revision.work_type.id', $workType->id);

    $this->assertDatabaseHas('category_material', ['category_id' => $materialCategory->id, 'material_id' => $material->id]);
    $this->assertDatabaseHas('category_work_type', ['category_id' => $workCategory->id, 'work_type_id' => $workType->id]);
    $this->assertDatabaseCount('category_material', 1);
    $this->assertDatabaseCount('category_work_type', 1);
    $this->assertDatabaseCount('experience_revisions', 2);
    $this->assertDatabaseCount('moderations', 1);
    foreach ([$experience, $current, $historical, $rejection, $photo, $material, $workType] as $record) {
        expect($record->fresh()->getAttributes())->toBe($record->getAttributes());
    }
});

test('moderation queue excludes revisions that are not pending review', function () {
    [, $pendingExperience] =
        createScrum212QueueRevision('Pendiente válida');

    createScrum212QueueRevision('Borrador', submitted: false);

    createScrum212QueueRevision(
        'Experiencia aprobada',
        Experience::STATUS_APPROVED
    );

    createScrum212QueueRevision(
        'Experiencia rechazada',
        Experience::STATUS_REJECTED
    );

    [, $deletedExperience] =
        createScrum212QueueRevision('Experiencia eliminada');

    $deletedExperience->delete();

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $this->actingAs($administrator)
        ->getJson(route('moderation.revisions.index'))
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath(
            'data.0.experience_id',
            $pendingExperience->id
        );
});

test('moderation queue supports pagination through HTTP', function () {
    [, , $firstRevision] =
        createScrum212QueueRevision('Primera pendiente');

    [, , $secondRevision] =
        createScrum212QueueRevision('Segunda pendiente');

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $url = route('moderation.revisions.index');

    $this->actingAs($administrator)
        ->getJson($url.'?per_page=1')
        ->assertOk()
        ->assertJsonPath('total', 2)
        ->assertJsonPath('per_page', 1)
        ->assertJsonPath('data.0.revision_id', $firstRevision->id);

    $this->getJson($url.'?per_page=1&page=2')
        ->assertOk()
        ->assertJsonPath('data.0.revision_id', $secondRevision->id);
});

test('guests and unauthorized users cannot view the moderation queue', function () {
    $url = route('moderation.revisions.index');

    $this->getJson($url)->assertUnauthorized();

    $regularUser = User::factory()->create();
    $regularUser->assignRole('usuario');

    $this->actingAs($regularUser)
        ->getJson($url)
        ->assertForbidden();

    $unverifiedAdministrator = User::factory()
        ->unverified()
        ->create();

    $unverifiedAdministrator->assignRole('administrador');

    $this->actingAs($unverifiedAdministrator)
        ->getJson($url)
        ->assertForbidden();
});

test('moderation queue rejects invalid pagination parameters', function () {
    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $url = route('moderation.revisions.index');

    $this->actingAs($administrator)
        ->getJson($url.'?per_page=0')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('per_page');

    $this->getJson($url.'?per_page=101')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('per_page');

    $this->getJson($url.'?per_page=invalid')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('per_page');
});

test('administrator can view complete moderation revision detail', function () {
    [$owner, $experience, $revision] =
        createScrum212QueueRevision('Grabado láser en MDF');

    $parameter = $revision->technicalParameters()->create([
        'name' => 'Potencia',
        'value' => '60',
        'unit' => '%',
        'value_type' => 'number',
        'display_order' => 1,
    ]);

    $hatch = $revision->hatchConfigurations()->create([
        'name' => 'Hatch principal',
        'display_order' => 1,
    ]);

    $hatch->hatchParameters()->create([
        'name' => 'Velocidad',
        'value' => '100',
        'unit' => 'mm/s',
        'value_type' => 'number',
        'display_order' => 1,
    ]);

    $photo = $revision->photos()->firstOrFail();

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $url = route('moderation.revisions.show', [
        'experience' => $experience->id,
        'revision' => $revision->id,
    ]);

    $this->actingAs($administrator)
        ->getJson($url)
        ->assertOk()
        ->assertJsonPath('experience.id', $experience->id)
        ->assertJsonPath('experience.author.id', $owner->id)
        ->assertJsonPath('revision.id', $revision->id)
        ->assertJsonPath('revision.title', 'Grabado láser en MDF')
        ->assertJsonPath('revision.material.name', 'MDF moderación HTTP')
        ->assertJsonPath('revision.work_type.name', 'Grabado moderación HTTP')
        ->assertJsonPath('revision.technical_parameters.0.id', $parameter->id)
        ->assertJsonPath('revision.technical_parameters.0.name', 'Potencia')
        ->assertJsonPath('revision.hatch_configurations.0.id', $hatch->id)
        ->assertJsonPath(
            'revision.hatch_configurations.0.parameters.0.name',
            'Velocidad'
        )
        ->assertJsonPath('revision.photos.0.id', $photo->id)
        ->assertJsonPath(
            'revision.photos.0.url',
            route('experience-photos.show', $photo)
        )
        ->assertJsonMissingPath('revision.photos.0.path')
        ->assertJsonMissingPath('revision.moderations');
});

test('only verified administrators can view moderation detail', function () {
    [, $experience, $revision] =
        createScrum212QueueRevision('Experiencia protegida');

    $url = route('moderation.revisions.show', [
        'experience' => $experience->id,
        'revision' => $revision->id,
    ]);

    $this->getJson($url)->assertUnauthorized();

    $regularUser = User::factory()->create();
    $regularUser->assignRole('usuario');

    $this->actingAs($regularUser)
        ->getJson($url)
        ->assertForbidden();

    $unverifiedAdministrator = User::factory()
        ->unverified()
        ->create();

    $unverifiedAdministrator->assignRole('administrador');

    $this->actingAs($unverifiedAdministrator)
        ->getJson($url)
        ->assertForbidden();
});

test('moderation detail rejects revision from another experience', function () {
    [, $firstExperience] =
        createScrum212QueueRevision('Primera experiencia');

    [, , $secondRevision] =
        createScrum212QueueRevision('Segunda experiencia');

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $this->actingAs($administrator)
        ->getJson(route('moderation.revisions.show', [
            'experience' => $firstExperience->id,
            'revision' => $secondRevision->id,
        ]))
        ->assertNotFound();
});

test('draft and already decided experiences cannot be opened for moderation', function () {
    [, $draftExperience, $draftRevision] =
        createScrum212QueueRevision(
            'Borrador',
            submitted: false
        );

    [, $approvedExperience, $approvedRevision] =
        createScrum212QueueRevision(
            'Aprobada',
            Experience::STATUS_APPROVED
        );

    [, $rejectedExperience, $rejectedRevision] =
        createScrum212QueueRevision(
            'Rechazada',
            Experience::STATUS_REJECTED
        );

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $this->actingAs($administrator);

    foreach ([
        [$draftExperience, $draftRevision],
        [$approvedExperience, $approvedRevision],
        [$rejectedExperience, $rejectedRevision],
    ] as [$experience, $revision]) {
        $this->getJson(route('moderation.revisions.show', [
            'experience' => $experience->id,
            'revision' => $revision->id,
        ]))->assertNotFound();
    }
});

test('historical revisions cannot be opened as pending moderation', function () {
    [, $experience, $originalRevision] =
        createScrum212QueueRevision('Revisión original');

    $newRevision = $originalRevision->replicate();
    $newRevision->version_number = 2;
    $newRevision->submitted_at = null;
    $newRevision->save();

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $this->actingAs($administrator)
        ->getJson(route('moderation.revisions.show', [
            'experience' => $experience->id,
            'revision' => $originalRevision->id,
        ]))
        ->assertNotFound();
});

test('moderation detail excludes revisions with previous decisions', function () {
    [, $experience, $revision] =
        createScrum212QueueRevision('Experiencia moderada');

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $revision->moderations()->create([
        'moderator_id' => $administrator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Se requieren correcciones.',
        'reviewed_at' => now(),
    ]);

    $this->actingAs($administrator)
        ->getJson(route('moderation.revisions.show', [
            'experience' => $experience->id,
            'revision' => $revision->id,
        ]))
        ->assertNotFound();
});

test('soft deleted experiences cannot be opened for moderation', function () {
    [, $experience, $revision] =
        createScrum212QueueRevision('Experiencia eliminada');

    $experience->delete();

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $this->actingAs($administrator)
        ->getJson(route('moderation.revisions.show', [
            'experience' => $experience->id,
            'revision' => $revision->id,
        ]))
        ->assertNotFound();
});

test('moderation detail excludes incomplete revisions', function () {
    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $this->actingAs($administrator);

    foreach (['title', 'description', 'result'] as $field) {
        [, $experience, $revision] =
            createScrum212QueueRevision(
                'Experiencia incompleta'
            );

        $revision->update([
            $field => '   ',
        ]);

        $this->getJson(route('moderation.revisions.show', [
            'experience' => $experience->id,
            'revision' => $revision->id,
        ]))->assertNotFound();
    }

    $this->getJson(route('moderation.revisions.index'))
        ->assertOk()
        ->assertJsonPath('total', 0);
});

test('moderation detail excludes invalid photo metadata', function () {
    [, $experience, $revision] =
        createScrum212QueueRevision(
            'Fotografía con metadatos inválidos'
        );

    $revision->photos()->update([
        'mime_type' => 'application/pdf',
    ]);

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $this->actingAs($administrator)
        ->getJson(route('moderation.revisions.show', [
            'experience' => $experience->id,
            'revision' => $revision->id,
        ]))
        ->assertNotFound();

    $this->getJson(route('moderation.revisions.index'))
        ->assertOk()
        ->assertJsonPath('total', 0);
});
