<?php

use App\Actions\Experiences\ListAdminExperiences;
use App\Http\Responses\AdminPagination;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function adminExperiencesPageActor(): User
{
    return User::factory()->create()->assignRole('administrador');
}

function isAdminExperiencesListingQuery(QueryExecuted $query): bool
{
    return preg_match('/\bfrom\s+["\x60]?experiences\b/i', $query->sql) === 1;
}

/**
 * @return array{raw: string, data: array<string, mixed>}
 */
function adminExperiencesPageSnapshot(string $html): array
{
    preg_match_all('/\bwire:snapshot="([^"]+)"/', $html, $matches);

    foreach ($matches[1] as $attribute) {
        $raw = html_entity_decode($attribute, ENT_QUOTES, 'UTF-8');
        $snapshot = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);

        if (($snapshot['memo']['name'] ?? null) === 'pages::administration.experiences.index') {
            return ['raw' => $raw, 'data' => $snapshot['data']];
        }
    }

    throw new RuntimeException('No se encontró el snapshot del listado administrativo de experiencias.');
}

it('autoriza la ruta visual antes de ejecutar la Action', function (string $profile, int $status) {
    $this->mock(ListAdminExperiences::class)->shouldNotReceive('execute', 'statusTotals');

    $actor = match ($profile) {
        'visitante' => null,
        'sin verificar' => User::factory()->unverified()->create()->assignRole('administrador'),
        'usuario común' => User::factory()->create()->assignRole('usuario'),
        'permisos directos' => User::factory()->create()->givePermissionTo('admin.access', 'experiences.moderate'),
        default => adminExperiencesPageActor(),
    };

    if (in_array($profile, ['admin.access', 'experiences.moderate'], true)) {
        Role::findByName('administrador')->revokePermissionTo($profile);
    }

    if ($actor !== null) {
        $this->actingAs($actor);
    }

    $response = $this->get(route('administration.experiences.index'))->assertStatus($status);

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
    ['experiences.moderate', 403],
]);

/**
 * @param  array<string, mixed>  $attributes
 */
function adminExperiencesPageRevision(Experience $experience, string $title, array $attributes = []): ExperienceRevision
{
    return $experience->revisions()->create($attributes + [
        'version_number' => 1,
        'material_id' => Material::firstOrCreate(['name' => 'MDF'])->id,
        'work_type_id' => WorkType::firstOrCreate(['name' => 'Grabado'])->id,
        'title' => $title,
        'description' => 'Descripción privada de prueba',
        'result' => 'Resultado privado de prueba',
    ]);
}

/**
 * Verifica la fila de la tabla y la tarjeta de una experiencia: título, autor, estado unificado,
 * versión, última decisión con su fecha y el enlace a la trazabilidad.
 *
 * @param  array{title: string, state: string, stateLabel: string, version: string, decision: ?string, reviewedAt: ?string}  $expected
 */
function assertAdminExperienceRow(string $html, Experience $experience, array $expected): void
{
    $text = static fn (string $markup): string => trim(preg_replace('~\s+~u', ' ', html_entity_decode(strip_tags(str_replace(
        ['<!--[if BLOCK]><![endif]-->', '<!--[if ENDBLOCK]><![endif]-->'],
        '',
        $markup,
    )), ENT_QUOTES, 'UTF-8')) ?? '');

    $updated = $experience->updated_at?->copy()->timezone(config('app.display_timezone'))->format('d/m/Y') ?? __('administration.date_unavailable');
    $decision = $expected['decision'] === null
        ? __('administration.experiences.no_decision')
        : $expected['decision'].' · '.$expected['reviewedAt'];

    foreach ([
        '~<tr\b[^>]*wire:key="experience-row-'.$experience->id.'"[^>]*>(.*?)</tr>~s',
        '~<li\b[^>]*wire:key="experience-card-'.$experience->id.'"[^>]*>(.*?)</li>~s',
    ] as $pattern) {
        expect(preg_match($pattern, $html, $item))->toBe(1)
            ->and($item[0])->toContain('data-state="'.$expected['state'].'"');

        $cell = static function (string $name) use ($item, $text): string {
            expect(preg_match('~<(td|div)\b[^>]*data-cell="'.$name.'"[^>]*>(.*?)</\1>\s*(?=<(?:td|div)\b[^>]*data-cell=|$)~s', $item[1], $match))->toBe(1);

            return $text($match[2]);
        };

        expect($cell('experience'))->toContain($expected['title'], 'Ana Paz', '#'.$experience->id)
            ->and($cell('state'))->toBe($expected['stateLabel'])
            ->and($cell('version'))->toContain($expected['version'])
            ->and($cell('decision'))->toBe($decision)
            ->and($cell('updated'))->toContain($updated)
            ->and($item[1])->toContain('href="'.route('administration.experiences.history', ['experience' => $experience->id]).'"');
    }
}

it('muestra el estado general y los datos vigentes de cada experiencia', function () {
    $actor = adminExperiencesPageActor();
    $owner = User::factory()->create(['name' => 'Ana', 'last_name' => 'Paz']);
    config(['app.display_timezone' => 'America/Argentina/Buenos_Aires']);
    $submitted = Carbon::parse('2026-11-21T01:00:00Z')->timezone(date_default_timezone_get());
    $reviewed = Carbon::parse('2026-11-23T02:00:00Z')->timezone(date_default_timezone_get());

    $draft = $owner->experiences()->create(['status' => 'pending']);
    adminExperiencesPageRevision($draft, 'Pendiente en borrador');

    $sent = $owner->experiences()->create(['status' => 'pending']);
    adminExperiencesPageRevision($sent, 'Pendiente enviada', ['submitted_at' => $submitted]);

    $approved = $owner->experiences()->create(['status' => 'approved']);
    $rejected = $owner->experiences()->create(['status' => 'rejected']);
    foreach ([[$approved, 'Grabado sobre MDF'], [$rejected, 'Corte sobre madera']] as [$experience, $title]) {
        $revision = adminExperiencesPageRevision($experience, $title, ['submitted_at' => $submitted]);
        $revision->moderations()->create([
            'moderator_id' => $actor->id,
            'decision' => $experience->status,
            'reviewed_at' => $reviewed,
        ]);
    }

    $corrected = $owner->experiences()->create(['status' => 'rejected']);
    adminExperiencesPageRevision($corrected, 'Corrección vigente', ['version_number' => 12]);
    $historical = adminExperiencesPageRevision($corrected, 'Título histórico', ['submitted_at' => $submitted]);
    $historical->moderations()->create([
        'moderator_id' => $actor->id,
        'decision' => 'rejected',
        'reviewed_at' => $reviewed,
    ]);

    $withoutRevision = $owner->experiences()->create(['status' => 'pending']);
    $deleted = $owner->experiences()->create(['status' => 'pending']);
    adminExperiencesPageRevision($deleted, 'Título de baja lógica');
    $deleted->delete();

    $html = $this->actingAs($actor)->get(route('administration.experiences.index'))
        ->assertOk()->assertDontSeeText('Título de baja lógica')->assertDontSeeText('Título histórico')
        ->getContent();

    assertAdminExperienceRow($html, $draft, [
        'title' => 'Pendiente en borrador',
        'state' => 'draft',
        'stateLabel' => 'Borrador',
        'version' => '1',
        'decision' => null,
        'reviewedAt' => null,
    ]);
    assertAdminExperienceRow($html, $sent, [
        'title' => 'Pendiente enviada',
        'state' => 'in_review',
        'stateLabel' => 'En revisión',
        'version' => '1',
        'decision' => null,
        'reviewedAt' => null,
    ]);
    assertAdminExperienceRow($html, $approved, [
        'title' => 'Grabado sobre MDF',
        'state' => 'approved',
        'stateLabel' => 'Aprobada',
        'version' => '1',
        'decision' => 'Aprobación',
        'reviewedAt' => '22/11/2026',
    ]);
    assertAdminExperienceRow($html, $rejected, [
        'title' => 'Corte sobre madera',
        'state' => 'rejected',
        'stateLabel' => 'Rechazada',
        'version' => '1',
        'decision' => 'Rechazo',
        'reviewedAt' => '22/11/2026',
    ]);
    assertAdminExperienceRow($html, $corrected, [
        'title' => 'Corrección vigente',
        'state' => 'correction',
        'stateLabel' => 'Corrección en preparación',
        'version' => '12',
        'decision' => null,
        'reviewedAt' => null,
    ]);
    assertAdminExperienceRow($html, $withoutRevision, [
        'title' => 'Sin revisión vigente',
        'state' => 'no_revision',
        'stateLabel' => 'Sin revisión vigente',
        'version' => 'No aplica',
        'decision' => null,
        'reviewedAt' => null,
    ]);
    expect($html)->not->toContain(
        'wire:key="experience-row-'.$deleted->id.'"',
        'wire:key="experience-card-'.$deleted->id.'"',
    );
});

it('limita el snapshot y ambas respuestas a los datos autorizados', function () {
    $actor = adminExperiencesPageActor();
    $owner = User::factory()->create([
        'name' => 'Ana <Láser>',
        'last_name' => 'Paz',
        'email' => 'autora-privada@example.test',
        'remember_token' => 'token-ficticio-autora',
    ]);
    $experience = $owner->experiences()->create(['status' => 'approved']);
    $revision = adminExperiencesPageRevision($experience, 'Título <vigente>', ['submitted_at' => now()]);
    $revision->moderations()->create([
        'moderator_id' => $actor->id,
        'decision' => 'approved',
        'reviewed_at' => now(),
        'reason' => 'Motivo privado ficticio',
        'observation' => 'Observación privada ficticia',
    ]);

    $response = $this->actingAs($actor)->get(route('administration.experiences.index'))->assertOk();
    $snapshot = adminExperiencesPageSnapshot($response->getContent());
    expect($snapshot['data'])->toEqual(['search' => '', 'status' => '', 'submitted' => '', 'page' => 1, 'sortColumn' => 'created_at', 'sortDirection' => 'desc']);

    $update = $this->postJson(Livewire::getUpdateUri(), [
        'components' => [['snapshot' => $snapshot['raw'], 'updates' => ['search' => 'vigente'], 'calls' => []]],
    ], ['X-Livewire' => 'true'])->assertOk();

    $updatedSnapshot = json_decode($update->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR);
    expect($updatedSnapshot['data'])->toEqual(['search' => 'vigente', 'status' => '', 'submitted' => '', 'page' => 1, 'sortColumn' => 'created_at', 'sortDirection' => 'desc']);

    $moderation = $revision->moderations()->firstOrFail();
    foreach ([$owner->email, $owner->password, $owner->remember_token, $revision->description, $revision->result, $moderation->reason, $moderation->observation] as $privateValue) {
        expect($privateValue)->not->toBeEmpty();
        expect($response->getContent())->not->toContain($privateValue);
        expect($update->getContent())->not->toContain($privateValue);
        expect($update->json('components.0.effects.html'))->not->toContain($privateValue);
    }

    foreach ([$response->getContent(), $update->json('components.0.effects.html')] as $html) {
        expect($html)->toContain('Ana &lt;Láser&gt;', 'Título &lt;vigente&gt;')
            ->not->toContain('Ana <Láser>', 'Título <vigente>');
    }
});

it('pagina quince experiencias en el orden predeterminado', function () {
    $actor = adminExperiencesPageActor();
    $owner = User::factory()->create();
    $this->travelTo('2026-11-21 12:00:00');
    $first = $owner->experiences()->create(['status' => 'pending']);
    adminExperiencesPageRevision($first, 'Primera experiencia');

    $this->travelTo('2026-11-23 12:00:00');
    for ($number = 1; $number <= 15; $number++) {
        $experience = $owner->experiences()->create(['status' => 'pending']);
        adminExperiencesPageRevision($experience, 'Experiencia reciente '.str_pad((string) $number, 2, '0', STR_PAD_LEFT));
    }

    $page = Livewire::actingAs($actor)->test('pages::administration.experiences.index')
        ->assertSeeInOrder(['Experiencia reciente 15', 'Experiencia reciente 02', 'Experiencia reciente 01'])
        ->assertDontSee('Primera experiencia');

    expect(substr_count($page->html(), 'wire:key="experience-row-'))->toBe(15);

    $page->call('goToPage', 2)->assertSee('Primera experiencia')
        ->assertDontSee('Experiencia reciente 01');

    $this->travelBack();
});

it('combina título, estado y envío y reinicia la página para cada filtro', function () {
    $actor = adminExperiencesPageActor();
    $owner = User::factory()->create();
    foreach ([
        ['pending', 'Grabado borrador', null],
        ['pending', 'Grabado enviado', now()],
        ['approved', 'Grabado aprobado', now()],
        ['rejected', 'Grabado rechazado', now()],
        ['pending', 'Corte ajeno', now()],
    ] as [$status, $title, $submittedAt]) {
        $experience = $owner->experiences()->create(['status' => $status]);
        adminExperiencesPageRevision($experience, $title, ['submitted_at' => $submittedAt]);
    }

    $page = Livewire::actingAs($actor)->test('pages::administration.experiences.index')
        ->call('goToPage', 2)->set('search', 'Grabado')->assertSet('page', 1)
        ->assertDontSee('Corte ajeno')
        ->call('goToPage', 2)->set('status', 'pending')->assertSet('page', 1)
        ->assertDontSee('Grabado aprobado')->assertDontSee('Grabado rechazado')
        ->call('goToPage', 2)->set('submitted', '0')->assertSet('page', 1)
        ->assertSee('Grabado borrador')->assertDontSee('Grabado enviado');

    foreach ([0, false, '1', 1, true] as $value) {
        $submitted = (bool) $value;
        $page->set('submitted', $value)->assertSet('submitted', $value)
            ->assertSee($submitted ? 'Grabado enviado' : 'Grabado borrador')
            ->assertDontSee($submitted ? 'Grabado borrador' : 'Grabado enviado');
    }

    $page->set('status', 'approved')->assertSee('Grabado aprobado')->assertDontSee('Grabado rechazado')
        ->set('status', 'rejected')->assertSee('Grabado rechazado')->assertDontSee('Grabado aprobado')
        ->call('goToPage', 2)->call('clearFilters')
        ->assertSet('search', '')->assertSet('status', '')->assertSet('submitted', '')->assertSet('page', 1)
        ->assertSee('Corte ajeno');
});

it('restaura los criterios de la URL y permite recuperar una página válida sin resultados', function () {
    $actor = adminExperiencesPageActor();
    $user = User::factory()->unverified()->create(['name' => 'Muestra recuperable']);
    $experience = $user->experiences()->create(['status' => 'pending']);
    adminExperiencesPageRevision($experience, 'Experiencia recuperable');
    $query = ['search' => 'recuperable', 'status' => 'pending', 'submitted' => '0', 'page' => (string) AdminPagination::MAX_PAGE];

    $response = $this->actingAs($actor)->get(route('administration.experiences.index', $query))
        ->assertOk()
        ->assertSeeText(__('administration.experiences.page_empty'))
        ->assertSeeText(__('administration.first'))
        ->assertDontSeeText($user->name);

    expect(adminExperiencesPageSnapshot($response->getContent())['data'])->toEqual($query + ['sortColumn' => 'created_at', 'sortDirection' => 'desc']);

    Livewire::actingAs($actor)->withQueryParams($query)->test('pages::administration.experiences.index')
        ->call('goToPage', 1)
        ->assertSee($user->name);
});

it('rechaza filtros de URL inválidos antes de consultar el listado', function (array $query) {
    $actor = adminExperiencesPageActor();

    DB::listen(function (QueryExecuted $query): void {
        expect(isAdminExperiencesListingQuery($query))->toBeFalse();
    });

    $this->actingAs($actor)->get(route('administration.experiences.index', $query))
        ->assertOk()
        ->assertSeeText(__('administration.invalid_filters'));
})->with([
    'búsqueda estructurada' => [['search' => ['Ana']]],
    'columna de orden no admitida' => [['sort_by' => 'title']],
    'dirección de orden no admitida' => [['sort_direction' => 'invalid']],
    'estado desconocido' => [['status' => 'draft']],
    'estado estructurado' => [['status' => ['pending']]],
    'envío desconocido' => [['submitted' => 'true']],
    'envío estructurado' => [['submitted' => ['0']]],
    'búsqueda larga' => [['search' => str_repeat('a', 101)]],
    'página estructurada' => [['page' => [1]]],
    'página cero' => [['page' => 0]],
    'página decimal' => [['page' => '1.5']],
    'página por encima del máximo' => [['page' => AdminPagination::MAX_PAGE + 1]],
]);

it('deshabilita avanzar al alcanzar el máximo aunque existan más resultados', function () {
    $actor = adminExperiencesPageActor();
    $maximum = AdminPagination::MAX_PAGE;
    $pageSize = 15;
    $rows = [['id' => 888, 'status' => 'pending', 'author' => ['name' => 'Ana', 'last_name' => 'Paz'], 'latest_revision' => null]];
    $this->partialMock(ListAdminExperiences::class)->shouldReceive('execute')
        ->once()->with($actor, ['search' => '', 'page' => (string) $maximum, 'sort_by' => 'created_at', 'sort_direction' => 'desc'])
        ->andReturn(new LengthAwarePaginator($rows, ($maximum + 1) * $pageSize, $pageSize, $maximum));

    $html = $this->actingAs($actor)->get(route('administration.experiences.index', ['page' => $maximum]))
        ->assertOk()
        ->assertSeeText(__('administration.page', ['current' => $maximum, 'last' => $maximum]))
        ->getContent();

    $next = $maximum + 1;
    $pattern = '~<button\b(?=[^>]*\bwire:click="goToPage\('.$next.'\)")(?=[^>]*\sdisabled(?:[=\s>]))[^>]*>~';

    expect(preg_match($pattern, $html))->toBe(1);
});

it('rechaza actualizaciones inválidas y recupera el listado al limpiar', function (string $property, mixed $value) {
    $actor = adminExperiencesPageActor();
    $record = User::factory()->create(['name' => 'Cuenta visible al limpiar']);
    $experience = $record->experiences()->create(['status' => 'pending']);
    adminExperiencesPageRevision($experience, 'Título para recuperar');
    $page = Livewire::actingAs($actor)->test('pages::administration.experiences.index')
        ->assertOk()
        ->assertSee($record->name);

    $listingQueries = 0;
    DB::listen(function (QueryExecuted $query) use (&$listingQueries): void {
        if (isAdminExperiencesListingQuery($query)) {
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
    'columna de orden no admitida' => ['sortColumn', 'title'],
    'dirección de orden no admitida' => ['sortDirection', 'invalid'],
    'estado desconocido' => ['status', 'draft'],
    'estado nulo' => ['status', null],
    'estado estructurado' => ['status', ['pending']],
    'envío nulo' => ['submitted', null],
    'envío estructurado' => ['submitted', ['0']],
    'envío decimal' => ['submitted', 0.5],
    'página booleana' => ['page', true],
    'página decimal' => ['page', 1.5],
    'página estructurada' => ['page', [1]],
    'página cero' => ['page', 0],
    'página sobre el máximo' => ['page', AdminPagination::MAX_PAGE + 1],
]);

it('reinicia la página al manipular un filtro anidado y permite limpiarlo', function () {
    Livewire::actingAs(adminExperiencesPageActor())->test('pages::administration.experiences.index')
        ->call('goToPage', 2)
        ->set('status', ['pending'])
        ->call('goToPage', 2)
        ->set('status.0', 'approved')
        ->assertSet('page', 1)
        ->assertSee(__('administration.invalid_filters'))
        ->call('clearFilters')
        ->assertSet('status', '')
        ->assertDontSee(__('administration.invalid_filters'));
});

it('distingue la ausencia general de experiencias de un filtro sin coincidencias', function () {
    $actor = adminExperiencesPageActor();

    Livewire::actingAs($actor)->test('pages::administration.experiences.index')
        ->set('search', 'Búsqueda sin coincidencias')
        ->assertSee(__('administration.experiences.filtered_empty'))
        ->assertDontSee(__('administration.experiences.empty'));

    Livewire::actingAs($actor)->test('pages::administration.experiences.index')
        ->assertSee(__('administration.experiences.empty'))
        ->assertDontSee(__('administration.experiences.filtered_empty'));
});

it('reporta un fallo de consulta y permite reintentar con los mismos criterios', function () {
    Exceptions::fake();
    $actor = adminExperiencesPageActor();
    $failure = new QueryException('testing', 'select detalle_interno from experiences', [], new RuntimeException('fallo simulado'));
    $query = ['search' => 'Muestra', 'status' => 'pending', 'submitted' => '0', 'page' => '2'];
    $filters = ['search' => 'Muestra', 'page' => '2', 'sort_by' => 'created_at', 'sort_direction' => 'desc', 'status' => 'pending', 'submitted' => '0'];
    $rows = [[
        'id' => 887,
        'status' => 'pending',
        'author' => ['name' => 'Ana', 'last_name' => 'Paz'],
        'latest_revision' => [
            'version_number' => 1,
            'title' => 'Muestra recuperada',
            'submitted_at' => null,
            'moderation' => null,
        ],
    ]];
    $action = $this->partialMock(ListAdminExperiences::class);
    $action->shouldReceive('execute')->once()->with($actor, $filters)->ordered()->andThrow($failure);
    $action->shouldReceive('execute')->once()->with($actor, $filters)->ordered()
        ->andReturn(new LengthAwarePaginator($rows, 16, 15, 2));

    Livewire::actingAs($actor)->withQueryParams($query)->test('pages::administration.experiences.index')
        ->assertSee(__('administration.experiences.read_error'))->assertSee(__('administration.retry'))
        ->assertDontSee('detalle_interno')
        ->call('$refresh')
        ->assertSee('Muestra recuperada')
        ->assertDontSee(__('administration.experiences.read_error'))
        ->assertSet('search', 'Muestra')->assertSet('status', 'pending')
        ->assertSet('submitted', '0')->assertSet('page', '2');

    Exceptions::assertReported(fn (QueryException $exception): bool => $exception === $failure);
});

it('deniega la actualización HTTP con la sesión original tras revocar el acceso', function (string $loss) {
    $actor = adminExperiencesPageActor();
    $record = User::factory()->create(['name' => 'Cuenta visible antes de revocar']);
    $record->experiences()->create(['status' => 'pending']);
    $sessionKey = auth()->guard('web')->getName();
    $initial = $this->withSession([$sessionKey => $actor->id])
        ->get(route('administration.experiences.index'))
        ->assertOk()
        ->assertSeeText($record->name);
    $snapshot = adminExperiencesPageSnapshot($initial->getContent());
    $sessionCookie = $initial->getCookie(config('session.cookie'));
    expect($sessionCookie)->not->toBeNull();

    match ($loss) {
        'rol' => $actor->removeRole('administrador'),
        'verificación' => $actor->forceFill(['email_verified_at' => null])->save(),
        default => Role::findByName('administrador')->revokePermissionTo($loss),
    };

    $this->app['auth']->forgetGuards();
    $this->mock(ListAdminExperiences::class)->shouldNotReceive('execute', 'statusTotals');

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
        ->assertDontSee($record->name);
})->with(['admin.access', 'experiences.moderate', 'rol', 'verificación']);

it('bloquea una petición HTTP real de actualización tras perder la sesión', function () {
    $actor = adminExperiencesPageActor();
    $sessionKey = auth()->guard('web')->getName();
    $owner = User::factory()->create(['name' => 'Autor visible antes de perder sesión']);
    $owner->experiences()->create(['status' => 'pending']);
    $initial = $this->withSession([$sessionKey => $actor->id])
        ->get(route('administration.experiences.index'))->assertOk()->assertSeeText($owner->name);
    $snapshot = adminExperiencesPageSnapshot($initial->getContent());
    $sessionCookie = $initial->getCookie(config('session.cookie'));
    expect($sessionCookie)->not->toBeNull();

    session()->forget($sessionKey);
    session()->save();
    $this->app['auth']->forgetGuards();
    $this->mock(ListAdminExperiences::class)->shouldNotReceive('execute', 'statusTotals');

    $this->withCredentials()
        ->withCookie($sessionCookie->getName(), $sessionCookie->getValue())
        ->postJson(Livewire::getUpdateUri(), [
            'components' => [[
                'snapshot' => $snapshot['raw'],
                'updates' => ['search' => 'Ana'],
                'calls' => [],
            ]],
        ], ['X-Livewire' => 'true'])
        ->assertUnauthorized()
        ->assertJsonMissingPath('components')
        ->assertDontSee($owner->name);
});

it('ordena por los campos admitidos, conserva filtros y reinicia la página con desempate por ID', function () {
    $actor = adminExperiencesPageActor();
    $owner = User::factory()->create();
    $first = $owner->experiences()->create(['status' => Experience::STATUS_PENDING]);
    $second = $owner->experiences()->create(['status' => Experience::STATUS_PENDING]);
    $third = $owner->experiences()->create(['status' => Experience::STATUS_PENDING]);
    $older = now()->subDay();
    $newer = now();
    foreach ([$first, $second, $third] as $experience) {
        $experience->forceFill([
            'created_at' => $older,
            'updated_at' => $experience->is($third) ? $newer : $older,
        ])->save();
        adminExperiencesPageRevision($experience, 'Lote orden '.$experience->id);
    }

    $page = Livewire::actingAs($actor)->withQueryParams([
        'search' => 'Lote orden', 'status' => 'pending', 'submitted' => '0', 'page' => 2,
    ])->test('pages::administration.experiences.index');

    $firstRow = 'wire:key="experience-row-'.$first->id.'"';
    $secondRow = 'wire:key="experience-row-'.$second->id.'"';
    $thirdRow = 'wire:key="experience-row-'.$third->id.'"';

    $page->call('sortBy', 'updated_at')
        ->assertSet('page', 1)
        ->assertSet('search', 'Lote orden')
        ->assertSet('status', 'pending')
        ->assertSet('submitted', '0')
        ->assertSet('sortDirection', 'asc')
        ->assertSeeHtml('aria-sort="ascending"')
        ->assertSeeHtmlInOrder([$secondRow, $firstRow, $thirdRow]);

    $page->call('sortBy', 'updated_at')
        ->assertSet('sortDirection', 'desc')
        ->assertSeeHtml('aria-sort="descending"')
        ->assertSeeHtmlInOrder([$thirdRow, $secondRow, $firstRow]);

    $page->call('sortBy', 'id')->assertSeeHtmlInOrder([$firstRow, $secondRow, $thirdRow]);
});

it('deniega el conteo por estado a un actor sin autorización administrativa sobre experiencias', function () {
    $actor = adminExperiencesPageActor();
    Role::findByName('administrador')->revokePermissionTo('experiences.moderate');

    expect(fn () => app(ListAdminExperiences::class)->statusTotals($actor))
        ->toThrow(AuthorizationException::class);
});

it('busca por autor y filtra con los botones de estado', function () {
    $actor = adminExperiencesPageActor();
    $ana = User::factory()->create(['name' => 'Ana', 'last_name' => 'Paz']);
    $bruno = User::factory()->create(['name' => 'Bruno', 'last_name' => 'Gómez']);

    $draft = $ana->experiences()->create(['status' => 'pending']);
    adminExperiencesPageRevision($draft, 'Borrador de Ana');
    $sent = $bruno->experiences()->create(['status' => 'pending']);
    adminExperiencesPageRevision($sent, 'Enviada de Bruno', ['submitted_at' => now()]);
    $approved = $bruno->experiences()->create(['status' => 'approved']);
    adminExperiencesPageRevision($approved, 'Aprobada de Bruno', ['submitted_at' => now()]);

    $page = Livewire::actingAs($actor)->test('pages::administration.experiences.index');

    $page->set('search', 'Gómez')
        ->assertSee('Enviada de Bruno')->assertSee('Aprobada de Bruno')->assertDontSee('Borrador de Ana');

    $page->set('search', '')
        ->call('filterState', 'in_review')
        ->assertSet('status', 'pending')->assertSet('submitted', '1')
        ->assertSee('Enviada de Bruno')->assertDontSee('Borrador de Ana')->assertDontSee('Aprobada de Bruno')
        ->assertSeeHtml('data-action="review"');

    $page->call('filterState', 'drafts')
        ->assertSee('Borrador de Ana')->assertDontSee('Enviada de Bruno');

    $page->call('filterState', 'all')
        ->assertSet('status', '')->assertSet('submitted', '')
        ->assertSee('Borrador de Ana')->assertSee('Enviada de Bruno')->assertSee('Aprobada de Bruno');
});
