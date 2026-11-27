<?php

use App\Actions\Experiences\ResolveEditableExperienceRevision;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->owner = User::factory()->create();
    $this->owner->assignRole('usuario');
    $this->experience = $this->owner->experiences()->create([
        'status' => Experience::STATUS_PENDING,
    ]);
    $this->resolver = app(ResolveEditableExperienceRevision::class);
});

function createEditableResolverRevision(
    Experience $experience,
    int $version = 1
): ExperienceRevision {
    $material = Material::firstOrCreate(['name' => 'MDF para resolver'], ['active' => true]);
    $workType = WorkType::firstOrCreate(['name' => 'Grabado para resolver'], ['active' => true]);

    return $experience->revisions()->create([
        'version_number' => $version,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Revisión de prueba',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);
}

function moderateEditableResolverRevision(ExperienceRevision $revision): void
{
    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $revision->moderations()->create([
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Se requiere corrección.',
        'reviewed_at' => now(),
    ]);
}

test('resolves the current pending revision by version or explicit identifier', function (bool $explicit) {
    $current = createEditableResolverRevision($this->experience, 2);
    $current->forceFill(['created_at' => now()->subDay()])->save();
    $historical = createEditableResolverRevision($this->experience);

    expect($historical->id)->toBeGreaterThan($current->id)
        ->and($historical->created_at->gt($current->created_at))->toBeTrue();

    $resolved = $this->resolver->execute(
        $this->owner,
        $this->experience->id,
        $explicit ? $current->id : null
    );

    expect($resolved->id)->toBe($current->id)
        ->and($resolved->version_number)->toBe(2);
})->with(['implicit' => [false], 'explicit' => [true]]);

test('resolves the current correction of a rejected experience', function () {
    $this->experience->update(['status' => Experience::STATUS_REJECTED]);
    $rejected = createEditableResolverRevision($this->experience);
    $rejected->update(['submitted_at' => now()]);
    moderateEditableResolverRevision($rejected);
    $correction = createEditableResolverRevision($this->experience, 2);

    $resolved = $this->resolver->execute($this->owner, $this->experience->id);

    expect($resolved->id)->toBe($correction->id)
        ->and($resolved->version_number)->toBe(2);
});

test('resolves an editable revision owned by an administrator', function () {
    $this->owner->syncRoles(['administrador']);
    $revision = createEditableResolverRevision($this->experience);

    $resolved = $this->resolver->execute($this->owner, $this->experience->id);

    expect($resolved->id)->toBe($revision->id)
        ->and($resolved->version_number)->toBe(1);
});

test('fails to resolve missing or inaccessible experiences', function (string $scenario) {
    $experienceId = $this->experience->id;
    $user = $this->owner;

    if ($scenario === 'missing') {
        $experienceId++;
    }

    if ($scenario === 'deleted') {
        createEditableResolverRevision($this->experience);
        $this->experience->delete();
    }

    if (in_array($scenario, ['other author', 'administrator'], true)) {
        createEditableResolverRevision($this->experience);
        $user = User::factory()->create();
        $user->assignRole($scenario === 'administrator' ? 'administrador' : 'usuario');
    }

    expect(fn () => $this->resolver->execute($user, $experienceId))
        ->toThrow(ModelNotFoundException::class);
})->with(['missing', 'deleted', 'other author', 'administrator', 'without revisions']);

test('fails to resolve explicit revisions outside the requested experience', function (string $scenario) {
    $current = createEditableResolverRevision($this->experience);
    $revisionId = $current->id + 1;

    if ($scenario !== 'missing') {
        $owner = $scenario === 'same author' ? $this->owner : User::factory()->create();
        $otherExperience = $owner->experiences()->create(['status' => Experience::STATUS_PENDING]);
        $revisionId = createEditableResolverRevision($otherExperience)->id;
    }

    expect(fn () => $this->resolver->execute($this->owner, $this->experience->id, $revisionId))
        ->toThrow(ModelNotFoundException::class);
})->with(['missing', 'same author', 'other author']);

test('denies the current revision when it has been moderated without submission', function () {
    $revision = createEditableResolverRevision($this->experience);
    moderateEditableResolverRevision($revision);

    expect(fn () => $this->resolver->execute($this->owner, $this->experience->id))
        ->toThrow(AuthorizationException::class);
});

test('denies the current revision to an unverified owner', function () {
    $this->owner->forceFill(['email_verified_at' => null])->save();
    $revision = createEditableResolverRevision($this->experience);

    expect(fn () => $this->resolver->execute($this->owner, $this->experience->id, $revision->id))
        ->toThrow(AuthorizationException::class);
});

test('looks up explicit revisions before checking the owners permission', function () {
    $this->owner->syncRoles([]);
    $revision = createEditableResolverRevision($this->experience);

    expect(fn () => $this->resolver->execute($this->owner, $this->experience->id, $revision->id + 1))
        ->toThrow(ModelNotFoundException::class)
        ->and(fn () => $this->resolver->execute($this->owner, $this->experience->id, $revision->id))
        ->toThrow(AuthorizationException::class);
});

test('denies implicit and explicit resolution when the current revision was submitted', function () {
    $historical = createEditableResolverRevision($this->experience);
    $current = createEditableResolverRevision($this->experience, 2);
    $current->update(['submitted_at' => now()]);

    expect(fn () => $this->resolver->execute($this->owner, $this->experience->id))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => $this->resolver->execute($this->owner, $this->experience->id, $current->id))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => $this->resolver->execute($this->owner, $this->experience->id, $historical->id))
        ->toThrow(AuthorizationException::class);
});

test('reevaluates explicit resolution after a persisted change', function (string $change, string $exception) {
    $revision = createEditableResolverRevision($this->experience);

    expect($this->resolver->execute($this->owner, $this->experience->id, $revision->id)->id)
        ->toBe($revision->id);

    match ($change) {
        'new version' => createEditableResolverRevision($this->experience, 2),
        'approval' => $this->experience->update(['status' => Experience::STATUS_APPROVED]),
        'submission' => $this->experience->revisions()->whereKey($revision->id)->update(['submitted_at' => now()]),
        'deletion' => $this->experience->delete(),
    };

    expect(fn () => $this->resolver->execute($this->owner, $this->experience->id, $revision->id))
        ->toThrow($exception);
})->with([
    'new version' => ['new version', AuthorizationException::class],
    'approval' => ['approval', AuthorizationException::class],
    'submission' => ['submission', AuthorizationException::class],
    'deletion' => ['deletion', ModelNotFoundException::class],
]);

test('successful and denied resolutions leave domain records unchanged', function () {
    $historical = createEditableResolverRevision($this->experience);
    moderateEditableResolverRevision($historical);
    $current = createEditableResolverRevision($this->experience, 2);
    $current->technicalParameters()->create([
        'name' => 'Potencia',
        'value' => '60',
        'value_type' => 'number',
        'display_order' => 1,
    ]);

    $snapshot = fn (): array => array_map(
        fn (string $table): array => DB::table($table)->orderBy('id')->get()->all(),
        ['experiences', 'experience_revisions', 'technical_parameters', 'moderations']
    );
    $before = $snapshot();

    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        expect($this->resolver->execute($this->owner, $this->experience->id)->id)->toBe($current->id);
        expect(fn () => $this->resolver->execute($this->owner, $this->experience->id, $historical->id))
            ->toThrow(AuthorizationException::class);
        $queries = DB::getQueryLog();
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    expect($snapshot())->toEqual($before);
    expect($queries)->not->toBeEmpty();

    foreach ($queries as $query) {
        expect(strtolower(ltrim($query['query'])))->toStartWith('select ');
    }
});
