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

function createScrum211PhotoMetadataFixture(): array
{
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $material = Material::firstOrCreate(
        ['name' => 'MDF metadatos HTTP'],
        ['active' => true]
    );

    $workType = WorkType::firstOrCreate(
        ['name' => 'Grabado metadatos HTTP'],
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
        'Descripción original',
        1
    );

    return [$owner, $experience, $revision, $photo];
}

function scrum211PhotoMetadataUrl(
    Experience $experience,
    int $revisionId,
    int $photoId
): string {
    return route('experiences.own.revisions.photos.update', [
        'experience' => $experience->id,
        'revision' => $revisionId,
        'photo' => $photoId,
    ]);
}

test('owner updates photo metadata without replacing the file', function () {
    [$owner, $experience, $revision, $photo] =
        createScrum211PhotoMetadataFixture();

    $originalPath = $photo->path;

    $photoUrl = route('experience-photos.show', $photo);

    $this->actingAs($owner)
        ->patchJson(
            scrum211PhotoMetadataUrl(
                $experience,
                $revision->id,
                $photo->id
            ),
            [
                'alt_text' => 'Resultado final del grabado',
                'display_order' => 3,
            ]
        )
        ->assertOk()
        ->assertJsonPath('photo.id', $photo->id)
        ->assertJsonPath(
            'photo.alt_text',
            'Resultado final del grabado'
        )
        ->assertJsonPath('photo.display_order', 3)
        ->assertJsonPath('photo.url', $photoUrl);

    $this->assertDatabaseHas('photos', [
        'id' => $photo->id,
        'experience_revision_id' => $revision->id,
        'alt_text' => 'Resultado final del grabado',
        'display_order' => 3,
        'path' => $originalPath,
    ]);

    Storage::disk('experience_photos')
        ->assertExists($originalPath);

    $this->getJson(
        route('experiences.own.show', $experience->id)
    )
        ->assertOk()
        ->assertJsonPath(
            'revision.photos.0.alt_text',
            'Resultado final del grabado'
        )
        ->assertJsonPath(
            'revision.photos.0.display_order',
            3
        );
});

test('photo metadata supports partial updates and null values', function () {
    [$owner, $experience, $revision, $photo] =
        createScrum211PhotoMetadataFixture();

    $url = scrum211PhotoMetadataUrl(
        $experience,
        $revision->id,
        $photo->id
    );

    $this->actingAs($owner)
        ->patchJson($url, [
            'alt_text' => 'Nueva descripción',
        ])
        ->assertOk()
        ->assertJsonPath('photo.alt_text', 'Nueva descripción')
        ->assertJsonPath('photo.display_order', 1);

    $this->patchJson($url, [
        'display_order' => 0,
    ])
        ->assertOk()
        ->assertJsonPath('photo.alt_text', 'Nueva descripción')
        ->assertJsonPath('photo.display_order', 0);

    $this->patchJson($url, [
        'alt_text' => null,
        'display_order' => null,
    ])
        ->assertOk()
        ->assertJsonPath('photo.alt_text', null)
        ->assertJsonPath('photo.display_order', null);

    expect($photo->fresh()->alt_text)
        ->toBeNull()
        ->and($photo->fresh()->display_order)
        ->toBeNull();
});

test('invalid photo metadata does not change stored values', function () {
    [$owner, $experience, $revision, $photo] =
        createScrum211PhotoMetadataFixture();

    $url = scrum211PhotoMetadataUrl(
        $experience,
        $revision->id,
        $photo->id
    );

    $this->actingAs($owner)
        ->patchJson($url, [
            'alt_text' => str_repeat('A', 256),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('alt_text');

    $this->patchJson($url, [
        'display_order' => -1,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('display_order');

    $this->patchJson($url, [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photo_metadata');

    expect($photo->fresh()->alt_text)
        ->toBe('Descripción original')
        ->and($photo->fresh()->display_order)
        ->toBe(1);
});

test('photo metadata update ignores file and identity manipulation', function () {
    [$owner, $experience, $revision, $photo] =
        createScrum211PhotoMetadataFixture();

    $originalPath = $photo->path;

    $this->actingAs($owner)
        ->patchJson(
            scrum211PhotoMetadataUrl(
                $experience,
                $revision->id,
                $photo->id
            ),
            [
                'alt_text' => 'Cambio permitido',
                'path' => 'experiences/999/revisions/999/otro.jpg',
                'experience_revision_id' => 999999,
                'file_name' => 'archivo-falso.jpg',
                'mime_type' => 'application/pdf',
                'file_size' => 999999,
            ]
        )
        ->assertOk()
        ->assertJsonPath('photo.alt_text', 'Cambio permitido')
        ->assertJsonPath('photo.file_name', 'resultado.jpg')
        ->assertJsonPath('photo.mime_type', 'image/jpeg');

    $this->assertDatabaseHas('photos', [
        'id' => $photo->id,
        'experience_revision_id' => $revision->id,
        'file_name' => 'resultado.jpg',
        'path' => $originalPath,
    ]);

    Storage::disk('experience_photos')
        ->assertExists($originalPath);
});

test('another user cannot modify private photo metadata', function () {
    [$owner, $experience, $revision, $photo] =
        createScrum211PhotoMetadataFixture();

    $other = User::factory()->create();
    $other->assignRole('usuario');

    $this->actingAs($other)
        ->patchJson(
            scrum211PhotoMetadataUrl(
                $experience,
                $revision->id,
                $photo->id
            ),
            ['alt_text' => 'Cambio ajeno']
        )
        ->assertNotFound();

    expect($photo->fresh()->alt_text)
        ->toBe('Descripción original');
});

test('photo must belong to the specified revision', function () {
    [$owner, $experience, $revision, $photo] =
        createScrum211PhotoMetadataFixture();

    $secondRevision = $revision->replicate();
    $secondRevision->version_number = 2;
    $secondRevision->save();

    $this->actingAs($owner)
        ->patchJson(
            scrum211PhotoMetadataUrl(
                $experience,
                $secondRevision->id,
                $photo->id
            ),
            ['alt_text' => 'Modificación incorrecta']
        )
        ->assertNotFound();

    expect($photo->fresh()->alt_text)
        ->toBe('Descripción original');
});

test('historical and submitted revisions cannot update photo metadata', function () {
    [$owner, $experience, $original, $photo] =
        createScrum211PhotoMetadataFixture();

    $current = $original->replicate();
    $current->version_number = 2;
    $current->save();

    $this->actingAs($owner)
        ->patchJson(
            scrum211PhotoMetadataUrl(
                $experience,
                $original->id,
                $photo->id
            ),
            ['alt_text' => 'Cambio histórico']
        )
        ->assertForbidden();

    $currentPhoto = app(StorePhoto::class)->execute(
        $owner,
        $current,
        UploadedFile::fake()->image('actual.jpg')
    );

    $current->update([
        'submitted_at' => now(),
    ]);

    $this->patchJson(
        scrum211PhotoMetadataUrl(
            $experience,
            $current->id,
            $currentPhoto->id
        ),
        ['alt_text' => 'Cambio después del envío']
    )
        ->assertForbidden();

    expect($photo->fresh()->alt_text)
        ->toBe('Descripción original')
        ->and($currentPhoto->fresh()->alt_text)
        ->toBeNull();
});

test('photo metadata endpoint requires authentication and verification', function () {
    [$owner, $experience, $revision, $photo] =
        createScrum211PhotoMetadataFixture();

    $url = scrum211PhotoMetadataUrl(
        $experience,
        $revision->id,
        $photo->id
    );

    $this->patchJson($url, [
        'alt_text' => 'Usuario invitado',
    ])
        ->assertUnauthorized();

    $owner->forceFill([
        'email_verified_at' => null,
    ])->save();

    $this->actingAs($owner)
        ->patchJson($url, [
            'alt_text' => 'Usuario no verificado',
        ])
        ->assertForbidden();

    expect($photo->fresh()->alt_text)
        ->toBe('Descripción original');
});

test('deleted experiences cannot update photo metadata', function () {
    [$owner, $experience, $revision, $photo] =
        createScrum211PhotoMetadataFixture();

    $experience->delete();

    $this->actingAs($owner)
        ->patchJson(
            scrum211PhotoMetadataUrl(
                $experience,
                $revision->id,
                $photo->id
            ),
            ['alt_text' => 'Cambio indebido']
        )
        ->assertNotFound();

    expect($photo->fresh()->alt_text)
        ->toBe('Descripción original');
});

test('owner without permissions cannot modify photo metadata', function () {
    [$owner, $experience, $revision, $photo] =
        createScrum211PhotoMetadataFixture();

    $owner->removeRole('usuario');

    $this->actingAs($owner)
        ->patchJson(
            scrum211PhotoMetadataUrl(
                $experience,
                $revision->id,
                $photo->id
            ),
            ['alt_text' => 'Cambio sin permiso']
        )
        ->assertForbidden();

    expect($photo->fresh()->alt_text)
        ->toBe('Descripción original');
});
