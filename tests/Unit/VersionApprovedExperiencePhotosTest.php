<?php

use App\Actions\Experiences\ExperienceVersionResult;
use App\Actions\Experiences\ListApprovedExperiences;
use App\Actions\Experiences\PhotoChange;
use App\Actions\Experiences\StorePhoto;
use App\Actions\Experiences\SubmitExperienceRevision;
use App\Actions\Experiences\VersionApprovedExperiencePhotos;
use App\Actions\Moderations\ListPendingModerationRevisions;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\HatchConfiguration;
use App\Models\Material;
use App\Models\Photo;
use App\Models\User;
use App\Models\WorkType;
use App\Services\Ai\Knowledge\PublishableExperiences;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use League\Flysystem\UnableToReadFile;
use Tests\TestCase;

uses(TestCase::class, DatabaseMigrations::class);

function approvedPhotoVersionFixture(int $count = 2): array
{
    test()->seed(RolePermissionSeeder::class);
    $disk = Storage::fake('experience_photos');
    $author = User::factory()->create();
    $author->assignRole('usuario');
    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');
    $experience = $author->experiences()->create(['status' => Experience::STATUS_PENDING]);
    $source = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => Material::create(['name' => 'MDF', 'active' => true])->id,
        'work_type_id' => WorkType::create(['name' => 'Corte', 'active' => true])->id,
        'title' => 'Original',
        'description' => 'Descripción',
        'result' => 'Resultado',
    ]);
    $parameter = ['name' => 'Potencia', 'value' => '10', 'value_type' => 'number', 'unit' => '%'];
    $source->technicalParameters()->create($parameter);
    $source->hatchConfigurations()->create(['name' => 'Base'])->hatchParameters()->create($parameter);
    $photos = [];
    for ($index = 1; $index <= $count; $index++) {
        $photos[] = app(StorePhoto::class)->execute($author, $source, UploadedFile::fake()->image("foto-$index.png", $index + 8, 8), "Foto $index", $index * 4);
    }
    $source->update(['submitted_at' => now()]);
    $source->moderations()->create(['moderator_id' => $moderator->id, 'decision' => Experience::STATUS_APPROVED, 'reviewed_at' => now()]);
    $experience->update(['status' => Experience::STATUS_APPROVED]);

    return [$author, $experience, $source, $photos, $disk, $moderator];
}

function photoVersionSnapshot(ExperienceRevision $source): array
{
    return $source->fresh()->load(['photos', 'moderations', 'technicalParameters', 'hatchConfigurations.hatchParameters'])->toArray();
}

function photoVersionFileHashes(FilesystemAdapter $disk): array
{
    $hashes = [];
    foreach ($disk->allFiles() as $path) {
        $hashes[$path] = hash('sha256', $disk->get($path));
    }
    ksort($hashes);

    return $hashes;
}

function photoVersionIsPublic(Experience $experience): bool
{
    return app(ListApprovedExperiences::class)->execute()->whereKey($experience->id)->exists()
        && app(PublishableExperiences::class)->query()->whereKey($experience->id)->exists();
}

function executePhotoVersion(User $author, ExperienceRevision $source, PhotoChange $change): ExperienceVersionResult
{
    return app(VersionApprovedExperiencePhotos::class)->execute($author, $source->experience_id, $source->id, $change);
}

function photoVersionAdd(string $name = 'nueva.png'): PhotoChange
{
    return PhotoChange::add([['file' => UploadedFile::fake()->image($name, 17, 8)]]);
}

test('versions photo changes with independent rows paths and bytes', function (string $operation, array $names, array $alternatives) {
    [$author, $experience, $source, [$first, $second], $disk, $moderator] = approvedPhotoVersionFixture();
    $history = photoVersionSnapshot($source);
    $hashes = photoVersionFileHashes($disk);
    $change = match ($operation) {
        'add' => photoVersionAdd(),
        'batch' => PhotoChange::add([
            ['file' => UploadedFile::fake()->image('nueva.png', 17, 8)],
            ['file' => UploadedFile::fake()->image('duplicada.png', 9, 8), 'alt_text' => 'Duplicada'],
        ]),
        'replace' => PhotoChange::replace($first->id, UploadedFile::fake()->image('sustituta.png', 17, 8)),
        'replace metadata' => PhotoChange::replace($first->id, UploadedFile::fake()->image('foto-1.png', 9, 8), 'Actualizada'),
        'delete' => PhotoChange::delete($first->id),
        'order' => PhotoChange::reorder([$second->id, $first->id]),
        'alt' => PhotoChange::altText($first->id, null),
    };

    $result = executePhotoVersion($author, $source, $change);
    $target = $result->revision;
    $destination = $target->photos()->orderBy('display_order')->orderBy('id')->get();
    expect($result->created)->toBeTrue()
        ->and($target->version_number)->toBe(2)
        ->and($target->submitted_at)->toBeNull()
        ->and($target->moderations()->count())->toBe(0)
        ->and($experience->fresh()->status)->toBe(Experience::STATUS_PENDING)
        ->and($target->title)->toBe($source->title)
        ->and($target->technicalParameters()->sole()->value)->toBe('10')
        ->and($target->hatchConfigurations()->sole()->hatchParameters()->sole()->value)->toBe('10')
        ->and($destination->pluck('file_name')->all())->toBe($names)
        ->and($destination->pluck('alt_text')->all())->toBe($alternatives)
        ->and(photoVersionSnapshot($source))->toBe($history)
        ->and(array_intersect_key(photoVersionFileHashes($disk), $hashes))->toBe($hashes)
        ->and($disk->allFiles())->toHaveCount(count($hashes) + count($names))
        ->and(app(ListApprovedExperiences::class)->execute()->whereKey($experience->id)->exists())->toBeFalse()
        ->and(app(PublishableExperiences::class)->query()->whereKey($experience->id)->exists())->toBeFalse()
        ->and(app(ListPendingModerationRevisions::class)->execute($moderator)->total())->toBe(0);

    foreach ($destination as $photo) {
        expect($photo->id)->not->toBeIn([$first->id, $second->id])
            ->and($photo->path)->toStartWith("experiences/{$experience->id}/revisions/{$target->id}/")
            ->and($photo->mime_type)->toBe('image/png')
            ->and($photo->file_size)->toBe($disk->size($photo->path));
        $image = match ($photo->file_name) {
            'foto-1.png', 'duplicada.png' => $hashes[$first->path],
            'foto-2.png' => $hashes[$second->path],
            default => hash('sha256', UploadedFile::fake()->image('expected.png', 17, 8)->getContent()),
        };
        expect(hash('sha256', $disk->get($photo->path)))->toBe($image);
    }

    test()->actingAs($author)->get(route('experience-photos.show', $destination->first()))->assertOk();
    expect(app(SubmitExperienceRevision::class)->execute($author, $target)->submitted_at)->not->toBeNull()
        ->and(fn () => executePhotoVersion($author, $source, $change))->toThrow(ValidationException::class)
        ->and($experience->revisions()->count())->toBe(2);
})->with([
    ['add', ['foto-1.png', 'foto-2.png', 'nueva.png'], ['Foto 1', 'Foto 2', null]],
    ['batch', ['foto-1.png', 'foto-2.png', 'nueva.png', 'duplicada.png'], ['Foto 1', 'Foto 2', null, 'Duplicada']],
    ['replace', ['sustituta.png', 'foto-2.png'], ['Foto 1', 'Foto 2']],
    ['replace metadata', ['foto-1.png', 'foto-2.png'], ['Actualizada', 'Foto 2']],
    ['delete', ['foto-2.png'], ['Foto 2']],
    ['order', ['foto-2.png', 'foto-1.png'], ['Foto 2', 'Foto 1']],
    ['alt', ['foto-1.png', 'foto-2.png'], [null, 'Foto 2']],
]);

test('retains a valid PNG from a local file stream when adding a batch', function () {
    [$author, $experience, $source, [$photo], $disk] = approvedPhotoVersionFixture(1);
    $historical = UploadedFile::fake()->image('historical.png', 420, 260);
    $disk->put($photo->path, $historical->getContent());
    $photo->update(['file_size' => $disk->size($photo->path)]);
    $history = photoVersionSnapshot($source);
    $hashes = photoVersionFileHashes($disk);

    $result = executePhotoVersion($author, $source, PhotoChange::add([
        ['file' => UploadedFile::fake()->image('first.png', 17, 8)],
        ['file' => UploadedFile::fake()->image('second.png', 18, 8)],
    ]));

    $retained = $result->revision->photos()->where('file_name', $photo->file_name)->sole();
    expect($result->created)->toBeTrue()
        ->and($experience->revisions()->count())->toBe(2)
        ->and($result->revision->photos()->count())->toBe(3)
        ->and($retained->id)->not->toBe($photo->id)
        ->and($retained->path)->toStartWith("experiences/{$experience->id}/revisions/{$result->revision->id}/")
        ->and(hash('sha256', $disk->get($retained->path)))->toBe($hashes[$photo->path])
        ->and(photoVersionSnapshot($source))->toBe($history)
        ->and(array_intersect_key(photoVersionFileHashes($disk), $hashes))->toBe($hashes)
        ->and($disk->allFiles())->toHaveCount(4);
});

test('rejects oversized or unreadable retained streams without changing the approved revision', function (string $failure) {
    [$author, $experience, $source, [$photo], $disk] = approvedPhotoVersionFixture(1);
    if ($failure === 'oversized') {
        $disk->append($photo->path, str_repeat('x', (int) config('photos.max_size_kb') * 1024));
    } else {
        $faultDisk = Mockery::mock(FilesystemAdapter::class, [$disk->getDriver(), $disk->getAdapter(), $disk->getConfig()])->makePartial();
        $faultDisk->shouldReceive('readStream')->with($photo->path)->once()
            ->andThrow(UnableToReadFile::fromLocation($photo->path));
        Storage::set('experience_photos', $faultDisk);
    }
    $history = photoVersionSnapshot($source);
    $hashes = photoVersionFileHashes($disk);

    try {
        executePhotoVersion($author, $source, photoVersionAdd());
        test()->fail('A retained stream that cannot be read or exceeds the limit must prevent versioning.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey("photos.{$photo->id}");
    }

    expect($experience->revisions()->count())->toBe(1)
        ->and(photoVersionSnapshot($source))->toBe($history)
        ->and(photoVersionFileHashes($disk))->toBe($hashes)
        ->and(photoVersionIsPublic($experience))->toBeTrue();
})->with(['oversized', 'read failure']);

test('allows a version without photos after deleting the last one', function () {
    [$author, $experience, $source, [$photo], $disk] = approvedPhotoVersionFixture(1);
    $hashes = photoVersionFileHashes($disk);
    $result = executePhotoVersion($author, $source, PhotoChange::delete($photo->id));

    expect($result->created)->toBeTrue()
        ->and($result->revision->photos()->count())->toBe(0)
        ->and(photoVersionFileHashes($disk))->toBe($hashes)
        ->and(fn () => app(SubmitExperienceRevision::class)->execute($author, $result->revision))->toThrow(ValidationException::class);
});

test('keeps the approved version for equivalent photo changes', function (string $operation) {
    [$author, $experience, $source, [$first, $second], $disk] = approvedPhotoVersionFixture();
    if ($operation === 'missing other photo') {
        $disk->delete($second->path);
    }
    $history = photoVersionSnapshot($source);
    $files = photoVersionFileHashes($disk);
    $change = match ($operation) {
        'same file' => PhotoChange::replace($first->id, UploadedFile::fake()->image('foto-1.png', 9, 8)),
        'different name' => PhotoChange::replace($first->id, UploadedFile::fake()->image('renombrada.png', 9, 8)),
        'same alt' => PhotoChange::altText($first->id, 'Foto 1'),
        'same order', 'missing other photo' => PhotoChange::reorder([$first->id, $second->id]),
    };

    $result = executePhotoVersion($author, $source, $change);
    expect($result->created)->toBeFalse()
        ->and($result->revision->id)->toBe($source->id)
        ->and($experience->revisions()->count())->toBe(1)
        ->and(photoVersionSnapshot($source))->toBe($history)
        ->and(photoVersionFileHashes($disk))->toBe($files)
        ->and(photoVersionIsPublic($experience))->toBeTrue();
})->with(['same file', 'different name', 'same alt', 'same order', 'missing other photo']);

test('rejects invalid photo proposals without changing the source', function (string $operation) {
    [$author, $experience, $source, [$first, $second], $disk] = approvedPhotoVersionFixture();
    $history = photoVersionSnapshot($source);
    $files = photoVersionFileHashes($disk);
    $change = match ($operation) {
        'invalid batch' => PhotoChange::add([
            ['file' => UploadedFile::fake()->image('válida.png')],
            ['file' => UploadedFile::fake()->create('inválida.pdf', 10, 'application/pdf')],
        ]),
        'size' => PhotoChange::replace($first->id, UploadedFile::fake()->image('grande.png')->size(5121)),
        'bad header' => PhotoChange::add([['file' => UploadedFile::fake()->createWithContent('falsa.png', "\x89PNG\r\n\x1a\n")]]),
        'metadata' => PhotoChange::altText($first->id, str_repeat('a', 256)),
        'position' => PhotoChange::replace($first->id, UploadedFile::fake()->image('nueva.png'), displayOrder: -1),
        'incomplete' => PhotoChange::reorder([$first->id]),
        'duplicate' => PhotoChange::reorder([$first->id, $first->id]),
        'foreign' => PhotoChange::reorder([$first->id, $second->id + 100]),
        'invalid ID' => PhotoChange::reorder([$first->id, (string) $second->id]),
    };

    expect(fn () => executePhotoVersion($author, $source, $change))->toThrow(ValidationException::class)
        ->and($experience->revisions()->count())->toBe(1)
        ->and(photoVersionSnapshot($source))->toBe($history)
        ->and(photoVersionFileHashes($disk))->toBe($files)
        ->and(photoVersionIsPublic($experience))->toBeTrue();
})->with(['invalid batch', 'size', 'bad header', 'metadata', 'position', 'incomplete', 'duplicate', 'foreign', 'invalid ID']);

test('handles problematic historical photo files without repairing history', function (string $problem, string $operation) {
    [$author, $experience, $source, [$photo], $disk] = approvedPhotoVersionFixture();
    match ($problem) {
        'missing' => $disk->delete($photo->path),
        'invalid' => $disk->put($photo->path, 'not an image'),
        'unsafe' => $photo->update(['path' => dirname($photo->path).'/../outside.png']),
    };
    $history = photoVersionSnapshot($source);
    $files = photoVersionFileHashes($disk);
    $change = match ($operation) {
        'retain' => photoVersionAdd(),
        'delete' => PhotoChange::delete($photo->id),
        'replace' => PhotoChange::replace($photo->id, UploadedFile::fake()->image('nueva.png', 17, 8)),
    };

    if ($operation === 'retain') {
        try {
            executePhotoVersion($author, $source, $change);
            test()->fail('An unreadable retained file must prevent versioning.');
        } catch (ValidationException $failure) {
            expect($failure->errors())->toHaveKey("photos.{$photo->id}")
                ->and($failure->getMessage())->not->toContain($photo->path);
        }
        expect($experience->revisions()->count())->toBe(1)
            ->and(photoVersionIsPublic($experience))->toBeTrue()
            ->and(photoVersionFileHashes($disk))->toBe($files);
    } else {
        $result = executePhotoVersion($author, $source, $change);
        expect($result->created)->toBeTrue()
            ->and($result->revision->photos()->count())->toBe($operation === 'delete' ? 1 : 2)
            ->and(array_intersect_key(photoVersionFileHashes($disk), $files))->toBe($files);
    }
    expect(photoVersionSnapshot($source))->toBe($history);
})->with([
    ['missing', 'retain'], ['invalid', 'retain'], ['unsafe', 'retain'],
    ['missing', 'delete'], ['invalid', 'replace'],
]);

test('denies photo versioning for an unauthorized author or source', function (string $case, string $exception) {
    [$author, $experience, $source] = approvedPhotoVersionFixture();
    $change = photoVersionAdd();
    match ($case) {
        'other author' => $author = User::factory()->create(),
        'unverified' => $author->forceFill(['email_verified_at' => null])->save(),
        'no permission' => $author->removeRole('usuario'),
        'deleted' => $experience->delete(),
        'pending' => $experience->update(['status' => Experience::STATUS_PENDING]),
        'historical' => $experience->revisions()->create([...$source->only(['title', 'description', 'result', 'material_id', 'work_type_id']), 'version_number' => 2]),
        'wrong photo' => $change = PhotoChange::delete(9876),
    };
    $versions = $experience->revisions()->count();
    expect(fn () => executePhotoVersion($author, $source, $change))->toThrow($exception)
        ->and($experience->revisions()->count())->toBe($versions);
})->with([
    ['other author', AuthorizationException::class], ['unverified', AuthorizationException::class],
    ['no permission', AuthorizationException::class], ['deleted', ModelNotFoundException::class],
    ['pending', ValidationException::class], ['historical', ValidationException::class],
    ['wrong photo', ModelNotFoundException::class],
]);

test('compensates new files when a version write is cancelled', function (string $event, int $cancelOn) {
    [$author, $experience, $source, , $disk] = approvedPhotoVersionFixture();
    $history = photoVersionSnapshot($source);
    $files = photoVersionFileHashes($disk);
    $dispatcher = Model::getEventDispatcher();
    Model::setEventDispatcher(clone $dispatcher);
    $attempts = 0;
    Model::getEventDispatcher()->listen($event, function () use (&$attempts, $cancelOn): ?bool {
        return ++$attempts === $cancelOn ? false : null;
    });
    try {
        expect(fn () => executePhotoVersion($author, $source, photoVersionAdd()))->toThrow(RuntimeException::class);
    } finally {
        Model::setEventDispatcher($dispatcher);
    }

    expect($attempts)->toBe($cancelOn)
        ->and(DB::transactionLevel())->toBe(0)
        ->and($experience->revisions()->count())->toBe(1)
        ->and(photoVersionSnapshot($source))->toBe($history)
        ->and(photoVersionFileHashes($disk))->toBe($files)
        ->and(photoVersionIsPublic($experience))->toBeTrue();
})->with([
    ['eloquent.creating: '.ExperienceRevision::class, 1],
    ['eloquent.creating: '.HatchConfiguration::class, 1],
    ['eloquent.creating: '.Photo::class, 1],
    ['eloquent.creating: '.Photo::class, 2],
    ['eloquent.updating: '.Experience::class, 1],
]);

test('compensates reserved paths after an incomplete write', function (int $failAt, string $mode, bool $cleanupFails) {
    [$author, $experience, $source, , $disk] = approvedPhotoVersionFixture();
    $history = photoVersionSnapshot($source);
    $files = photoVersionFileHashes($disk);
    $faultDisk = Mockery::mock(FilesystemAdapter::class, [$disk->getDriver(), $disk->getAdapter(), $disk->getConfig()])->makePartial();
    $attempts = 0;
    $failedPath = '';
    $faultDisk->shouldReceive('writeStream')->andReturnUsing(function (string $path, $stream) use ($disk, &$attempts, &$failedPath, $failAt, $mode): bool {
        if (++$attempts !== $failAt) {
            return $disk->writeStream($path, $stream);
        }
        $failedPath = $path;
        $disk->put($path, 'partial');
        if ($mode === 'throw') {
            throw new RuntimeException('Low-level storage exception');
        }

        return $mode === 'reports success';
    });
    if ($cleanupFails) {
        Exceptions::fake();
        $faultDisk->shouldReceive('delete')->withArgs(function (string $path) use (&$failedPath): bool {
            return $path === $failedPath;
        })
            ->andReturnFalse()->once();
    }
    Storage::set('experience_photos', $faultDisk);

    expect(fn () => executePhotoVersion($author, $source, photoVersionAdd()))
        ->toThrow(RuntimeException::class, 'No se pudo guardar la fotografía de la nueva revisión.');

    if ($cleanupFails) {
        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'No se pudo limpiar un archivo de la revisión fotográfica revertida.');
        $disk->assertExists($failedPath);
        $disk->delete($failedPath);
    }

    expect($attempts)->toBe($failAt)
        ->and(DB::transactionLevel())->toBe(0)
        ->and($experience->revisions()->count())->toBe(1)
        ->and(photoVersionSnapshot($source))->toBe($history)
        ->and(photoVersionFileHashes($disk))->toBe($files)
        ->and(photoVersionIsPublic($experience))->toBeTrue();
})->with([
    [1, 'false', false], [2, 'throw', false], [2, 'reports success', false], [1, 'false', true],
]);

test('compensates photos when the calling transaction rolls back', function () {
    [$author, $experience, $source, , $disk] = approvedPhotoVersionFixture();
    $files = photoVersionFileHashes($disk);
    expect(fn () => DB::transaction(function () use ($author, $source, $disk): void {
        $result = executePhotoVersion($author, $source, photoVersionAdd());
        $disk->assertExists($result->revision->photos()->firstOrFail()->path);
        throw new RuntimeException('Outer rollback');
    }))->toThrow(RuntimeException::class, 'Outer rollback')
        ->and(DB::transactionLevel())->toBe(0)
        ->and(photoVersionFileHashes($disk))->toBe($files)
        ->and($experience->revisions()->count())->toBe(1)
        ->and(photoVersionIsPublic($experience))->toBeTrue();
});

test('keeps committed files when a subsequent callback throws', function () {
    [$author, $experience, $source, , $disk] = approvedPhotoVersionFixture();

    expect(fn () => DB::transaction(function () use ($author, $source): void {
        executePhotoVersion($author, $source, photoVersionAdd());
        DB::afterCommit(fn () => throw new RuntimeException('Post-commit failure'));
    }))->toThrow(RuntimeException::class, 'Post-commit failure')
        ->and(DB::transactionLevel())->toBe(0)
        ->and($experience->fresh()->status)->toBe(Experience::STATUS_PENDING)
        ->and($experience->revisions()->count())->toBe(2)
        ->and($disk->allFiles())->toHaveCount(5);

    foreach ($experience->latestRevision()->firstOrFail()->photos as $photo) {
        $disk->assertExists($photo->path);
    }
});

test('restricts photo identities to the approved source and file access to authorized users', function () {
    [$author, $experience, $source, [$first, $second], $disk] = approvedPhotoVersionFixture();
    $other = User::factory()->create();
    $other->assignRole('usuario');
    $otherExperience = $other->experiences()->create(['status' => Experience::STATUS_PENDING]);
    $otherRevision = $otherExperience->revisions()->create([
        ...$source->only(['material_id', 'work_type_id', 'title', 'description', 'result']),
        'version_number' => 1,
    ]);
    $foreign = app(StorePhoto::class)->execute($other, $otherRevision, UploadedFile::fake()->image('ajena.png'));
    $files = photoVersionFileHashes($disk);

    expect(fn () => executePhotoVersion($author, $source, PhotoChange::delete($foreign->id)))->toThrow(ModelNotFoundException::class)
        ->and(fn () => executePhotoVersion($author, $source, PhotoChange::reorder([$first->id, $foreign->id])))->toThrow(ValidationException::class)
        ->and($source->photos()->orderBy('id')->pluck('id')->all())->toBe([$first->id, $second->id])
        ->and(photoVersionFileHashes($disk))->toBe($files)
        ->and(photoVersionIsPublic($experience))->toBeTrue();

    $result = executePhotoVersion($author, $source, PhotoChange::delete($first->id));
    $destination = $result->revision->photos()->sole();
    $url = route('experience-photos.show', $destination);

    test()->actingAs($other)->get($url)->assertForbidden();
    test()->actingAs($author)->get($url)->assertOk();
});

test('uses visible order to decide whether a replacement position changes the version', function (int $position, bool $creates) {
    [$author, $experience, $source, [$first, $second]] = approvedPhotoVersionFixture();
    $change = PhotoChange::replace($first->id, UploadedFile::fake()->image('foto-1.png', 9, 8), displayOrder: $position);

    $result = executePhotoVersion($author, $source, $change);

    expect($result->created)->toBe($creates)
        ->and($experience->revisions()->count())->toBe($creates ? 2 : 1)
        ->and($result->revision->photos()->orderBy('display_order')->orderBy('id')->pluck('file_name')->all())
        ->toBe($creates ? [$second->file_name, $first->file_name] : [$first->file_name, $second->file_name]);
})->with([[6, false], [12, true]]);

test('rejects a truncated PNG with a complete header before materializing a photo version', function (string $operation) {
    [$author, $experience, $source, [$photo], $disk] = approvedPhotoVersionFixture();
    $complete = UploadedFile::fake()->image('complete.png', 9, 8);
    $bytes = substr($complete->getContent(), 0, 33);
    $incomplete = UploadedFile::fake()->createWithContent('incomplete.png', $bytes);
    $file = new UploadedFile($incomplete->getPathname(), 'incomplete.png', test: true);

    expect($file->getMimeType())->toBe('image/png')
        ->and(array_slice(getimagesize($file->getPathname()), 0, 2))->toBe([9, 8]);

    if ($operation === 'retain') {
        $disk->put($photo->path, $bytes);
    }

    $before = photoVersionSnapshot($source);
    $files = photoVersionFileHashes($disk);
    $change = match ($operation) {
        'add' => PhotoChange::add([['file' => $file]]),
        'replace' => PhotoChange::replace($photo->id, $file),
        'retain' => photoVersionAdd(),
        'batch' => PhotoChange::add([['file' => $complete], ['file' => $file]]),
    };

    expect(fn () => executePhotoVersion($author, $source, $change))->toThrow(ValidationException::class)
        ->and($experience->fresh()->status)->toBe(Experience::STATUS_APPROVED)
        ->and($experience->revisions()->count())->toBe(1)
        ->and(photoVersionSnapshot($source))->toBe($before)
        ->and(photoVersionFileHashes($disk))->toBe($files)
        ->and(photoVersionIsPublic($experience))->toBeTrue();
})->with(['add', 'replace', 'retain', 'batch']);

test('accepts a complete photo and rejects its truncated bytes with the same image header', function (string $extension, int $removed) {
    [$author, $experience, $source] = approvedPhotoVersionFixture();
    $valid = UploadedFile::fake()->image("valid.{$extension}", 9, 8);
    $partial = UploadedFile::fake()->createWithContent("partial.{$extension}", substr($valid->getContent(), 0, -$removed));
    $incomplete = new UploadedFile($partial->getPathname(), "partial.{$extension}", test: true);

    expect($incomplete->getMimeType())->toBe($valid->getMimeType())
        ->and(array_slice(getimagesize($incomplete->getPathname()), 0, 2))->toBe([9, 8])
        ->and(fn () => executePhotoVersion($author, $source, PhotoChange::add([['file' => $incomplete]])))
        ->toThrow(ValidationException::class)
        ->and(photoVersionIsPublic($experience))->toBeTrue()
        ->and(executePhotoVersion($author, $source, PhotoChange::add([['file' => $valid]]))->created)->toBeTrue();
})->with([['jpg', 2], ['webp', 2]]);
