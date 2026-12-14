<?php

use App\Actions\Users\ListAdminUsers;
use App\Http\Responses\AdminPagination;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function adminUsersPageActor(): User
{
    return User::factory()->create()->assignRole('administrador');
}

function isAdminUsersListingQuery(QueryExecuted $query): bool
{
    $queriesUsers = preg_match('/\bfrom\s+["\x60]?users\b/i', $query->sql) === 1;
    $isListing = str_contains($query->sql, 'email_verified_at') || str_contains($query->sql, 'count(*)');

    return $queriesUsers && $isListing;
}

/**
 * @return array{raw: string, data: array<string, mixed>}
 */
function adminUsersPageSnapshot(string $html): array
{
    preg_match_all('/\bwire:snapshot="([^"]+)"/', $html, $matches);

    foreach ($matches[1] as $attribute) {
        $raw = html_entity_decode($attribute, ENT_QUOTES, 'UTF-8');
        $snapshot = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);

        if (($snapshot['memo']['name'] ?? null) === 'pages::administration.users.index') {
            return ['raw' => $raw, 'data' => $snapshot['data']];
        }
    }

    throw new RuntimeException('No se encontró el snapshot del listado administrativo de usuarios.');
}

it('autoriza la ruta visual antes de ejecutar la Action', function (string $profile, int $status) {
    $this->mock(ListAdminUsers::class)->shouldNotReceive('execute', 'totals');

    $actor = match ($profile) {
        'visitante' => null,
        'sin verificar' => User::factory()->unverified()->create()->assignRole('administrador'),
        'usuario común' => User::factory()->create()->assignRole('usuario'),
        'permisos directos' => User::factory()->create()->givePermissionTo('admin.access', 'users.view'),
        default => adminUsersPageActor(),
    };

    if (in_array($profile, ['admin.access', 'users.view'], true)) {
        Role::findByName('administrador')->revokePermissionTo($profile);
    }

    if ($actor !== null) {
        $this->actingAs($actor);
    }

    $response = $this->get(route('administration.users.index'))->assertStatus($status);

    if ($profile === 'visitante') {
        $response->assertRedirect(route('login'));
    }

    if ($profile === 'sin verificar') {
        $response->assertRedirect(route('verification.notice'));
    }
})->with([
    ['visitante', 302],
    ['sin verificar', 302],
    ['usuario común', 403],
    ['permisos directos', 403],
    ['admin.access', 403],
    ['users.view', 403],
]);

it('renderiza la proyección del listado y mantiene los registros fuera del snapshot', function () {
    $actor = adminUsersPageActor();
    $registered = User::factory()->create([
        'name' => 'Muestra Clara',
        'last_name' => 'Muestra Varela',
        'created_at' => '2024-01-19 12:00:00',
        'email' => 'cuenta-listado@example.test',
        'remember_token' => 'token-de-prueba-privado',
    ])->assignRole('usuario', 'administrador');
    $withoutDate = User::factory()->unverified()->create(['name' => 'Cuenta sin fecha']);
    $withoutDate->timestamps = false;
    $withoutDate->forceFill(['created_at' => null])->save();

    $response = $this->actingAs($actor)
        ->get(route('administration.users.index'))
        ->assertOk()
        ->assertSeeText(__('administration.users'))
        ->assertDontSeeText(__('administration.back'))
        ->assertSee('wire:key="user-row-'.$registered->id.'"', false)
        ->assertSeeText($registered->email)
        ->assertSeeText('administrador, usuario')
        ->assertSeeText(__('administration.no_roles'))
        ->assertSeeText($registered->name)
        ->assertSeeText($registered->last_name)
        ->assertSeeText('19/01/2024')
        ->assertSeeText(__('administration.verified'))
        ->assertSeeText($withoutDate->name)
        ->assertSeeText(__('administration.date_unavailable'))
        ->assertSeeText(__('administration.unverified'));

    $snapshot = adminUsersPageSnapshot($response->getContent());
    $defaults = ['search' => '', 'verified' => '', 'page' => 1, 'sortColumn' => 'created_at', 'sortDirection' => 'desc'];
    expect($snapshot['data'])->toEqual($defaults)
        ->and($snapshot['raw'])->not->toContain($registered->email, $registered->last_name, 'administrador, usuario');

    $update = $this->postJson(Livewire::getUpdateUri(), [
        'components' => [[
            'snapshot' => $snapshot['raw'],
            'updates' => ['search' => 'Muestra Clara'],
            'calls' => [],
        ]],
    ], ['X-Livewire' => 'true'])->assertOk();

    $updatedSnapshot = json_decode($update->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR);
    expect($updatedSnapshot['data'])->toEqual(['search' => 'Muestra Clara', ...array_diff_key($defaults, ['search' => true])])
        ->and($update->json('components.0.snapshot'))->not->toContain($registered->email, $registered->last_name, 'administrador, usuario')
        ->and($update->json('components.0.effects.html'))->toContain($registered->last_name, $registered->email, 'administrador, usuario');

    foreach ([$registered->password, $registered->remember_token, 'users.view', 'admin.access'] as $privateValue) {
        expect($privateValue)->not->toBeEmpty()
            ->and($response->getContent())->not->toContain($privateValue)
            ->and($update->getContent())->not->toContain($privateValue)
            ->and($update->json('components.0.effects.html'))->not->toContain($privateValue);
    }
});

it('pagina quince usuarios y vuelve a la primera página al cambiar criterios', function () {
    $actor = adminUsersPageActor();
    $users = User::factory()->count(16)->create([
        'last_name' => 'Lote Paginable',
        'created_at' => '2024-02-12 12:00:00',
    ]);
    $first = $users->first();
    $last = $users->last();

    $page = Livewire::actingAs($actor)->test('pages::administration.users.index')
        ->set('search', 'Lote Paginable')
        ->assertSee('wire:key="user-row-'.$last->id.'"', false)
        ->assertDontSee('wire:key="user-row-'.$first->id.'"', false)
        ->assertSee(__('administration.page', ['current' => 1, 'last' => 2]))
        ->call('goToPage', 2)
        ->assertSee('wire:key="user-row-'.$first->id.'"', false)
        ->assertDontSee('wire:key="user-row-'.$last->id.'"', false);

    $page->set('verified', '1')->assertSet('page', 1)
        ->call('goToPage', 2)
        ->set('search', 'Lote')->assertSet('page', 1);
});

it('busca por nombre o apellido y distingue el filtro cero de Todos', function () {
    $actor = adminUsersPageActor();
    $verified = User::factory()->create(['name' => 'Muestra Clara', 'last_name' => 'Paredes']);
    $unverified = User::factory()->unverified()->create(['name' => 'Muestra Silvia', 'last_name' => 'Benítez']);

    $page = Livewire::actingAs($actor)->test('pages::administration.users.index')
        ->set('search', 'Paredes')
        ->assertSee($verified->name)->assertDontSee($unverified->name)
        ->set('search', 'Muestra')
        ->assertSee($verified->name)->assertSee($unverified->name)
        ->set('verified', '1')
        ->assertSee($verified->name)->assertDontSee($unverified->name)
        ->set('verified', '0')
        ->assertSet('verified', '0')
        ->assertSee($unverified->name)->assertDontSee($verified->name)
        ->set('verified', 0)
        ->assertSet('verified', 0)
        ->assertSee($unverified->name)->assertDontSee($verified->name)
        ->set('verified', false)
        ->assertSee($unverified->name)->assertDontSee($verified->name)
        ->set('verified', true)
        ->assertSee($verified->name)->assertDontSee($unverified->name)
        ->set('verified', '0')
        ->assertSee($unverified->name)->assertDontSee($verified->name);

    $page->call('goToPage', 2)->call('clearFilters')
        ->assertSet('search', '')->assertSet('verified', '')->assertSet('page', 1)
        ->assertSee($verified->name)->assertSee($unverified->name);
});

it('restaura los criterios de la URL y permite recuperar una página válida sin resultados', function () {
    $actor = adminUsersPageActor();
    $user = User::factory()->unverified()->create(['name' => 'Muestra recuperable']);
    $query = ['search' => 'recuperable', 'verified' => '0', 'page' => (string) AdminPagination::MAX_PAGE];

    $response = $this->actingAs($actor)->get(route('administration.users.index', $query))
        ->assertOk()
        ->assertSeeText(__('administration.page_empty'))
        ->assertSeeText(__('administration.first'))
        ->assertDontSeeText($user->name);

    expect(adminUsersPageSnapshot($response->getContent())['data'])->toEqual($query + ['sortColumn' => 'created_at', 'sortDirection' => 'desc']);

    Livewire::actingAs($actor)->withQueryParams($query)->test('pages::administration.users.index')
        ->call('goToPage', 1)
        ->assertSee($user->name);
});

it('rechaza filtros de URL inválidos antes de consultar el listado', function (array $query) {
    $actor = adminUsersPageActor();

    DB::listen(function (QueryExecuted $query): void {
        expect(isAdminUsersListingQuery($query))->toBeFalse();
    });

    $this->actingAs($actor)->get(route('administration.users.index', $query))
        ->assertOk()
        ->assertSeeText(__('administration.invalid_filters'));
})->with([
    'búsqueda estructurada' => [['search' => ['Ana']]],
    'campo de orden sensible' => [['sort_by' => 'password']],
    'dirección de orden inválida' => [['sort_direction' => 'invalid']],
    'verificación desconocida' => [['verified' => 'true']],
    'página decimal' => [['page' => '1.5']],
    'página por encima del máximo' => [['page' => AdminPagination::MAX_PAGE + 1]],
]);

it('deshabilita avanzar al alcanzar el máximo aunque existan más resultados', function () {
    $actor = adminUsersPageActor();
    $maximum = AdminPagination::MAX_PAGE;
    $pageSize = 15;
    $rows = [['id' => 888, 'name' => 'Última página permitida', 'last_name' => 'Varela', 'email' => 'muestra@example.test', 'roles' => [], 'is_verified' => true, 'created_at' => null]];
    $this->partialMock(ListAdminUsers::class)->shouldReceive('execute')
        ->once()->with($actor, ['search' => '', 'page' => (string) $maximum, 'sort_by' => 'created_at', 'sort_direction' => 'desc'])
        ->andReturn(new LengthAwarePaginator($rows, ($maximum + 1) * $pageSize, $pageSize, $maximum));

    $html = $this->actingAs($actor)->get(route('administration.users.index', ['page' => $maximum]))
        ->assertOk()
        ->assertSeeText(__('administration.page', ['current' => $maximum, 'last' => $maximum]))
        ->getContent();

    $next = $maximum + 1;
    $pattern = '~<button\b(?=[^>]*\bwire:click="goToPage\('.$next.'\)")(?=[^>]*\sdisabled(?:[=\s>]))[^>]*>~';

    expect(preg_match($pattern, $html))->toBe(1);
});

it('rechaza actualizaciones inválidas y recupera el listado al limpiar', function (string $property, mixed $value) {
    $actor = adminUsersPageActor();
    $record = User::factory()->create(['name' => 'Cuenta visible al limpiar']);
    $page = Livewire::actingAs($actor)->test('pages::administration.users.index')
        ->assertOk()
        ->assertSee($record->name);

    $listingQueries = 0;
    DB::listen(function (QueryExecuted $query) use (&$listingQueries): void {
        if (isAdminUsersListingQuery($query)) {
            $listingQueries++;
        }
    });

    $page->set($property, $value)
        ->assertSee(__('administration.invalid_filters'))
        ->assertDontSee($record->name);

    expect($listingQueries)->toBe(0);

    $page->call('clearFilters')
        ->assertDontSee(__('administration.invalid_filters'))
        ->assertSet('page', 1)
        ->assertSee($record->name);

    expect($listingQueries)->toBeGreaterThan(0);
})->with([
    'búsqueda booleana' => ['search', true],
    'búsqueda larga' => ['search', str_repeat('a', 101)],
    'verificación estructurada' => ['verified', ['0']],
    'verificación decimal' => ['verified', 0.5],
    'campo de orden sensible' => ['sortColumn', 'password'],
    'campo de orden estructurado' => ['sortColumn', ['name']],
    'dirección de orden inválida' => ['sortDirection', 'invalid'],
    'página booleana' => ['page', true],
    'página decimal' => ['page', 1.5],
    'página estructurada' => ['page', [1]],
    'página cero' => ['page', 0],
    'página sobre el máximo' => ['page', AdminPagination::MAX_PAGE + 1],
]);

it('distingue la ausencia general de usuarios de un filtro sin coincidencias', function () {
    $actor = adminUsersPageActor();

    Livewire::actingAs($actor)->test('pages::administration.users.index')
        ->set('search', 'Búsqueda sin coincidencias')
        ->assertSee(__('administration.filtered_empty'))
        ->assertDontSee(__('administration.empty'));

    $this->partialMock(ListAdminUsers::class)->shouldReceive('execute')
        ->once()->with($actor, ['search' => '', 'page' => 1, 'sort_by' => 'created_at', 'sort_direction' => 'desc'])
        ->andReturn(new LengthAwarePaginator([], 0, 15, 1));

    Livewire::actingAs($actor)->test('pages::administration.users.index')
        ->assertSee(__('administration.empty'))
        ->assertDontSee(__('administration.filtered_empty'));
});

it('reporta un fallo de consulta y permite reintentar con los mismos criterios', function () {
    Exceptions::fake();
    $actor = adminUsersPageActor();
    $failure = new QueryException('testing', 'select detalle_interno from users', [], new RuntimeException('fallo simulado'));
    $query = ['search' => 'Muestra', 'verified' => '0'];
    $filters = ['search' => 'Muestra', 'page' => 1, 'sort_by' => 'created_at', 'sort_direction' => 'desc', 'verified' => '0'];
    $rows = [['id' => 887, 'name' => 'Muestra recuperada', 'last_name' => 'Varela', 'email' => 'muestra@example.test', 'roles' => [], 'is_verified' => false, 'created_at' => null]];
    $action = $this->partialMock(ListAdminUsers::class);
    $action->shouldReceive('execute')->once()->with($actor, $filters)->ordered()->andThrow($failure);
    $action->shouldReceive('execute')->once()->with($actor, $filters)->ordered()
        ->andReturn(new LengthAwarePaginator($rows, 1, 15, 1));

    Livewire::actingAs($actor)->withQueryParams($query)->test('pages::administration.users.index')
        ->assertSee(__('administration.read_error'))->assertSee(__('administration.retry'))
        ->assertDontSee('detalle_interno')
        ->call('$refresh')
        ->assertSee('Muestra recuperada')
        ->assertDontSee(__('administration.read_error'))
        ->assertSet('search', 'Muestra')->assertSet('verified', '0')->assertSet('page', 1);

    Exceptions::assertReported(fn (QueryException $exception): bool => $exception === $failure);
});

it('bloquea la actualización antes de ejecutar la Action tras perder autorización', function (string $loss) {
    $actor = adminUsersPageActor();
    $page = Livewire::actingAs($actor)->test('pages::administration.users.index');

    match ($loss) {
        'rol' => $actor->removeRole('administrador'),
        'verificación' => $actor->forceFill(['email_verified_at' => null])->save(),
        default => Role::findByName('administrador')->revokePermissionTo($loss),
    };

    $this->mock(ListAdminUsers::class)->shouldNotReceive('execute', 'totals');
    Livewire::actingAs($actor->fresh());
    $page->call('$refresh')->assertForbidden();
})->with(['admin.access', 'users.view', 'rol', 'verificación']);

it('deniega la actualización HTTP con la sesión original tras revocar el acceso', function (string $loss) {
    $actor = adminUsersPageActor();
    $record = User::factory()->create(['name' => 'Cuenta visible antes de revocar']);
    $sessionKey = auth()->guard('web')->getName();
    $initial = $this->withSession([$sessionKey => $actor->id])
        ->get(route('administration.users.index'))
        ->assertOk()
        ->assertSeeText($record->name);
    $snapshot = adminUsersPageSnapshot($initial->getContent());
    $sessionCookie = $initial->getCookie(config('session.cookie'));
    expect($sessionCookie)->not->toBeNull();

    match ($loss) {
        'rol' => $actor->removeRole('administrador'),
        'verificación' => $actor->forceFill(['email_verified_at' => null])->save(),
        default => Role::findByName('administrador')->revokePermissionTo($loss),
    };

    $this->app['auth']->forgetGuards();
    $this->mock(ListAdminUsers::class)->shouldNotReceive('execute', 'totals');

    $this->withCredentials()
        ->withCookie($sessionCookie->getName(), $sessionCookie->getValue())
        ->postJson(Livewire::getUpdateUri(), [
            'components' => [[
                'snapshot' => $snapshot['raw'],
                'updates' => ['search' => 'Cuenta visible'],
                'calls' => [],
            ]],
        ], ['X-Livewire' => 'true'])
        ->assertForbidden()
        ->assertSessionHas($sessionKey, $actor->id)
        ->assertJsonMissingPath('components')
        ->assertDontSee($record->name)
        ->assertDontSee($record->email);
})->with(['admin.access', 'users.view', 'rol', 'verificación']);

it('bloquea una petición HTTP real de actualización tras perder la sesión', function () {
    $actor = adminUsersPageActor();
    $sessionKey = auth()->guard('web')->getName();
    $initial = $this->withSession([$sessionKey => $actor->id])
        ->get(route('administration.users.index'))->assertOk();
    $snapshot = adminUsersPageSnapshot($initial->getContent());

    $this->flushSession();
    $this->app['auth']->forgetGuards();
    $this->mock(ListAdminUsers::class)->shouldNotReceive('execute', 'totals');

    $this->postJson(Livewire::getUpdateUri(), [
        'components' => [[
            'snapshot' => $snapshot['raw'],
            'updates' => ['search' => 'Ana'],
            'calls' => [],
        ]],
    ], ['X-Livewire' => 'true'])->assertUnauthorized();
});

it('muestra totales globales independientes de la búsqueda, verificación, orden y página', function () {
    $actor = adminUsersPageActor();
    $matching = User::factory()->count(16)->unverified()->create(['last_name' => 'Lote global']);
    $outside = User::factory()->create(['name' => 'Fuera del lote']);

    $page = Livewire::actingAs($actor)->test('pages::administration.users.index');

    $assertTotals = function (Testable $page): void {
        $dom = new DOMDocument;
        @$dom->loadHTML($page->html());
        $xpath = new DOMXPath($dom);

        foreach (['registered' => '18', 'verified' => '2', 'unverified' => '16'] as $key => $count) {
            expect($xpath->evaluate('normalize-space(//dd[@data-user-total="'.$key.'"])'))->toBe($count);
        }
    };

    $assertTotals($page);
    $page->set('search', 'Lote global')
        ->set('verified', '0')
        ->call('sortBy', 'id')
        ->call('goToPage', 2)
        ->assertSeeHtml('wire:key="user-row-'.$matching->last()->id.'"')
        ->assertDontSee($outside->email);
    $assertTotals($page);
});

it('alterna el orden accesible, reinicia la página y conserva los filtros y el desempate por ID', function () {
    $actor = adminUsersPageActor();
    $first = User::factory()->create(['name' => 'Ana', 'last_name' => 'Lote ordenar']);
    $second = User::factory()->create(['name' => 'Ana', 'last_name' => 'Lote ordenar']);
    $last = User::factory()->create(['name' => 'Zoe', 'last_name' => 'Lote ordenar']);

    $page = Livewire::actingAs($actor)->withQueryParams([
        'search' => 'Lote ordenar', 'verified' => '1', 'page' => 2,
    ])->test('pages::administration.users.index');

    $page->call('sortBy', 'name')
        ->assertSet('page', 1)
        ->assertSet('search', 'Lote ordenar')
        ->assertSet('verified', '1')
        ->assertSet('sortDirection', 'asc')
        ->assertSeeHtml('aria-sort="ascending"')
        ->assertSeeHtmlInOrder(['wire:key="user-row-'.$second->id.'"', 'wire:key="user-row-'.$first->id.'"', 'wire:key="user-row-'.$last->id.'"']);

    $page->call('sortBy', 'name')
        ->assertSet('sortDirection', 'desc')
        ->assertSeeHtml('aria-sort="descending"')
        ->assertSeeHtmlInOrder(['wire:key="user-row-'.$last->id.'"', 'wire:key="user-row-'.$second->id.'"', 'wire:key="user-row-'.$first->id.'"']);
});

test('shows each user with photo or initials, colored role and elapsed days since registration', function () {
    $this->freezeTime();

    $administrator = User::factory()->create(['name' => 'Valeria', 'last_name' => 'Molina']);
    $administrator->assignRole('administrador');
    $withPhoto = User::factory()->create(['name' => 'Lucía', 'last_name' => 'Benítez']);
    $withPhoto->forceFill(['avatar_path' => "users/{$withPhoto->id}/foto.jpg"])->save();

    $this->actingAs($administrator)
        ->get(route('administration.users.index'))
        ->assertOk()
        ->assertSee('src="'.e(route('users.photo', ['user' => $withPhoto->id, 'v' => substr(md5($withPhoto->avatar_path), 0, 10)])).'"', false)
        ->assertSeeText('VM')
        ->assertSeeText('Valeria Molina')
        ->assertSeeText($administrator->created_at->locale('es')->diffForHumans());
});

it('muestra la fecha de registro en la zona de visualización y no en UTC', function () {
    config(['app.display_timezone' => 'America/Argentina/Buenos_Aires']);
    $this->travelTo('2026-12-20 15:00:00');

    $administrator = adminUsersPageActor();
    $registered = User::factory()->create(['name' => 'Fernando', 'last_name' => 'Prueba']);
    $registered->forceFill(['created_at' => '2026-12-14 02:08:00'])->save();

    $this->actingAs($administrator)
        ->get(route('administration.users.index'))
        ->assertOk()
        ->assertSeeText('13/12/2026')
        ->assertDontSeeText('14/12/2026');
});
