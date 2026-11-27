<?php

use App\Actions\Categories\AddCategoryAssociations;
use App\Actions\Categories\CreateCategory;
use App\Actions\Categories\GetAdminCategoryDetail;
use App\Actions\Categories\ListAdminCategories;
use App\Actions\Categories\ListCategoryAssociationOptions;
use App\Actions\Categories\UpdateCategory;
use App\Actions\Categories\UpdateCategoryStatus;
use App\Actions\Moderations\ApproveExperienceRevision;
use App\Actions\Moderations\CreateModerationRecord;
use App\Actions\Moderations\ListPendingModerationRevisions;
use App\Actions\Moderations\RejectExperienceRevision;
use App\Models\Category;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('experience_photos');
});

function createAdministrativeTestRevision(?User $owner = null): ExperienceRevision
{
    $owner ??= User::factory()->create()->assignRole('usuario');
    $material = Material::firstOrCreate(['name' => 'MDF'], ['active' => true]);
    $workType = WorkType::firstOrCreate(['name' => 'Grabado'], ['active' => true]);
    $experience = $owner->experiences()->create(['status' => Experience::STATUS_PENDING]);

    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Grabado de prueba',
        'description' => 'Descripción',
        'result' => 'Resultado',
        'submitted_at' => now(),
    ]);

    $path = "experiences/{$experience->id}/revisions/{$revision->id}/result.jpg";
    Storage::disk('experience_photos')->put($path, 'photo');
    $revision->photos()->create([
        'path' => $path,
        'file_name' => 'result.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 5,
        'display_order' => 1,
    ]);

    return $revision;
}

test('category and moderation endpoints enforce the administrative access matrix', function (string $profile, int $status) {
    $category = Category::create(['name' => 'Original', 'type' => 'material', 'active' => true]);
    $approval = createAdministrativeTestRevision();
    $rejection = createAdministrativeTestRevision();
    $approvalParameters = ['experience' => $approval->experience_id, 'revision' => $approval->id];
    $rejectionParameters = ['experience' => $rejection->experience_id, 'revision' => $rejection->id];

    if ($profile !== 'guest') {
        $actor = match ($profile) {
            'unverified' => User::factory()->unverified()->create()->assignRole('administrador'),
            'regular', 'operation-only', 'both-permissions' => User::factory()->create()->assignRole('usuario'),
            default => User::factory()->create()->assignRole('administrador'),
        };

        match ($profile) {
            'no-area' => Role::findByName('administrador')->revokePermissionTo('admin.access'),
            'no-operation' => Role::findByName('administrador')->revokePermissionTo(['categories.manage', 'experiences.moderate']),
            'operation-only' => $actor->givePermissionTo('categories.manage', 'experiences.moderate'),
            'both-permissions' => $actor->givePermissionTo('admin.access', 'categories.manage', 'experiences.moderate'),
            default => null,
        };

        $this->actingAs($actor);
    }

    $this->postJson(route('admin.categories.store'), ['name' => 'Nueva', 'type' => 'material'])
        ->assertStatus($status === 200 ? 201 : $status);
    $this->patchJson(route('admin.categories.update', $category), ['name' => 'Actualizada'])->assertStatus($status);
    $this->patchJson(route('admin.categories.status.update', $category), ['active' => false])->assertStatus($status);
    $this->getJson(route('moderation.revisions.index'))->assertStatus($status);
    $this->getJson(route('moderation.revisions.show', $approvalParameters))->assertStatus($status);
    $this->postJson(route('moderation.revisions.approve', $approvalParameters))->assertStatus($status);
    $this->postJson(route('moderation.revisions.reject', $rejectionParameters), ['reason' => 'Requiere cambios'])
        ->assertStatus($status);

    $this->assertDatabaseHas('categories', [
        'id' => $category->id,
        'name' => $status === 200 ? 'Actualizada' : 'Original',
        'active' => $status !== 200,
    ]);
    $this->assertDatabaseCount('categories', $status === 200 ? 2 : 1);
    $this->assertDatabaseCount('moderations', $status === 200 ? 2 : 0);
})->with([
    'guest' => ['guest', 401],
    'unverified administrator' => ['unverified', 403],
    'regular user' => ['regular', 403],
    'full administrator' => ['administrator', 200],
    'administrator without area access' => ['no-area', 403],
    'administrator without operation permission' => ['no-operation', 403],
    'regular user with operation permission' => ['operation-only', 403],
    'regular user with both permissions' => ['both-permissions', 403],
]);

test('write endpoints authorize before looking up a resource or validating the body', function (
    string $method,
    string $route,
    array $valid,
    array $invalid,
    string $field,
) {
    $category = Category::create(['name' => 'Original', 'type' => 'material']);
    $revision = createAdministrativeTestRevision();
    $existing = str_starts_with($route, 'admin.')
        ? ['category' => $category->id]
        : ['experience' => $revision->experience_id, 'revision' => $revision->id];
    $missing = array_replace($existing, [array_key_first($existing) => 999999]);
    $invalidId = array_replace($existing, [array_key_first($existing) => 'invalid']);
    $actor = User::factory()->create()->assignRole('usuario');

    $this->actingAs($actor);
    DB::enableQueryLog();
    DB::flushQueryLog();

    foreach ([$existing, $missing] as $parameters) {
        foreach ([$valid, $invalid] as $payload) {
            $this->json($method, route($route, $parameters), $payload)->assertForbidden();
        }
    }

    $resourceQueries = array_filter(DB::getQueryLog(), fn (array $query): bool => preg_match(
        '/"(categories|experiences|experience_revisions)"/',
        $query['query'],
    ) === 1);
    DB::disableQueryLog();
    expect($resourceQueries)->toBeEmpty();

    $this->actingAs(User::factory()->create()->assignRole('administrador'));
    $this->json($method, route($route, $missing), $valid)->assertNotFound();
    $this->json($method, route($route, $invalidId), $valid)->assertNotFound();
    $this->json($method, route($route, $existing), $invalid)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'category update' => ['PATCH', 'admin.categories.update', ['name' => 'Nueva'], ['name' => []], 'name'],
    'category status' => ['PATCH', 'admin.categories.status.update', ['active' => false], [], 'active'],
    'approval' => ['POST', 'moderation.revisions.approve', [], ['observation' => []], 'observation'],
    'rejection' => ['POST', 'moderation.revisions.reject', ['reason' => 'Requiere cambios'], [], 'reason'],
]);

test('administrative actions reject an actor without area access even with an authorized session', function () {
    $session = User::factory()->create()->assignRole('administrador');
    $session->givePermissionTo('admin.access');
    $actor = User::factory()->create()->assignRole('administrador');
    Role::findByName('administrador')->revokePermissionTo('admin.access');
    $category = Category::create(['name' => 'Original', 'type' => 'material', 'active' => true]);
    $revision = createAdministrativeTestRevision();

    $this->actingAs($session);

    expect($actor->hasAllPermissions(['categories.manage', 'experiences.moderate']))->toBeTrue();
    expect(fn () => app(CreateCategory::class)->execute($actor, 'Nueva', 'material', null))->toThrow(AuthorizationException::class);
    expect(fn () => app(UpdateCategory::class)->execute($actor, $category, ['name' => 'Nueva']))->toThrow(AuthorizationException::class);
    expect(fn () => app(UpdateCategoryStatus::class)->execute($actor, $category, false))->toThrow(AuthorizationException::class);
    expect(fn () => app(ListPendingModerationRevisions::class)->execute($actor))->toThrow(AuthorizationException::class);
    expect(fn () => app(ApproveExperienceRevision::class)->execute($actor, $revision))->toThrow(AuthorizationException::class);
    expect(fn () => app(RejectExperienceRevision::class)->execute($actor, $revision, 'Requiere cambios'))->toThrow(AuthorizationException::class);
    expect(fn () => app(CreateModerationRecord::class)->execute($revision, $actor, Experience::STATUS_APPROVED))
        ->toThrow(AuthorizationException::class);

    $this->assertDatabaseCount('categories', 1);
    $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'Original', 'active' => true]);
    $this->assertDatabaseCount('moderations', 0);
    expect($revision->experience->fresh()->status)->toBe(Experience::STATUS_PENDING);
});

test('recording an approval directly rejects missing revision content before writing', function (string $field) {
    $actor = User::factory()->create()->assignRole('administrador');
    $revision = createAdministrativeTestRevision();
    $revision->update([$field => '   ']);

    expect(fn () => app(CreateModerationRecord::class)->execute($revision, $actor, Experience::STATUS_APPROVED))
        ->toThrow(ValidationException::class, __('experiences.required_content'));

    $this->assertDatabaseCount('moderations', 0);
    expect($revision->experience->fresh()->status)->toBe(Experience::STATUS_PENDING);
})->with(['title', 'description', 'result']);

test('revoking area access denies private material belonging to another author', function () {
    $actor = User::factory()->create()->assignRole('administrador');
    $revision = createAdministrativeTestRevision();
    $photoUrl = route('experience-photos.show', $revision->photos()->firstOrFail());

    $this->actingAs($actor)->get($photoUrl)->assertOk();

    Role::findByName('administrador')->revokePermissionTo('admin.access');

    $this->actingAs($actor->fresh())->getJson($photoUrl)->assertForbidden();
    expect($actor->fresh()->can('view', $revision->experience))->toBeFalse();

    $this->actingAs($revision->experience->user)->get($photoUrl)->assertOk();
});

test('an administrator as author must verify email before publishing and meet community validation', function () {
    $actor = User::factory()->unverified()->create()->assignRole('administrador');
    $draft = createAdministrativeTestRevision($actor);
    $draft->update(['submitted_at' => null]);
    $url = route('experiences.own.revisions.submissions.store', [
        'experience' => $draft->experience_id,
        'revision' => $draft->id,
    ]);

    $this->actingAs($actor)->postJson($url)->assertForbidden();
    expect($draft->fresh()->submitted_at)->toBeNull();

    $actor->markEmailAsVerified();
    $draft->update(['result' => '   ']);

    $this->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('result');
    expect($draft->fresh()->submitted_at)->toBeNull();

    $draft->update(['result' => 'Resultado completo']);
    $this->postJson($url)->assertOk();
    expect($draft->fresh()->submitted_at)->not->toBeNull();
});

test('an administrator may edit only a current own draft even after losing area access', function () {
    $actor = User::factory()->create()->assignRole('administrador');
    $historical = createAdministrativeTestRevision($actor);
    $historical->update(['submitted_at' => null]);
    $current = $historical->replicate();
    $current->version_number = 2;
    $current->save();
    $foreign = createAdministrativeTestRevision();
    $foreign->update(['submitted_at' => null]);

    $url = fn (ExperienceRevision $revision): string => route('experiences.own.revisions.update', [
        'experience' => $revision->experience_id,
        'revision' => $revision->id,
    ]);
    $payload = ['title' => 'Título actualizado'];

    $this->actingAs($actor)->patchJson($url($foreign), $payload)->assertNotFound();
    $this->patchJson($url($historical), $payload)->assertForbidden();

    Role::findByName('administrador')->revokePermissionTo('admin.access');
    $this->actingAs($actor->fresh())->patchJson($url($current), $payload)->assertOk();
    expect($current->fresh()->title)->toBe('Título actualizado');

    $current->update(['submitted_at' => now()]);
    $this->patchJson($url($current), ['title' => 'Cambio tardío'])->assertForbidden();

    $current->moderations()->create([
        'moderator_id' => User::factory()->create()->assignRole('administrador')->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Requiere cambios',
        'reviewed_at' => now(),
    ]);
    $current->update(['submitted_at' => null]);
    $this->patchJson($url($current), ['title' => 'Cambio posterior a la decisión'])->assertForbidden();

    expect($current->fresh()->title)->toBe('Título actualizado');
    expect($historical->fresh()->title)->toBe('Grabado de prueba');
    expect($foreign->fresh()->title)->toBe('Grabado de prueba');
});

test('administrative category reads and association writes authorize before accessing resources', function (string $profile, int $status) {
    $category = Category::create(['name' => 'Materiales', 'type' => 'material'])->refresh();
    $material = Material::create(['name' => 'MDF', 'active' => true]);

    if ($profile !== 'guest') {
        $unverified = in_array($profile, ['regular-unverified', 'admin-unverified'], true);
        $factory = $unverified ? User::factory()->unverified() : User::factory();
        $regular = in_array($profile, ['regular-unverified', 'regular', 'isolated', 'both-permissions'], true);
        $actor = $factory->create()->assignRole($regular ? 'usuario' : 'administrador');

        match ($profile) {
            'isolated' => $actor->givePermissionTo('categories.manage'),
            'both-permissions' => $actor->givePermissionTo('admin.access', 'categories.manage'),
            'missing-area' => Role::findByName('administrador')->revokePermissionTo('admin.access'),
            'missing-operation' => Role::findByName('administrador')->revokePermissionTo('categories.manage'),
            default => null,
        };

        $this->actingAs($actor);
    }

    $id = $status === 200 ? $category->id : 'invalid';
    $filter = $status === 200 ? [] : ['page' => 0];
    $payload = $status === 200 ? ['material_ids' => [$material->id]] : [];

    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $this->getJson(route('admin.categories.index', $filter))->assertStatus($status);
        $this->getJson(route('admin.categories.show', $id))->assertStatus($status);
        $this->getJson(route('admin.categories.association-options.index', [$id] + $filter))->assertStatus($status);
        $this->postJson(route('admin.categories.associations.store', $id), $payload)->assertStatus($status);

        if ($status !== 200) {
            foreach (['categories.show', 'categories.association-options.index'] as $route) {
                $this->getJson(route('admin.'.$route, $category))->assertStatus($status);
            }
            $this->postJson(route('admin.categories.associations.store', $category), ['material_ids' => [$material->id]])
                ->assertStatus($status);

            expect(implode("\n", array_column(DB::getQueryLog(), 'query')))
                ->not->toMatch('/\b(categories|category_material|category_work_type|materials|work_types)\b/');
        }
    } finally {
        DB::disableQueryLog();
    }

    if ($status === 200) {
        $this->assertDatabaseHas('category_material', ['category_id' => $category->id, 'material_id' => $material->id]);
    } else {
        $this->assertDatabaseCount('category_material', 0);
    }
    $this->assertDatabaseCount('category_work_type', 0);
})->with([
    'guest' => ['guest', 401],
    'unverified regular user' => ['regular-unverified', 403],
    'verified regular user' => ['regular', 403],
    'regular user with operation permission' => ['isolated', 403],
    'regular user with both permissions' => ['both-permissions', 403],
    'unverified administrator' => ['admin-unverified', 403],
    'administrator without area access' => ['missing-area', 403],
    'administrator without operation permission' => ['missing-operation', 403],
    'authorized administrator' => ['administrator', 200],
]);

test('category read and association actions authorize the supplied user independently of the session', function () {
    $actor = User::factory()->create()->assignRole('usuario')->givePermissionTo('admin.access', 'categories.manage');
    $this->actingAs(User::factory()->create()->assignRole('administrador'));

    expect(fn () => app(ListAdminCategories::class)->execute($actor, ['page' => 0]))->toThrow(AuthorizationException::class)
        ->and(fn () => app(GetAdminCategoryDetail::class)->execute($actor, 'invalid'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ListCategoryAssociationOptions::class)->execute($actor, 'invalid', ['page' => 0]))->toThrow(AuthorizationException::class)
        ->and(fn () => app(AddCategoryAssociations::class)->execute($actor, 'invalid', []))->toThrow(AuthorizationException::class);

    $this->assertDatabaseCount('category_material', 0);
    $this->assertDatabaseCount('category_work_type', 0);
});
