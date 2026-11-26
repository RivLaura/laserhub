<?php

use App\Actions\Categories\UpdateCategory;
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

test('an administrator updates a category without changing protected fields or existing relationships', function () {
    $administrator = User::factory()->create()->assignRole('administrador');
    $category = Category::create(['name' => 'Maderas', 'type' => 'material', 'active' => false]);
    $workCategory = Category::create(['name' => 'Técnicas', 'type' => 'work_type']);
    $material = Material::create(['name' => 'MDF', 'active' => true])->refresh();
    $workType = WorkType::create(['name' => 'Grabado', 'active' => true])->refresh();
    $category->materials()->attach($material);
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

    $this->actingAs($administrator)->patchJson('/admin/categories/'.$category->id, [
        'name' => '  Maderas naturales  ',
        'description' => 'Materiales para grabado',
        'type' => 'work_type',
        'active' => true,
        'id' => $workCategory->id,
        'material_ids' => [],
        'work_type_ids' => [$workType->id],
    ])->assertOk()
        ->assertExactJson([
            'category' => [
                'id' => $category->id,
                'name' => 'Maderas naturales',
                'type' => 'material',
                'description' => 'Materiales para grabado',
                'active' => false,
            ],
        ]);

    $this->assertDatabaseHas('categories', [
        'id' => $category->id,
        'name' => 'Maderas naturales',
        'description' => 'Materiales para grabado',
        'type' => 'material',
        'active' => false,
    ]);
    $this->assertDatabaseHas('category_material', ['category_id' => $category->id, 'material_id' => $material->id]);
    $this->assertDatabaseHas('category_work_type', ['category_id' => $workCategory->id, 'work_type_id' => $workType->id]);
    $this->assertDatabaseCount('category_material', 1);
    $this->assertDatabaseCount('category_work_type', 1);
    expect($material->fresh()->getAttributes())->toBe($material->getAttributes());
    expect($workType->fresh()->getAttributes())->toBe($workType->getAttributes());
    expect($experience->fresh()->getAttributes())->toBe($experience->getAttributes());
    expect($revision->fresh()->getAttributes())->toBe($revision->getAttributes());
});

test('a partial update preserves omitted fields and accepts an explicit null description', function (array $payload, string $name, ?string $description) {
    $administrator = User::factory()->create()->assignRole('administrador');
    $category = Category::create(['name' => 'Maderas', 'type' => 'material', 'description' => 'Original']);

    $this->actingAs($administrator)->patchJson(route('admin.categories.update', $category), $payload)
        ->assertOk()
        ->assertJsonPath('category.name', $name)
        ->assertJsonPath('category.description', $description);

    $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => $name, 'description' => $description]);
})->with([
    'name only' => [['name' => 'Láminas'], 'Láminas', 'Original'],
    'description only' => [['description' => null], 'Maderas', null],
    'unchanged name' => [['name' => 'Maderas', 'description' => 'Nueva'], 'Maderas', 'Nueva'],
    'empty update' => [[], 'Maderas', 'Original'],
]);

test('a category can use a name that belongs to a different type', function () {
    $administrator = User::factory()->create()->assignRole('administrador');
    $category = Category::create(['name' => 'Técnicas', 'type' => 'work_type']);
    Category::create(['name' => 'Especiales', 'type' => 'material']);

    $this->actingAs($administrator)->patchJson(route('admin.categories.update', $category), ['name' => 'Especiales'])
        ->assertOk()
        ->assertJsonPath('category.name', 'Especiales');

    $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'Especiales', 'type' => 'work_type']);
});

test('a duplicate name within the type returns 422 and rolls back the whole update', function () {
    $administrator = User::factory()->create()->assignRole('administrador');
    $category = Category::create(['name' => 'Maderas', 'type' => 'material', 'description' => 'Original'])->refresh();
    Category::create(['name' => 'Láminas', 'type' => 'material']);

    $this->actingAs($administrator)->patchJson(route('admin.categories.update', $category), [
        'name' => '  Láminas  ',
        'description' => 'Nueva',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['name' => 'Ya existe una categoría con ese nombre para el tipo seleccionado.']);

    expect($category->fresh()->getAttributes())->toBe($category->getAttributes());
});

test('invalid fields return 422 without storing any changes', function (array $payload, string $field) {
    $administrator = User::factory()->create()->assignRole('administrador');
    $category = Category::create(['name' => 'Maderas', 'type' => 'material', 'description' => 'Original'])->refresh();

    $this->actingAs($administrator)->patchJson(route('admin.categories.update', $category), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);

    expect($category->fresh()->getAttributes())->toBe($category->getAttributes());
})->with([
    'blank name' => [['name' => '   ', 'description' => 'Nueva'], 'name'],
    'null name' => [['name' => null], 'name'],
    'non-string name' => [['name' => 123], 'name'],
    'long name' => [['name' => str_repeat('a', 256)], 'name'],
    'non-string description' => [['name' => 'Láminas', 'description' => 123], 'description'],
    'long description' => [['description' => str_repeat('a', 2001)], 'description'],
]);

test('an administrator receives 404 for a missing category', function () {
    $administrator = User::factory()->create()->assignRole('administrador');

    $this->actingAs($administrator)->patchJson(route('admin.categories.update', 999), ['name' => 'Láminas'])
        ->assertNotFound();
});

test('a visitor receives 401 when updating a category', function () {
    $category = Category::create(['name' => 'Maderas', 'type' => 'material'])->refresh();

    $this->patchJson(route('admin.categories.update', $category), ['name' => 'Láminas'])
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

    $this->actingAs($user)->patchJson(route('admin.categories.update', $category), ['name' => 'Láminas'])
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

    expect(fn () => app(UpdateCategory::class)->execute($user, $category, ['name' => 'Láminas']))
        ->toThrow(AuthorizationException::class);

    expect($category->fresh()->getAttributes())->toBe($category->getAttributes());
})->with([
    'regular user' => ['usuario', true, false],
    'administrator without verification' => ['administrador', false, true],
    'administrator without permission' => ['administrador', true, false],
]);
