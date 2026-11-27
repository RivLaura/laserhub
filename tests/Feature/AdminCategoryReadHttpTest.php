<?php

use App\Models\Category;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole('administrador'));
});

test('category listing orders, filters and paginates with a minimal projection', function () {
    $first = Category::create(['name' => 'A 50%_!', 'type' => 'material', 'active' => false]);
    $second = Category::create(['name' => $first->name, 'type' => 'work_type', 'active' => true]);
    $third = Category::create(['name' => 'B 50%_!', 'type' => 'material', 'active' => false, 'description' => 'Láminas']);
    $distractor = Category::create(['name' => 'C 50xa!', 'type' => 'material', 'active' => true]);

    $url = route('admin.categories.index');
    $this->getJson($url)->assertOk()
        ->assertJsonPath('data.*.id', [$first->id, $second->id, $third->id, $distractor->id])
        ->assertJsonPath('data.0', ['id' => $first->id, 'name' => $first->name, 'type' => 'material', 'description' => null, 'active' => false]);

    foreach ([
        [['search' => '%_!'], [$first->id, $second->id, $third->id]],
        [['search' => '50'], [$first->id, $second->id, $third->id, $distractor->id]],
        [['type' => 'work_type'], [$second->id]],
        [['active' => '1'], [$second->id, $distractor->id]],
        [['search' => 'ausente'], []],
    ] as [$filters, $ids]) {
        $this->getJson(route('admin.categories.index', $filters))->assertOk()
            ->assertJsonPath('data.*.id', $ids)->assertJsonPath('total', count($ids));
    }

    $filters = ['search' => '%_!', 'type' => 'material', 'active' => '0', 'per_page' => 1];
    $response = $this->getJson(route('admin.categories.index', $filters + ['ignored' => 'value']))
        ->assertOk()->assertJsonPath('data.*.id', [$first->id])->assertJsonPath('total', 2)
        ->assertJsonPath('next_page_url', route('admin.categories.index', $filters + ['page' => 2]));

    $this->getJson($response->json('next_page_url'))->assertOk()
        ->assertJsonPath('data.*.id', [$third->id])->assertJsonPath('next_page_url', null);
});

test('category listing validates each supported query parameter', function () {
    $this->getJson(route('admin.categories.index', [
        'search' => str_repeat('a', 101),
        'type' => 'unknown',
        'active' => '2',
        'page' => 10001,
        'per_page' => 101,
    ]))->assertUnprocessable()->assertJsonValidationErrors(['search', 'type', 'active', 'page', 'per_page']);
});

test('detail includes inactive attachments and options show only compatible available candidates', function (string $type) {
    $catalog = $type === 'material' ? Material::class : WorkType::class;
    $otherCatalog = $type === 'material' ? WorkType::class : Material::class;
    $category = Category::create(['name' => 'Catálogo', 'type' => $type])->refresh();
    $inactive = $catalog::create(['name' => 'A archivado', 'active' => false]);
    $active = $catalog::create(['name' => 'B asociado', 'active' => true]);
    $candidate = $catalog::create(['name' => 'C disponible', 'active' => true]);
    $nextCandidate = $catalog::create(['name' => 'D disponible', 'active' => true]);
    $catalog::create(['name' => 'E deshabilitado', 'active' => false]);
    $otherCatalog::create(['name' => 'F incompatible', 'active' => true]);
    ($type === 'material' ? $category->materials() : $category->workTypes())->attach([$active->id, $inactive->id]);

    $this->getJson(route('admin.categories.show', $category))->assertOk()->assertExactJson([
        'category' => $category->only(['id', 'name', 'type', 'description', 'active']),
        'associations' => [
            ['id' => $inactive->id, 'name' => 'A archivado', 'active' => false],
            ['id' => $active->id, 'name' => 'B asociado', 'active' => true],
        ],
    ]);

    $optionsUrl = route('admin.categories.association-options.index', [$category, 'per_page' => 1]);
    $options = $this->getJson($optionsUrl)->assertOk()->assertJsonPath('total', 2)
        ->assertJsonPath('data', [['id' => $candidate->id, 'name' => 'C disponible', 'active' => true]]);
    $this->getJson($options->json('next_page_url'))->assertOk()->assertJsonPath('data.*.id', [$nextCandidate->id]);

    $category->update(['active' => false]);
    $this->getJson($optionsUrl)->assertOk()->assertJsonPath('data', [])->assertJsonPath('total', 0);
    $this->getJson(route('admin.categories.show', $category))->assertOk()
        ->assertJsonPath('category.active', false)->assertJsonPath('associations.*.id', [$inactive->id, $active->id]);
})->with(['material', 'work_type']);

test('empty categories and catalogs return empty arrays and missing category IDs return 404', function () {
    $this->getJson(route('admin.categories.index'))->assertOk()->assertJsonPath('data', []);
    $category = Category::create(['name' => 'Sin vínculos', 'type' => 'material']);

    $this->getJson(route('admin.categories.show', $category))->assertOk()->assertJsonPath('associations', []);
    $this->getJson(route('admin.categories.association-options.index', $category))->assertOk()->assertJsonPath('data', []);
    $this->getJson(route('admin.categories.association-options.index', [$category, 'page' => 0, 'per_page' => 101]))
        ->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page']);

    foreach (['invalid', '0', '999999', '99999999999999999999999999'] as $id) {
        $this->getJson(route('admin.categories.show', $id))->assertNotFound();
        $this->getJson(route('admin.categories.association-options.index', $id))->assertNotFound();
    }
});

test('listing does not query category associations', function () {
    foreach (range(1, 3) as $index) {
        Category::create(['name' => 'Categoría '.$index, 'type' => 'material']);
    }

    DB::enableQueryLog();
    try {
        $this->getJson(route('admin.categories.index'))->assertOk()->assertJsonCount(3, 'data');
        $queries = array_column(DB::getQueryLog(), 'query');
    } finally {
        DB::disableQueryLog();
    }

    expect(implode("\n", $queries))->not->toContain('category_material', 'category_work_type');
});
