<?php

use App\Actions\Experiences\DeleteExperiencePhoto;
use App\Actions\Experiences\StorePhoto;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\Photo;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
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

            expect($photo->display_order)->toBe(1);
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

it('assigns consecutive automatic positions from the first upload', function () {
    Storage::fake('experience_photos');
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $revision = createRevisionForPhotoTest($owner);
    $store = app(StorePhoto::class);

    $first = $store->execute($owner, $revision, UploadedFile::fake()->image('first.jpg'));
    $second = $store->execute($owner, $revision, UploadedFile::fake()->image('second.jpg'), displayOrder: null);

    expect([$first->display_order, $second->display_order])->toBe([1, 2]);
});

it('appends after the effective order and only compacts at the maximum', function (array $existingOrders, array $expectedOrders) {
    $disk = Storage::fake('experience_photos');
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $revision = createRevisionForPhotoTest($owner);
    $store = app(StorePhoto::class);

    $existing = [];
    foreach ($existingOrders as $index => $order) {
        $photo = $store->execute($owner, $revision, UploadedFile::fake()->image("existing-{$index}.jpg"), 'Existing', $order);
        if ($order === null) {
            $photo->update(['display_order' => null]);
        }
        $existing[] = $photo;
    }
    $before = $revision->photos()->orderBy('display_order')->orderBy('id')->pluck('id')->all();

    $newPhoto = $store->execute($owner, $revision, UploadedFile::fake()->image('new.jpg'));

    $ordered = $revision->photos()->orderBy('display_order')->orderBy('id')->get();
    expect($ordered->modelKeys())->toBe([...$before, $newPhoto->id])
        ->and($ordered->pluck('display_order')->all())->toBe($expectedOrders);
    foreach ($existing as $photo) {
        expect($photo->fresh()->alt_text)->toBe('Existing');
        $disk->assertExists($photo->path);
    }
})->with([
    'null only' => [[null, null], [null, null, 1]],
    'mixed positions with zero, ties and gaps' => [[8, null, 0, 8], [null, 0, 8, 8, 9]],
    'at the last free position' => [[4294967294], [4294967294, 4294967295]],
    'compact at the maximum' => [[4294967295, null, 0, 4294967295], [1, 2, 3, 4, 5]],
]);

it('rejects explicit positions outside the unsigned integer range before storing', function (int $order) {
    $disk = Storage::fake('experience_photos');
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $revision = createRevisionForPhotoTest($owner);

    expect(fn () => app(StorePhoto::class)->execute(
        $owner,
        $revision,
        UploadedFile::fake()->image('new.jpg'),
        displayOrder: $order,
    ))->toThrow(function (ValidationException $exception): void {
        expect($exception->errors())->toHaveKey('display_order');
    });

    expect($revision->photos()->count())->toBe(0)
        ->and($disk->allFiles())->toBe([]);
})->with([-1, 4294967296]);

it('rolls back compaction and compensates the new file when insertion throws', function () {
    $disk = Storage::fake('experience_photos');
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $revision = createRevisionForPhotoTest($owner);
    $store = app(StorePhoto::class);
    $existing = $store->execute($owner, $revision, UploadedFile::fake()->image('existing.jpg'), displayOrder: 4294967295);

    $dispatcher = Photo::getEventDispatcher();
    Photo::setEventDispatcher(clone $dispatcher);
    Photo::creating(function (Photo $photo) use ($existing): void {
        expect($existing->fresh()->display_order)->toBe(1);
        Storage::disk('experience_photos')->assertExists($photo->path);

        throw new RuntimeException('Photo insertion failed');
    });

    try {
        expect(fn () => $store->execute($owner, $revision, UploadedFile::fake()->image('new.jpg')))
            ->toThrow(RuntimeException::class, 'Photo insertion failed');
    } finally {
        Photo::setEventDispatcher($dispatcher);
    }

    expect($existing->fresh()->display_order)->toBe(4294967295)
        ->and($revision->photos()->count())->toBe(1)
        ->and($disk->allFiles())->toBe([$existing->path]);
});

it('assigns positions within the editable revision without changing historical photos', function () {
    $disk = Storage::fake('experience_photos');
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $historical = createRevisionForPhotoTest($owner);
    $store = app(StorePhoto::class);
    $oldPhoto = $store->execute($owner, $historical, UploadedFile::fake()->image('historical.jpg'), displayOrder: 4294967295);
    $editable = $historical->replicate();
    $editable->version_number = 2;
    $editable->save();

    $newPhoto = $store->execute($owner, $editable, UploadedFile::fake()->image('editable.jpg'));

    expect($newPhoto->display_order)->toBe(1)
        ->and($oldPhoto->fresh()->display_order)->toBe(4294967295)
        ->and($historical->photos()->count())->toBe(1);
    $disk->assertExists($oldPhoto->path);
});

it('rejects an invalid revision identity without changing either experience', function (string $case) {
    $disk = Storage::fake('experience_photos');
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $original = createRevisionForPhotoTest($owner);
    $other = createRevisionForPhotoTest($owner, 2);
    $store = app(StorePhoto::class);
    $store->execute($owner, $original, UploadedFile::fake()->image('original.jpg'), 'Original', 7);
    $store->execute($owner, $other, UploadedFile::fake()->image('other.jpg'), 'Otra experiencia', 9);
    $originalBefore = $original->photos()->sole()->getAttributes();
    $otherBefore = $other->photos()->sole()->getAttributes();
    $filesBefore = $disk->allFiles();
    $subject = $original->fresh();

    switch ($case) {
        case 'unpersisted':
            $subject = new ExperienceRevision;
            $subject->setRawAttributes($original->getAttributes(), true);
            break;
        case 'altered revision ID':
            $subject->id = $other->id;
            break;
        case 'altered experience ID':
            $subject->experience_id = $other->experience_id;
            break;
        case 'inconsistent original keys':
            $subject->experience_id = $other->experience_id;
            $subject->syncOriginalAttribute('experience_id');
            break;
        case 'redirect to another editable experience':
            $subject->id = $other->id;
            $subject->experience_id = $other->experience_id;
            break;
    }

    expect(fn () => $store->execute($owner, $subject, UploadedFile::fake()->image('unexpected.jpg')))
        ->toThrow(ModelNotFoundException::class);

    expect($original->photos()->sole()->getAttributes())->toBe($originalBefore)
        ->and($other->photos()->sole()->getAttributes())->toBe($otherBefore)
        ->and($disk->allFiles())->toBe($filesBefore);
})->with([
    'unpersisted',
    'altered revision ID',
    'altered experience ID',
    'inconsistent original keys',
    'redirect to another editable experience',
]);

it('appends after the surviving positions when an intermediate photo is deleted', function () {
    Storage::fake('experience_photos');
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $revision = createRevisionForPhotoTest($owner);
    $store = app(StorePhoto::class);
    $first = $store->execute($owner, $revision, UploadedFile::fake()->image('first.jpg'));
    $middle = $store->execute($owner, $revision, UploadedFile::fake()->image('middle.jpg'));
    $last = $store->execute($owner, $revision, UploadedFile::fake()->image('last.jpg'));

    app(DeleteExperiencePhoto::class)->execute($owner, $revision, $middle);
    $new = $store->execute($owner, $revision, UploadedFile::fake()->image('new.jpg'));

    $ordered = $revision->photos()->orderBy('display_order')->orderBy('id')->get();
    expect($ordered->modelKeys())->toBe([$first->id, $last->id, $new->id])
        ->and($ordered->pluck('display_order')->all())->toBe([1, 3, 4]);
});
