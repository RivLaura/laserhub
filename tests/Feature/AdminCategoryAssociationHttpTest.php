<?php

use App\Models\Category;
use App\Models\Experience;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole('administrador'));
});

test('valid additions preserve existing links and historical records', function (string $type) {
    $owner = User::factory()->create();
    $administrator = User::factory()->create()->assignRole('administrador');
    $historicalMaterial = Material::create(['name' => 'A material histórico', 'active' => false]);
    $historicalWorkType = WorkType::create(['name' => 'A trabajo histórico', 'active' => false]);
    $materialCategory = Category::create(['name' => 'Materiales', 'type' => 'material'])->refresh();
    $workCategory = Category::create(['name' => 'Trabajos', 'type' => 'work_type'])->refresh();
    $materialCategory->materials()->attach($historicalMaterial);
    $workCategory->workTypes()->attach($historicalWorkType);
    $experience = $owner->experiences()->create(['status' => Experience::STATUS_APPROVED]);
    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $historicalMaterial->id,
        'work_type_id' => $historicalWorkType->id,
        'title' => 'Experiencia histórica',
        'description' => 'Descripción',
        'result' => 'Resultado',
    ]);
    $photo = $revision->photos()->create([
        'path' => 'historia.jpg', 'file_name' => 'historia.jpg', 'mime_type' => 'image/jpeg', 'file_size' => 10,
    ]);
    $moderation = $revision->moderations()->create([
        'moderator_id' => $administrator->id, 'decision' => 'approved', 'reviewed_at' => now(),
    ]);
    $snapshots = collect([$experience, $revision, $photo, $moderation])->map(fn ($record) => $record->fresh()->getRawOriginal());

    [$category, $catalog, $field, $table, $key, $historical, $otherTable] = $type === 'material'
        ? [$materialCategory, Material::class, 'material_ids', 'category_material', 'material_id', $historicalMaterial, 'category_work_type']
        : [$workCategory, WorkType::class, 'work_type_ids', 'category_work_type', 'work_type_id', $historicalWorkType, 'category_material'];
    $first = $catalog::create(['name' => 'B candidato', 'active' => true]);
    $second = $catalog::create(['name' => 'C candidato', 'active' => true]);
    $otherLinks = DB::table($otherTable)->get()->all();
    $url = route('admin.categories.associations.store', $category);

    $this->postJson($url, [$field => [$second->id, $first->id]])->assertOk()->assertExactJson([
        'category' => $category->only(['id', 'name', 'type', 'description', 'active']),
        'associations' => [
            ['id' => $historical->id, 'name' => $historical->name, 'active' => false],
            ['id' => $first->id, 'name' => 'B candidato', 'active' => true],
            ['id' => $second->id, 'name' => 'C candidato', 'active' => true],
        ],
    ]);

    $this->postJson($url, [$field => [$second->id]])->assertUnprocessable()
        ->assertJsonValidationErrors($field.'.0');

    expect(DB::table($table)->where('category_id', $category->id)->orderBy($key)->pluck($key)->all())
        ->toBe([$historical->id, $first->id, $second->id])
        ->and(DB::table($otherTable)->get()->all())->toEqual($otherLinks);

    foreach ([$experience, $revision, $photo, $moderation] as $index => $record) {
        expect($record->fresh()->getRawOriginal())->toBe($snapshots[$index]);
    }
})->with(['material', 'work_type']);

test('malformed association batches fail validation before any pivot writes', function (array $payload, string $error) {
    $category = Category::create(['name' => 'Materiales', 'type' => 'material']);
    Material::forceCreate(['id' => 1, 'name' => 'MDF', 'active' => true]);
    WorkType::forceCreate(['id' => 1, 'name' => 'Corte', 'active' => true]);

    $this->postJson(route('admin.categories.associations.store', $category), $payload)
        ->assertUnprocessable()->assertJsonValidationErrors($error);

    $this->assertDatabaseCount('category_material', 0);
    $this->assertDatabaseCount('category_work_type', 0);
})->with([
    'same numeric ID in wrong catalog' => [['work_type_ids' => [1]], 'work_type_ids'],
    'both fields' => [['material_ids' => [1], 'work_type_ids' => [1]], 'work_type_ids'],
    'both fields including null' => [['material_ids' => [1], 'work_type_ids' => null], 'work_type_ids'],
    'neither field' => [[], 'material_ids'],
    'empty list' => [['material_ids' => []], 'material_ids'],
    'object list' => [['material_ids' => (object) ['0' => 1]], 'material_ids'],
    'scalar list' => [['material_ids' => 1], 'material_ids'],
    'string ID' => [['material_ids' => ['1']], 'material_ids.0'],
    'fractional ID' => [['material_ids' => [1.5]], 'material_ids.0'],
    'zero ID' => [['material_ids' => [0]], 'material_ids.0'],
    'negative ID' => [['material_ids' => [-1]], 'material_ids.0'],
    'duplicate ID' => [['material_ids' => [1, 1]], 'material_ids.1'],
    'oversized list' => [['material_ids' => range(1, 101)], 'material_ids'],
]);

test('a partially invalid batch preserves the exact set of existing associations', function (string $invalid) {
    $category = Category::create(['name' => 'Materiales', 'type' => 'material']);
    $existing = Material::create(['name' => 'Existente', 'active' => true]);
    $candidate = Material::create(['name' => 'Nuevo', 'active' => true]);
    $inactive = Material::create(['name' => 'Inactivo', 'active' => false]);
    $category->materials()->attach($existing);
    $id = match ($invalid) {
        'existing' => $existing->id,
        'inactive' => $inactive->id,
        'missing' => 999999,
    };

    $this->postJson(route('admin.categories.associations.store', $category), ['material_ids' => [$candidate->id, $id]])
        ->assertUnprocessable()->assertJsonValidationErrors('material_ids.1');

    expect($category->materials()->pluck('materials.id')->all())->toBe([$existing->id]);
    $this->assertDatabaseMissing('category_material', ['category_id' => $category->id, 'material_id' => $candidate->id]);
})->with(['existing', 'inactive', 'missing']);

test('an inactive category only accepts new associations after reactivation', function () {
    $category = Category::create(['name' => 'Materiales', 'type' => 'material', 'active' => false]);
    $material = Material::create(['name' => 'MDF', 'active' => true]);
    $payload = ['material_ids' => [$material->id]];
    $url = route('admin.categories.associations.store', $category);

    $this->postJson($url, $payload)->assertUnprocessable()->assertJsonValidationErrors('category');
    $this->assertDatabaseCount('category_material', 0);

    $this->patchJson(route('admin.categories.status.update', $category), ['active' => true])->assertOk();
    $this->postJson($url, $payload)->assertOk()->assertJsonPath('associations.*.id', [$material->id]);
    $this->assertDatabaseHas('category_material', ['category_id' => $category->id, 'material_id' => $material->id]);
});

test('association writes return 404 for invalid or missing category IDs', function () {
    foreach (['invalid', '0', '999999'] as $id) {
        $this->postJson(route('admin.categories.associations.store', $id), [])->assertNotFound();
    }
});

test('adding a compatible association preserves an incompatible preexisting link', function () {
    $category = Category::create(['name' => 'Materiales', 'type' => 'material']);
    $material = Material::create(['name' => 'MDF', 'active' => true]);
    $workType = WorkType::create(['name' => 'Corte', 'active' => true]);
    $category->workTypes()->attach($workType);

    $this->postJson(route('admin.categories.associations.store', $category), ['material_ids' => [$material->id]])
        ->assertOk()->assertJsonPath('associations', [['id' => $material->id, 'name' => 'MDF', 'active' => true]]);

    $this->assertDatabaseHas('category_material', ['category_id' => $category->id, 'material_id' => $material->id]);
    $this->assertDatabaseHas('category_work_type', ['category_id' => $category->id, 'work_type_id' => $workType->id]);
});
