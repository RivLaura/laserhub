
<?php

use App\Actions\Experiences\ListOwnExperiences;
use App\Models\Experience;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function createOwnExperienceListFixture(
    User $owner,
    string $status,
    string $title
): array {
    $material = Material::firstOrCreate(
        ['name' => 'MDF listado'],
        ['active' => true]
    );

    $workType = WorkType::firstOrCreate(
        ['name' => 'Grabado listado'],
        ['active' => true]
    );

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => $status,
    ]);

    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => $title,
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);

    return [$experience, $revision];
}

test('lists only experiences belonging to the owner', function (string $role) {
    $owner = User::factory()->create();
    $owner->assignRole($role);

    $other = User::factory()->create();
    $other->assignRole('usuario');

    [$pending] = createOwnExperienceListFixture(
        $owner,
        Experience::STATUS_PENDING,
        'Experiencia pendiente'
    );

    [$approved] = createOwnExperienceListFixture(
        $owner,
        Experience::STATUS_APPROVED,
        'Experiencia aprobada'
    );

    [$rejected] = createOwnExperienceListFixture(
        $owner,
        Experience::STATUS_REJECTED,
        'Experiencia rechazada'
    );

    createOwnExperienceListFixture(
        $other,
        Experience::STATUS_PENDING,
        'Experiencia ajena'
    );

    [$deleted] = createOwnExperienceListFixture(
        $owner,
        Experience::STATUS_PENDING,
        'Experiencia eliminada'
    );

    $deleted->delete();

    $result = app(ListOwnExperiences::class)->execute($owner);

    $ids = collect($result->items())->pluck('id')->all();

    expect($result->total())->toBe(3)
        ->and($ids)->toEqualCanonicalizing([
            $pending->id,
            $approved->id,
            $rejected->id,
        ]);
})->with(['usuario', 'administrador']);

test('returns the current revision and editing permissions', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    [$pending, $firstRevision] = createOwnExperienceListFixture(
        $owner,
        Experience::STATUS_PENDING,
        'Versión anterior'
    );

    $currentRevision = $firstRevision->replicate();
    $currentRevision->version_number = 2;
    $currentRevision->title = 'Versión actual';
    $currentRevision->save();

    [$approved] = createOwnExperienceListFixture(
        $owner,
        Experience::STATUS_APPROVED,
        'Experiencia aprobada'
    );

    [$submitted, $submittedRevision] = createOwnExperienceListFixture(
        $owner,
        Experience::STATUS_PENDING,
        'Experiencia enviada'
    );

    $submittedRevision->update([
        'submitted_at' => now(),
    ]);

    $result = app(ListOwnExperiences::class)->execute($owner);

    $items = collect($result->items());

    $pendingItem = $items->firstWhere('id', $pending->id);
    $approvedItem = $items->firstWhere('id', $approved->id);
    $submittedItem = $items->firstWhere('id', $submitted->id);

    expect($pendingItem['latest_revision']['id'])
        ->toBe($currentRevision->id)
        ->and($pendingItem['latest_revision']['version_number'])
        ->toBe(2)
        ->and($pendingItem['latest_revision']['title'])
        ->toBe('Versión actual')
        ->and($pendingItem['can_edit'])->toBeTrue()
        ->and($pendingItem['can_start_new_revision'])->toBeFalse()
        ->and($approvedItem['can_edit'])->toBeFalse()
        ->and($approvedItem['can_start_new_revision'])->toBeTrue()
        ->and($submittedItem['can_edit'])->toBeFalse();
});

test('filters by status and searches the current revision title', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    [$first, $historical] = createOwnExperienceListFixture(
        $owner,
        Experience::STATUS_PENDING,
        'Título antiguo'
    );

    $current = $historical->replicate();
    $current->version_number = 2;
    $current->title = 'Grabado láser actual';
    $current->save();

    createOwnExperienceListFixture(
        $owner,
        Experience::STATUS_APPROVED,
        'Grabado láser aprobado'
    );

    $action = app(ListOwnExperiences::class);

    $result = $action->execute($owner, [
        'status' => Experience::STATUS_PENDING,
        'search' => 'Grabado',
    ]);

    expect($result->total())->toBe(1)
        ->and($result->items()[0]['id'])->toBe($first->id);

    $historicalSearch = $action->execute($owner, [
        'search' => 'antiguo',
    ]);

    expect($historicalSearch->total())->toBe(0);
});

test('paginates and orders results consistently', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    [$first] = createOwnExperienceListFixture(
        $owner,
        Experience::STATUS_PENDING,
        'Primera'
    );

    [$second] = createOwnExperienceListFixture(
        $owner,
        Experience::STATUS_PENDING,
        'Segunda'
    );

    [$third] = createOwnExperienceListFixture(
        $owner,
        Experience::STATUS_PENDING,
        'Tercera'
    );

    $result = app(ListOwnExperiences::class)->execute($owner, [
        'sort_by' => 'id',
        'sort_direction' => 'desc',
        'per_page' => 2,
    ]);

    expect($result->total())->toBe(3)
        ->and($result->perPage())->toBe(2)
        ->and(collect($result->items())->pluck('id')->all())
        ->toBe([$third->id, $second->id])
        ->and($result->lastPage())->toBe(2);
});

test('rejects unauthorized users and invalid filters', function () {
    $verified = User::factory()->create();
    $verified->assignRole('usuario');

    $unverified = User::factory()->unverified()->create();
    $unverified->assignRole('usuario');

    $withoutPermissions = User::factory()->create();
    $unverifiedWithoutPermissions = User::factory()->unverified()->create();

    $administratorRole = Role::findByName('administrador', 'web');
    $administratorRole->revokePermissionTo('experiences.update-own');
    $administratorWithoutPermission = User::factory()->create();
    $administratorWithoutPermission->assignRole($administratorRole);

    $action = app(ListOwnExperiences::class);
    $forbidden = new AuthorizationException(__('experiences.own_list_forbidden'));

    expect(
        fn () => $action->execute($unverified)
    )->toThrow($forbidden);

    expect(
        fn () => $action->execute($withoutPermissions)
    )->toThrow($forbidden);

    expect(
        fn () => $action->execute($unverifiedWithoutPermissions)
    )->toThrow($forbidden);

    expect(
        fn () => $action->execute($administratorWithoutPermission, ['status' => 'invalid'])
    )->toThrow($forbidden);

    expect(
        fn () => $action->execute($verified, [
            'status' => 'invalid',
        ])
    )->toThrow(ValidationException::class);

    expect(
        fn () => $action->execute($verified, [
            'sort_by' => 'user_id',
        ])
    )->toThrow(ValidationException::class);

    expect(
        fn () => $action->execute($verified, [
            'per_page' => 1000,
        ])
    )->toThrow(ValidationException::class);
});
