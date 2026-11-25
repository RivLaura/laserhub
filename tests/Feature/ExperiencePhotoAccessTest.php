
<?php

use App\Actions\Experiences\ListRevisionPhotos;
use App\Actions\Experiences\StorePhoto;
use App\Models\Experience;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    Storage::fake('experience_photos');
});

/**
 * Crea una fotografía asociada a una revisión pendiente.
 *
 * @return array<int, mixed>
 */
function createPhotoAccessFixture(): array
{
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $material = Material::create([
        'name' => 'Material para fotografía',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado para fotografía',
        'active' => true,
    ]);

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Experiencia fotográfica',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);

    $photo = app(StorePhoto::class)->execute(
        $owner,
        $revision,
        UploadedFile::fake()->image('resultado.jpg')
    );

    return [$owner, $experience, $revision, $photo];
}

test('owner can view a private photo from a pending revision', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoAccessFixture();

    $response = $this->actingAs($owner)
        ->get(route('experience-photos.show', $photo));

    $response->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->headers->get('Cache-Control'))
        ->toContain('no-store');
});

test('another user cannot view a pending experience photo', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoAccessFixture();

    $otherUser = User::factory()->create();
    $otherUser->assignRole('usuario');

    $this->actingAs($otherUser)
        ->get(route('experience-photos.show', $photo))
        ->assertForbidden();
});

test('guest cannot access private photo endpoint', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoAccessFixture();

    $this->get(route('experience-photos.show', $photo))
        ->assertRedirect(route('login'));
});

test('verified administrator can view pending photo', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoAccessFixture();

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $this->actingAs($administrator)
        ->get(route('experience-photos.show', $photo))
        ->assertOk();
});

test('registered user can view a properly approved photo regardless of email verification', function (bool $verified) {
    [$owner, $experience, $revision, $photo] =
        createPhotoAccessFixture();

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $revision->update([
        'submitted_at' => now(),
    ]);

    $revision->moderations()->create([
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);

    $experience->update([
        'status' => Experience::STATUS_APPROVED,
    ]);

    $reader = ($verified ? User::factory() : User::factory()->unverified())->create();
    $reader->assignRole('usuario');

    $this->actingAs($reader)
        ->get(route('experience-photos.show', $photo))
        ->assertOk();
})->with([
    'verified' => true,
    'unverified' => false,
]);

test('missing photo file returns not found', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoAccessFixture();

    Storage::disk('experience_photos')->delete($photo->path);

    $this->actingAs($owner)
        ->get(route('experience-photos.show', $photo))
        ->assertNotFound();
});

test('deleted experience photo is not accessible', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoAccessFixture();

    $experience->delete();

    $this->actingAs($owner)
        ->get(route('experience-photos.show', $photo))
        ->assertNotFound();
});

test('owner can list photos of a pending revision in display order', function () {
    [$owner, $experience, $revision, $firstPhoto] =
        createPhotoAccessFixture();

    $firstPhoto->update([
        'display_order' => 2,
    ]);

    $secondPhoto = app(StorePhoto::class)->execute(
        $owner,
        $revision,
        UploadedFile::fake()->image('segunda.png'),
        'Segunda fotografía',
        1
    );

    $photos = app(ListRevisionPhotos::class)
        ->execute($owner, $revision);

    expect($photos)->toHaveCount(2)
        ->and($photos[0]->id)->toBe($secondPhoto->id)
        ->and($photos[1]->id)->toBe($firstPhoto->id)
        ->and($photos[0]->experience_revision_id)
        ->toBe($revision->id);
});

test('another user cannot list photos of a pending revision', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoAccessFixture();

    $otherUser = User::factory()->create();
    $otherUser->assignRole('usuario');

    expect(
        fn () => app(ListRevisionPhotos::class)
            ->execute($otherUser, $revision)
    )->toThrow(AuthorizationException::class);
});

test('administrator can list photos of a pending revision', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoAccessFixture();

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $photos = app(ListRevisionPhotos::class)
        ->execute($administrator, $revision);

    expect($photos)->toHaveCount(1)
        ->and($photos[0]->id)->toBe($photo->id);
});

test('registered user can list photos of an approved revision', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoAccessFixture();

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $revision->update([
        'submitted_at' => now(),
    ]);

    $revision->moderations()->create([
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);

    $experience->update([
        'status' => Experience::STATUS_APPROVED,
    ]);

    $reader = User::factory()->create();
    $reader->assignRole('usuario');

    $photos = app(ListRevisionPhotos::class)
        ->execute($reader, $revision);

    expect($photos)->toHaveCount(1)
        ->and($photos[0]->id)->toBe($photo->id);
});

test('photos of a deleted experience cannot be listed', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoAccessFixture();

    $experience->delete();

    expect(
        fn () => app(ListRevisionPhotos::class)
            ->execute($owner, $revision)
    )->toThrow(ModelNotFoundException::class);
});

test('another user cannot view a rejected experience photo', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoAccessFixture();

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $revision->update([
        'submitted_at' => now(),
    ]);

    $revision->moderations()->create([
        'moderator_id' => $administrator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Se requiere corregir la experiencia.',
        'reviewed_at' => now(),
    ]);

    $experience->update([
        'status' => Experience::STATUS_REJECTED,
    ]);

    $reader = User::factory()->create();
    $reader->assignRole('usuario');

    $this->actingAs($reader)
        ->get(route('experience-photos.show', $photo))
        ->assertForbidden();

    // La fotografía sigue disponible para el propietario.
    $this->actingAs($owner)
        ->get(route('experience-photos.show', $photo))
        ->assertOk();
});

test('another user cannot view a historical revision photo', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoAccessFixture();

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $revision->update([
        'submitted_at' => now(),
    ]);

    $revision->moderations()->create([
        'moderator_id' => $administrator->id,
        'decision' => Experience::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);

    $experience->update([
        'status' => Experience::STATUS_APPROVED,
    ]);

    // Crear una nueva revisión convierte la anterior
    // en histórica.
    $newRevision = $revision->replicate();
    $newRevision->version_number = 2;
    $newRevision->submitted_at = null;
    $newRevision->save();

    $reader = User::factory()->create();
    $reader->assignRole('usuario');

    $this->actingAs($reader)
        ->get(route('experience-photos.show', $photo))
        ->assertForbidden();

    // El propietario conserva acceso a su historial.
    $this->actingAs($owner)
        ->get(route('experience-photos.show', $photo))
        ->assertOk();
});

test('unverified owner cannot view a private pending photo', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoAccessFixture();

    $owner->forceFill([
        'email_verified_at' => null,
    ])->save();

    $this->actingAs($owner)
        ->get(route('experience-photos.show', $photo))
        ->assertForbidden();
});

test('unverified administrator cannot view a private pending photo', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoAccessFixture();

    $administrator = User::factory()->unverified()->create();
    $administrator->assignRole('administrador');

    $this->actingAs($administrator)
        ->get(route('experience-photos.show', $photo))
        ->assertForbidden();
});

test('public disk file cannot substitute a missing private photo', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoAccessFixture();

    Storage::fake('public');

    $privateDisk = Storage::disk('experience_photos');
    $publicDisk = Storage::disk('public');

    // Simular una copia antigua en el almacenamiento público.
    $publicDisk->put(
        $photo->path,
        $privateDisk->get($photo->path)
    );

    // Eliminar únicamente la versión privada.
    $privateDisk->delete($photo->path);

    $publicDisk->assertExists($photo->path);
    $privateDisk->assertMissing($photo->path);

    // El controlador no debe utilizar public como alternativa.
    $this->actingAs($owner)
        ->get(route('experience-photos.show', $photo))
        ->assertNotFound();
});
