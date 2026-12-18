<?php

use App\Actions\Moderations\RejectExperienceRevision;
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

function createPendingRevisionForRejectionTest(): ExperienceRevision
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

    $revision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Experiencia pendiente',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);

    $revision->submitted_at = now();
    $revision->save();

    return $revision;
}

function createAdministratorForRejectionTest(): User
{
    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    return $moderator;
}

test('administrator can reject the current pending revision when a reason is provided', function () {
    $revision = createPendingRevisionForRejectionTest();
    $moderator = createAdministratorForRejectionTest();

    app(RejectExperienceRevision::class)->execute(
        $moderator,
        $revision,
        'La información técnica necesita correcciones.'
    );

    expect($revision->experience->fresh()->status)
        ->toBe(Experience::STATUS_REJECTED);
});

test('user without moderation permission cannot reject an experience', function () {
    $revision = createPendingRevisionForRejectionTest();

    $user = User::factory()->create();
    $user->assignRole('usuario');

    expect(
        fn () => app(RejectExperienceRevision::class)->execute(
            $user,
            $revision,
            'Intento de rechazo'
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING);
});

test('it cannot reject an experience that is not pending', function () {
    $revision = createPendingRevisionForRejectionTest();
    $moderator = createAdministratorForRejectionTest();

    $revision->experience->update([
        'status' => Experience::STATUS_APPROVED,
    ]);

    expect(
        fn () => app(RejectExperienceRevision::class)->execute(
            $moderator,
            $revision,
            'Motivo válido'
        )
    )->toThrow(ValidationException::class);
});

test('it cannot reject an old revision', function () {
    $revision = createPendingRevisionForRejectionTest();
    $moderator = createAdministratorForRejectionTest();

    $revision->experience->revisions()->create([
        'version_number' => 2,
        'material_id' => $revision->material_id,
        'work_type_id' => $revision->work_type_id,
        'title' => 'Versión 2',
        'description' => 'Descripción nueva',
        'result' => 'Resultado nuevo',
    ]);

    expect(
        fn () => app(RejectExperienceRevision::class)->execute(
            $moderator,
            $revision,
            'Motivo válido'
        )
    )->toThrow(ValidationException::class);
});

test('it requires a rejection reason', function () {
    $revision = createPendingRevisionForRejectionTest();
    $moderator = createAdministratorForRejectionTest();

    expect(
        fn () => app(RejectExperienceRevision::class)->execute(
            $moderator,
            $revision,
            '   '
        )
    )->toThrow(ValidationException::class);

    expect($revision->experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING);
});

test('rejecting does not modify revision history', function () {
    $revision = createPendingRevisionForRejectionTest();
    $moderator = createAdministratorForRejectionTest();

    app(RejectExperienceRevision::class)->execute(
        $moderator,
        $revision,
        'Información incompleta.'
    );

    expect($revision->experience->revisions()->count())->toBe(1)
        ->and($revision->fresh()->version_number)->toBe(1)
        ->and($revision->fresh()->title)->toBe('Experiencia pendiente');
});

test('rejecting stores the moderation decision for the exact revision', function () {
    $revision = createPendingRevisionForRejectionTest();
    $moderator = createAdministratorForRejectionTest();

    app(RejectExperienceRevision::class)->execute(
        $moderator,
        $revision,
        'Información técnica incorrecta.'
    );

    $moderation = $revision->moderations()->first();

    expect($moderation)->not->toBeNull()
        ->and($moderation->experience_revision_id)->toBe($revision->id)
        ->and($moderation->moderator_id)->toBe($moderator->id)
        ->and($moderation->decision)->toBe(Experience::STATUS_REJECTED);
});

test('failed rejection does not create a moderation record', function () {
    $revision = createPendingRevisionForRejectionTest();
    $moderator = createAdministratorForRejectionTest();

    expect(
        fn () => app(RejectExperienceRevision::class)->execute(
            $moderator,
            $revision,
            '   '
        )
    )->toThrow(ValidationException::class);

    expect($revision->moderations()->count())->toBe(0);
});

test('rejecting stores the rejection reason and observation', function () {
    $revision = createPendingRevisionForRejectionTest();
    $moderator = createAdministratorForRejectionTest();

    app(RejectExperienceRevision::class)->execute(
        $moderator,
        $revision,
        'Los parámetros técnicos necesitan corrección.',
        'Revisar potencia y velocidad.'
    );

    $moderation = $revision->moderations()->first();

    expect($moderation)->not->toBeNull()
        ->and($moderation->reason)
        ->toBe('Los parámetros técnicos necesitan corrección.')
        ->and($moderation->observation)
        ->toBe('Revisar potencia y velocidad.');
});

test('rejection observation can be omitted', function () {
    $revision = createPendingRevisionForRejectionTest();
    $moderator = createAdministratorForRejectionTest();

    app(RejectExperienceRevision::class)->execute(
        $moderator,
        $revision,
        'Información incompleta.'
    );

    $moderation = $revision->moderations()->first();

    expect($moderation->reason)->toBe('Información incompleta.')
        ->and($moderation->observation)->toBeNull();
});

test('unverified administrator cannot reject an experience', function () {
    $revision = createPendingRevisionForRejectionTest();

    $administrator = User::factory()->unverified()->create();
    $administrator->assignRole('administrador');

    expect(
        fn () => app(RejectExperienceRevision::class)->execute(
            $administrator,
            $revision,
            'Intento de rechazo'
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING)
        ->and($revision->moderations()->count())
        ->toBe(0);
});

test('moderation permission without administrator role cannot reject', function () {
    $revision = createPendingRevisionForRejectionTest();

    $user = User::factory()->create();
    $user->assignRole('usuario');
    $user->givePermissionTo('experiences.moderate');

    expect(
        fn () => app(RejectExperienceRevision::class)->execute(
            $user,
            $revision,
            'Intento de rechazo no autorizado'
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING)
        ->and($revision->moderations()->count())
        ->toBe(0);
});

test('administrator cannot reject a revision that was not submitted', function () {
    $revision = createPendingRevisionForRejectionTest();
    $moderator = createAdministratorForRejectionTest();

    $revision->submitted_at = null;
    $revision->save();

    expect(
        fn () => app(RejectExperienceRevision::class)->execute(
            $moderator,
            $revision,
            'Motivo de prueba'
        )
    )->toThrow(ValidationException::class);

    expect($revision->experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING)
        ->and($revision->moderations()->count())
        ->toBe(0);
});

test('administrator cannot reject the same revision twice', function () {
    $revision = createPendingRevisionForRejectionTest();
    $moderator = createAdministratorForRejectionTest();

    app(RejectExperienceRevision::class)->execute(
        $moderator,
        $revision,
        'Debe corregir los parámetros técnicos.'
    );

    expect(
        fn () => app(RejectExperienceRevision::class)->execute(
            $moderator,
            $revision,
            'Segundo intento de rechazo.'
        )
    )->toThrow(ValidationException::class);

    expect($revision->experience->fresh()->status)
        ->toBe(Experience::STATUS_REJECTED)
        ->and($revision->moderations()->count())
        ->toBe(1);
});

test('rejection cannot overwrite an existing moderation decision', function () {
    $revision = createPendingRevisionForRejectionTest();
    $moderator = createAdministratorForRejectionTest();

    $revision->moderations()->create([
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);

    expect(
        fn () => app(RejectExperienceRevision::class)->execute(
            $moderator,
            $revision,
            'Intento de rechazo posterior.'
        )
    )->toThrow(ValidationException::class);

    expect($revision->experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING)
        ->and($revision->moderations()->count())
        ->toBe(1)
        ->and($revision->moderations()->first()->decision)
        ->toBe(Experience::STATUS_APPROVED);
});
