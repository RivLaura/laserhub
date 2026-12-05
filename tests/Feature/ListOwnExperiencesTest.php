
<?php

use App\Actions\Experiences\CreateRejectedExperienceCorrection;
use App\Actions\Experiences\ListOwnExperiences;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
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

    [, $foreignRevision] = createOwnExperienceListFixture(
        $other,
        Experience::STATUS_REJECTED,
        'Experiencia ajena'
    );

    [$deleted, $deletedRevision] = createOwnExperienceListFixture(
        $owner,
        Experience::STATUS_REJECTED,
        'Experiencia eliminada'
    );

    $moderator = User::factory()->create();
    recordOwnExperienceListRejection($foreignRevision, $moderator);
    recordOwnExperienceListRejection($deletedRevision, $moderator);
    $deleted->delete();

    $result = app(ListOwnExperiences::class)->execute($owner);

    $ids = collect($result->items())->pluck('id')->all();

    expect($result->total())->toBe(3)
        ->and($ids)->toEqualCanonicalizing([
            $pending->id,
            $approved->id,
            $rejected->id,
        ])
        ->and(collect($result->items())->pluck('can_create_correction')->all())
        ->toBe([false, false, false])
        ->and(collect($result->items())->pluck('latest_rejection')->all())
        ->toBe([null, null, null]);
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
        ->and($pendingItem['can_create_correction'])->toBeFalse()
        ->and($pendingItem['latest_rejection'])->toBeNull()
        ->and($approvedItem['can_edit'])->toBeFalse()
        ->and($approvedItem['can_start_new_revision'])->toBeTrue()
        ->and($submittedItem['can_edit'])->toBeFalse();
});

function recordOwnExperienceListRejection(ExperienceRevision $revision, User $moderator, array $attributes = []): void
{
    $revision->update(['submitted_at' => now()]);
    $revision->moderations()->create(array_replace([
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Revisar el resultado',
        'reviewed_at' => now(),
    ], $attributes));
}

test('keeps the latest actual rejection tied to its revision through corrections and later moderation', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $moderator = User::factory()->create();
    [$experience, $original] = createOwnExperienceListFixture($owner, Experience::STATUS_REJECTED, 'Primera revisión');
    $firstReviewedAt = now()->startOfSecond();
    recordOwnExperienceListRejection($original, $moderator, ['reviewed_at' => $firstReviewedAt]);

    $action = app(ListOwnExperiences::class);
    $firstRejection = [
        'revision_id' => $original->id,
        'version_number' => 1,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Revisar el resultado',
        'observation' => null,
    ];

    $item = $action->execute($owner)->items()[0];
    expect($item['can_create_correction'])->toBeTrue()
        ->and($item['can_edit'])->toBeFalse()
        ->and($item['latest_rejection'])->toMatchArray($firstRejection)
        ->and($item['latest_rejection']['reviewed_at']->toISOString())->toBe($firstReviewedAt->toISOString());

    $correction = app(CreateRejectedExperienceCorrection::class)->execute($owner, $original);
    $item = $action->execute($owner)->items()[0];
    expect($item['status'])->toBe(Experience::STATUS_REJECTED)
        ->and($item['latest_revision']['id'])->toBe($correction->id)
        ->and($item['can_edit'])->toBeTrue()
        ->and($item['can_create_correction'])->toBeFalse()
        ->and($item['latest_rejection'])->toMatchArray($firstRejection);

    $correction->update(['submitted_at' => now()]);
    $experience->update(['status' => Experience::STATUS_PENDING]);
    $item = $action->execute($owner)->items()[0];
    expect($item['status'])->toBe(Experience::STATUS_PENDING)
        ->and($item['can_edit'])->toBeFalse()
        ->and($item['can_create_correction'])->toBeFalse()
        ->and($item['latest_rejection'])->toMatchArray($firstRejection);

    $correction->moderations()->create([
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);
    $experience->update(['status' => Experience::STATUS_APPROVED]);
    $item = $action->execute($owner)->items()[0];
    expect($item['can_start_new_revision'])->toBeTrue()
        ->and($item['can_create_correction'])->toBeFalse()
        ->and($item['latest_rejection'])->toMatchArray($firstRejection);

    $newRevision = $correction->replicate();
    $newRevision->version_number = 3;
    $newRevision->save();
    recordOwnExperienceListRejection($newRevision, $moderator, [
        'reason' => null,
        'observation' => 'Ajustar parámetros',
        'reviewed_at' => $firstReviewedAt->copy()->subDay(),
    ]);
    $experience->update(['status' => Experience::STATUS_REJECTED]);
    $item = $action->execute($owner)->items()[0];
    expect($item['can_create_correction'])->toBeTrue()
        ->and($item['latest_rejection'])->toMatchArray([
            'revision_id' => $newRevision->id,
            'version_number' => 3,
            'decision' => Experience::STATUS_REJECTED,
            'reason' => null,
            'observation' => 'Ajustar parámetros',
        ]);
});

test('loads rejection summaries in batches for the current page', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $moderator = User::factory()->create();

    for ($index = 0; $index < 4; $index++) {
        [, $revision] = createOwnExperienceListFixture($owner, Experience::STATUS_REJECTED, "Rechazo {$index}");
        recordOwnExperienceListRejection($revision, $moderator);
    }

    $action = app(ListOwnExperiences::class);
    $rejectionQueries = function (int $pageSize) use ($owner, $action): int {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $page = $action->execute($owner, ['per_page' => $pageSize]);
            expect(collect($page->items())->pluck('latest_rejection')->filter())->toHaveCount($pageSize);

            return collect(DB::getQueryLog())
                ->filter(fn (array $query): bool => str_contains($query['query'], 'moderations'))
                ->count();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    };

    $singleRowQueries = $rejectionQueries(1);
    expect($singleRowQueries)->toBeGreaterThan(0)
        ->and($rejectionQueries(4))->toBe($singleRowQueries);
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
