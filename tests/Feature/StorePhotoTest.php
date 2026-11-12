<?php

use App\Actions\Experiences\StorePhoto;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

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
    Storage::fake('public');

    /** @var FilesystemAdapter $disk */
    $disk = Storage::disk('public');

    $user = User::factory()->create();
    $revision = createRevisionForPhotoTest($user);

    $file = UploadedFile::fake()
        ->image('resultado.jpg', 1200, 800)
        ->size(1024);

    $photo = app(StorePhoto::class)->execute(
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

    $this->assertDatabaseHas('photos', [
        'id' => $photo->id,
        'experience_revision_id' => $revision->id,
        'path' => $photo->path,
        'file_name' => 'resultado.jpg',
    ]);
});

it('keeps photos independent between revisions', function () {
    Storage::fake('public');

    /** @var FilesystemAdapter $disk */
    $disk = Storage::disk('public');

    $user = User::factory()->create();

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

    $revisionOne = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Versión 1',
        'description' => 'Descripción inicial',
        'result' => 'Resultado inicial',
    ]);

    $revisionTwo = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 2,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Versión 2',
        'description' => 'Descripción corregida',
        'result' => 'Resultado corregido',
    ]);

    $photoOne = app(StorePhoto::class)->execute(
        $revisionOne,
        UploadedFile::fake()->image('version-1.jpg')
    );

    $photoTwo = app(StorePhoto::class)->execute(
        $revisionTwo,
        UploadedFile::fake()->image('version-2.jpg')
    );

    expect($revisionOne->photos()->count())->toBe(1)
        ->and($revisionTwo->photos()->count())->toBe(1)
        ->and($photoOne->experience_revision_id)->toBe($revisionOne->id)
        ->and($photoTwo->experience_revision_id)->toBe($revisionTwo->id)
        ->and($photoOne->path)->not->toBe($photoTwo->path);

    $disk->assertExists($photoOne->path);
    $disk->assertExists($photoTwo->path);
});

it('rejects an invalid file before storing it', function () {
    Storage::fake('public');

    /** @var FilesystemAdapter $disk */
    $disk = Storage::disk('public');

    $user = User::factory()->create();
    $revision = createRevisionForPhotoTest($user);

    $file = UploadedFile::fake()->create(
        'document.pdf',
        100,
        'application/pdf'
    );

    expect(fn () => app(StorePhoto::class)->execute($revision, $file))
        ->toThrow(ValidationException::class);

    expect($revision->photos()->count())->toBe(0)
        ->and($disk->allFiles())->toBeEmpty();
});
