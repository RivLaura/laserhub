<?php

use App\Actions\Moderations\CreateModerationRecord;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function createRevisionForModerationRecordTest(
    ?User $author = null,
    int $versionNumber = 1
): ExperienceRevision {
    $author ??= User::factory()->create();

    $material = Material::create([
        'name' => 'MDF',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado',
        'active' => true,
    ]);

    $experience = Experience::create([
        'user_id' => $author->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    return ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => $versionNumber,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Experiencia para moderar',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);
}

test('it creates a moderation record linked to the exact revision and moderator', function () {
    $revision = createRevisionForModerationRecordTest();
    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $reviewedAt = Carbon::parse('2026-11-21 10:00:00');
    Carbon::setTestNow($reviewedAt);

    $moderation = app(CreateModerationRecord::class)->execute(
        $revision,
        $moderator,
        'approved'
    );

    expect($moderation->experience_revision_id)->toBe($revision->id)
        ->and($moderation->moderator_id)->toBe($moderator->id)
        ->and($moderation->decision)->toBe('approved')
        ->and($moderation->reviewed_at->equalTo($reviewedAt))->toBeTrue();

    Carbon::setTestNow();
});

test('moderation belongs to the exact evaluated revision', function () {
    $revision = createRevisionForModerationRecordTest();
    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $moderation = app(CreateModerationRecord::class)->execute(
        $revision,
        $moderator,
        'approved'
    );

    expect($moderation->experienceRevision->is($revision))->toBeTrue()
        ->and($revision->moderations()->count())->toBe(1);
});

test('moderation belongs to the responsible moderator', function () {
    $revision = createRevisionForModerationRecordTest();
    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $moderation = app(CreateModerationRecord::class)->execute(
        $revision,
        $moderator,
        'approved'
    );

    expect($moderation->moderator->is($moderator))->toBeTrue()
        ->and($moderator->moderations()->count())->toBe(1);
});

test('each moderation is stored as an independent record without overwriting previous records', function () {
    $revision = createRevisionForModerationRecordTest();
    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    Carbon::setTestNow(Carbon::parse('2026-11-21 10:00:00'));

    $firstModeration = app(CreateModerationRecord::class)->execute(
        $revision,
        $moderator,
        'rejected'
    );

    Carbon::setTestNow(Carbon::parse('2026-11-21 11:00:00'));

    $secondModeration = app(CreateModerationRecord::class)->execute(
        $revision,
        $moderator,
        'approved'
    );

    expect($firstModeration->id)->not->toBe($secondModeration->id)
        ->and($firstModeration->fresh()->decision)->toBe('rejected')
        ->and($secondModeration->fresh()->decision)->toBe('approved')
        ->and($firstModeration->reviewed_at->equalTo(
            Carbon::parse('2026-11-21 10:00:00')
        ))->toBeTrue()
        ->and($secondModeration->reviewed_at->equalTo(
            Carbon::parse('2026-11-21 11:00:00')
        ))->toBeTrue()
        ->and($revision->moderations()->count())->toBe(2);

    Carbon::setTestNow();
});

test('moderations of different revisions remain independent', function () {
    $author = User::factory()->create();
    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $material = Material::create([
        'name' => 'Acrílico',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Corte',
        'active' => true,
    ]);

    $experience = Experience::create([
        'user_id' => $author->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $revisionOne = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Versión 1',
        'description' => 'Primera versión',
        'result' => 'Resultado inicial',
    ]);

    $revisionTwo = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 2,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Versión 2',
        'description' => 'Segunda versión',
        'result' => 'Resultado corregido',
    ]);

    app(CreateModerationRecord::class)->execute(
        $revisionOne,
        $moderator,
        'rejected'
    );

    app(CreateModerationRecord::class)->execute(
        $revisionTwo,
        $moderator,
        'approved'
    );

    expect($revisionOne->moderations()->count())->toBe(1)
        ->and($revisionTwo->moderations()->count())->toBe(1)
        ->and($revisionOne->moderations()->first()->decision)->toBe('rejected')
        ->and($revisionTwo->moderations()->first()->decision)->toBe('approved');
});

test('it stores reason and observation when provided', function () {
    $revision = createRevisionForModerationRecordTest();
    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $moderation = app(CreateModerationRecord::class)->execute(
        $revision,
        $moderator,
        'rejected',
        'Motivo de rechazo.',
        'Observación adicional.'
    );

    expect($moderation->reason)->toBe('Motivo de rechazo.')
        ->and($moderation->observation)->toBe('Observación adicional.');
});


test('regular user cannot create moderation records directly', function () {
    $revision = createRevisionForModerationRecordTest();

    $user = User::factory()->create();
    $user->assignRole('usuario');

    expect(
        fn () => app(CreateModerationRecord::class)->execute(
            $revision,
            $user,
            Experience::STATUS_APPROVED
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->moderations()->count())->toBe(0);
});


test('unverified administrator cannot create moderation records', function () {
    $revision = createRevisionForModerationRecordTest();

    $administrator = User::factory()->unverified()->create();

    expect(
        fn () => app(CreateModerationRecord::class)->execute(
            $revision,
            $administrator,
            Experience::STATUS_REJECTED,
            'Intento de rechazo'
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->moderations()->count())->toBe(0);
});


test('moderation permission without administrator role cannot create records', function () {
    $revision = createRevisionForModerationRecordTest();

    $user = User::factory()->create();
    $user->assignRole('usuario');
    $user->givePermissionTo('experiences.moderate');

    expect(
        fn () => app(CreateModerationRecord::class)->execute(
            $revision,
            $user,
            Experience::STATUS_APPROVED
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->moderations()->count())->toBe(0);
});


test('administrator cannot create moderation records for deleted experiences', function () {
    $revision = createRevisionForModerationRecordTest();

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $revision->experience->delete();

    expect(
        fn () => app(CreateModerationRecord::class)->execute(
            $revision,
            $administrator,
            Experience::STATUS_APPROVED
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->moderations()->count())->toBe(0);
});


test('invalid moderation decision cannot be stored', function () {
    $revision = createRevisionForModerationRecordTest();

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    expect(
        fn () => app(CreateModerationRecord::class)->execute(
            $revision,
            $administrator,
            'cancelled'
        )
    )->toThrow(ValidationException::class);

    expect($revision->moderations()->count())->toBe(0);
});


test('empty moderation decision cannot be stored', function () {
    $revision = createRevisionForModerationRecordTest();

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    expect(
        fn () => app(CreateModerationRecord::class)->execute(
            $revision,
            $administrator,
            ''
        )
    )->toThrow(ValidationException::class);

    expect($revision->moderations()->count())->toBe(0);
});
