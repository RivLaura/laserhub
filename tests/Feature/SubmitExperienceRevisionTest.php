
<?php

use App\Actions\Experiences\StorePhoto;
use App\Actions\Experiences\SubmitExperienceRevision;
use App\Models\Experience;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    Storage::fake('experience_photos');
});

function createPendingRevisionForSubmissionTest(): array
{
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $material = Material::create([
        'name' => 'MDF',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado',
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
        'title' => 'Grabado sobre MDF',
        'description' => 'Experiencia de prueba',
        'result' => 'Resultado satisfactorio',
    ]);

    return [$owner, $experience, $revision];
}

test('owner can submit a complete revision', function () {
    [$owner, $experience, $revision] =
        createPendingRevisionForSubmissionTest();

    app(StorePhoto::class)->execute(
        $owner,
        $revision,
        UploadedFile::fake()->image('resultado.jpg')
    );

    $submitted = app(SubmitExperienceRevision::class)->execute(
        $owner,
        $revision
    );

    expect($submitted->submitted_at)->not->toBeNull()
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING)
        ->and(Gate::forUser($owner)->allows('update', $submitted))
        ->toBeFalse()
        ->and($submitted->moderations()->count())->toBe(0);
});

test('revision without photo cannot be submitted', function () {
    [$owner, $experience, $revision] =
        createPendingRevisionForSubmissionTest();

    expect(
        fn () => app(SubmitExperienceRevision::class)->execute(
            $owner,
            $revision
        )
    )->toThrow(ValidationException::class);

    expect($revision->fresh()->submitted_at)->toBeNull()
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING);
});

test('submitted revision cannot be submitted twice', function () {
    [$owner, $experience, $revision] =
        createPendingRevisionForSubmissionTest();

    app(StorePhoto::class)->execute(
        $owner,
        $revision,
        UploadedFile::fake()->image('resultado.jpg')
    );

    app(SubmitExperienceRevision::class)->execute(
        $owner,
        $revision
    );

    $firstSubmission = $revision->fresh()->submitted_at;

    expect(
        fn () => app(SubmitExperienceRevision::class)->execute(
            $owner,
            $revision
        )
    )->toThrow(ValidationException::class);

    expect($revision->fresh()->submitted_at->equalTo($firstSubmission))
        ->toBeTrue();
});

test('another user cannot submit the revision', function () {
    [$owner, $experience, $revision] =
        createPendingRevisionForSubmissionTest();

    $otherUser = User::factory()->create();
    $otherUser->assignRole('usuario');

    expect(
        fn () => app(SubmitExperienceRevision::class)->execute(
            $otherUser,
            $revision
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->fresh()->submitted_at)->toBeNull();
});

test('historical revision cannot be submitted', function () {
    [$owner, $experience, $revision] =
        createPendingRevisionForSubmissionTest();

    $newRevision = $revision->replicate();
    $newRevision->version_number = 2;
    $newRevision->save();

    expect(
        fn () => app(SubmitExperienceRevision::class)->execute(
            $owner,
            $revision
        )
    )->toThrow(ValidationException::class);

    expect($revision->fresh()->submitted_at)->toBeNull()
        ->and($newRevision->fresh()->submitted_at)->toBeNull();
});
