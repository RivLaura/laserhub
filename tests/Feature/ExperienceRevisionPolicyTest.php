
<?php

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function createRevisionForPolicyTest(
    User $owner,
    string $status = Experience::STATUS_PENDING
): ExperienceRevision {
    $material = Material::firstOrCreate(
        ['name' => 'MDF para policy'],
        ['active' => true]
    );

    $workType = WorkType::firstOrCreate(
        ['name' => 'Grabado para policy'],
        ['active' => true]
    );

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => $status,
    ]);

    return $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Experiencia de prueba',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);
}

test('verified owner can update current pending revision', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $revision = createRevisionForPolicyTest($owner);

    expect(Gate::forUser($owner)
        ->allows('update', $revision))->toBeTrue();
});

test('owner cannot authorize a reloaded revision of a soft deleted experience', function (string $ability) {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $revision = createRevisionForPolicyTest($owner);
    $revision->experience()->firstOrFail()->delete();
    $reloadedRevision = ExperienceRevision::query()->findOrFail($revision->id);

    expect($reloadedRevision->experience)->toBeNull();
    expect(Gate::forUser($owner)->allows($ability, $reloadedRevision))->toBeFalse();
})->with(['view', 'update']);

test('other users cannot modify an experience revision', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $other = User::factory()->create();
    $other->assignRole('usuario');

    $revision = createRevisionForPolicyTest($owner);

    expect(Gate::forUser($other)
        ->allows('update', $revision))->toBeFalse()
        ->and(Gate::forUser($other)
            ->allows('view', $revision))->toBeFalse();
});

test('unverified owners and users without roles cannot edit', function () {
    $unverified = User::factory()->unverified()->create();
    $unverified->assignRole('usuario');

    $withoutRole = User::factory()->create();

    $firstRevision = createRevisionForPolicyTest($unverified);
    $secondRevision = createRevisionForPolicyTest($withoutRole);

    expect(Gate::forUser($unverified)
        ->allows('update', $firstRevision))->toBeFalse()
        ->and(Gate::forUser($withoutRole)
            ->allows('update', $secondRevision))->toBeFalse();
});

test('administrators can review but cannot edit other authors revisions', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $revision = createRevisionForPolicyTest($owner);

    expect(Gate::forUser($administrator)
        ->allows('view', $revision))->toBeTrue()
        ->and(Gate::forUser($administrator)
            ->allows('update', $revision))->toBeFalse();
});

test('historical revisions cannot be modified', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $firstRevision = createRevisionForPolicyTest($owner);

    $secondRevision = $firstRevision->replicate();
    $secondRevision->version_number = 2;
    $secondRevision->save();

    expect(Gate::forUser($owner)
        ->allows('update', $firstRevision))->toBeFalse()
        ->and(Gate::forUser($owner)
            ->allows('update', $secondRevision))->toBeTrue();
});

test('moderated revision is immutable but new correction is editable', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $rejectedRevision = createRevisionForPolicyTest(
        $owner,
        Experience::STATUS_REJECTED
    );

    $rejectedRevision->moderations()->create([
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Se requiere corrección.',
        'reviewed_at' => now(),
    ]);

    expect(Gate::forUser($owner)
        ->allows('update', $rejectedRevision))->toBeFalse();

    $correction = $rejectedRevision->replicate();
    $correction->version_number = 2;
    $correction->save();

    expect(Gate::forUser($owner)
        ->allows('update', $rejectedRevision))->toBeFalse()
        ->and(Gate::forUser($owner)
            ->allows('update', $correction))->toBeTrue();
});

test('only current approved revision is visible to other registered users', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $reader = User::factory()->unverified()->create();
    $reader->assignRole('usuario');

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $revision = createRevisionForPolicyTest(
        $owner,
        Experience::STATUS_APPROVED
    );

    $revision->moderations()->create([
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);

    expect(Gate::forUser($reader)
        ->allows('view', $revision))->toBeTrue()
        ->and(Gate::forUser($owner)
            ->allows('update', $revision))->toBeFalse();

    $revision->experience->delete();

    expect(Gate::forUser($reader)
        ->allows('view', $revision))->toBeFalse();
});

test('unverified administrator cannot view pending revisions', function () {
    $author = User::factory()->create();

    $material = Material::create([
        'name' => 'Material de autorización',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Trabajo de autorización',
        'active' => true,
    ]);

    $experience = Experience::create([
        'user_id' => $author->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Revisión pendiente',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);

    $administrator = User::factory()->unverified()->create();
    $administrator->assignRole('administrador');

    expect($administrator->can('view', $revision))->toBeFalse();
});

test('submitted revision cannot be modified while awaiting moderation', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $revision = createRevisionForPolicyTest($owner);

    // Antes del envío, la revisión es editable.
    expect(Gate::forUser($owner)
        ->allows('update', $revision))->toBeTrue();

    // Simulamos que fue presentada a moderación.
    $revision->submitted_at = now();
    $revision->save();

    // Después del envío, ya no puede modificarse.
    expect(Gate::forUser($owner)
        ->allows('update', $revision->fresh()))->toBeFalse();
});
