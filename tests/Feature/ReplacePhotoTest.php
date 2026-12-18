
<?php

use App\Actions\Experiences\ReplacePhoto;
use App\Actions\Experiences\StorePhoto;
use App\Models\Experience;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    Storage::fake('experience_photos');
});

function createPhotoReplacementFixture(): array
{
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $material = Material::create([
        'name' => 'Material para reemplazo',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado para reemplazo',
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
        'title' => 'Experiencia con fotografía',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);

    $photo = app(StorePhoto::class)->execute(
        $owner,
        $revision,
        UploadedFile::fake()->image('original.jpg'),
        'Fotografía original',
        1
    );

    return [$owner, $experience, $revision, $photo];
}

test('owner can replace a photo in an editable revision', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoReplacementFixture();

    $oldPath = $photo->path;

    $replaced = app(ReplacePhoto::class)->execute(
        $owner,
        $photo,
        UploadedFile::fake()->image('actualizada.png'),
        'Fotografía actualizada',
        2
    );

    expect($replaced->id)->toBe($photo->id)
        ->and($replaced->path)->not->toBe($oldPath)
        ->and($replaced->file_name)->toBe('actualizada.png')
        ->and($replaced->mime_type)->toBe('image/png')
        ->and($replaced->alt_text)->toBe('Fotografía actualizada')
        ->and($replaced->display_order)->toBe(2)
        ->and($revision->photos()->count())->toBe(1);

    Storage::disk('experience_photos')
        ->assertExists($replaced->path);

    Storage::disk('experience_photos')
        ->assertMissing($oldPath);
});

test('replacement preserves metadata when optional values are omitted', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoReplacementFixture();

    $replaced = app(ReplacePhoto::class)->execute(
        $owner,
        $photo,
        UploadedFile::fake()->image('nueva.jpg')
    );

    expect($replaced->alt_text)->toBe('Fotografía original')
        ->and($replaced->display_order)->toBe(1);
});

test('another user cannot replace the owners photograph', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoReplacementFixture();

    $otherUser = User::factory()->create();
    $otherUser->assignRole('usuario');

    $oldPath = $photo->path;

    expect(
        fn () => app(ReplacePhoto::class)->execute(
            $otherUser,
            $photo,
            UploadedFile::fake()->image('ajena.jpg')
        )
    )->toThrow(AuthorizationException::class);

    expect($photo->fresh()->path)->toBe($oldPath);

    Storage::disk('experience_photos')
        ->assertExists($oldPath);
});

test('unverified owner cannot replace a photograph', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoReplacementFixture();

    $owner->forceFill([
        'email_verified_at' => null,
    ])->save();

    expect(
        fn () => app(ReplacePhoto::class)->execute(
            $owner,
            $photo,
            UploadedFile::fake()->image('nueva.jpg')
        )
    )->toThrow(AuthorizationException::class);
});

test('historical revision photograph cannot be replaced', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoReplacementFixture();

    $oldPath = $photo->path;

    $newRevision = $revision->replicate();
    $newRevision->version_number = 2;
    $newRevision->save();

    expect(
        fn () => app(ReplacePhoto::class)->execute(
            $owner,
            $photo,
            UploadedFile::fake()->image('nueva.jpg')
        )
    )->toThrow(AuthorizationException::class);

    expect($photo->fresh()->path)->toBe($oldPath);

    Storage::disk('experience_photos')
        ->assertExists($oldPath);
});

test('submitted revision photograph cannot be replaced', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoReplacementFixture();

    $revision->update([
        'submitted_at' => now(),
    ]);

    expect(
        fn () => app(ReplacePhoto::class)->execute(
            $owner,
            $photo,
            UploadedFile::fake()->image('nueva.jpg')
        )
    )->toThrow(AuthorizationException::class);
});

test('moderated revision photograph cannot be replaced', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoReplacementFixture();

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $revision->moderations()->create([
        'moderator_id' => $administrator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Requiere corrección.',
        'reviewed_at' => now(),
    ]);

    $experience->update([
        'status' => Experience::STATUS_REJECTED,
    ]);

    expect(
        fn () => app(ReplacePhoto::class)->execute(
            $owner,
            $photo,
            UploadedFile::fake()->image('nueva.jpg')
        )
    )->toThrow(AuthorizationException::class);
});

test('invalid replacement does not remove the original photograph', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoReplacementFixture();

    $oldPath = $photo->path;

    $invalidFile = UploadedFile::fake()->create(
        'documento.pdf',
        100,
        'application/pdf'
    );

    expect(
        fn () => app(ReplacePhoto::class)->execute(
            $owner,
            $photo,
            $invalidFile
        )
    )->toThrow(ValidationException::class);

    expect($photo->fresh()->path)->toBe($oldPath)
        ->and($revision->photos()->count())->toBe(1);

    Storage::disk('experience_photos')
        ->assertExists($oldPath);

    expect(Storage::disk('experience_photos')->allFiles())
        ->toHaveCount(1);
});

test('outer transaction rollback preserves the original photo', function () {
    [$owner, $experience, $revision, $photo] =
        createPhotoReplacementFixture();

    $oldPath = $photo->path;
    $newPath = null;

    expect(function () use (
        $owner,
        $photo,
        $oldPath,
        &$newPath
    ): void {
        DB::transaction(function () use (
            $owner,
            $photo,
            $oldPath,
            &$newPath
        ): void {
            $replaced = app(ReplacePhoto::class)->execute(
                $owner,
                $photo,
                UploadedFile::fake()->image('temporal.png')
            );

            $newPath = $replaced->path;

            // La transacción externa aún no confirmó.
            Storage::disk('experience_photos')
                ->assertExists($oldPath);

            throw new RuntimeException(
                'Reversión externa de prueba'
            );
        });
    })->toThrow(
        RuntimeException::class,
        'Reversión externa de prueba'
    );

    // MySQL debe conservar la ruta original.
    expect($photo->fresh()->path)->toBe($oldPath)
        ->and($revision->photos()->count())->toBe(1)
        ->and($newPath)->not->toBeNull();

    // El archivo original debe seguir existiendo.
    Storage::disk('experience_photos')
        ->assertExists($oldPath);

    // El nuevo archivo debe haberse eliminado.
    Storage::disk('experience_photos')
        ->assertMissing($newPath);
});
