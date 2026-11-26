<?php

use App\Actions\Categories\CreateCategory;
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

test('a verified administrator creates an active material category without changing other records', function () {
    $administrator = User::factory()->create()->assignRole('administrador');
    $material = Material::create(['name' => 'MDF', 'active' => true])->refresh();
    $workType = WorkType::create(['name' => 'Grabado', 'active' => true])->refresh();
    $experience = Experience::create([
        'user_id' => $administrator->id,
        'status' => Experience::STATUS_PENDING,
    ])->refresh();

    $response = $this->actingAs($administrator)->postJson('/admin/categories', [
        'name' => 'Maderas',
        'type' => 'material',
        'description' => 'Materiales de origen vegetal',
        'active' => false,
        'material_ids' => [$material->id],
        'work_type_ids' => [$workType->id],
    ]);

    $response->assertCreated();
    $category = Category::query()->sole();
    $response->assertExactJson([
        'category' => [
            'id' => $category->id,
            'name' => 'Maderas',
            'type' => 'material',
            'description' => 'Materiales de origen vegetal',
            'active' => true,
        ],
    ]);
    $this->assertDatabaseHas('categories', [
        'id' => $category->id,
        'name' => 'Maderas',
        'type' => 'material',
        'description' => 'Materiales de origen vegetal',
        'active' => true,
    ]);
    $this->assertDatabaseCount('category_material', 0);
    $this->assertDatabaseCount('category_work_type', 0);
    expect($material->fresh()->getAttributes())->toBe($material->getAttributes());
    expect($workType->fresh()->getAttributes())->toBe($workType->getAttributes());
    expect($experience->fresh()->getAttributes())->toBe($experience->getAttributes());
});

test('a work type category can reuse a material category name and omit the description', function () {
    $administrator = User::factory()->create()->assignRole('administrador');
    $name = str_repeat('a', 255);
    Category::create(['name' => $name, 'type' => 'material']);

    $this->actingAs($administrator)->postJson(route('admin.categories.store'), [
        'name' => $name,
        'type' => 'work_type',
    ])->assertCreated()
        ->assertJsonPath('category.description', null);

    $this->assertDatabaseHas('categories', [
        'name' => $name,
        'type' => 'work_type',
        'description' => null,
        'active' => true,
    ]);
    $this->assertDatabaseCount('categories', 2);
});

test('a duplicate name and type returns 422 and preserves the existing category', function () {
    $administrator = User::factory()->create()->assignRole('administrador');
    $category = Category::create([
        'name' => 'Maderas',
        'type' => 'material',
        'description' => 'Descripción original',
        'active' => false,
    ])->refresh();

    $this->actingAs($administrator)->postJson(route('admin.categories.store'), [
        'name' => 'Maderas',
        'type' => 'material',
        'description' => 'Descripción nueva',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors([
            'name' => 'Ya existe una categoría con ese nombre para el tipo seleccionado.',
        ]);

    $this->assertDatabaseCount('categories', 1);
    expect($category->fresh()->getAttributes())->toBe($category->getAttributes());
});

test('the action rejects the supplied user even with an authorized administrator session', function (string $role, bool $verified, bool $hasPermission) {
    $administrator = User::factory()->create()->assignRole('administrador');
    $administrator->givePermissionTo('categories.manage');
    $factory = User::factory();
    $user = ($verified ? $factory : $factory->unverified())->create()->assignRole($role);

    if (! $hasPermission && $role === 'administrador') {
        Role::findByName($role)->revokePermissionTo('categories.manage');
    }
    $this->actingAs($administrator);

    expect(fn () => app(CreateCategory::class)->execute($user, 'Maderas', 'material', null))
        ->toThrow(AuthorizationException::class);

    $this->assertDatabaseCount('categories', 0);
})->with([
    'regular user' => ['usuario', true, false],
    'administrator without verification' => ['administrador', false, true],
    'administrator without permission' => ['administrador', true, false],
]);

test('a name with surrounding spaces is stored trimmed and rejected with 422 on reuse', function () {
    $administrator = User::factory()->create()->assignRole('administrador');
    $url = route('admin.categories.store');

    $this->actingAs($administrator)->postJson($url, [
        'name' => '  Maderas naturales  ',
        'type' => 'material',
    ])->assertCreated()
        ->assertJsonPath('category.name', 'Maderas naturales');

    $this->postJson($url, [
        'name' => ' Maderas naturales ',
        'type' => 'material',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);

    $this->assertDatabaseHas('categories', ['name' => 'Maderas naturales', 'type' => 'material']);
    $this->assertDatabaseCount('categories', 1);
});

test('an invalid category payload returns 422 with field errors', function (array $payload, array $fields) {
    $administrator = User::factory()->create()->assignRole('administrador');

    $this->actingAs($administrator)->postJson(route('admin.categories.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($fields);

    $this->assertDatabaseCount('categories', 0);
})->with([
    'missing required fields' => [[], ['name', 'type']],
    'invalid type' => [['name' => 'Maderas', 'type' => 'technology'], ['type']],
    'non-string values' => [['name' => 123, 'type' => ['material'], 'description' => 123], ['name', 'type', 'description']],
    'long name' => [['name' => str_repeat('a', 256), 'type' => 'material'], ['name']],
    'long description' => [['name' => 'Maderas', 'type' => 'material', 'description' => str_repeat('a', 2001)], ['description']],
]);

test('a visitor receives 401 when trying to create a category', function () {
    $this->postJson(route('admin.categories.store'), ['name' => 'Maderas', 'type' => 'material'])
        ->assertUnauthorized();

    $this->assertDatabaseCount('categories', 0);
});

test('an authenticated user without the required access receives 403', function (string $role, bool $hasPermission, bool $isVerified) {
    $factory = User::factory();
    $user = ($isVerified ? $factory : $factory->unverified())->create()->assignRole($role);

    if ($hasPermission) {
        $user->givePermissionTo('categories.manage');
    } elseif ($role === 'administrador') {
        Role::findByName($role)->revokePermissionTo('categories.manage');
    }

    $this->actingAs($user)->postJson(route('admin.categories.store'), ['name' => 'Maderas', 'type' => 'material'])
        ->assertForbidden();

    $this->assertDatabaseCount('categories', 0);
})->with([
    'regular user' => ['usuario', false, true],
    'regular user with direct permission' => ['usuario', true, true],
    'administrator without permission' => ['administrador', false, true],
    'administrator without verified email' => ['administrador', true, false],
]);
