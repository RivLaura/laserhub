<?php

use App\Actions\Experiences\DeleteExperiencePhoto;
use App\Actions\Experiences\ReplacePhoto;
use App\Actions\Experiences\StoreHatchConfigurations;
use App\Actions\Experiences\StorePhoto;
use App\Actions\Experiences\StoreTechnicalParameters;
use App\Actions\Experiences\UpdateExperiencePhotoMetadata;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\HatchConfiguration;
use App\Models\HatchParameter;
use App\Models\Material;
use App\Models\Photo;
use App\Models\TechnicalParameter;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class, DatabaseMigrations::class);

test('physical photo file is deleted after database commit', function () {
    $this->seed(RolePermissionSeeder::class);

    Storage::fake('experience_photos');

    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $material = Material::create([
        'name' => 'MDF commit foto',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado commit foto',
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
        'title' => 'Prueba de eliminación física',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);

    $photo = app(StorePhoto::class)->execute(
        $owner,
        $revision,
        UploadedFile::fake()->image('resultado.jpg')
    );

    Storage::disk('experience_photos')
        ->assertExists($photo->path);

    app(DeleteExperiencePhoto::class)->execute(
        $owner,
        $revision,
        $photo
    );

    $this->assertDatabaseMissing('photos', [
        'id' => $photo->id,
    ]);

    Storage::disk('experience_photos')
        ->assertMissing($photo->path);
});

/** @return array{User, ExperienceRevision} */
function collectionPersistenceFixture(): array
{
    test()->seed(RolePermissionSeeder::class);

    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $experience = $owner->experiences()->create(['status' => Experience::STATUS_PENDING]);

    return [$owner, $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => Material::create(['name' => 'MDF', 'active' => true])->id,
        'work_type_id' => WorkType::create(['name' => 'Corte', 'active' => true])->id,
        'title' => 'Revisión editable',
        'description' => 'Descripción',
        'result' => 'Resultado',
    ])];
}

function withCollectionPersistenceListener(string $event, Closure $listener, Closure $operation): void
{
    $originalDispatcher = Model::getEventDispatcher();
    Model::setEventDispatcher(clone $originalDispatcher);
    Model::getEventDispatcher()->listen($event, $listener);

    try {
        $operation();
    } finally {
        Model::setEventDispatcher($originalDispatcher);
    }
}

test('C1 restores original parameters when a replacement insertion is cancelled', function (bool $insertFirst) {
    [$owner, $revision] = collectionPersistenceFixture();
    $original = ['name' => 'Original', 'value' => '10', 'value_type' => 'number'];
    $revision->technicalParameters()->create($original);
    $before = $revision->technicalParameters()->get()->toArray();
    $cancelled = [...$original, 'name' => 'Cancelado'];
    $proposal = $insertFirst ? [[...$original, 'name' => 'Primero'], $cancelled] : [$cancelled];

    withCollectionPersistenceListener('eloquent.creating: '.TechnicalParameter::class,
        fn (TechnicalParameter $parameter): ?bool => $parameter->name === 'Cancelado' ? false : null,
        fn () => expect(fn () => app(StoreTechnicalParameters::class)->execute($owner, $revision, $proposal))
            ->toThrow(RuntimeException::class),
    );

    expect($revision->technicalParameters()->get()->toArray())->toBe($before);
})->with([false, true]);

test('C1 restores the original Hatch tree when persistence is cancelled', function (string $event, string $target, bool $withChildren) {
    [$owner, $revision] = collectionPersistenceFixture();
    $parameter = ['name' => 'Distancia', 'value' => '1', 'value_type' => 'number'];
    $configuration = $revision->hatchConfigurations()->create(['name' => 'Original']);
    $configuration->hatchParameters()->create($parameter);
    $snapshot = fn (): array => $revision->hatchConfigurations()->with('hatchParameters')->orderBy('id')->get()->toArray();
    $before = $snapshot();
    $proposal = [
        ['name' => 'Primera'],
        ['name' => 'Cancelada', 'parameters' => $withChildren ? [[...$parameter, 'name' => 'Cancelado']] : []],
    ];

    withCollectionPersistenceListener($event,
        fn (Model $model): ?bool => $model->getAttribute('name') === $target ? false : null,
        fn () => expect(fn () => app(StoreHatchConfigurations::class)->execute($owner, $revision, $proposal))
            ->toThrow(RuntimeException::class),
    );

    expect($snapshot())->toBe($before);
})->with([
    'parent without children' => ['eloquent.creating: '.HatchConfiguration::class, 'Cancelada', false],
    'parent with children' => ['eloquent.creating: '.HatchConfiguration::class, 'Cancelada', true],
    'child' => ['eloquent.creating: '.HatchParameter::class, 'Cancelado', true],
    'deletion' => ['eloquent.deleting: '.HatchConfiguration::class, 'Original', true],
]);

test('C1 preserves the photo row and bytes when persistence fails', function (string $operation, string $event) {
    [$owner, $revision] = collectionPersistenceFixture();
    $disk = Storage::fake('experience_photos');
    $photo = app(StorePhoto::class)->execute($owner, $revision, UploadedFile::fake()->image('original.png'), 'Original', 1);
    $before = $photo->fresh()->getAttributes();
    $hash = hash_file('sha256', $disk->path($photo->path));
    $files = $disk->allFiles();

    withCollectionPersistenceListener($event.': '.Photo::class,
        function (Photo $candidate) use ($photo, $operation): ?bool {
            if (! $candidate->is($photo)) {
                return null;
            }

            if ($operation === 'throw') {
                throw new RuntimeException('Simulated persistence failure');
            }

            return false;
        },
        function () use ($owner, $revision, $photo, $operation): void {
            expect(fn () => match ($operation) {
                'replace', 'throw' => app(ReplacePhoto::class)->execute($owner, $photo, UploadedFile::fake()->image('replacement.png')),
                'delete' => app(DeleteExperiencePhoto::class)->execute($owner, $revision, $photo),
                'alt' => app(UpdateExperiencePhotoMetadata::class)->execute($owner, $revision, $photo, ['alt_text' => 'Nuevo']),
                'position' => app(UpdateExperiencePhotoMetadata::class)->execute($owner, $revision, $photo, ['display_order' => 2]),
            })->toThrow(RuntimeException::class);
        },
    );

    expect(DB::transactionLevel())->toBe(0)
        ->and($photo->fresh()->getAttributes())->toBe($before)
        ->and($disk->allFiles())->toBe($files)
        ->and(hash_file('sha256', $disk->path($photo->path)))->toBe($hash);
})->with([
    'replacing' => ['replace', 'eloquent.updating'],
    'throwing' => ['throw', 'eloquent.updating'],
    'deleting' => ['delete', 'eloquent.deleting'],
    'changing alt text' => ['alt', 'eloquent.updating'],
    'changing position' => ['position', 'eloquent.updating'],
]);

test('C1 preserves the committed replacement if a callback subsequently throws', function () {
    [$owner, $revision] = collectionPersistenceFixture();
    $disk = Storage::fake('experience_photos');
    $photo = app(StorePhoto::class)->execute($owner, $revision, UploadedFile::fake()->image('original.png'));

    withCollectionPersistenceListener('eloquent.updated: '.Photo::class,
        fn () => DB::afterCommit(fn () => throw new RuntimeException('Simulated post-commit failure')),
        fn () => expect(fn () => app(ReplacePhoto::class)->execute($owner, $photo, UploadedFile::fake()->image('replacement.png')))
            ->toThrow(RuntimeException::class, 'Simulated post-commit failure'),
    );

    $committed = $photo->fresh();
    expect(DB::transactionLevel())->toBe(0)
        ->and($committed->path)->not->toBe($photo->path);
    $disk->assertExists($committed->path);
});

test('C1 rejects dirty revision identity for collection writers', function (string $action) {
    [$owner, $revision] = collectionPersistenceFixture();
    $other = $revision->experience->revisions()->create([
        ...$revision->only(['material_id', 'work_type_id', 'title', 'description', 'result']),
        'version_number' => 2,
    ]);
    $revision->id = $other->id;

    expect(fn () => app($action)->execute($owner, $revision, []))
        ->toThrow(ModelNotFoundException::class);
})->with([StoreTechnicalParameters::class, StoreHatchConfigurations::class]);

test('C1 rejects dirty photo identity before modifying a different photo', function (string $operation) {
    [$owner, $revision] = collectionPersistenceFixture();
    Storage::fake('experience_photos');
    $uploads = app(StorePhoto::class);
    $photo = $uploads->execute($owner, $revision, UploadedFile::fake()->image('original.png'));
    $other = $uploads->execute($owner, $revision, UploadedFile::fake()->image('other.png'));
    $photo->id = $other->id;

    expect(fn () => match ($operation) {
        'replace' => app(ReplacePhoto::class)->execute($owner, $photo, UploadedFile::fake()->image('replacement.png')),
        'delete' => app(DeleteExperiencePhoto::class)->execute($owner, $revision, $photo),
        'metadata' => app(UpdateExperiencePhotoMetadata::class)->execute($owner, $revision, $photo, ['alt_text' => 'Nuevo']),
    })->toThrow(ModelNotFoundException::class);
})->with(['replace', 'delete', 'metadata']);

test('C1 preserves a photo file when deletion is rolled back by its caller', function () {
    [$owner, $revision] = collectionPersistenceFixture();
    $disk = Storage::fake('experience_photos');
    $photo = app(StorePhoto::class)->execute($owner, $revision, UploadedFile::fake()->image('original.png'));
    $hash = hash_file('sha256', $disk->path($photo->path));

    expect(fn () => DB::transaction(function () use ($owner, $revision, $photo): void {
        app(DeleteExperiencePhoto::class)->execute($owner, $revision, $photo);

        expect($photo->fresh())->toBeNull();
        throw new RuntimeException('Simulated outer rollback');
    }))->toThrow(RuntimeException::class, 'Simulated outer rollback');

    expect(DB::transactionLevel())->toBe(0)
        ->and($photo->fresh()->path)->toBe($photo->path)
        ->and(hash_file('sha256', $disk->path($photo->path)))->toBe($hash);
});

test('C1 preserves a file still referenced by another photo row', function () {
    [$owner, $revision] = collectionPersistenceFixture();
    $disk = Storage::fake('experience_photos');
    $photo = app(StorePhoto::class)->execute($owner, $revision, UploadedFile::fake()->image('original.png'));
    $duplicate = $revision->photos()->create($photo->only(['path', 'file_name', 'mime_type', 'file_size']));

    app(DeleteExperiencePhoto::class)->execute($owner, $revision, $photo);

    expect(DB::transactionLevel())->toBe(0)
        ->and($photo->fresh())->toBeNull()
        ->and($duplicate->fresh()->path)->toBe($photo->path);
    $disk->assertExists($photo->path);
});
