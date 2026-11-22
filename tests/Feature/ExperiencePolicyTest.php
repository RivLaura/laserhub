
<?php

use App\Models\Experience;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function createExperienceForPolicy(
    User $owner,
    string $status = Experience::STATUS_PENDING
): Experience {
    return Experience::create([
        'user_id' => $owner->id,
        'status' => $status,
    ]);
}

test('only verified users with permission can create experiences', function () {
    $verified = User::factory()->create();
    $verified->assignRole('usuario');

    $unverified = User::factory()->unverified()->create();
    $unverified->assignRole('usuario');

    $withoutRole = User::factory()->create();

    expect(Gate::forUser($verified)
        ->allows('create', Experience::class))->toBeTrue()
        ->and(Gate::forUser($unverified)
            ->allows('create', Experience::class))->toBeFalse()
        ->and(Gate::forUser($withoutRole)
            ->allows('create', Experience::class))->toBeFalse();
});

test('only a verified owner can update their experience', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $other = User::factory()->create();
    $other->assignRole('usuario');

    $unverified = User::factory()->unverified()->create();
    $unverified->assignRole('usuario');

    $experience = createExperienceForPolicy($owner);

    expect(Gate::forUser($owner)
        ->allows('update', $experience))->toBeTrue()
        ->and(Gate::forUser($other)
            ->allows('update', $experience))->toBeFalse()
        ->and(Gate::forUser($unverified)
            ->allows('update', $experience))->toBeFalse();
});

test('an administrator cannot update another authors experience', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $experience = createExperienceForPolicy($owner);

    expect(Gate::forUser($administrator)
        ->allows('update', $experience))->toBeFalse()
        ->and(Gate::forUser($administrator)
            ->allows('moderate', $experience))->toBeTrue();
});

test('registered users can view approved experiences', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $unverified = User::factory()->unverified()->create();
    $unverified->assignRole('usuario');

    $approved = createExperienceForPolicy(
        $owner,
        Experience::STATUS_APPROVED
    );

    $pending = createExperienceForPolicy(
        $owner,
        Experience::STATUS_PENDING
    );

    expect(Gate::forUser($unverified)
        ->allows('view', $approved))->toBeTrue()
        ->and(Gate::forUser($unverified)
            ->allows('view', $pending))->toBeFalse()
        ->and(Gate::forUser($owner)
            ->allows('view', $pending))->toBeTrue();
});

test('only the verified owner can delete an experience', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $other = User::factory()->create();
    $other->assignRole('usuario');

    $experience = createExperienceForPolicy($owner);

    expect(Gate::forUser($owner)
        ->allows('delete', $experience))->toBeTrue()
        ->and(Gate::forUser($other)
            ->allows('delete', $experience))->toBeFalse();

    $experience->delete();

    expect(Gate::forUser($owner)
        ->allows('delete', $experience))->toBeFalse();
});

test('only administrators can moderate experiences', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $experience = createExperienceForPolicy($owner);

    expect(Gate::forUser($owner)
        ->allows('moderate', $experience))->toBeFalse()
        ->and(Gate::forUser($administrator)
            ->allows('moderate', $experience))->toBeTrue();
});

test('correction and resubmission require ownership and matching status', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $other = User::factory()->create();
    $other->assignRole('usuario');

    $rejected = createExperienceForPolicy(
        $owner,
        Experience::STATUS_REJECTED
    );

    $approved = createExperienceForPolicy(
        $owner,
        Experience::STATUS_APPROVED
    );

    expect(Gate::forUser($owner)
        ->allows('correctRejected', $rejected))->toBeTrue()
        ->and(Gate::forUser($owner)
            ->allows('resubmitRejected', $rejected))->toBeTrue()
        ->and(Gate::forUser($owner)
            ->allows('resubmitApproved', $approved))->toBeTrue()
        ->and(Gate::forUser($owner)
            ->allows('update', $approved))->toBeFalse()
        ->and(Gate::forUser($other)
            ->allows('correctRejected', $rejected))->toBeFalse()
        ->and(Gate::forUser($other)
            ->allows('resubmitApproved', $approved))->toBeFalse();
});


test('unverified administrator cannot view pending experiences', function () {
    $author = User::factory()->create();

    $experience = Experience::create([
        'user_id' => $author->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $administrator = User::factory()->unverified()->create();
    $administrator->assignRole('administrador');

    expect($administrator->can('view', $experience))->toBeFalse();
});
