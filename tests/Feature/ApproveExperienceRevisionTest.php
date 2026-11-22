<?php

use App\Actions\Moderations\ApproveExperienceRevision;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function createPendingRevisionForApprovalTest(): ExperienceRevision
{
    $user = User::factory()->create();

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
        'status' => Experience::STATUS_PENDING,
    ]);

    return ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Experiencia pendiente',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);
}

function createAdministratorForApprovalTest(): User
{
    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    return $moderator;
}

test('administrator can approve the current pending revision', function () {
    $revision = createPendingRevisionForApprovalTest();
    $moderator = createAdministratorForApprovalTest();

    app(ApproveExperienceRevision::class)->execute(
        $moderator,
        $revision
    );

    expect($revision->experience->fresh()->status)
        ->toBe(Experience::STATUS_APPROVED);
});

test('user without moderation permission cannot approve an experience', function () {
    $revision = createPendingRevisionForApprovalTest();

    $user = User::factory()->create();
    $user->assignRole('usuario');

    expect(
        fn () => app(ApproveExperienceRevision::class)->execute(
            $user,
            $revision
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING);
});

test('it cannot approve an experience that is not pending', function () {
    $revision = createPendingRevisionForApprovalTest();
    $moderator = createAdministratorForApprovalTest();

    $revision->experience->update([
        'status' => Experience::STATUS_REJECTED,
    ]);

    expect(
        fn () => app(ApproveExperienceRevision::class)->execute(
            $moderator,
            $revision
        )
    )->toThrow(ValidationException::class);
});

test('it cannot approve an old revision', function () {
    $revision = createPendingRevisionForApprovalTest();
    $moderator = createAdministratorForApprovalTest();

    $revision->experience->revisions()->create([
        'version_number' => 2,
        'material_id' => $revision->material_id,
        'work_type_id' => $revision->work_type_id,
        'title' => 'Versión 2',
        'description' => 'Descripción nueva',
        'result' => 'Resultado nuevo',
    ]);

    expect(
        fn () => app(ApproveExperienceRevision::class)->execute(
            $moderator,
            $revision
        )
    )->toThrow(ValidationException::class);
});

test('approving does not modify revision history', function () {
    $revision = createPendingRevisionForApprovalTest();
    $moderator = createAdministratorForApprovalTest();

    app(ApproveExperienceRevision::class)->execute(
        $moderator,
        $revision
    );

    expect($revision->experience->revisions()->count())->toBe(1)
        ->and($revision->fresh()->version_number)->toBe(1)
        ->and($revision->fresh()->title)->toBe('Experiencia pendiente');
});

test('approving stores the moderation decision for the exact revision', function () {
    $revision = createPendingRevisionForApprovalTest();
    $moderator = createAdministratorForApprovalTest();

    app(ApproveExperienceRevision::class)->execute(
        $moderator,
        $revision
    );

    $moderation = $revision->moderations()->first();

    expect($moderation)->not->toBeNull()
        ->and($moderation->experience_revision_id)->toBe($revision->id)
        ->and($moderation->moderator_id)->toBe($moderator->id)
        ->and($moderation->decision)->toBe(Experience::STATUS_APPROVED);
});

test('failed approval does not create a moderation record', function () {
    $revision = createPendingRevisionForApprovalTest();
    $moderator = createAdministratorForApprovalTest();

    $revision->experience->update([
        'status' => Experience::STATUS_REJECTED,
    ]);

    expect(
        fn () => app(ApproveExperienceRevision::class)->execute(
            $moderator,
            $revision
        )
    )->toThrow(ValidationException::class);

    expect($revision->moderations()->count())->toBe(0);
});

test('approving can store an observation without a rejection reason', function () {
    $revision = createPendingRevisionForApprovalTest();
    $moderator = createAdministratorForApprovalTest();

    app(ApproveExperienceRevision::class)->execute(
        $moderator,
        $revision,
        'Experiencia correctamente documentada.'
    );

    $moderation = $revision->moderations()->first();

    expect($moderation)->not->toBeNull()
        ->and($moderation->reason)->toBeNull()
        ->and($moderation->observation)
        ->toBe('Experiencia correctamente documentada.');
});


test('unverified administrator cannot approve an experience', function () {
    $revision = createPendingRevisionForApprovalTest();

    $administrator = User::factory()->unverified()->create();
    $administrator->assignRole('administrador');

    expect(
        fn () => app(ApproveExperienceRevision::class)->execute(
            $administrator,
            $revision
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING)
        ->and($revision->moderations()->count())
        ->toBe(0);
});

test('moderation permission without administrator role cannot approve', function () {
    $revision = createPendingRevisionForApprovalTest();

    $user = User::factory()->create();
    $user->assignRole('usuario');
    $user->givePermissionTo('experiences.moderate');

    expect(
        fn () => app(ApproveExperienceRevision::class)->execute(
            $user,
            $revision
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING)
        ->and($revision->moderations()->count())
        ->toBe(0);
});
