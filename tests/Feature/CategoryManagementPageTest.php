<?php

use App\Actions\Categories\AddCategoryAssociations;
use App\Actions\Categories\CreateCategory;
use App\Actions\Categories\GetAdminCategoryDetail;
use App\Actions\Categories\ListAdminCategories;
use App\Actions\Categories\ListCategoryAssociationOptions;
use App\Actions\Categories\UpdateCategory;
use App\Actions\Categories\UpdateCategoryStatus;
use App\Models\Category;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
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

it('mantiene los indicadores globales al filtrar por pestaña, búsqueda, estado y página', function () {
    $admin = categoryManagementAdmin();

    foreach (range(1, 16) as $number) {
        categoryManagementRecord(['name' => sprintf('Lote material %02d', $number)]);
    }
    $work = categoryManagementRecord([
        'name' => 'Lote trabajo activo',
        'type' => 'work_type',
        'description' => 'Descripción del trabajo de prueba',
    ]);
    $inactive = categoryManagementRecord(['name' => 'Lote trabajo inactivo', 'type' => 'work_type', 'active' => false]);
    categoryManagementRecord(['name' => 'Fuera de la búsqueda']);

    $assertListing = static function (Testable $page, string $activeLabel): void {
        $dom = new DOMDocument;
        @$dom->loadHTML('<meta charset="UTF-8">'.$page->html());
        $xpath = new DOMXPath($dom);
        $tabs = '//div[@role="group" and @aria-label="'.__('category-management.type_filters').'"]';
        expect($xpath->query($tabs.'/button')->length)->toBe(3)
            ->and($xpath->query($tabs.'/button[@aria-pressed="true"]')->length)->toBe(1)
            ->and($xpath->evaluate('normalize-space('.$tabs.'/button[@aria-pressed="true"])'))->toBe($activeLabel);

        foreach (['total' => '19', 'active' => '18', 'inactive' => '1'] as $key => $count) {
            expect($xpath->evaluate('normalize-space(//dd[@data-category-total="'.$key.'"])'))->toBe($count);
        }
    };

    $page = Livewire::actingAs($admin)->test('pages::administration.categories.index');
    $assertListing($page, __('category-management.all_types'));

    $page->set('search', 'Lote')->set('active', '1')->set('filterType', 'material')
        ->call('goToPage', 2)
        ->assertSee('Lote material 16')
        ->assertDontSee('Lote material 01');
    $assertListing($page, __('category-management.materials_tab'));

    $page->set('filterType', 'work_type')
        ->assertSet('page', 1)
        ->assertSet('search', 'Lote')
        ->assertSet('active', '1')
        ->assertSee($work->name)
        ->assertDontSee($inactive->name)
        ->assertDontSee('Lote material 16');
    $assertListing($page, __('category-management.work_types_tab'));

    $dom = new DOMDocument;
    @$dom->loadHTML('<meta charset="UTF-8">'.$page->html());
    $xpath = new DOMXPath($dom);
    foreach (['tr[@*[name()="wire:key" and .="category-row-'.$work->id.'"]]', 'li[@*[name()="wire:key" and .="category-card-'.$work->id.'"]]'] as $row) {
        expect($xpath->evaluate('normalize-space(//'.$row.')'))->toContain($work->description);
    }

    $page->set('active', '0')->assertSee($inactive->name)
        ->assertSee(__('category-management.no_description'))
        ->assertDontSee($work->name);
    $assertListing($page, __('category-management.work_types_tab'));
});

it('deniega el agregado de categorías a un actor sin permisos de gestión', function () {
    $actor = User::factory()->create()->assignRole('usuario');

    expect(fn () => app(ListAdminCategories::class)->totals($actor))
        ->toThrow(AuthorizationException::class);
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

function categoryManagementSnapshot(string $html, string $component): string
{
    preg_match_all('/\bwire:snapshot="([^"]+)"/', $html, $matches);
    $snapshots = [];

    foreach ($matches[1] as $encoded) {
        $raw = html_entity_decode($encoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $snapshot = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);

        if (($snapshot['memo']['name'] ?? null) === $component) {
            $snapshots[] = $raw;
        }
    }

    expect($snapshots)->toHaveCount(1);

    return $snapshots[0];
}

function categoryManagementUpdate(string $snapshot, array $updates, array $calls): array
{
    return ['components' => [[
        'snapshot' => $snapshot,
        'updates' => $updates,
        'calls' => array_map(
            fn (array $call): array => ['path' => '', 'method' => $call[0], 'params' => $call[1] ?? []],
            $calls,
        ),
    ]]];
}

function categoryManagementPersistedState(): array
{
    $tables = [
        'categories' => DB::table('categories')->orderBy('id'),
        'materials' => DB::table('materials')->orderBy('id'),
        'work_types' => DB::table('work_types')->orderBy('id'),
        'category_material' => DB::table('category_material')->orderBy('category_id')->orderBy('material_id'),
        'category_work_type' => DB::table('category_work_type')->orderBy('category_id')->orderBy('work_type_id'),
    ];

    return array_map(fn (Builder $table): array => $table->get()->map(fn (object $row): array => (array) $row)->all(), $tables);
}

function categoryManagementQueries(Closure $operation): array
{
    $connection = (new Category)->getConnection();
    $wasLogging = $connection->logging();
    $offset = count($connection->getQueryLog());
    $connection->enableQueryLog();

    try {
        $result = $operation();

        return [$result, array_column(array_slice($connection->getQueryLog(), $offset), 'query')];
    } finally {
        if (! $wasLogging) {
            $connection->disableQueryLog();
            $connection->flushQueryLog();
        }
    }
}

it('rechaza :dataset al perder la sesión', function (
    bool $detail,
    array $preparation,
    array $preparedState,
    array $preparationUpdates,
    array $updates,
    array $calls,
    ?string $writeAction,
) {
    $admin = categoryManagementAdmin();
    $category = categoryManagementRecord(['description' => 'Descripción administrativa reservada']);
    $linked = Material::create(['name' => 'Vínculo administrativo histórico', 'active' => false]);
    $candidate = Material::create(['name' => 'Candidato administrativo disponible', 'active' => true]);
    $category->materials()->attach($linked);
    $component = 'pages::administration.categories.'.($detail ? 'show' : 'index');
    $url = $detail ? route('administration.categories.show', $category) : route('administration.categories.index');
    $sessionKey = auth()->guard('web')->getName();
    $initial = $this->withSession([$sessionKey => $admin->id, 'category_test_context' => $category->id])
        ->get($url)->assertOk()->assertSeeText($category->name);
    $markers = [$category->name, $category->description, $linked->name, $candidate->name];

    if ($detail) {
        $initial->assertSeeText($category->description)->assertSeeText($linked->name)->assertSeeText($candidate->name);
    }

    $cookie = $initial->getCookie(config('session.cookie'));
    expect($cookie)->not->toBeNull();
    $snapshot = categoryManagementSnapshot($initial->getContent(), $component);
    $initialMemo = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR)['memo'];
    expect($initialMemo['path'])->toBe(ltrim(parse_url($url, PHP_URL_PATH), '/'))
        ->and($initialMemo['method'])->toBe('GET');

    if ($writeAction === AddCategoryAssociations::class) {
        $preparationUpdates['selectedIds'] = [(string) $candidate->id];
    }

    $this->withCredentials()->withCookie($cookie->getName(), $cookie->getValue());
    $positive = $this->postJson(
        Livewire::getUpdateUri(),
        categoryManagementUpdate($snapshot, $preparationUpdates, $preparation),
        ['X-Livewire' => 'true'],
    )->assertOk()->assertSessionHas($sessionKey, $admin->id);

    $snapshot = $positive->json('components.0.snapshot');
    expect($snapshot)->toBeString()->not->toBeEmpty();
    $prepared = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);
    expect($prepared['memo'])->toMatchArray([
        'id' => $initialMemo['id'],
        'name' => $component,
        'path' => $initialMemo['path'],
        'method' => 'GET',
    ]);
    foreach ($preparedState as $property => $value) {
        expect($prepared['data'])->toHaveKey($property);
        expect($prepared['data'][$property])->toBe($value);
    }
    expect($positive->json('components.0.effects.html'))->toContain($category->name);

    if ($writeAction === AddCategoryAssociations::class) {
        expect($prepared['data']['selectedIds'][0])->toBe([(string) $candidate->id]);
    }

    if ($writeAction === CreateCategory::class) {
        expect(array_column($positive->json('components.0.effects.dispatches'), 'name'))->toContain('modal-show');
    }

    $before = categoryManagementPersistedState();
    $session = session();
    $session->forget($sessionKey);
    $session->save();
    $this->app['auth']->forgetGuards();
    Livewire::flushState();

    $protectedActions = $detail
        ? [GetAdminCategoryDetail::class, ListCategoryAssociationOptions::class]
        : [ListAdminCategories::class];

    if ($writeAction !== null) {
        $protectedActions[] = $writeAction;
    }

    foreach ($protectedActions as $action) {
        $mock = $this->mock($action);
        $mock->shouldNotReceive('execute');
        if ($action === ListAdminCategories::class) {
            $mock->shouldNotReceive('totals');
        }
    }

    [$response, $queries] = categoryManagementQueries(
        fn () => $this->postJson(
            Livewire::getUpdateUri(),
            categoryManagementUpdate($snapshot, $updates, $calls),
            ['X-Livewire' => 'true'],
        ),
    );

    $response->assertUnauthorized()->assertJsonMissingPath('components')
        ->assertSessionMissing($sessionKey)->assertSessionHas('category_test_context', $category->id);

    $publicResponse = json_encode($response->json(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    foreach ([...$markers, ...array_filter($updates, is_string(...))] as $marker) {
        expect($publicResponse)->not->toContain($marker);
    }

    expect(implode("\n", $queries))->not->toMatch('/\b(categories|materials|work_types|category_material|category_work_type)\b/i');
    expect(categoryManagementPersistedState())->toBe($before);
})->with([
    'la actualización del listado de categorías' => [
        false, [], ['page' => 1, 'search' => 'Catálogo de prueba'], ['search' => 'Catálogo de prueba'],
        ['search' => 'Catálogo'], [], null,
    ],
    'la actualización del detalle de categoría' => [
        true, [['goToCandidatePage', [1]]], ['candidatePage' => 1], [], [], [['goToCandidatePage', [2]]], null,
    ],
    'la creación de una categoría' => [
        false, [['openCreate']], ['created' => false, 'name' => ''], [],
        ['name' => 'Creación sin sesión', 'type' => 'material', 'description' => 'Descripción nueva'],
        [['createCategory']], CreateCategory::class,
    ],
    'la edición de una categoría' => [
        true, [['openEdit']], ['editing' => true, 'originalDescription' => 'Descripción administrativa reservada'], [],
        ['name' => 'Edición sin sesión', 'description' => 'Descripción reemplazada'], [['editCategory']], UpdateCategory::class,
    ],
    'un cambio de estado confirmado' => [
        true, [['confirmStatus', [false]]], ['pendingStatus' => false], [], [], [['updateStatus']], UpdateCategoryStatus::class,
    ],
    'la incorporación de asociaciones' => [
        true, [['goToCandidatePage', [1]]], ['candidatePage' => 1], [], [], [['addAssociations']], AddCategoryAssociations::class,
    ],
]);

function categoryManagementQueryFailure(): QueryException
{
    return new QueryException(
        'testing',
        'select rf16_columna_privada from rf16_tabla_privada',
        [],
        new RuntimeException('rf16_diagnostico_privado'),
    );
}

function categoryManagementAssertPublicFailure(Testable $page, QueryException $failure, string $message): void
{
    $page->assertSee(__("category-management.$message"));
    $publicPayload = json_encode([$page->html(), $page->snapshot, $page->effects], JSON_THROW_ON_ERROR);
    foreach ([$failure->getSql(), 'rf16_columna_privada', 'rf16_tabla_privada', 'rf16_diagnostico_privado'] as $privateValue) {
        expect($publicPayload)->not->toContain($privateValue);
    }

    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(fn (QueryException $reported): bool => $reported === $failure);
}

function categoryManagementWithoutWrites(Closure $operation): Testable
{
    [$page, $queries] = categoryManagementQueries($operation);
    expect(implode("\n", $queries))->not->toMatch('/\b(insert\s+into|update|delete\s+from|replace\s+into)\s+[`"\[]?(categories|materials|work_types|category_material|category_work_type)\b/i');

    return $page;
}

function categoryManagementWriteFailure(Testable $page, string $operation, QueryException $failure, string $field, string $success): void
{
    categoryManagementWithoutWrites(fn () => $page->call($operation));
    categoryManagementAssertPublicFailure($page, $failure, 'save_error');
    $page->assertHasErrors($field)->assertDontSee(__("category-management.$success"))->assertNotDispatched('modal-close');
}

it('reporta un fallo del listado y reintenta con los mismos filtros', function () {
    Exceptions::fake();
    $admin = categoryManagementAdmin();
    foreach (range(1, 15) as $number) {
        categoryManagementRecord(['name' => sprintf('Muestra RF16 %02d', $number)]);
    }
    $category = categoryManagementRecord(['name' => 'Muestra RF16 16']);

    $failure = categoryManagementQueryFailure();
    $query = ['search' => 'Muestra RF16', 'type' => 'material', 'active' => '1', 'page' => '2'];
    $filters = ['search' => 'Muestra RF16', 'page' => '2', 'type' => 'material', 'active' => '1'];
    $before = categoryManagementPersistedState();
    $realAction = app(ListAdminCategories::class);
    $action = $this->mock(ListAdminCategories::class);
    $action->shouldReceive('execute')->once()->with($admin, $filters)->ordered()->andThrow($failure);
    $action->shouldReceive('execute')->once()->with($admin, $filters)->ordered()
        ->andReturnUsing($realAction->execute(...));
    $action->shouldReceive('totals')->once()->with($admin)->ordered()
        ->andReturnUsing($realAction->totals(...));

    $page = categoryManagementWithoutWrites(
        fn () => Livewire::actingAs($admin)->withQueryParams($query)->test('pages::administration.categories.index'),
    );
    categoryManagementAssertPublicFailure($page, $failure, 'read_error');
    $page->assertSee(__('category-management.retry'))
        ->assertDontSee($category->name)
        ->assertDontSee(__('category-management.empty'))
        ->assertDontSee(__('category-management.search_empty'))
        ->assertDontSee(__('category-management.filters_empty'))
        ->assertDontSee(__('category-management.page_empty'))
        ->assertSet('search', 'Muestra RF16')->assertSet('filterType', 'material')
        ->assertSet('active', '1')->assertSet('page', '2')->assertSet('created', false);

    expect(categoryManagementPersistedState())->toBe($before);

    categoryManagementWithoutWrites(fn () => $page->call('$refresh'))->assertSee($category->name)
        ->assertSeeHtml('data-category-total="total"')
        ->assertDontSee(__('category-management.read_error'))->assertDontSee(__('category-management.retry'))
        ->assertSet('search', 'Muestra RF16')->assertSet('filterType', 'material')
        ->assertSet('active', '1')->assertSet('page', '2');
    expect(categoryManagementPersistedState())->toBe($before);
});

it('reporta un fallo del detalle sin consultar candidatos y permite reintentar', function () {
    Exceptions::fake();
    $admin = categoryManagementAdmin();
    $category = categoryManagementRecord(['description' => 'Descripción del detalle RF16']);
    $linked = Material::create(['name' => 'Vínculo histórico RF16', 'active' => false]);
    $candidate = Material::create(['name' => 'Candidato recuperado RF16', 'active' => true]);
    $category->materials()->attach($linked);
    $id = (string) $category->id;
    $failure = categoryManagementQueryFailure();
    $before = categoryManagementPersistedState();

    $realDetail = app(GetAdminCategoryDetail::class);
    $realCandidates = app(ListCategoryAssociationOptions::class);
    $detail = $this->mock(GetAdminCategoryDetail::class);
    $candidates = $this->mock(ListCategoryAssociationOptions::class);
    $detail->shouldReceive('execute')->once()->with($admin, $id)->globally()->ordered()->andThrow($failure);
    $detail->shouldReceive('execute')->once()->with($admin, $id)->globally()->ordered()
        ->andReturnUsing($realDetail->execute(...));
    $candidates->shouldReceive('execute')->once()->with($admin, $id, ['page' => 1])->globally()->ordered()
        ->andReturnUsing($realCandidates->execute(...));

    $page = categoryManagementWithoutWrites(
        fn () => Livewire::actingAs($admin)->test('pages::administration.categories.show', ['category' => $id]),
    );
    categoryManagementAssertPublicFailure($page, $failure, 'read_error');
    $page->assertSee(__('category-management.retry'))->assertDontSee($category->name)
        ->assertDontSee($category->description)->assertDontSee($linked->name)->assertDontSee($candidate->name)
        ->assertDontSeeHtml('wire:submit="addAssociations"')
        ->assertSet('categoryId', $id)->assertSet('candidatePage', 1)->assertSet('notice', null);
    expect(categoryManagementPersistedState())->toBe($before);

    categoryManagementWithoutWrites(fn () => $page->call('goToCandidatePage', 1))
        ->assertSee($category->name)->assertSee($category->description)
        ->assertSee($linked->name)->assertSee($candidate->name)
        ->assertDontSee(__('category-management.read_error'))->assertDontSee(__('category-management.retry'));
    expect(categoryManagementPersistedState())->toBe($before);
});

it('conserva el detalle si falla la carga de candidatos y permite reintentar', function () {
    Exceptions::fake();
    $admin = categoryManagementAdmin();
    $category = categoryManagementRecord(['description' => 'Descripción disponible RF16']);
    $linked = Material::create(['name' => 'Vínculo disponible RF16', 'active' => false]);
    $candidate = Material::create(['name' => 'Candidato tras reintento RF16', 'active' => true]);
    $category->materials()->attach($linked);
    $id = (string) $category->id;
    $failure = categoryManagementQueryFailure();
    $before = categoryManagementPersistedState();

    $realCandidates = app(ListCategoryAssociationOptions::class);
    $candidates = $this->mock(ListCategoryAssociationOptions::class);
    $candidates->shouldReceive('execute')->once()->with($admin, $id, ['page' => 1])->ordered()->andThrow($failure);
    $candidates->shouldReceive('execute')->once()->with($admin, $id, ['page' => 1])->ordered()
        ->andReturnUsing($realCandidates->execute(...));

    $page = categoryManagementWithoutWrites(
        fn () => Livewire::actingAs($admin)->test('pages::administration.categories.show', ['category' => $id]),
    );
    categoryManagementAssertPublicFailure($page, $failure, 'read_error');
    $page->assertSee(__('category-management.retry'))->assertSee($category->name)
        ->assertSee($category->description)->assertSee($linked->name)->assertDontSee($candidate->name)
        ->assertDontSeeHtml('wire:submit="addAssociations"')
        ->assertSet('candidatePage', 1)->assertSet('selectedIds', [])->assertSet('notice', null);
    expect(categoryManagementPersistedState())->toBe($before);

    categoryManagementWithoutWrites(fn () => $page->call('goToCandidatePage', 1))
        ->assertSee($linked->name)->assertSee($candidate->name)
        ->assertSeeHtml('wire:submit="addAssociations"')
        ->assertDontSee(__('category-management.read_error'))->assertDontSee(__('category-management.retry'));
    expect(categoryManagementPersistedState())->toBe($before);
});

it('conserva los campos y permite reintentar una creación tras un fallo de BD', function () {
    Exceptions::fake();
    $admin = categoryManagementAdmin();
    $failure = categoryManagementQueryFailure();
    $name = 'Categoría nueva RF16';
    $description = 'Descripción nueva RF16';
    $before = categoryManagementPersistedState();

    $realAction = app(CreateCategory::class);
    $action = $this->mock(CreateCategory::class);
    $action->shouldReceive('execute')->once()->with($admin, $name, 'material', $description)->ordered()->andThrow($failure);
    $action->shouldReceive('execute')->once()->with($admin, $name, 'material', $description)->ordered()
        ->andReturnUsing($realAction->execute(...));

    $page = Livewire::actingAs($admin)->test('pages::administration.categories.index')->call('openCreate')
        ->assertDispatched('modal-show', name: 'create-category')
        ->set('name', $name)->set('type', 'material')->set('description', $description);
    categoryManagementWriteFailure($page, 'createCategory', $failure, 'operation', 'created');
    $page->assertSet('name', $name)->assertSet('type', 'material')
        ->assertSet('description', $description)->assertSet('created', false);
    expect(categoryManagementPersistedState())->toBe($before);

    $page->call('createCategory')->assertHasNoErrors()->assertDontSee(__('category-management.save_error'))
        ->assertSet('name', '')->assertSet('type', '')->assertSet('description', '')
        ->assertSet('created', true)->assertDispatched('modal-close', name: 'create-category')
        ->assertSee(__('category-management.created'));
    $this->assertDatabaseCount('categories', 1);
    $this->assertDatabaseHas('categories', ['name' => $name, 'type' => 'material', 'description' => $description, 'active' => true]);
});

it('conserva la edición abierta y permite reintentar tras un fallo de BD', function () {
    Exceptions::fake();
    $admin = categoryManagementAdmin();
    $category = categoryManagementRecord(['description' => 'Descripción original RF16']);
    $linked = Material::create(['name' => 'Vínculo de edición RF16', 'active' => false]);
    $category->materials()->attach($linked);
    $failure = categoryManagementQueryFailure();
    $changes = ['name' => 'Nombre editado RF16', 'description' => 'Descripción editada RF16'];
    $before = categoryManagementPersistedState();

    $realAction = app(UpdateCategory::class);
    $action = $this->mock(UpdateCategory::class);
    $arguments = [$admin, Mockery::on(fn (Category $target): bool => $target->is($category)), $changes];
    $action->shouldReceive('execute')->once()->with(...$arguments)->ordered()->andThrow($failure);
    $action->shouldReceive('execute')->once()->with(...$arguments)->ordered()->andReturnUsing($realAction->execute(...));

    $page = Livewire::actingAs($admin)->test('pages::administration.categories.show', ['category' => (string) $category->id])
        ->call('openEdit')->assertDispatched('modal-show', name: 'edit-category')
        ->set('name', $changes['name'])->set('description', $changes['description']);
    categoryManagementWriteFailure($page, 'editCategory', $failure, 'editOperation', 'updated');
    $page->assertSet('editing', true)->assertSet('name', $changes['name'])->assertSet('description', $changes['description'])
        ->assertSet('originalDescription', $category->description)->assertSet('notice', null);
    expect(categoryManagementPersistedState())->toBe($before);

    $page->call('editCategory')->assertHasNoErrors()->assertDontSee(__('category-management.save_error'))
        ->assertSet('editing', false)->assertDispatched('modal-close', name: 'edit-category')
        ->assertSet('notice', 'updated')->assertSee(__('category-management.updated'));
    expect($category->fresh()->only(['name', 'description']))->toBe($changes);
    expect(categoryManagementPersistedState()['category_material'])->toBe($before['category_material']);
});

it('conserva la confirmación de estado y permite reintentar tras un fallo de BD', function () {
    Exceptions::fake();
    $admin = categoryManagementAdmin();
    $category = categoryManagementRecord();
    $linked = Material::create(['name' => 'Vínculo de estado RF16', 'active' => false]);
    $category->materials()->attach($linked);
    $failure = categoryManagementQueryFailure();
    $before = categoryManagementPersistedState();

    $realAction = app(UpdateCategoryStatus::class);
    $action = $this->mock(UpdateCategoryStatus::class);
    $arguments = [$admin, Mockery::on(fn (Category $target): bool => $target->is($category)), false];
    $action->shouldReceive('execute')->once()->with(...$arguments)->ordered()->andThrow($failure);
    $action->shouldReceive('execute')->once()->with(...$arguments)->ordered()->andReturnUsing($realAction->execute(...));

    $page = Livewire::actingAs($admin)->test('pages::administration.categories.show', ['category' => (string) $category->id])
        ->call('confirmStatus', false)->assertDispatched('modal-show', name: 'category-status');
    categoryManagementWriteFailure($page, 'updateStatus', $failure, 'statusOperation', 'deactivated');
    $page->assertSet('pendingStatus', false)->assertSet('notice', null)->assertSee($linked->name);
    expect(categoryManagementPersistedState())->toBe($before);

    $page->call('updateStatus')->assertHasNoErrors()->assertDontSee(__('category-management.save_error'))
        ->assertSet('pendingStatus', null)->assertDispatched('modal-close', name: 'category-status')
        ->assertSet('notice', 'deactivated')->assertSee(__('category-management.deactivated'))->assertSee($linked->name);
    expect($category->fresh()->active)->toBeFalse();
    expect(categoryManagementPersistedState()['category_material'])->toBe($before['category_material']);
});

it('revierte el lote de asociaciones cuando falla la lectura posterior a insertar', function () {
    Exceptions::fake();
    $category = categoryManagementRecord();
    $linked = Material::create(['name' => 'Vínculo histórico del lote RF16', 'active' => false]);
    $category->materials()->attach($linked);
    $candidates = collect(range(1, 16))->map(
        fn (int $number): Material => Material::create(['name' => sprintf('Candidato de lote RF16 %02d', $number), 'active' => true]),
    );
    $candidateIds = [$candidates->first()->id, $candidates->last()->id];
    $selection = array_map(strval(...), $candidateIds);
    $before = categoryManagementPersistedState();

    $page = Livewire::actingAs(categoryManagementAdmin())
        ->test('pages::administration.categories.show', ['category' => (string) $category->id])
        ->assertSee($candidates->first()->name)
        ->set('selectedIds', [$selection[0]])->call('goToCandidatePage', 2)
        ->assertSee($candidates->last()->name)->set('selectedIds', $selection);

    $connection = $category->getConnection();
    $outerTransactionLevel = $connection->transactionLevel();
    $queryLogOffset = count($connection->getQueryLog());
    $failure = categoryManagementQueryFailure();
    $armed = true;
    $injected = 0;
    $connection->beforeExecuting(function (string $sql, array $bindings, Connection $connection) use (
        &$armed, &$injected, $failure, $outerTransactionLevel, $queryLogOffset, $category, $candidateIds,
    ): void {
        if (! $armed || $connection->transactionLevel() <= $outerTransactionLevel) {
            return;
        }

        $normalized = str_replace(['`', '"', '[', ']'], '', strtolower($sql));
        if (! str_starts_with($normalized, 'select ') || ! str_contains($normalized, 'inner join category_material')) {
            return;
        }

        $inserts = array_values(array_filter(
            array_slice($connection->getQueryLog(), $queryLogOffset),
            fn (array $query): bool => (bool) preg_match('/^insert into [`"\[]?category_material\b/i', $query['query']),
        ));
        expect($inserts)->toHaveCount(1);
        expect($connection->transactionLevel())->toBe($outerTransactionLevel + 1);
        expect($inserts[0]['bindings'])->toBe([$category->id, $candidateIds[0], $category->id, $candidateIds[1]]);
        expect($bindings)->toBe([$category->id]);
        $armed = false;
        $injected++;

        throw $failure;
    });

    try {
        categoryManagementQueries(fn () => $page->call('addAssociations'));
    } finally {
        $armed = false;
    }

    expect($injected)->toBe(1);
    expect($connection->transactionLevel())->toBe($outerTransactionLevel);
    categoryManagementAssertPublicFailure($page, $failure, 'save_error');
    $page->assertHasErrors('associationOperation')->assertDontSee(__('category-management.added'))
        ->assertSet('notice', null)->assertSet('selectedIds', $selection)->assertSet('candidatePage', 2)
        ->assertSee($linked->name);
    expect(categoryManagementPersistedState())->toBe($before);
    expect($category->materials()->pluck('materials.id')->all())->toBe([$linked->id]);

    $page->call('addAssociations')->assertHasNoErrors()->assertDontSee(__('category-management.save_error'))
        ->assertSee(__('category-management.added'))->assertSee($linked->name)
        ->assertSet('notice', 'added')->assertSet('selectedIds', [])->assertSet('candidatePage', 1);
    expect($category->materials()->orderBy('materials.id')->pluck('materials.id')->all())->toBe([$linked->id, ...$candidateIds]);
    expect($injected)->toBe(1);
});

it('edita y cambia el estado desde el listado con el interruptor y los modales', function () {
    $category = categoryManagementRecord(['name' => 'Maderas', 'type' => 'material', 'description' => 'Tableros']);

    $page = Livewire::actingAs(categoryManagementAdmin())->test('pages::administration.categories.index')
        ->assertSeeHtml('data-category-type="material"')
        ->assertSeeHtml('data-status-switch="'.$category->id.'"')
        ->assertSeeHtml('role="switch"')
        ->assertSeeHtml('data-action="edit"');

    $page->call('openEdit', $category->id)
        ->assertSet('name', 'Maderas')
        ->set('name', 'Maderas y tableros')
        ->call('editCategory')
        ->assertHasNoErrors()
        ->assertSee(__('category-management.updated'))
        ->assertSee('Maderas y tableros');
    expect($category->fresh()->name)->toBe('Maderas y tableros');

    $page->call('confirmStatus', $category->id, false)
        ->assertSee(__('category-management.deactivate_prompt', ['name' => 'Maderas y tableros']))
        ->call('updateStatus')
        ->assertSee(__('category-management.deactivated'));
    expect($category->fresh()->active)->toBeFalse();

    expect(fn () => $page->set('statusId', $category->id))->toThrow(CannotUpdateLockedPropertyException::class);
});
