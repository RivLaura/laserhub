<?php

use App\Actions\Moderations\GetModerationRevisionDetail;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\LaserTechnology;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function createModerationDetailRevision(): ExperienceRevision
{
    $experience = User::factory()->create()->experiences()->create([
        'status' => Experience::STATUS_PENDING,
    ]);

    return $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => Material::create(['name' => 'MDF'])->id,
        'work_type_id' => WorkType::create(['name' => 'Grabado'])->id,
        'title' => 'Grabado en MDF',
        'description' => 'Descripción',
        'result' => 'Resultado',
        'submitted_at' => now(),
    ]);
}

test('detail action denies unauthorized users before resolving missing identifiers', function (
    string $role,
    bool $verified,
    ?string $missingPermission,
    bool $grantPermissions,
) {
    $user = ($verified ? User::factory() : User::factory()->unverified())
        ->create()
        ->assignRole($role);

    if ($missingPermission !== null) {
        Role::findByName($role)->revokePermissionTo($missingPermission);
    }

    if ($grantPermissions) {
        $user->givePermissionTo(['admin.access', 'experiences.moderate']);
    }

    expect($user->can('admin.access'))->toBe($missingPermission !== 'admin.access' && ($role === 'administrador' || $grantPermissions))
        ->and($user->can('experiences.moderate'))->toBe($missingPermission !== 'experiences.moderate' && ($role === 'administrador' || $grantPermissions));

    expect(fn () => app(GetModerationRevisionDetail::class)->execute($user, 999, 999))
        ->toThrow(AuthorizationException::class);
})->with([
    'regular user' => ['usuario', true, null, false],
    'unverified administrator' => ['administrador', false, null, false],
    'administrator without admin access' => ['administrador', true, 'admin.access', false],
    'administrator without moderation permission' => ['administrador', true, 'experiences.moderate', false],
    'effective permissions without administrator role' => ['usuario', true, null, true],
]);

test('detail action reports the model missing from an authorized lookup', function (string $missingModel) {
    $moderator = User::factory()->create()->assignRole('administrador');
    $revision = createModerationDetailRevision();
    $experienceId = $missingModel === Experience::class ? 999 : $revision->experience_id;

    expect(fn () => app(GetModerationRevisionDetail::class)->execute($moderator, $experienceId, 999))
        ->toThrow(fn (ModelNotFoundException $exception) => expect($exception->getModel())->toBe($missingModel));
})->with([Experience::class, ExperienceRevision::class]);

test('detail action returns all photos if at least one has valid metadata without a physical file', function () {
    Storage::fake('experience_photos');
    config(['photos.max_size_kb' => 1]);

    $moderator = User::factory()->create()->assignRole('administrador');
    $revision = createModerationDetailRevision();
    $technology = LaserTechnology::create(['name' => 'Diodo']);
    $revision->update(['laser_technology_id' => $technology->id]);

    $photoIds = [];
    foreach ([1024, 1025, 0] as $index => $size) {
        $photo = $revision->photos()->create([
            'path' => "missing/{$index}.jpg",
            'file_name' => "{$index}.jpg",
            'mime_type' => 'image/jpeg',
            'file_size' => $size,
        ]);
        $photoIds[] = $photo->id;
    }

    $action = app(GetModerationRevisionDetail::class);
    $detail = $action->execute($moderator, $revision->experience_id, $revision->id)['revision'];

    expect(array_column($detail['photos'], 'id'))->toBe($photoIds)
        ->and(array_column($detail['photos'], 'file_size'))->toBe([1024, 1025, 0])
        ->and($detail['laser_technology'])->toBe(['id' => $technology->id, 'name' => 'Diodo'])
        ->and($detail['machine'])->toBeNull()
        ->and($detail['software'])->toBeNull()
        ->and($detail['technical_parameters'])->toBe([])
        ->and($detail['hatch_configurations'])->toBe([]);

    $revision->photos()->whereKey($photoIds[0])->update(['file_size' => 0]);

    expect(fn () => $action->execute($moderator, $revision->experience_id, $revision->id))
        ->toThrow(ModelNotFoundException::class);
});

test('detail action query count stays constant as nested collections grow', function () {
    $moderator = User::factory()->create()->assignRole('administrador');
    $revision = createModerationDetailRevision();
    $action = app(GetModerationRevisionDetail::class);

    $addRelatedRows = function (int $index) use ($revision): void {
        $revision->photos()->create([
            'path' => "photos/{$index}.jpg",
            'file_name' => "{$index}.jpg",
            'mime_type' => 'image/jpeg',
            'file_size' => 100,
        ]);
        $parameter = ['name' => 'Potencia', 'value' => '60', 'value_type' => 'number'];
        $revision->technicalParameters()->create($parameter);
        $hatch = $revision->hatchConfigurations()->create(['name' => "Hatch {$index}"]);
        $hatch->hatchParameters()->create($parameter);
    };

    $read = function () use ($action, $moderator, $revision): array {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $detail = $action->execute($moderator, $revision->experience_id, $revision->id);

            return [count(DB::getQueryLog()), $detail['revision']];
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    };

    // Warm up role and permission resolution before measuring the detail queries.
    expect($moderator->can('experiences.moderate'))->toBeTrue();

    $addRelatedRows(1);
    [$initialCount] = $read();

    foreach (range(2, 4) as $index) {
        $addRelatedRows($index);
    }

    [$expandedCount, $detail] = $read();

    expect($expandedCount)->toBe($initialCount)
        ->and($detail['photos'])->toHaveCount(4)
        ->and($detail['technical_parameters'])->toHaveCount(4)
        ->and($detail['hatch_configurations'])->toHaveCount(4)
        ->and($detail['hatch_configurations'][3]['parameters'])->toHaveCount(1);
});
