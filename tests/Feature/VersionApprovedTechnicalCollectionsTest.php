<?php

use App\Actions\Experiences\ListApprovedExperiences;
use App\Actions\Experiences\VersionApprovedExperienceHatch;
use App\Actions\Experiences\VersionApprovedExperienceParameters;
use App\Actions\Moderations\ListPendingModerationRevisions;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\HatchConfiguration;
use App\Models\HatchParameter;
use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\TechnicalParameter;
use App\Models\User;
use App\Models\WorkType;
use App\Services\Ai\Knowledge\PublishableExperiences;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function approvedTechnicalCollectionsFixture(): array
{
    $author = User::factory()->create();
    $author->assignRole('usuario');
    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');
    $experience = $author->experiences()->create(['status' => Experience::STATUS_APPROVED]);
    $source = $experience->revisions()->create([
        'version_number' => 1,
        'title' => 'Grabado',
        'description' => 'Descripción',
        'result' => 'Resultado',
        'observations' => 'Observación escalar',
        'material_id' => Material::firstOrCreate(['name' => 'MDF'], ['active' => false])->id,
        'work_type_id' => WorkType::firstOrCreate(['name' => 'Grabado'], ['active' => true])->id,
        'submitted_at' => now(),
    ]);
    $parameter = ['name' => 'Potencia', 'value' => '10.0', 'value_type' => 'number', 'unit' => '%', 'display_order' => 0];
    $source->technicalParameters()->create([...$parameter, 'observation' => 'Técnica']);
    $hatch = $source->hatchConfigurations()->create(['name' => 'Base', 'observation' => 'Hatch']);
    $hatch->hatchParameters()->create($parameter);
    $source->moderations()->create(['moderator_id' => $moderator->id, 'decision' => Experience::STATUS_APPROVED, 'reviewed_at' => now()]);
    $disk = Storage::fake('experience_photos');
    $file = UploadedFile::fake()->image('original.png');
    $path = $disk->putFile("experiences/{$experience->id}/revisions/{$source->id}", $file);
    $source->photos()->create(['path' => $path, 'file_name' => 'original.png', 'mime_type' => 'image/png', 'file_size' => $file->getSize()]);

    return [$author, $experience, $source, $moderator, $path, $disk];
}

function technicalCollectionsSnapshot(ExperienceRevision $revision): array
{
    return $revision->fresh()->load(['technicalParameters', 'hatchConfigurations.hatchParameters', 'photos', 'moderations'])->toArray();
}

function collectionVersionAction(string $collection): VersionApprovedExperienceParameters|VersionApprovedExperienceHatch
{
    return $collection === 'parameters'
        ? app(VersionApprovedExperienceParameters::class)
        : app(VersionApprovedExperienceHatch::class);
}

function collectionVersionProposal(string $collection, string $value = '20'): array
{
    $parameter = ['name' => 'Potencia', 'value' => $value, 'value_type' => 'number', 'unit' => '%', 'display_order' => 4];

    return $collection === 'parameters'
        ? [[...$parameter, 'observation' => 'Técnica']]
        : [['name' => 'Base', 'observation' => 'Hatch', 'parameters' => [$parameter]]];
}

test('creates one version for a collection change and preserves approved history', function (string $collection, bool $clear) {
    [$author, $experience, $source, $moderator, $path, $disk] = approvedTechnicalCollectionsFixture();
    $snapshot = technicalCollectionsSnapshot($source);
    $hash = hash('sha256', $disk->get($path));
    $action = collectionVersionAction($collection);
    $proposal = $clear ? [] : collectionVersionProposal($collection);

    expect(app(PublishableExperiences::class)->query()->whereKey($experience->id)->exists())->toBeTrue()
        ->and(app(ListApprovedExperiences::class)->execute()->whereKey($experience->id)->exists())->toBeTrue();

    $result = $action->execute($author, $experience->id, $source->id, $proposal);
    $target = $result->revision;

    expect($result->created)->toBeTrue()
        ->and($target->id)->not->toBe($source->id)
        ->and($target->version_number)->toBe(2)
        ->and($experience->fresh()->status)->toBe(Experience::STATUS_PENDING)
        ->and($target->submitted_at)->toBeNull()
        ->and($target->only(['title', 'description', 'result', 'observations', 'material_id', 'work_type_id']))->toBe(
            $source->only(['title', 'description', 'result', 'observations', 'material_id', 'work_type_id'])
        )
        ->and($target->photos()->count())->toBe(0)
        ->and($target->moderations()->count())->toBe(0)
        ->and(technicalCollectionsSnapshot($source))->toBe($snapshot)
        ->and(hash('sha256', $disk->get($path)))->toBe($hash)
        ->and($disk->allFiles())->toBe([$path])
        ->and(app(ListPendingModerationRevisions::class)->execute($moderator)->total())->toBe(0)
        ->and(app(PublishableExperiences::class)->query()->whereKey($experience->id)->exists())->toBeFalse()
        ->and(app(ListApprovedExperiences::class)->execute()->whereKey($experience->id)->exists())->toBeFalse();

    if ($collection === 'parameters') {
        $fields = ['name', 'observation', 'display_order'];
        $childFields = ['name', 'value', 'value_type', 'unit', 'display_order'];
        $copied = $target->hatchConfigurations()->sole();
        $original = $source->hatchConfigurations()->sole();

        expect($target->technicalParameters()->pluck('value')->all())->toBe($clear ? [] : ['20'])
            ->and($copied->only($fields))->toBe($original->only($fields))
            ->and($copied->hatchParameters()->sole()->only($childFields))->toBe($original->hatchParameters()->sole()->only($childFields))
            ->and($copied->id)->not->toBe($original->id);
    } else {
        $fields = ['name', 'value', 'value_type', 'unit', 'observation', 'display_order'];
        expect($target->technicalParameters()->sole()->only($fields))->toBe($source->technicalParameters()->sole()->only($fields));
        if ($clear) {
            expect($target->hatchConfigurations()->count())->toBe(0);
        } else {
            expect($target->hatchConfigurations()->sole()->hatchParameters()->sole()->value)->toBe('20');
        }
    }

    expect(fn () => $action->execute($author, $experience->id, $source->id, $proposal))
        ->toThrow(ValidationException::class)
        ->and($experience->revisions()->count())->toBe(2);
})->with(['parameters', 'hatch'])->with([false, true]);

test('keeps the published source for equivalent and invalid proposals', function (string $collection) {
    [$author, $experience, $source] = approvedTechnicalCollectionsFixture();
    $snapshot = technicalCollectionsSnapshot($source);
    $action = collectionVersionAction($collection);
    $proposal = collectionVersionProposal($collection, '1e1');

    DB::enableQueryLog();
    try {
        $result = $action->execute($author, $experience->id, $source->id, $proposal);
        $writes = collect(DB::getQueryLog())->filter(fn (array $query): bool => preg_match('/^\s*(insert|update|delete|replace)\b/i', $query['query']) === 1);
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    expect($writes)->toBeEmpty()
        ->and($result->created)->toBeFalse()
        ->and($result->revision->id)->toBe($source->id);

    expect(fn () => $action->execute($author, $experience->id, $source->id, collectionVersionProposal($collection, 'inválido')))
        ->toThrow(ValidationException::class)
        ->and($experience->revisions()->count())->toBe(1)
        ->and(technicalCollectionsSnapshot($source))->toBe($snapshot)
        ->and(app(PublishableExperiences::class)->query()->whereKey($experience->id)->exists())->toBeTrue();
})->with(['parameters', 'hatch']);

test('denies a collection version when its author or source is ineligible', function (string $collection, string $scenario) {
    [$author, $experience, $source] = approvedTechnicalCollectionsFixture();
    $sourceId = $source->id;
    $exception = AuthorizationException::class;

    switch ($scenario) {
        case 'other author':
            $author = User::factory()->create();
            $author->assignRole('usuario');
            break;
        case 'unverified':
            $author->forceFill(['email_verified_at' => null])->save();
            break;
        case 'no permission':
            $author->removeRole('usuario');
            break;
        case 'deleted':
            $experience->delete();
            $exception = ModelNotFoundException::class;
            break;
        case 'missing':
            $sourceId += 100;
            $exception = ValidationException::class;
            break;
        case 'foreign revision':
            [, , $otherSource] = approvedTechnicalCollectionsFixture();
            $sourceId = $otherSource->id;
            $exception = ValidationException::class;
            break;
        case 'historical':
            $experience->revisions()->create([...$source->only(['title', 'description', 'result', 'material_id', 'work_type_id']), 'version_number' => 2]);
            $exception = ValidationException::class;
            break;
        case 'pending':
            $experience->update(['status' => Experience::STATUS_PENDING]);
            $exception = ValidationException::class;
            break;
    }

    $before = $experience->revisions()->count();
    expect(fn () => collectionVersionAction($collection)->execute($author, $experience->id, $sourceId, []))
        ->toThrow($exception)
        ->and($experience->revisions()->count())->toBe($before);
})->with(['parameters', 'hatch'])->with(['other author', 'unverified', 'no permission', 'deleted', 'missing', 'foreign revision', 'historical', 'pending']);

test('rolls back collection versioning when a write is cancelled', function (string $collection, string $event) {
    [$author, $experience, $source, , $path, $disk] = approvedTechnicalCollectionsFixture();
    $snapshot = technicalCollectionsSnapshot($source);
    $hash = hash('sha256', $disk->get($path));
    $dispatcher = Model::getEventDispatcher();
    Model::setEventDispatcher(clone $dispatcher);
    Model::getEventDispatcher()->listen($event, fn (): bool => false);

    try {
        expect(fn () => collectionVersionAction($collection)->execute($author, $experience->id, $source->id, collectionVersionProposal($collection)))
            ->toThrow(RuntimeException::class);
    } finally {
        Model::setEventDispatcher($dispatcher);
    }

    expect($experience->fresh()->status)->toBe(Experience::STATUS_APPROVED)
        ->and($experience->revisions()->count())->toBe(1)
        ->and(technicalCollectionsSnapshot($source))->toBe($snapshot)
        ->and(app(PublishableExperiences::class)->query()->whereKey($experience->id)->exists())->toBeTrue()
        ->and($disk->allFiles())->toBe([$path])
        ->and(hash('sha256', $disk->get($path)))->toBe($hash);
})->with([
    'revision' => ['parameters', 'eloquent.creating: '.ExperienceRevision::class],
    'parameters' => ['parameters', 'eloquent.creating: '.TechnicalParameter::class],
    'Hatch configuration' => ['hatch', 'eloquent.creating: '.HatchConfiguration::class],
    'Hatch child' => ['hatch', 'eloquent.creating: '.HatchParameter::class],
    'inherited Hatch' => ['parameters', 'eloquent.creating: '.HatchParameter::class],
    'inherited parameters' => ['hatch', 'eloquent.creating: '.TechnicalParameter::class],
    'status' => ['hatch', 'eloquent.updating: '.Experience::class],
]);

test('keeps both historical equipment references when versioning only a collection', function (string $collection) {
    [$author, $experience, $source] = approvedTechnicalCollectionsFixture();
    $technology = LaserTechnology::create(['name' => 'CO2', 'active' => false]);
    $machine = Machine::create(['name' => 'Máquina CO2', 'laser_technology_id' => $technology->id, 'active' => false]);
    $source->update(['machine_id' => $machine->id, 'laser_technology_id' => $technology->id]);

    $result = collectionVersionAction($collection)->execute($author, $experience->id, $source->id, []);

    expect($result->created)->toBeTrue()
        ->and($result->revision->only(['machine_id', 'laser_technology_id']))->toBe($source->only(['machine_id', 'laser_technology_id']));
})->with(['parameters', 'hatch']);

test('applies additions and removals in the selected collection', function (string $collection) {
    [$author, $experience, $source] = approvedTechnicalCollectionsFixture();
    $proposal = collectionVersionProposal($collection);
    $newParameter = ['name' => 'Velocidad', 'value' => '100', 'value_type' => 'number', 'display_order' => 1];
    if ($collection === 'parameters') {
        $proposal = [$newParameter, [...$newParameter, 'name' => 'Frecuencia']];
    } else {
        $proposal[0]['parameters'] = [$newParameter];
        $proposal[] = ['name' => 'Cruzado', 'display_order' => 2];
    }

    $result = collectionVersionAction($collection)->execute($author, $experience->id, $source->id, $proposal);

    expect($result->created)->toBeTrue();
    if ($collection === 'parameters') {
        expect($result->revision->technicalParameters()->orderBy('id')->pluck('name')->all())->toBe(['Velocidad', 'Frecuencia']);
    } else {
        expect($result->revision->hatchConfigurations()->orderBy('id')->pluck('name')->all())->toBe(['Base', 'Cruzado'])
            ->and($result->revision->hatchConfigurations()->where('name', 'Base')->sole()
                ->hatchParameters()->pluck('name')->all())->toBe(['Velocidad']);
    }
})->with(['parameters', 'hatch']);

test('preserves approved history when inherited equipment is incompatible', function (string $collection, bool $equivalent) {
    [$author, $experience, $source, , $path, $disk] = approvedTechnicalCollectionsFixture();
    $machineTechnology = LaserTechnology::create(['name' => 'CO2', 'active' => false]);
    $historicalTechnology = LaserTechnology::create(['name' => 'Fibra', 'active' => false]);
    $machine = Machine::create(['name' => 'Máquina CO2', 'laser_technology_id' => $machineTechnology->id, 'active' => false]);
    $source->update(['machine_id' => $machine->id, 'laser_technology_id' => $historicalTechnology->id]);
    $before = technicalCollectionsSnapshot($source);
    $hash = hash('sha256', $disk->get($path));
    $action = collectionVersionAction($collection);
    $proposal = collectionVersionProposal($collection, $equivalent ? '1e1' : '20');

    DB::enableQueryLog();
    try {
        if ($equivalent) {
            $result = $action->execute($author, $experience->id, $source->id, $proposal);
            expect($result->created)->toBeFalse()
                ->and($result->revision->id)->toBe($source->id);
        } else {
            expect(fn () => $action->execute($author, $experience->id, $source->id, $proposal))
                ->toThrow(ValidationException::class, __('experiences.machine_technology_mismatch'));
        }

        $writes = collect(DB::getQueryLog())->filter(fn (array $query): bool => preg_match('/^\s*(insert|update|delete|replace)\b/i', $query['query']) === 1);
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    expect($writes)->toBeEmpty()
        ->and($experience->fresh()->status)->toBe(Experience::STATUS_APPROVED)
        ->and($experience->revisions()->count())->toBe(1)
        ->and(technicalCollectionsSnapshot($source))->toBe($before)
        ->and(app(ListApprovedExperiences::class)->execute()->whereKey($experience->id)->exists())->toBeTrue()
        ->and(app(PublishableExperiences::class)->query()->whereKey($experience->id)->exists())->toBeTrue()
        ->and(hash('sha256', $disk->get($path)))->toBe($hash);
})->with(['parameters', 'hatch'])->with(['equivalent' => true, 'effective' => false]);
