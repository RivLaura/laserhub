<?php

use App\Actions\Experiences\StorePhoto;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function createRevisionForPhotoTest(
    User $user,
    int $versionNumber = 1
): ExperienceRevision {
    $material = Material::create([
        'name' => 'Material '.$versionNumber,
    ]);

    $workType = WorkType::create([
        'name' => 'Trabajo '.$versionNumber,
    ]);

    $experience = Experience::create([
        'user_id' => $user->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    return ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => $versionNumber,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Experiencia de prueba',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);
}

it('stores a photo and associates it with the revision', function () {
    Storage::fake('experience_photos');
    Storage::fake('public');

    /** @var FilesystemAdapter $disk */
    $disk = Storage::disk('experience_photos');

    $user = User::factory()->create();
    $user->assignRole('usuario');

    $revision = createRevisionForPhotoTest($user);

    $file = UploadedFile::fake()
        ->image('resultado.jpg', 1200, 800)
        ->size(1024);

    $photo = app(StorePhoto::class)->execute(
        $user,
        $revision,
        $file,
        'Resultado del grabado',
        1
    );

    expect($photo->experience_revision_id)->toBe($revision->id)
        ->and($photo->file_name)->toBe('resultado.jpg')
        ->and($photo->mime_type)->toBe('image/jpeg')
        ->and($photo->alt_text)->toBe('Resultado del grabado')
        ->and($photo->display_order)->toBe(1);

    $disk->assertExists($photo->path);

    Storage::disk('public')->assertMissing($photo->path);

    $this->assertDatabaseHas('photos', [
        'id' => $photo->id,
        'experience_revision_id' => $revision->id,
        'path' => $photo->path,
        'file_name' => 'resultado.jpg',
    ]);
});

it('keeps photos independent between revisions', function () {
    Storage::fake('experience_photos');

    /** @var FilesystemAdapter $disk */
    $disk = Storage::disk('experience_photos');

    $user = User::factory()->create();
    $user->assignRole('usuario');

    $material = Material::create([
        'name' => 'Aluminio',
    ]);

    $workType = WorkType::create([
        'name' => 'Marcado',
    ]);

    $experience = Experience::create([
        'user_id' => $user->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    // Crear la primera revisión.
    $revisionOne = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Versión 1',
        'description' => 'Descripción inicial',
        'result' => 'Resultado inicial',
    ]);

    // Guardar la fotografía de la primera revisión.
    $photoOne = app(StorePhoto::class)->execute(
        $user,
        $revisionOne,
        UploadedFile::fake()->image('version-1.jpg')
    );

    // Crear la segunda revisión.
    $revisionTwo = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 2,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Versión 2',
        'description' => 'Descripción corregida',
        'result' => 'Resultado corregido',
    ]);

    // Guardar la fotografía de la revisión vigente.
    $photoTwo = app(StorePhoto::class)->execute(
        $user,
        $revisionTwo,
        UploadedFile::fake()->image('version-2.jpg')
    );

    // Verificar que cada fotografía pertenezca a su versión.
    expect($revisionOne->photos()->count())->toBe(1)
        ->and($revisionTwo->photos()->count())->toBe(1)
        ->and($photoOne->experience_revision_id)->toBe($revisionOne->id)
        ->and($photoTwo->experience_revision_id)->toBe($revisionTwo->id)
        ->and($photoOne->path)->not->toBe($photoTwo->path);

    $disk->assertExists($photoOne->path);
    $disk->assertExists($photoTwo->path);
});

it('rejects an invalid file before storing it', function () {
    Storage::fake('experience_photos');

    /** @var FilesystemAdapter $disk */
    $disk = Storage::disk('experience_photos');

    $user = User::factory()->create();
    $user->assignRole('usuario');

    $revision = createRevisionForPhotoTest($user);

    $file = UploadedFile::fake()->create(
        'document.pdf',
        100,
        'application/pdf'
    );

    expect(fn () => app(StorePhoto::class)->execute($user, $revision, $file))
        ->toThrow(ValidationException::class);

    expect($revision->photos()->count())->toBe(0)
        ->and($disk->allFiles())->toBeEmpty();
});

it('prevents another user from uploading photos to an experience', function () {
    Storage::fake('experience_photos');

    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $otherUser = User::factory()->create();
    $otherUser->assignRole('usuario');

    $revision = createRevisionForPhotoTest($owner);

    $file = UploadedFile::fake()->image('unauthorized.jpg');

    expect(
        fn () => app(StorePhoto::class)->execute(
            $otherUser,
            $revision,
            $file
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->photos()->count())->toBe(0)
        ->and(Storage::disk('experience_photos')->allFiles())->toBeEmpty();
});

it('prevents uploading photos to historical revisions', function () {
    Storage::fake('experience_photos');

    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $historical = createRevisionForPhotoTest($owner);

    $current = $historical->replicate();
    $current->version_number = 2;
    $current->save();

    $file = UploadedFile::fake()->image('historical.jpg');

    expect(
        fn () => app(StorePhoto::class)->execute(
            $owner,
            $historical,
            $file
        )
    )->toThrow(AuthorizationException::class);

    expect($historical->photos()->count())->toBe(0)
        ->and(Storage::disk('experience_photos')->allFiles())->toBeEmpty();
});

it('prevents uploading photos to moderated revisions', function () {
    Storage::fake('experience_photos');

    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $revision = createRevisionForPhotoTest($owner);

    $revision->experience->update([
        'status' => Experience::STATUS_REJECTED,
    ]);

    $revision->moderations()->create([
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'La fotografía debe corregirse.',
        'reviewed_at' => now(),
    ]);

    $file = UploadedFile::fake()->image('moderated.jpg');

    expect(
        fn () => app(StorePhoto::class)->execute(
            $owner,
            $revision,
            $file
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->photos()->count())->toBe(0)
        ->and(Storage::disk('experience_photos')->allFiles())->toBeEmpty();
});

test('outer transaction rollback removes a newly uploaded photo', function () {
    Storage::fake('experience_photos');

    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $revision = createRevisionForPhotoTest($owner);

    $storedPath = null;

    expect(function () use (
        $owner,
        $revision,
        &$storedPath
    ): void {
        DB::transaction(function () use (
            $owner,
            $revision,
            &$storedPath
        ): void {
            $photo = app(StorePhoto::class)->execute(
                $owner,
                $revision,
                UploadedFile::fake()->image('temporal.jpg')
            );

            $storedPath = $photo->path;

            Storage::disk('experience_photos')
                ->assertExists($storedPath);

            throw new RuntimeException(
                'Reversión externa de prueba'
            );
        });
    })->toThrow(
        RuntimeException::class,
        'Reversión externa de prueba'
    );

    // La fotografía no debe permanecer registrada.
    expect($storedPath)->not->toBeNull()
        ->and($revision->photos()->count())->toBe(0);

    // Tampoco debe quedar un archivo huérfano.
    expect(Storage::disk('experience_photos')->allFiles())
        ->toBeEmpty();
});
