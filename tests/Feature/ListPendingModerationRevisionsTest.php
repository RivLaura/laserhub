
<?php

use App\Actions\Moderations\ListPendingModerationRevisions;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    Storage::fake('public');
});

function makeRevisionForModerationQueueTest(
    string $status = Experience::STATUS_PENDING,
    bool $submitted = true,
    bool $withPhoto = true
): ExperienceRevision {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $material = Material::firstOrCreate(
        ['name' => 'MDF para bandeja'],
        ['active' => true]
    );

    $workType = WorkType::firstOrCreate(
        ['name' => 'Grabado para bandeja'],
        ['active' => true]
    );

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => $status,
    ]);

    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Grabado sobre MDF',
        'description' => 'Experiencia de prueba',
        'result' => 'Resultado satisfactorio',
    ]);

    if ($submitted) {
        $revision->submitted_at = now();
        $revision->save();
    }

    if ($withPhoto) {
        $file = UploadedFile::fake()->image('resultado.jpg');

        $path = Storage::disk('public')->putFileAs(
            "experiences/{$experience->id}/revisions/{$revision->id}",
            $file,
            'resultado.jpg'
        );

        $revision->photos()->create([
            'path' => $path,
            'file_name' => 'resultado.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => $file->getSize(),
            'alt_text' => 'Resultado del grabado',
            'display_order' => 1,
        ]);
    }

    return $revision;
}

function makeAdministratorForModerationQueueTest(): User
{
    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    return $administrator;
}

test('administrator can see submitted pending revisions', function () {
    $revision = makeRevisionForModerationQueueTest();
    $administrator = makeAdministratorForModerationQueueTest();

    $result = app(ListPendingModerationRevisions::class)
        ->execute($administrator);

    expect($result->total())->toBe(1)
        ->and($result->getCollection()->first()->id)
        ->toBe($revision->id)
        ->and($result->getCollection()->first()->experience->status)
        ->toBe(Experience::STATUS_PENDING);
});

test('draft revisions do not appear in moderation queue', function () {
    makeRevisionForModerationQueueTest(
        Experience::STATUS_PENDING,
        false
    );

    $administrator = makeAdministratorForModerationQueueTest();

    $result = app(ListPendingModerationRevisions::class)
        ->execute($administrator);

    expect($result->total())->toBe(0);
});

test('approved rejected and moderated revisions are excluded', function () {
    makeRevisionForModerationQueueTest(
        Experience::STATUS_APPROVED
    );

    makeRevisionForModerationQueueTest(
        Experience::STATUS_REJECTED
    );

    $moderated = makeRevisionForModerationQueueTest();
    $administrator = makeAdministratorForModerationQueueTest();

    $moderated->moderations()->create([
        'moderator_id' => $administrator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Requiere correcciones.',
        'reviewed_at' => now(),
    ]);

    $result = app(ListPendingModerationRevisions::class)
        ->execute($administrator);

    expect($result->total())->toBe(0);
});

test('historical revision does not appear when a newer draft exists', function () {
    $firstRevision = makeRevisionForModerationQueueTest();

    $secondRevision = $firstRevision->replicate();
    $secondRevision->version_number = 2;
    $secondRevision->submitted_at = null;
    $secondRevision->save();

    $administrator = makeAdministratorForModerationQueueTest();

    $result = app(ListPendingModerationRevisions::class)
        ->execute($administrator);

    expect($result->total())->toBe(0)
        ->and($firstRevision->fresh()->submitted_at)->not->toBeNull()
        ->and($secondRevision->fresh()->submitted_at)->toBeNull();
});

test('revisions without valid photo metadata are excluded', function () {
    makeRevisionForModerationQueueTest(
        Experience::STATUS_PENDING,
        true,
        false
    );

    $invalid = makeRevisionForModerationQueueTest();
    $invalid->photos()->update([
        'mime_type' => 'application/pdf',
    ]);

    $administrator = makeAdministratorForModerationQueueTest();

    $result = app(ListPendingModerationRevisions::class)
        ->execute($administrator);

    expect($result->total())->toBe(0);
});

test('revision with incomplete description is excluded', function () {
    $revision = makeRevisionForModerationQueueTest();

    $revision->update([
        'description' => '   ',
    ]);

    $administrator = makeAdministratorForModerationQueueTest();

    $result = app(ListPendingModerationRevisions::class)
        ->execute($administrator);

    expect($result->total())->toBe(0);
});

test('regular users and unverified administrators cannot view queue', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $unverifiedAdministrator = User::factory()
        ->unverified()
        ->create();

    $unverifiedAdministrator->assignRole('administrador');

    expect(
        fn () => app(ListPendingModerationRevisions::class)
            ->execute($user)
    )->toThrow(AuthorizationException::class);

    expect(
        fn () => app(ListPendingModerationRevisions::class)
            ->execute($unverifiedAdministrator)
    )->toThrow(AuthorizationException::class);
});

test('moderation queue supports pagination', function () {
    $firstRevision = makeRevisionForModerationQueueTest();
    makeRevisionForModerationQueueTest();

    $administrator = makeAdministratorForModerationQueueTest();

    $result = app(ListPendingModerationRevisions::class)
        ->execute($administrator, 1);

    expect($result->total())->toBe(2)
        ->and($result->count())->toBe(1)
        ->and($result->perPage())->toBe(1)
        ->and($result->getCollection()->first()->id)
        ->toBe($firstRevision->id);
});
