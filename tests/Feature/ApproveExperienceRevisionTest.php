<?php

use App\Actions\Moderations\ApproveExperienceRevision;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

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

test('it approves the current pending revision', function () {
    $revision = createPendingRevisionForApprovalTest();

    app(ApproveExperienceRevision::class)->execute($revision);

    expect($revision->experience->fresh()->status)
        ->toBe(Experience::STATUS_APPROVED);
});

test('it cannot approve an experience that is not pending', function () {
    $revision = createPendingRevisionForApprovalTest();

    $revision->experience->update([
        'status' => Experience::STATUS_REJECTED,
    ]);

    expect(
        fn () => app(ApproveExperienceRevision::class)->execute($revision)
    )->toThrow(ValidationException::class);
});

test('it cannot approve an old revision', function () {
    $revision = createPendingRevisionForApprovalTest();

    $revision->experience->revisions()->create([
        'version_number' => 2,
        'material_id' => $revision->material_id,
        'work_type_id' => $revision->work_type_id,
        'title' => 'Versión 2',
        'description' => 'Descripción nueva',
        'result' => 'Resultado nuevo',
    ]);

    expect(
        fn () => app(ApproveExperienceRevision::class)->execute($revision)
    )->toThrow(ValidationException::class);
});

test('approving does not modify revision history', function () {
    $revision = createPendingRevisionForApprovalTest();

    app(ApproveExperienceRevision::class)->execute($revision);

    expect($revision->experience->revisions()->count())->toBe(1)
        ->and($revision->fresh()->version_number)->toBe(1)
        ->and($revision->fresh()->title)->toBe('Experiencia pendiente');
});
