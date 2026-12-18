
<?php

use App\Actions\Experiences\CreateRejectedExperienceCorrection;
use App\Actions\Experiences\StorePhoto;
use App\Models\Experience;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    Storage::fake('experience_photos');
});

function createScrum211SubmissionFixture(): array
{
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $material = Material::firstOrCreate(
        ['name' => 'MDF envío HTTP'],
        ['active' => true]
    );

    $workType = WorkType::firstOrCreate(
        ['name' => 'Grabado envío HTTP'],
        ['active' => true]
    );

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Experiencia para moderación',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado satisfactorio',
    ]);

    return [$owner, $experience, $revision];
}

function createScrum211RejectedSubmissionFixture(): array
{
    [$owner, $experience, $original] =
        createScrum211SubmissionFixture();

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $original->update([
        'submitted_at' => now(),
    ]);

    $original->moderations()->create([
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Se requieren correcciones.',
        'reviewed_at' => now(),
    ]);

    $experience->update([
        'status' => Experience::STATUS_REJECTED,
    ]);

    $correction = app(CreateRejectedExperienceCorrection::class)
        ->execute($owner, $original);

    return [$owner, $experience, $original, $correction];
}

test('owner submits a complete pending experience', function () {
    [$owner, $experience, $revision] =
        createScrum211SubmissionFixture();

    app(StorePhoto::class)->execute(
        $owner,
        $revision,
        UploadedFile::fake()->image('resultado.jpg')
    );

    $response = $this->actingAs($owner)
        ->postJson(
            route('experiences.own.revisions.submissions.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ])
        );

    $response->assertOk()
        ->assertJsonPath('experience.id', $experience->id)
        ->assertJsonPath('experience.status', 'pending')
        ->assertJsonPath('revision.id', $revision->id)
        ->assertJsonPath('revision.version_number', 1);

    expect($revision->fresh()->submitted_at)
        ->not->toBeNull()
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING)
        ->and($revision->moderations()->count())
        ->toBe(0);

    $this->getJson(
        route('experiences.own.show', $experience->id)
    )
        ->assertOk()
        ->assertJsonPath('can_edit', false);
});

test('owner resubmits a corrected rejected experience', function () {
    [$owner, $experience, $original, $correction] =
        createScrum211RejectedSubmissionFixture();

    app(StorePhoto::class)->execute(
        $owner,
        $correction,
        UploadedFile::fake()->image('correccion.jpg')
    );

    $response = $this->actingAs($owner)
        ->postJson(
            route('experiences.own.revisions.submissions.store', [
                'experience' => $experience->id,
                'revision' => $correction->id,
            ])
        );

    $response->assertOk()
        ->assertJsonPath('experience.status', 'pending')
        ->assertJsonPath('revision.id', $correction->id)
        ->assertJsonPath('revision.version_number', 2);

    expect($correction->fresh()->submitted_at)
        ->not->toBeNull()
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING)
        ->and($original->moderations()->count())
        ->toBe(1)
        ->and($correction->moderations()->count())
        ->toBe(0)
        ->and($experience->revisions()->count())
        ->toBe(2);
});

test('revision without a photo cannot be submitted', function () {
    [$owner, $experience, $revision] =
        createScrum211SubmissionFixture();

    $this->actingAs($owner)
        ->postJson(
            route('experiences.own.revisions.submissions.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ])
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photos');

    expect($revision->fresh()->submitted_at)
        ->toBeNull()
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING);
});

test('photo record without physical file cannot authorize submission', function () {
    [$owner, $experience, $revision] =
        createScrum211SubmissionFixture();

    $photo = app(StorePhoto::class)->execute(
        $owner,
        $revision,
        UploadedFile::fake()->image('resultado.jpg')
    );

    Storage::disk('experience_photos')
        ->delete($photo->path);

    $this->actingAs($owner)
        ->postJson(
            route('experiences.own.revisions.submissions.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ])
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photos');

    expect($revision->fresh()->submitted_at)
        ->toBeNull()
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING);
});

test('invalid photo metadata prevents resubmission even when the file exists', function (string $field, string|int $value) {
    [$owner, $experience, , $correction] =
        createScrum211RejectedSubmissionFixture();

    $photo = app(StorePhoto::class)->execute(
        $owner,
        $correction,
        UploadedFile::fake()->image('correccion.jpg')
    );

    $photo->update([$field => $value]);

    Storage::disk('experience_photos')->assertExists($photo->path);

    $this->actingAs($owner)
        ->postJson(
            route('experiences.own.revisions.submissions.store', [
                'experience' => $experience->id,
                'revision' => $correction->id,
            ])
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photos');

    expect($correction->fresh()->submitted_at)->toBeNull()
        ->and($experience->fresh()->status)->toBe(Experience::STATUS_REJECTED)
        ->and($correction->moderations()->count())->toBe(0);
})->with([
    'unsupported MIME type' => ['mime_type', 'text/plain'],
    'zero size' => ['file_size', 0],
    'size above the limit' => ['file_size', PHP_INT_MAX],
]);

test('one valid photo allows submission alongside an invalid photo', function () {
    [$owner, $experience, $revision] =
        createScrum211SubmissionFixture();

    $storePhoto = app(StorePhoto::class);
    $invalidPhoto = $storePhoto->execute(
        $owner,
        $revision,
        UploadedFile::fake()->image('invalida.jpg')
    );
    $invalidPhoto->update(['mime_type' => 'text/plain']);

    $validPhoto = $storePhoto->execute(
        $owner,
        $revision,
        UploadedFile::fake()->image('valida.jpg')
    );

    Storage::disk('experience_photos')->assertExists([$invalidPhoto->path, $validPhoto->path]);

    $this->actingAs($owner)
        ->postJson(
            route('experiences.own.revisions.submissions.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ])
        )
        ->assertOk()
        ->assertJsonPath('revision.id', $revision->id)
        ->assertJsonPath('experience.status', Experience::STATUS_PENDING);

    expect($revision->fresh()->submitted_at)->not->toBeNull()
        ->and($experience->fresh()->status)->toBe(Experience::STATUS_PENDING);
});

test('submitted revision cannot be submitted twice', function () {
    [$owner, $experience, $revision] =
        createScrum211SubmissionFixture();

    app(StorePhoto::class)->execute(
        $owner,
        $revision,
        UploadedFile::fake()->image('resultado.jpg')
    );

    $url = route('experiences.own.revisions.submissions.store', [
        'experience' => $experience->id,
        'revision' => $revision->id,
    ]);

    $this->actingAs($owner)
        ->postJson($url)
        ->assertOk();

    $this->postJson($url)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('revision');

    expect($experience->revisions()->count())
        ->toBe(1)
        ->and($revision->fresh()->submitted_at)
        ->not->toBeNull();
});

test('historical revision cannot be submitted', function () {
    [$owner, $experience, $original] =
        createScrum211SubmissionFixture();

    $current = $original->replicate();
    $current->version_number = 2;
    $current->save();

    $this->actingAs($owner)
        ->postJson(
            route('experiences.own.revisions.submissions.store', [
                'experience' => $experience->id,
                'revision' => $original->id,
            ])
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('revision');

    expect($original->fresh()->submitted_at)
        ->toBeNull()
        ->and($current->fresh()->submitted_at)
        ->toBeNull();
});

test('revision from another experience cannot be submitted', function () {
    [$owner, $experience, $revision] =
        createScrum211SubmissionFixture();

    $otherExperience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $this->actingAs($owner)
        ->postJson(
            route('experiences.own.revisions.submissions.store', [
                'experience' => $otherExperience->id,
                'revision' => $revision->id,
            ])
        )
        ->assertNotFound();

    expect($revision->fresh()->submitted_at)
        ->toBeNull();
});

test('another user cannot submit an experience', function () {
    [$owner, $experience, $revision] =
        createScrum211SubmissionFixture();

    $other = User::factory()->create();
    $other->assignRole('usuario');

    $this->actingAs($other)
        ->postJson(
            route('experiences.own.revisions.submissions.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ])
        )
        ->assertNotFound();

    expect($revision->fresh()->submitted_at)
        ->toBeNull();
});

test('submission endpoint requires authentication and verification', function () {
    [$owner, $experience, $revision] =
        createScrum211SubmissionFixture();

    $url = route('experiences.own.revisions.submissions.store', [
        'experience' => $experience->id,
        'revision' => $revision->id,
    ]);

    $this->postJson($url)
        ->assertUnauthorized();

    $owner->forceFill([
        'email_verified_at' => null,
    ])->save();

    $this->actingAs($owner)
        ->postJson($url)
        ->assertForbidden();

    expect($revision->fresh()->submitted_at)
        ->toBeNull();
});

test('approved experience cannot use the submission endpoint', function () {
    [$owner, $experience, $revision] =
        createScrum211SubmissionFixture();

    $experience->update([
        'status' => Experience::STATUS_APPROVED,
    ]);

    $this->actingAs($owner)
        ->postJson(
            route('experiences.own.revisions.submissions.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ])
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('experience');

    expect($revision->fresh()->submitted_at)
        ->toBeNull()
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_APPROVED);
});
