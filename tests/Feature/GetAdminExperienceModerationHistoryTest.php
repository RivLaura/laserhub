<?php

use App\Actions\Experiences\GetAdminExperienceModerationHistory;
use App\Actions\Experiences\ResubmitApprovedExperience;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\Moderation;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function createModerationHistoryRevision(Experience $experience, int $version, ?string $submittedAt = null): ExperienceRevision
{
    return $experience->revisions()->create([
        'version_number' => $version,
        'title' => 'Parámetros de grabado',
        'description' => 'Descripción de la prueba',
        'result' => 'Resultado de la prueba',
        'observations' => 'Observación del autor',
        'material_id' => Material::firstOrCreate(['name' => 'MDF'], ['active' => true])->id,
        'work_type_id' => WorkType::firstOrCreate(['name' => 'Grabado'], ['active' => true])->id,
        'submitted_at' => $submittedAt,
    ]);
}

function createModerationHistoryDecision(
    ExperienceRevision $revision,
    User $moderator,
    string $decision = 'approved',
    string $reviewedAt = '2026-11-25 14:00:00',
): Moderation {
    return $revision->moderations()->create([
        'moderator_id' => $moderator->id,
        'decision' => $decision,
        'reviewed_at' => $reviewedAt,
        'reason' => $decision === 'rejected' ? 'Falta indicar la potencia.' : null,
        'observation' => $decision === 'rejected' ? 'Documentar también la velocidad.' : null,
    ]);
}

test('an authorized administrator can read an empty history with or without a revision', function () {
    $administrator = User::factory()->create()->assignRole('administrador');
    $experience = User::factory()->create()->experiences()->create(['status' => 'pending']);
    $action = app(GetAdminExperienceModerationHistory::class);

    expect($action->execute($administrator, $experience->id))->toBe([
        'experience' => ['id' => $experience->id, 'status' => 'pending'],
        'latest_revision' => null,
        'decisions' => [],
    ]);

    $revision = createModerationHistoryRevision($experience, 1);

    expect($action->execute($administrator, $experience->id))->toBe([
        'experience' => ['id' => $experience->id, 'status' => 'pending'],
        'latest_revision' => ['id' => $revision->id, 'version_number' => 1, 'submitted_at' => null],
        'decisions' => [],
    ]);
});

test('history authorizes the explicit actor before looking up existing or missing experiences', function (string $profile) {
    $actor = match ($profile) {
        'regular', 'both-permissions' => User::factory()->create()->assignRole('usuario'),
        'unverified' => User::factory()->unverified()->create()->assignRole('administrador'),
        default => User::factory()->create()->assignRole('administrador'),
    };

    $missingPermission = match ($profile) {
        'missing-area' => 'admin.access',
        'missing-moderation' => 'experiences.moderate',
        default => null,
    };

    if ($missingPermission !== null) {
        expect($actor->can($missingPermission))->toBeTrue();
        Role::findByName('administrador')->revokePermissionTo($missingPermission);
        $actor->refresh();
        expect($actor->can($missingPermission))->toBeFalse()
            ->and($actor->can($profile === 'missing-area' ? 'experiences.moderate' : 'admin.access'))->toBeTrue();
    }

    if ($profile === 'both-permissions') {
        $actor->givePermissionTo('admin.access', 'experiences.moderate');
        expect($actor->can('admin.access'))->toBeTrue()
            ->and($actor->can('experiences.moderate'))->toBeTrue()
            ->and($actor->hasRole('administrador'))->toBeFalse();
    }

    $sessionAdministrator = User::factory()->create()->assignRole('administrador');
    $sessionAdministrator->givePermissionTo('admin.access', 'experiences.moderate');
    $this->actingAs($sessionAdministrator);
    $experience = User::factory()->create()->experiences()->create(['status' => 'pending']);
    $action = app(GetAdminExperienceModerationHistory::class);

    expect(fn () => $action->execute($actor, $experience->id))->toThrow(AuthorizationException::class)
        ->and(fn () => $action->execute($actor, $experience->id + 1))->toThrow(AuthorizationException::class);
})->with(['regular', 'unverified', 'missing-area', 'missing-moderation', 'both-permissions']);

test('an authorized administrator cannot read a missing or soft deleted experience', function () {
    $administrator = User::factory()->create()->assignRole('administrador');
    $experience = User::factory()->create()->experiences()->create(['status' => 'approved']);
    $revision = createModerationHistoryRevision($experience, 1, '2026-11-24 12:00:00');
    $moderation = createModerationHistoryDecision($revision, $administrator);
    $experience->delete();

    $this->assertDatabaseHas('moderations', ['id' => $moderation->id]);

    $action = app(GetAdminExperienceModerationHistory::class);

    expect(fn () => $action->execute($administrator, $experience->id))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $action->execute($administrator, $experience->id + 1))->toThrow(ModelNotFoundException::class);
});

test('a resubmission preserves the exact approved and rejected history for its experience', function () {
    $administrator = User::factory()->create()->assignRole('administrador');
    $owner = User::factory()->create()->assignRole('usuario');
    $moderator = User::factory()->create(['name' => 'Elena', 'last_name' => 'Vega'])->assignRole('administrador');
    $experience = $owner->experiences()->create(['status' => 'approved']);

    $historical = createModerationHistoryRevision($experience, 1, '2026-11-21 12:00:00');
    $approved = createModerationHistoryRevision($experience, 2, '2026-11-24 12:00:00');
    $rejection = createModerationHistoryDecision($historical, $moderator, 'rejected', '2026-11-22 10:00:00');
    $approval = createModerationHistoryDecision($approved, $moderator);
    $otherExperience = $owner->experiences()->create(['status' => 'approved']);
    createModerationHistoryDecision(
        createModerationHistoryRevision($otherExperience, 1, '2026-11-23 12:00:00'),
        $moderator,
    );

    $decisions = [
        [
            'id' => $approval->id,
            'revision_id' => $approved->id,
            'version_number' => 2,
            'decision' => 'approved',
            'reviewed_at' => '2026-11-25T14:00:00.000000Z',
            'moderator' => ['id' => $moderator->id, 'name' => 'Elena', 'last_name' => 'Vega'],
            'reason' => null,
            'observation' => null,
        ],
        [
            'id' => $rejection->id,
            'revision_id' => $historical->id,
            'version_number' => 1,
            'decision' => 'rejected',
            'reviewed_at' => '2026-11-22T10:00:00.000000Z',
            'moderator' => ['id' => $moderator->id, 'name' => 'Elena', 'last_name' => 'Vega'],
            'reason' => 'Falta indicar la potencia.',
            'observation' => 'Documentar también la velocidad.',
        ],
    ];

    $action = app(GetAdminExperienceModerationHistory::class);

    expect($action->execute($administrator, $experience->id))->toBe([
        'experience' => ['id' => $experience->id, 'status' => 'approved'],
        'latest_revision' => [
            'id' => $approved->id,
            'version_number' => 2,
            'submitted_at' => '2026-11-24T12:00:00.000000Z',
        ],
        'decisions' => $decisions,
    ]);

    $pending = app(ResubmitApprovedExperience::class)->execute($owner, $approved, ['title' => 'Grabado actualizado']);

    expect($action->execute($administrator, $experience->id))->toBe([
        'experience' => ['id' => $experience->id, 'status' => 'pending'],
        'latest_revision' => ['id' => $pending->id, 'version_number' => 3, 'submitted_at' => null],
        'decisions' => $decisions,
    ]);
});

test('history uses descending decision time then descending moderation id', function () {
    $administrator = User::factory()->create()->assignRole('administrador');
    $experience = User::factory()->create()->experiences()->create(['status' => 'approved']);
    $firstTie = createModerationHistoryDecision(createModerationHistoryRevision($experience, 3), $administrator);
    $secondTie = createModerationHistoryDecision(createModerationHistoryRevision($experience, 2), $administrator);
    $oldest = createModerationHistoryDecision(
        createModerationHistoryRevision($experience, 1),
        $administrator,
        reviewedAt: '2026-11-24 14:00:00',
    );

    $history = app(GetAdminExperienceModerationHistory::class)->execute($administrator, $experience->id);

    expect($history['latest_revision']['version_number'])->toBe(3)
        ->and(array_column($history['decisions'], 'id'))->toBe([$secondTie->id, $firstTie->id, $oldest->id]);
});

test('historical attribution retains the account id and reads the current name after access is revoked', function () {
    $administrator = User::factory()->create()->assignRole('administrador');
    $moderator = User::factory()->create()->assignRole('administrador');
    $owner = User::factory()->create()->assignRole('usuario');
    $experience = $owner->experiences()->create(['status' => 'approved']);
    $revision = createModerationHistoryRevision($experience, 1, '2026-11-24 12:00:00');
    $moderation = createModerationHistoryDecision($revision, $moderator);
    $action = app(GetAdminExperienceModerationHistory::class);
    $original = $action->execute($administrator, $experience->id);
    expect($original['decisions'])->toHaveCount(1);

    $moderator->forceFill(['name' => 'Ana', 'last_name' => 'Paz', 'email_verified_at' => null])->save();
    $moderator->removeRole('administrador');

    expect($moderator->can('experiences.moderate'))->toBeFalse()
        ->and(fn () => $action->execute($moderator, $experience->id))->toThrow(AuthorizationException::class);

    $original['decisions'][0]['moderator'] = ['id' => $moderation->moderator_id, 'name' => 'Ana', 'last_name' => 'Paz'];

    expect($action->execute($administrator, $experience->id))->toBe($original);

    $this->actingAs($owner)
        ->getJson(route('experiences.show', $experience->id))
        ->assertOk()
        ->assertJsonMissingPath('revision.moderations')
        ->assertJsonMissingPath('revision.moderator')
        ->assertJsonMissingPath('decisions');
});

test('history query count is constant across revisions, decisions and distinct moderators', function () {
    $administrator = User::factory()->create()->assignRole('administrador');
    $owner = User::factory()->create();
    $single = $owner->experiences()->create(['status' => 'approved']);
    $multiple = $owner->experiences()->create(['status' => 'approved']);

    createModerationHistoryDecision(createModerationHistoryRevision($single, 1), $administrator);

    for ($version = 1; $version <= 5; $version++) {
        createModerationHistoryDecision(
            createModerationHistoryRevision($multiple, $version),
            User::factory()->create()->assignRole('administrador'),
        );
    }

    $action = app(GetAdminExperienceModerationHistory::class);
    Gate::forUser($administrator)->authorize('viewAdminList', Experience::class);

    DB::enableQueryLog();

    try {
        expect($action->execute($administrator, $single->id)['decisions'])->toHaveCount(1);
        $singleQueryCount = count(DB::getQueryLog());
        DB::flushQueryLog();

        expect($action->execute($administrator, $multiple->id)['decisions'])->toHaveCount(5);
        $multipleQueryCount = count(DB::getQueryLog());
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    expect($singleQueryCount)->toBe(5)
        ->and($multipleQueryCount)->toBe($singleQueryCount);
});
