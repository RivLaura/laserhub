<?php

use App\Models\Category;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function categoryManagementAdmin(): User
{
    return User::factory()->create()->assignRole('administrador');
}

function categoryManagementRecord(array $attributes = []): Category
{
    return Category::create($attributes + ['name' => 'Catálogo de prueba', 'type' => 'material', 'active' => true]);
}

it('protege el listado y el detalle con los requisitos acumulativos de la Policy', function (string $access, int $status) {
    $category = categoryManagementRecord();
    $user = match ($access) {
        'visitor' => null,
        'unverified' => User::factory()->unverified()->create(),
        'unverified administrator' => User::factory()->unverified()->create()->assignRole('administrador'),
        'permissions only' => User::factory()->create()->givePermissionTo('admin.access', 'categories.manage'),
        'common' => User::factory()->create()->assignRole('usuario'),
        default => categoryManagementAdmin(),
    };

    if (in_array($access, ['admin.access', 'categories.manage'], true)) {
        Role::findByName('administrador')->revokePermissionTo($access);
    }
    if ($user !== null) {
        $this->actingAs($user);
    }

    foreach ([route('administration.categories.index'), route('administration.categories.show', $category)] as $url) {
        $response = $this->get($url)->assertStatus($status);
        if ($access === 'visitor') {
            $response->assertRedirect(route('login'));
        } elseif ($status === 302) {
            $response->assertRedirect(route('verification.notice'));
        } elseif ($status === 200) {
            $response->assertSee($category->name);
        }
    }
})->with([
    ['administrator', 200],
    ['visitor', 302],
    ['unverified', 302],
    ['unverified administrator', 302],
    ['permissions only', 403],
    ['common', 403],
    ['admin.access', 403],
    ['categories.manage', 403],
]);

it('rechaza identificadores de detalle inválidos o inexistentes', function (string $id) {
    $this->actingAs(categoryManagementAdmin())
        ->get(route('administration.categories.show', $id))
        ->assertNotFound();
})->with(['0', '-1', '01', 'abc', '99999', '9223372036854775808']);

it('distingue catálogo vacío, búsqueda literal y filtros sin coincidencias', function () {
    $page = Livewire::actingAs(categoryManagementAdmin())->test('pages::administration.categories.index')
        ->assertSee(__('category-management.empty'));

    categoryManagementRecord(['name' => 'MDF_100%']);
    categoryManagementRecord(['name' => 'MDFX100Y', 'active' => false, 'type' => 'work_type']);
    categoryManagementRecord(['name' => 'Trabajo activo', 'type' => 'work_type']);

    $page->call('$refresh')
        ->assertSee('MDF_100%')
        ->assertSee('MDFX100Y')
        ->assertSee(__('category-management.inactive'))
        ->set('search', '_100%')
        ->assertSee('MDF_100%')
        ->assertDontSee('MDFX100Y')
        ->set('filterType', 'work_type')
        ->assertSee(__('category-management.search_empty'))
        ->set('search', '')
        ->assertSee('MDFX100Y')
        ->assertSee('Trabajo activo')
        ->set('active', '0')
        ->assertSee('MDFX100Y')
        ->assertDontSee('Trabajo activo')
        ->set('filterType', 'material')
        ->assertSee(__('category-management.filters_empty'))
        ->call('clearFilters')
        ->assertSee('MDF_100%')
        ->assertSee('MDFX100Y')
        ->set('active', '1')
        ->assertSee('Trabajo activo')
        ->assertDontSee('MDFX100Y');
});

it('pagina con los límites de la Action y vuelve a la primera página al cambiar filtros', function () {
    foreach (range(1, 16) as $number) {
        categoryManagementRecord(['name' => sprintf('Registro %02d', $number)]);
    }

    Livewire::actingAs(categoryManagementAdmin())->test('pages::administration.categories.index')
        ->assertSee('Registro 01')->assertDontSee('Registro 16')
        ->call('goToPage', 2)
        ->assertSee('Registro 16')->assertDontSee('Registro 01')
        ->set('search', 'Registro')
        ->assertSet('page', 1)
        ->call('goToPage', 2)
        ->set('filterType', 'material')
        ->assertSet('page', 1)
        ->call('goToPage', 2)
        ->set('active', '1')
        ->assertSet('page', 1)
        ->call('goToPage', 10000)
        ->assertSee(__('category-management.page_empty'))
        ->call('goToPage', 10001)
        ->assertDontSee('Registro 16')
        ->assertSee(__('category-management.retry'))
        ->call('goToPage', ['2'])
        ->assertSee(__('category-management.retry'))
        ->call('clearFilters')
        ->assertSee('Registro 01');
});

it('maneja parámetros de URL inválidos sin consultar una página fuera del rango', function (array $query) {
    $this->actingAs(categoryManagementAdmin())
        ->get(route('administration.categories.index', $query))
        ->assertOk()
        ->assertSee(__('category-management.retry'));
})->with([
    [['page' => 0]],
    [['page' => ['1']]],
    [['type' => 'invalid']],
    [['active' => 'true']],
    [['search' => str_repeat('x', 101)]],
]);

it('crea ambos tipos con estado inicial activo y restablece el formulario', function (string $type) {
    Livewire::actingAs(categoryManagementAdmin())->test('pages::administration.categories.index')
        ->call('openCreate')
        ->assertSee(__('category-management.name_required'))
        ->assertSee(__('category-management.type_required'))
        ->assertSee(__('category-management.description_optional'))
        ->assertSee(__('category-management.description_limit'))
        ->set('name', '  Nueva categoría  ')
        ->set('type', $type)
        ->set('description', '  ')
        ->call('createCategory')
        ->assertHasNoErrors()
        ->assertSet('name', '')
        ->assertSet('type', '')
        ->assertSet('description', '')
        ->assertSee(__('category-management.created'))
        ->assertSee('Nueva categoría');

    $this->assertDatabaseHas('categories', ['name' => 'Nueva categoría', 'type' => $type, 'description' => null, 'active' => true]);
})->with(['material', 'work_type']);

it('mantiene los errores por campo del contrato HTTP y conserva el formulario', function (array $input, array $errors) {
    categoryManagementRecord(['name' => 'Duplicada']);
    $this->actingAs(categoryManagementAdmin())
        ->postJson(route('admin.categories.store'), $input)
        ->assertUnprocessable()->assertJsonValidationErrors($errors)->assertJsonStructure(['message', 'errors']);

    $page = Livewire::test('pages::administration.categories.index')->call('openCreate');
    foreach ($input as $field => $value) {
        $page->set($field, $value);
    }
    $page->call('createCategory')->assertHasErrors($errors)->assertSet('created', false);
    foreach ($input as $field => $value) {
        $page->assertSet($field, $value);
    }

    $this->assertDatabaseCount('categories', 1);
})->with([
    [[], ['name', 'type']],
    [['name' => 'Duplicada', 'type' => 'material'], ['name']],
    [['name' => 'Nombre', 'type' => 'otro', 'description' => ['x']], ['type', 'description']],
    [['name' => str_repeat('a', 256), 'type' => 'material', 'description' => str_repeat('a', 2001)], ['name', 'description']],
]);

it('edita el nombre y conserva una descripción omitida incluso si cambió desde que se abrió el modal', function () {
    $category = categoryManagementRecord(['description' => 'Original']);
    $page = Livewire::actingAs(categoryManagementAdmin())->test('pages::administration.categories.show', ['category' => (string) $category->id])
        ->call('openEdit')
        ->assertSee(__('category-management.type_read_only'));

    $category->update(['description' => 'Edición concurrente']);
    $page->set('name', ' Nombre editado ')
        ->call('editCategory', ['type' => 'work_type', 'active' => false, 'id' => 100])
        ->assertHasNoErrors()
        ->assertSee('Nombre editado')
        ->assertSee(__('category-management.updated'));

    expect($category->fresh()->only(['name', 'type', 'active', 'description']))
        ->toBe(['name' => 'Nombre editado', 'type' => 'material', 'active' => true, 'description' => 'Edición concurrente']);

    $page->call('openEdit')->set('name', 'Edición cancelada')->call('cancelEdit')->call('editCategory');
    expect($category->fresh()->name)->toBe('Nombre editado');

    $page->call('openEdit')->set('description', '')->call('editCategory')->assertHasNoErrors();
    expect($category->fresh()->description)->toBeNull();
});

it('mantiene los errores de edición y permite corregirlos sin perder otros valores', function () {
    $category = categoryManagementRecord(['description' => 'Original']);
    categoryManagementRecord(['name' => 'Duplicada']);

    $page = Livewire::actingAs(categoryManagementAdmin())->test('pages::administration.categories.show', ['category' => (string) $category->id])
        ->call('openEdit')->set('name', 'Duplicada')->set('description', 'Cambio')
        ->call('editCategory')->assertHasErrors('name')->assertSet('description', 'Cambio')
        ->set('name', null)->set('description', ['x'])
        ->call('editCategory')->assertHasErrors(['name', 'description']);

    expect($category->fresh()->description)->toBe('Original');
    $page->set('name', 'Corregida')->set('description', null)->call('editCategory')->assertHasNoErrors();
    expect($category->fresh()->description)->toBeNull();
});

it('exige confirmación de estado, permite cancelarla y conserva asociaciones e idempotencia', function () {
    $category = categoryManagementRecord();
    $material = Material::create(['name' => 'Asociado histórico', 'active' => false]);
    $category->materials()->attach($material);

    $page = Livewire::actingAs(categoryManagementAdmin())->test('pages::administration.categories.show', ['category' => (string) $category->id])
        ->call('updateStatus')
        ->call('confirmStatus', false)
        ->assertSee($category->name)->assertSee(__('category-management.deactivate_warning'))
        ->call('cancelStatus')->call('updateStatus');

    expect($category->fresh()->active)->toBeTrue();
    $page->call('confirmStatus', false)->call('updateStatus')
        ->assertSee(__('category-management.deactivated'))
        ->assertSee($material->name)->assertSee(__('category-management.candidates_inactive'));
    expect($category->fresh()->active)->toBeFalse();
    $original = $category->fresh()->getRawOriginal();

    $page->call('confirmStatus', false)->call('updateStatus')->assertHasNoErrors();
    expect($category->fresh()->getRawOriginal())->toBe($original);
    $page->call('confirmStatus', true)
        ->assertSee(__('category-management.activate_warning'))
        ->call('updateStatus')->assertSee(__('category-management.activated'));
    expect($category->fresh()->active)->toBeTrue()
        ->and($category->materials()->count())->toBe(1);
});

it('mantiene la validación booleana estricta en HTTP y Livewire', function (mixed $value) {
    $category = categoryManagementRecord();
    $this->actingAs(categoryManagementAdmin())
        ->patchJson(route('admin.categories.status.update', $category), ['active' => $value])
        ->assertUnprocessable()->assertJsonValidationErrors('active');

    Livewire::test('pages::administration.categories.show', ['category' => (string) $category->id])
        ->call('confirmStatus', $value)->assertHasErrors('active')
        ->call('updateStatus');
    expect($category->fresh()->active)->toBeTrue();
})->with([['0'], [0], ['true'], [null], [[]]]);

it('mantiene la selección entre páginas y agrega solo al catálogo compatible', function (string $type) {
    $category = categoryManagementRecord(['type' => $type]);
    $catalog = $type === 'material' ? Material::class : WorkType::class;
    $relation = $type === 'material' ? $category->materials() : $category->workTypes();
    $otherCatalog = $type === 'material' ? WorkType::class : Material::class;
    $otherCatalog::create(['name' => 'Candidato incompatible', 'active' => true]);
    $existing = $catalog::create(['name' => 'Asociado inactivo', 'active' => false]);
    $alreadyLinked = $catalog::create(['name' => 'Asociado activo', 'active' => true]);
    $catalog::create(['name' => 'Inactivo sin asociación', 'active' => false]);
    $relation->attach([$existing->id, $alreadyLinked->id]);

    $ids = [];
    foreach (range(1, 16) as $number) {
        $ids[] = $catalog::create(['name' => sprintf('Candidato %02d', $number), 'active' => true])->id;
    }

    $page = Livewire::actingAs(categoryManagementAdmin())->test('pages::administration.categories.show', ['category' => (string) $category->id])
        ->assertSee('Asociado inactivo')->assertSee('Asociado activo')->assertSee('Candidato 01')
        ->assertSee(__('category-management.candidate_instructions.'.$type))
        ->assertDontSee('Inactivo sin asociación')->assertDontSee('Candidato incompatible')->assertDontSee('Candidato 16')
        ->set('selectedIds', [(string) $ids[0]])
        ->call('goToCandidatePage', 10001)->assertSee(__('category-management.retry'))
        ->call('goToCandidatePage', 2)
        ->assertSee('Candidato 16')->assertDontSee('Candidato 01')->assertSet('selectedIds', [(string) $ids[0]])
        ->set('selectedIds', [(string) $ids[0], (string) $ids[15]])
        ->call('addAssociations')->assertHasNoErrors()->assertSet('selectedIds', [])
        ->assertSee(__('category-management.added'));

    expect($relation->count())->toBe(4);
    $page->set('selectedIds', [(string) $ids[1]])->call('addAssociations')->assertHasNoErrors();
    expect($relation->count())->toBe(5);
})->with(['material', 'work_type']);

it('rechaza selecciones manipuladas, duplicadas, vacías o superiores al máximo', function (mixed $selection, string $error) {
    $category = categoryManagementRecord();
    Material::forceCreate(['id' => 1, 'name' => 'Disponible', 'active' => true]);
    WorkType::forceCreate(['id' => 900, 'name' => 'Incompatible', 'active' => true]);

    Livewire::actingAs(categoryManagementAdmin())->test('pages::administration.categories.show', ['category' => (string) $category->id])
        ->set('selectedIds', $selection)->call('addAssociations')
        ->assertHasErrors($error)->assertSet('notice', null);

    expect($category->materials()->count())->toBe(0)
        ->and($category->workTypes()->count())->toBe(0);
})->with([
    [[], 'material_ids'],
    ['1', 'material_ids'],
    [[true], 'material_ids.0'],
    [['1e0'], 'material_ids.0'],
    [['9223372036854775808'], 'material_ids.0'],
    [[0], 'material_ids.0'],
    [[1, '1'], 'material_ids.1'],
    [[900], 'material_ids.0'],
    [range(1, 101), 'material_ids'],
]);

it('refresca candidatos y conserva el lote al fallar de forma atómica', function () {
    $category = categoryManagementRecord();
    $linked = Material::create(['name' => 'Histórico conservado', 'active' => false]);
    $valid = Material::create(['name' => 'Vigente', 'active' => true]);
    $stale = Material::create(['name' => 'Ya no disponible', 'active' => true]);
    $category->materials()->attach($linked);
    $selection = [(string) $valid->id, (string) $stale->id];

    $page = Livewire::actingAs(categoryManagementAdmin())->test('pages::administration.categories.show', ['category' => (string) $category->id])
        ->assertSee($stale->name)->set('selectedIds', $selection);
    $stale->update(['active' => false]);

    $page->call('addAssociations')->assertHasErrors('material_ids.1')
        ->assertDontSee($stale->name)->assertSet('selectedIds', $selection)->assertSet('notice', null);
    expect($category->materials()->sole()->id)->toBe($linked->id);

    $category->update(['active' => false]);
    $page->set('selectedIds', [(string) $valid->id])->call('addAssociations')
        ->assertHasErrors('category')->assertSee($linked->name)->assertDontSee($valid->name);
    expect($category->materials()->sole()->id)->toBe($linked->id);
});

it('bloquea la manipulación del identificador de categoría', function () {
    $category = categoryManagementRecord();
    $other = categoryManagementRecord(['name' => 'Otro registro']);

    expect(fn () => Livewire::actingAs(categoryManagementAdmin())
        ->test('pages::administration.categories.show', ['category' => (string) $category->id])
        ->set('categoryId', (string) $other->id))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

it('rechaza consultas y métodos directos tras perder acceso sin escribir datos', function (string $loss) {
    $admin = categoryManagementAdmin();
    $category = categoryManagementRecord();
    $material = Material::create(['name' => 'Candidato', 'active' => true]);
    Livewire::actingAs($admin);
    $index = Livewire::test('pages::administration.categories.index')
        ->set('name', 'Creación rechazada')->set('type', 'material');
    $detail = Livewire::test('pages::administration.categories.show', ['category' => (string) $category->id])
        ->call('openEdit')->set('name', 'Edición rechazada')
        ->set('selectedIds', [(string) $material->id]);

    match ($loss) {
        'role' => $admin->removeRole('administrador'),
        'verification' => $admin->forceFill(['email_verified_at' => null])->save(),
        default => Role::findByName('administrador')->revokePermissionTo($loss),
    };
    Livewire::actingAs($admin->fresh());

    $index->call('createCategory')->assertStatus(403);
    (clone $detail)->call('editCategory')->assertStatus(403);
    (clone $detail)->call('addAssociations')->assertStatus(403);
    (clone $detail)->call('confirmStatus', false)->assertStatus(403);
    (clone $detail)->call('$refresh')->assertStatus(403);

    $this->assertDatabaseCount('categories', 1);
    expect($category->fresh()->name)->toBe($category->name)
        ->and($category->fresh()->active)->toBeTrue()
        ->and($category->materials()->count())->toBe(0);
})->with(['admin.access', 'categories.manage', 'role', 'verification']);
