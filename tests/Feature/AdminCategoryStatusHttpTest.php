<?php

use App\Actions\Categories\UpdateCategoryStatus;
use App\Models\Category;
use App\Models\Experience;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('an administrator can set the category status repeatedly', function (bool $active) {
    $administrator = User::factory()->create()->assignRole('administrador');
    $category = Category::create(['name' => 'Maderas', 'type' => 'material', 'active' => ! $active])->refresh();
    $url = route('admin.categories.status.update', $category);

    $this->actingAs($administrator)->patchJson($url, ['active' => $active])
        ->assertOk()
        ->assertJsonPath('category.active', $active);

    $this->assertDatabaseHas('categories', ['id' => $category->id, 'active' => $active]);
    $updatedCategory = $category->fresh();

    $this->patchJson($url, ['active' => $active])
        ->assertOk()
        ->assertJsonPath('category.active', $active);

    expect($category->fresh()->getAttributes())->toBe($updatedCategory->getAttributes());
})->with([
    'activate' => [true],
    'deactivate' => [false],
]);

test('deactivation preserves protected fields and historical relations', function () {
    $administrator = User::factory()->create()->assignRole('administrador');
    $materialCategory = Category::create([
        'name' => 'Maderas',
        'description' => 'Materiales para grabado',
        'type' => 'material',
        'active' => true,
    ])->refresh();
    $workCategory = Category::create(['name' => 'Técnicas', 'type' => 'work_type'])->refresh();
    $material = Material::create(['name' => 'MDF', 'active' => true])->refresh();
    $workType = WorkType::create(['name' => 'Grabado', 'active' => true])->refresh();
    $materialCategory->materials()->attach($material);
    $workCategory->workTypes()->attach($workType);
    $experience = Experience::create([
        'user_id' => $administrator->id,
        'status' => Experience::STATUS_PENDING,
    ])->refresh();
    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Grabado sobre MDF',
        'description' => 'Prueba de grabado',
        'result' => 'Grabado completo',
    ])->refresh();

    $this->travel(1)->hour();

    $this->actingAs($administrator)->patchJson('/admin/categories/'.$materialCategory->id.'/status', [
        'active' => false,
        'id' => $workCategory->id,
        'name' => 'Otro nombre',
        'description' => null,
        'type' => 'work_type',
        'material_ids' => [],
        'work_type_ids' => [$workType->id],
    ])->assertOk()
        ->assertExactJson([
            'category' => [
                'id' => $materialCategory->id,
                'name' => 'Maderas',
                'description' => 'Materiales para grabado',
                'type' => 'material',
                'active' => false,
            ],
        ]);

    $updatedCategory = $materialCategory->fresh();
    expect($updatedCategory->active)->toBeFalse();
    expect($updatedCategory->getRawOriginal())->toBe(array_replace(
        $materialCategory->getRawOriginal(),
        ['active' => $updatedCategory->getRawOriginal('active')],
    ));
    expect($workCategory->fresh()->getAttributes())->toBe($workCategory->getAttributes());
    $this->assertDatabaseHas('category_material', ['category_id' => $materialCategory->id, 'material_id' => $material->id]);
    $this->assertDatabaseHas('category_work_type', ['category_id' => $workCategory->id, 'work_type_id' => $workType->id]);
    $this->assertDatabaseCount('category_material', 1);
    $this->assertDatabaseCount('category_work_type', 1);
    expect($material->fresh()->getAttributes())->toBe($material->getAttributes());
    expect($workType->fresh()->getAttributes())->toBe($workType->getAttributes());
    expect($experience->fresh()->getAttributes())->toBe($experience->getAttributes());
    expect($revision->fresh()->getAttributes())->toBe($revision->getAttributes());
});

test('missing or non-boolean active values return 422 without changes', function (array $payload) {
    $administrator = User::factory()->create()->assignRole('administrador');
    $category = Category::create(['name' => 'Maderas', 'type' => 'material'])->refresh();

    $this->actingAs($administrator)->patchJson(route('admin.categories.status.update', $category), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['active']);

    expect($category->fresh()->getAttributes())->toBe($category->getAttributes());
})->with([
    'missing' => [[]],
    'null' => [['active' => null]],
    'string' => [['active' => 'false']],
    'numeric string' => [['active' => '0']],
    'number' => [['active' => 0]],
    'array' => [['active' => [true]]],
]);

test('an administrator receives 404 for a missing category', function () {
    $administrator = User::factory()->create()->assignRole('administrador');

    $this->actingAs($administrator)->patchJson(route('admin.categories.status.update', 999), ['active' => false])
        ->assertNotFound();
});

test('a visitor receives 401 when changing the category status', function () {
    $category = Category::create(['name' => 'Maderas', 'type' => 'material'])->refresh();

    $this->patchJson(route('admin.categories.status.update', $category), ['active' => false])
        ->assertUnauthorized();

    expect($category->fresh()->getAttributes())->toBe($category->getAttributes());
});

test('an authenticated user without administrative access receives 403', function (string $role, bool $verified, bool $permission) {
    $factory = User::factory();
    $user = ($verified ? $factory : $factory->unverified())->create()->assignRole($role);
    $category = Category::create(['name' => 'Maderas', 'type' => 'material'])->refresh();

    if ($role === 'usuario' && $permission) {
        $user->givePermissionTo('categories.manage');
    } elseif ($role === 'administrador' && ! $permission) {
        Role::findByName($role)->revokePermissionTo('categories.manage');
    }

    $this->actingAs($user)->patchJson(route('admin.categories.status.update', $category), ['active' => false])
        ->assertForbidden();

    expect($category->fresh()->getAttributes())->toBe($category->getAttributes());
})->with([
    'regular user' => ['usuario', true, false],
    'regular user with direct permission' => ['usuario', true, true],
    'administrator without verification' => ['administrador', false, true],
    'administrator without permission' => ['administrador', true, false],
]);

test('the action rejects the supplied user even with an authorized administrator session', function (string $role, bool $verified, bool $hasPermission) {
    $administrator = User::factory()->create()->assignRole('administrador');
    $administrator->givePermissionTo('categories.manage');
    $factory = User::factory();
    $user = ($verified ? $factory : $factory->unverified())->create()->assignRole($role);

    if (! $hasPermission && $role === 'administrador') {
        Role::findByName($role)->revokePermissionTo('categories.manage');
    }
    $category = Category::create(['name' => 'Maderas', 'type' => 'material'])->refresh();
    $this->actingAs($administrator);

    expect(fn () => app(UpdateCategoryStatus::class)->execute($user, $category, false))
        ->toThrow(AuthorizationException::class);

    expect($category->fresh()->getAttributes())->toBe($category->getAttributes());
})->with([
    'regular user' => ['usuario', true, false],
    'administrator without verification' => ['administrador', false, true],
    'administrator without permission' => ['administrador', true, false],
]);
