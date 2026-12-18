<?php

use App\Actions\Experiences\ReorderExperiencePhotos;
use App\Actions\Experiences\ReplacePhoto;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function reorderPhotoRevision(User $owner): ExperienceRevision
{
    $owner->assignRole('usuario');

    return $owner->experiences()->create(['status' => Experience::STATUS_PENDING])
        ->revisions()->create([
            'version_number' => 1,
            'material_id' => Material::firstOrCreate(['name' => 'MDF'])->id,
            'work_type_id' => WorkType::firstOrCreate(['name' => 'Grabado'])->id,
            'title' => 'Muestra',
            'description' => 'Descripción',
            'result' => 'Resultado',
        ]);
}

function reorderPhotoFixture(ExperienceRevision $revision, string $name, ?int $order): Photo
{
    return $revision->photos()->create([
        'path' => "photos/{$revision->id}/{$name}.jpg",
        'file_name' => "{$name}.jpg",
        'mime_type' => 'image/jpeg',
        'file_size' => 100,
        'alt_text' => $name,
        'display_order' => $order,
    ]);
}

function reorderPhotoPositions(ExperienceRevision $revision): array
{
    return $revision->photos()->orderBy('id')->pluck('display_order', 'id')->all();
}

it('persists consecutive positions and preserves photo identity, metadata and files', function () {
    $owner = User::factory()->create();
    $revision = reorderPhotoRevision($owner);
    $first = reorderPhotoFixture($revision, 'first', null);
    $second = reorderPhotoFixture($revision, 'second', 9);
    $disk = Storage::fake('experience_photos');
    foreach ([$first, $second] as $photo) {
        $disk->put($photo->path, $photo->file_name);
    }

    app(ReorderExperiencePhotos::class)->execute($owner, $revision, [$second->id, $first->id]);

    expect(reorderPhotoPositions($revision))->toBe([$first->id => 2, $second->id => 1]);
    foreach ([$first, $second] as $photo) {
        $fields = ['id', 'experience_revision_id', 'path', 'file_name', 'mime_type', 'file_size', 'alt_text'];
        expect($photo->fresh()->only($fields))->toBe($photo->only($fields));
        expect($disk->get($photo->path))->toBe($photo->file_name);
    }
});

it('allows an empty list only for an empty editable revision', function () {
    $owner = User::factory()->create();
    $revision = reorderPhotoRevision($owner);

    app(ReorderExperiencePhotos::class)->execute($owner, $revision, []);

    expect(reorderPhotoPositions($revision))->toBe([]);
});

it('rejects invalid and stale photo sets without writing positions', function (string $case) {
    $owner = User::factory()->create();
    $revision = reorderPhotoRevision($owner);
    $first = reorderPhotoFixture($revision, 'first', null);
    $second = reorderPhotoFixture($revision, 'second', 9);
    $ids = [$second->id, $first->id];

    switch ($case) {
        case 'empty':
            $ids = [];
            break;
        case 'duplicate':
            $ids = [$first->id, $first->id];
            break;
        case 'associative':
            $ids = ['first' => $first->id, 'second' => $second->id];
            break;
        case 'numeric string':
            $ids[1] = (string) $first->id;
            break;
        case 'boolean':
            $ids[1] = true;
            break;
        case 'float':
            $ids[1] = (float) $first->id;
            break;
        case 'null':
            $ids[1] = null;
            break;
        case 'nested':
            $ids[1] = [$first->id];
            break;
        case 'zero':
            $ids[1] = 0;
            break;
        case 'negative':
            $ids[1] = -1;
            break;
        case 'missing ID':
            $ids[1] = PHP_INT_MAX;
            break;
        case 'another revision':
            $older = $revision->replicate(['version_number']);
            $older->version_number = 0;
            $older->save();
            $ids[1] = reorderPhotoFixture($older, 'historical', 1)->id;
            break;
        case 'another experience':
            $foreign = reorderPhotoRevision(User::factory()->create());
            $ids[1] = reorderPhotoFixture($foreign, 'foreign', 1)->id;
            break;
        case 'omitted':
            array_pop($ids);
            break;
        case 'added':
            reorderPhotoFixture($revision, 'added', 99);
            break;
        case 'deleted':
            $first->delete();
            break;
    }

    $before = reorderPhotoPositions($revision);

    expect(fn () => app(ReorderExperiencePhotos::class)->execute($owner, $revision, $ids))
        ->toThrow(function (ValidationException $exception): void {
            expect($exception->errors())->toHaveKey('photo_ids');
        });

    expect(reorderPhotoPositions($revision))->toBe($before);
})->with([
    'empty', 'duplicate', 'associative', 'numeric string', 'boolean', 'float', 'null', 'nested',
    'zero', 'negative', 'missing ID', 'another revision', 'another experience', 'omitted', 'added', 'deleted',
]);

it('applies the last committed order when the IDs are the same', function () {
    $owner = User::factory()->create();
    $revision = reorderPhotoRevision($owner);
    $first = reorderPhotoFixture($revision, 'first', null);
    $second = reorderPhotoFixture($revision, 'second', 9);
    $reorder = app(ReorderExperiencePhotos::class);

    $reorder->execute($owner, $revision, [$second->id, $first->id]);
    $reorder->execute($owner, $revision, [$first->id, $second->id]);

    expect(reorderPhotoPositions($revision))->toBe([$first->id => 1, $second->id => 2]);
});

it('rolls positions back when a later photo update fails', function (bool $cancelUpdate) {
    $owner = User::factory()->create();
    $revision = reorderPhotoRevision($owner);
    $first = reorderPhotoFixture($revision, 'first', null);
    $second = reorderPhotoFixture($revision, 'second', 9);
    $before = reorderPhotoPositions($revision);

    $dispatcher = Photo::getEventDispatcher();
    Photo::setEventDispatcher(clone $dispatcher);
    Photo::updating(function (Photo $photo) use ($first, $second, $cancelUpdate): ?bool {
        if (! $photo->is($first)) {
            return null;
        }

        expect($second->fresh()->display_order)->toBe(1);

        if ($cancelUpdate) {
            return false;
        }

        throw new RuntimeException('Photo update failed');
    });

    try {
        expect(fn () => app(ReorderExperiencePhotos::class)->execute($owner, $revision, [$second->id, $first->id]))
            ->toThrow(RuntimeException::class, $cancelUpdate
                ? 'No se pudo actualizar la posición de la fotografía.'
                : 'Photo update failed');
    } finally {
        Photo::setEventDispatcher($dispatcher);
    }

    expect(reorderPhotoPositions($revision))->toBe($before);
})->with(['exception' => [false], 'event veto' => [true]]);

it('rejects unauthorized or invalid revisions without changing the photos', function (string $case) {
    $owner = User::factory()->create();
    $revision = reorderPhotoRevision($owner);
    $photo = reorderPhotoFixture($revision, 'first', 8);
    $subject = $revision;
    $actor = $owner;
    $exception = AuthorizationException::class;

    switch ($case) {
        case 'no permission':
            $owner->removeRole('usuario');
            break;
        case 'unverified':
            $actor = User::factory()->unverified()->create();
            $actor->assignRole('usuario');
            $revision->experience->update(['user_id' => $actor->id]);
            break;
        case 'foreign':
            $actor = User::factory()->create();
            $actor->assignRole('usuario');
            break;
        case 'deleted':
            $revision->experience->delete();
            $exception = ModelNotFoundException::class;
            break;
        case 'historical':
        case 'changed after load':
            $subject = $revision->fresh();
            $newer = $revision->replicate();
            $newer->version_number = 2;
            $newer->save();
            if ($case === 'historical') {
                $subject = $revision->fresh();
            }
            break;
        case 'approved':
            $revision->experience->update(['status' => Experience::STATUS_APPROVED]);
            break;
        case 'submitted':
            $revision->fresh()->update(['submitted_at' => now()]);
            break;
        case 'moderated':
            $revision->moderations()->create([
                'moderator_id' => $owner->id,
                'decision' => Experience::STATUS_REJECTED,
                'reviewed_at' => now(),
            ]);
            break;
        case 'unpersisted':
            $subject = new ExperienceRevision;
            $subject->forceFill($revision->getAttributes());
            $exception = ModelNotFoundException::class;
            break;
        case 'altered revision ID':
            $subject = $revision->fresh();
            $subject->id++;
            $exception = ModelNotFoundException::class;
            break;
        case 'altered experience ID':
        case 'mismatched persisted keys':
            $subject = $revision->fresh();
            $subject->experience_id = reorderPhotoRevision(User::factory()->create())->experience_id;
            if ($case === 'mismatched persisted keys') {
                $subject->syncOriginalAttribute('experience_id');
            }
            $exception = ModelNotFoundException::class;
            break;
    }

    expect(fn () => app(ReorderExperiencePhotos::class)->execute($actor, $subject, [$photo->id]))
        ->toThrow($exception);

    expect($photo->fresh()->display_order)->toBe(8);
})->with([
    'no permission', 'unverified', 'foreign', 'deleted', 'historical', 'changed after load',
    'approved', 'submitted', 'moderated', 'unpersisted', 'altered revision ID', 'altered experience ID', 'mismatched persisted keys',
]);

it('preserves the reordered photo identity and position when replacing without an explicit order', function () {
    $disk = Storage::fake('experience_photos');
    $owner = User::factory()->create();
    $revision = reorderPhotoRevision($owner);
    $store = app(StorePhoto::class);
    $first = $store->execute($owner, $revision, UploadedFile::fake()->image('first.jpg'));
    $second = $store->execute($owner, $revision, UploadedFile::fake()->image('second.jpg'));
    app(ReorderExperiencePhotos::class)->execute($owner, $revision, [$second->id, $first->id]);

    $replacement = app(ReplacePhoto::class)->execute($owner, $second, UploadedFile::fake()->image('replacement.jpg'));

    expect($replacement->id)->toBe($second->id)
        ->and($replacement->file_name)->toBe('replacement.jpg')
        ->and(reorderPhotoPositions($revision))->toBe([$first->id => 2, $second->id => 1]);
    $disk->assertExists($replacement->path);
});
