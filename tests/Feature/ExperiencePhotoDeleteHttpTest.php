<?php

use App\Actions\Experiences\StorePhoto;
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

function createScrum211PhotoDeleteFixture(): array
{
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $material = Material::firstOrCreate(
        ['name' => 'MDF eliminación de foto HTTP'],
        ['active' => true]
    );

    $workType = WorkType::firstOrCreate(
        ['name' => 'Grabado eliminación de foto HTTP'],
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
        'title' => 'Experiencia con fotografía',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado satisfactorio',
    ]);

    $photo = app(StorePhoto::class)->execute(
        $owner,
        $revision,
        UploadedFile::fake()->image('resultado.jpg'),
        'Fotografía original',
        1
    );

    return [$owner, $experience, $revision, $photo];
}

function scrum211PhotoDeleteUrl(
    Experience $experience,
    int $revisionId,
    int $photoId
): string {
    return route('experiences.own.revisions.photos.destroy', [
        'experience' => $experience->id,
        'revision' => $revisionId,
        'photo' => $photoId,
    ]);
}

test('owner deletes a photo through HTTP', function () {
    [$owner, $experience, $revision, $photo] =
        createScrum211PhotoDeleteFixture();

    $photoUrl = route('experience-photos.show', $photo);

    $this->actingAs($owner)
        ->deleteJson(
            scrum211PhotoDeleteUrl(
                $experience,
                $revision->id,
                $photo->id
            )
        )
        ->assertNoContent();

    $this->assertDatabaseMissing('photos', [
        'id' => $photo->id,
    ]);

    expect($revision->photos()->count())
        ->toBe(0);

    $this->get($photoUrl)
        ->assertNotFound();
});

test('another user cannot delete a private photo', function () {
    [$owner, $experience, $revision, $photo] =
        createScrum211PhotoDeleteFixture();

    $other = User::factory()->create();
    $other->assignRole('usuario');

    $this->actingAs($other)
        ->deleteJson(
            scrum211PhotoDeleteUrl(
                $experience,
                $revision->id,
                $photo->id
            )
        )
        ->assertNotFound();

    $this->assertDatabaseHas('photos', [
        'id' => $photo->id,
    ]);

    Storage::disk('experience_photos')
        ->assertExists($photo->path);
});

test('photo must belong to the specified revision', function () {
    [$owner, $experience, $revision, $photo] =
        createScrum211PhotoDeleteFixture();

    $secondRevision = $revision->replicate();
    $secondRevision->version_number = 2;
    $secondRevision->save();

    $this->actingAs($owner)
        ->deleteJson(
            scrum211PhotoDeleteUrl(
                $experience,
                $secondRevision->id,
                $photo->id
            )
        )
        ->assertNotFound();

    $this->assertDatabaseHas('photos', [
        'id' => $photo->id,
        'experience_revision_id' => $revision->id,
    ]);
});

test('historical and submitted photos cannot be deleted', function () {
    [$owner, $experience, $original, $photo] =
        createScrum211PhotoDeleteFixture();

    $current = $original->replicate();
    $current->version_number = 2;
    $current->save();

    $this->actingAs($owner)
        ->deleteJson(
            scrum211PhotoDeleteUrl(
                $experience,
                $original->id,
                $photo->id
            )
        )
        ->assertForbidden();

    $this->assertDatabaseHas('photos', [
        'id' => $photo->id,
    ]);

    // Preparar otra fotografía en la revisión vigente.
    $currentPhoto = app(StorePhoto::class)->execute(
        $owner,
        $current,
        UploadedFile::fake()->image('actual.jpg')
    );

    $current->update([
        'submitted_at' => now(),
    ]);

    $this->deleteJson(
        scrum211PhotoDeleteUrl(
            $experience,
            $current->id,
            $currentPhoto->id
        )
    )->assertForbidden();

    $this->assertDatabaseHas('photos', [
        'id' => $currentPhoto->id,
    ]);
});

test('photo deletion requires authentication and verification', function () {
    [$owner, $experience, $revision, $photo] =
        createScrum211PhotoDeleteFixture();

    $url = scrum211PhotoDeleteUrl(
        $experience,
        $revision->id,
        $photo->id
    );

    $this->deleteJson($url)
        ->assertUnauthorized();

    $owner->forceFill([
        'email_verified_at' => null,
    ])->save();

    $this->actingAs($owner)
        ->deleteJson($url)
        ->assertForbidden();

    $this->assertDatabaseHas('photos', [
        'id' => $photo->id,
    ]);
});

test('deleted experiences cannot have their photos modified', function () {
    [$owner, $experience, $revision, $photo] =
        createScrum211PhotoDeleteFixture();

    $experience->delete();

    $this->actingAs($owner)
        ->deleteJson(
            scrum211PhotoDeleteUrl(
                $experience,
                $revision->id,
                $photo->id
            )
        )
        ->assertNotFound();

    $this->assertDatabaseHas('photos', [
        'id' => $photo->id,
    ]);
});

test('deleted photo cannot be deleted again', function () {
    [$owner, $experience, $revision, $photo] =
        createScrum211PhotoDeleteFixture();

    $url = scrum211PhotoDeleteUrl(
        $experience,
        $revision->id,
        $photo->id
    );

    $this->actingAs($owner)
        ->deleteJson($url)
        ->assertNoContent();

    $this->deleteJson($url)
        ->assertNotFound();
});

test('submitting an experience without remaining photos is rejected', function () {
    [$owner, $experience, $revision, $photo] =
        createScrum211PhotoDeleteFixture();

    $this->actingAs($owner)
        ->deleteJson(
            scrum211PhotoDeleteUrl(
                $experience,
                $revision->id,
                $photo->id
            )
        )
        ->assertNoContent();

    $this->postJson(
        route('experiences.own.revisions.submissions.store', [
            'experience' => $experience->id,
            'revision' => $revision->id,
        ])
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photos');

    expect($revision->fresh()->submitted_at)
        ->toBeNull();
});
