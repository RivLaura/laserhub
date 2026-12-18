<?php

use App\Actions\Experiences\ResubmitRejectedExperience;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\Moderation;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    Storage::fake('experience_photos');

    Storage::disk('experience_photos')->putFileAs(
        'experiences/test',
        UploadedFile::fake()->image('correction.jpg'),
        'correction.jpg'
    );
});

function createRejectedCorrectionForResubmitTest(): array
{
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $material = Material::create([
        'name' => 'MDF',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado',
        'active' => true,
    ]);

    $experience = Experience::create([
        'user_id' => $user->id,
        'status' => Experience::STATUS_REJECTED,
    ]);

    $rejectedRevision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Experiencia rechazada',
        'description' => 'Descripción original',
        'result' => 'Resultado original',
    ]);

    $moderator = User::factory()->create();

    Moderation::create([
        'experience_revision_id' => $rejectedRevision->id,
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Debe corregir la configuración.',
        'reviewed_at' => now(),
    ]);

    $correctionRevision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 2,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Experiencia corregida',
        'description' => 'Descripción corregida',
        'result' => 'Resultado corregido',
    ]);

    return [
        $user,
        $experience,
        $rejectedRevision,
        $correctionRevision,
    ];
}

test('owner can prepare corrected revision for resubmission', function () {
    [
        $user,
        $experience,
        $rejectedRevision,
        $correctionRevision,
    ] = createRejectedCorrectionForResubmitTest();

    $correctionRevision->photos()->create([
        'path' => 'experiences/test/correction.jpg',
        'file_name' => 'correction.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 1024,
        'alt_text' => 'Resultado corregido',
        'display_order' => 1,
    ]);

    $result = app(ResubmitRejectedExperience::class)->execute(
        $user,
        $correctionRevision
    );

    expect($result->id)->toBe($correctionRevision->id)
        ->and($result->submitted_at)->not->toBeNull()
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING)
        ->and($rejectedRevision->moderations()->count())->toBe(1)
        ->and($correctionRevision->moderations()->count())->toBe(0);
});

test('another user cannot resubmit corrected revision', function () {
    [
        $user,
        $experience,
        $rejectedRevision,
        $correctionRevision,
    ] = createRejectedCorrectionForResubmitTest();

    $otherUser = User::factory()->create();
    $otherUser->assignRole('usuario');

    $correctionRevision->photos()->create([
        'path' => 'experiences/test/correction.jpg',
        'file_name' => 'correction.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 1024,
        'alt_text' => 'Resultado corregido',
        'display_order' => 1,
    ]);

    expect(
        fn () => app(ResubmitRejectedExperience::class)->execute(
            $otherUser,
            $correctionRevision
        )
    )->toThrow(AuthorizationException::class);

    expect($experience->fresh()->status)
        ->toBe(Experience::STATUS_REJECTED);
});

test('non rejected experience cannot use rejected resubmission flow', function () {
    [
        $user,
        $experience,
        $rejectedRevision,
        $correctionRevision,
    ] = createRejectedCorrectionForResubmitTest();

    $experience->update([
        'status' => Experience::STATUS_PENDING,
    ]);

    $correctionRevision->photos()->create([
        'path' => 'experiences/test/correction.jpg',
        'file_name' => 'correction.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 1024,
        'alt_text' => 'Resultado corregido',
        'display_order' => 1,
    ]);

    expect(
        fn () => app(ResubmitRejectedExperience::class)->execute(
            $user,
            $correctionRevision
        )
    )->toThrow(ValidationException::class);

    expect($experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING);
});

test('historical revision cannot be resubmitted', function () {
    [
        $user,
        $experience,
        $rejectedRevision,
        $correctionRevision,
    ] = createRejectedCorrectionForResubmitTest();

    $rejectedRevision->photos()->create([
        'path' => 'experiences/test/rejected.jpg',
        'file_name' => 'rejected.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 1024,
        'alt_text' => 'Resultado anterior',
        'display_order' => 1,
    ]);

    expect(
        fn () => app(ResubmitRejectedExperience::class)->execute(
            $user,
            $rejectedRevision
        )
    )->toThrow(ValidationException::class);

    expect($experience->revisions()->count())->toBe(2)
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_REJECTED);
});

test('already moderated revision cannot be resubmitted directly', function () {
    [
        $user,
        $experience,
        $rejectedRevision,
        $correctionRevision,
    ] = createRejectedCorrectionForResubmitTest();

    $moderator = User::factory()->create();

    Moderation::create([
        'experience_revision_id' => $correctionRevision->id,
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Nueva corrección requerida.',
        'reviewed_at' => now(),
    ]);

    $correctionRevision->photos()->create([
        'path' => 'experiences/test/correction.jpg',
        'file_name' => 'correction.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 1024,
        'alt_text' => 'Resultado corregido',
        'display_order' => 1,
    ]);

    expect(
        fn () => app(ResubmitRejectedExperience::class)->execute(
            $user,
            $correctionRevision
        )
    )->toThrow(ValidationException::class);

    expect($experience->fresh()->status)
        ->toBe(Experience::STATUS_REJECTED);
});

test('revision without photo cannot be resubmitted', function () {
    [
        $user,
        $experience,
        $rejectedRevision,
        $correctionRevision,
    ] = createRejectedCorrectionForResubmitTest();

    expect(
        fn () => app(ResubmitRejectedExperience::class)->execute(
            $user,
            $correctionRevision
        )
    )->toThrow(ValidationException::class);

    expect($correctionRevision->photos()->count())->toBe(0)
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_REJECTED);
});

test('resubmission preserves previous moderation history', function () {
    [
        $user,
        $experience,
        $rejectedRevision,
        $correctionRevision,
    ] = createRejectedCorrectionForResubmitTest();

    $correctionRevision->photos()->create([
        'path' => 'experiences/test/correction.jpg',
        'file_name' => 'correction.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 1024,
        'alt_text' => 'Resultado corregido',
        'display_order' => 1,
    ]);

    app(ResubmitRejectedExperience::class)->execute(
        $user,
        $correctionRevision
    );

    $moderation = $rejectedRevision->moderations()->first();

    expect($rejectedRevision->moderations()->count())->toBe(1)
        ->and($moderation->decision)->toBe(Experience::STATUS_REJECTED)
        ->and($moderation->reason)->toBe('Debe corregir la configuración.')
        ->and($correctionRevision->moderations()->count())->toBe(0)
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING);
});

test('failed resubmission keeps experience rejected', function () {
    [
        $user,
        $experience,
        $rejectedRevision,
        $correctionRevision,
    ] = createRejectedCorrectionForResubmitTest();

    expect(
        fn () => app(ResubmitRejectedExperience::class)->execute(
            $user,
            $correctionRevision
        )
    )->toThrow(ValidationException::class);

    expect($experience->fresh()->status)
        ->toBe(Experience::STATUS_REJECTED);
});

test('unverified owner cannot resubmit a rejected experience', function () {
    [
        $owner,
        $experience,
        $rejectedRevision,
        $correctionRevision,
    ] = createRejectedCorrectionForResubmitTest();

    $owner->email_verified_at = null;
    $owner->save();

    expect(
        fn () => app(ResubmitRejectedExperience::class)->execute(
            $owner,
            $correctionRevision
        )
    )->toThrow(AuthorizationException::class);

    expect($experience->fresh()->status)
        ->toBe(Experience::STATUS_REJECTED)
        ->and($experience->revisions()->count())->toBe(2);
});

test('administrator cannot resubmit another authors rejected experience', function () {
    [
        $owner,
        $experience,
        $rejectedRevision,
        $correctionRevision,
    ] = createRejectedCorrectionForResubmitTest();

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    expect(
        fn () => app(ResubmitRejectedExperience::class)->execute(
            $administrator,
            $correctionRevision
        )
    )->toThrow(AuthorizationException::class);

    expect($experience->fresh()->status)
        ->toBe(Experience::STATUS_REJECTED)
        ->and($experience->revisions()->count())->toBe(2);
});

test('owner without permissions cannot resubmit rejected experience', function () {
    [
        $owner,
        $experience,
        $rejectedRevision,
        $correctionRevision,
    ] = createRejectedCorrectionForResubmitTest();

    $owner->removeRole('usuario');

    expect(
        fn () => app(ResubmitRejectedExperience::class)->execute(
            $owner,
            $correctionRevision
        )
    )->toThrow(AuthorizationException::class);

    expect($experience->fresh()->status)
        ->toBe(Experience::STATUS_REJECTED)
        ->and($experience->revisions()->count())->toBe(2);
});
