<?php

use App\Actions\Experiences\GetApprovedExperienceDetail;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\Software;
use App\Models\User;
use App\Models\WorkType;
use App\Policies\ExperiencePolicy;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

function detailPageExperience(string $status = Experience::STATUS_APPROVED, ?User $owner = null): Experience
{
    return ($owner ?? User::factory()->create())->experiences()->create(['status' => $status]);
}

function detailPageRevision(Experience $experience, int $version = 1, bool $approved = true, array $attributes = []): ExperienceRevision
{
    $revision = $experience->revisions()->create($attributes + [
        'version_number' => $version,
        'title' => 'Grabado comunitario',
        'description' => 'Descripción completa',
        'result' => 'Resultado uniforme',
        'material_id' => $attributes['material_id'] ?? Material::firstOrCreate(['name' => 'MDF'], ['active' => true])->id,
        'work_type_id' => $attributes['work_type_id'] ?? WorkType::firstOrCreate(['name' => 'Grabado'], ['active' => true])->id,
    ]);

    if ($approved) {
        $revision->moderations()->create([
            'moderator_id' => $experience->user_id,
            'decision' => Experience::STATUS_APPROVED,
            'reviewed_at' => now(),
        ]);
    }

    return $revision;
}

function detailPageSnapshot(string $html): string
{
    $dom = new DOMDocument;
    @$dom->loadHTML($html);

    $xpath = new DOMXPath($dom);

    return $xpath->query('//*[@id="community-experience-heading"]/ancestor::section[1]')->item(0)->getAttribute('wire:snapshot');
}

function detailPageUpdate(string $snapshot): array
{
    return ['components' => [[
        'snapshot' => $snapshot,
        'updates' => [],
        'calls' => [['method' => '$refresh', 'params' => []]],
    ]]];
}

test('redirects a guest to login', function () {
    $this->mock(GetApprovedExperienceDetail::class)->shouldNotReceive('execute');
    $this->get(route('community.experiences.show', 1))->assertRedirect(route('login'));
});

test('allows every authenticated member to read a publishable experience', function (string $member) {
    $user = $member === 'unverified' ? User::factory()->unverified()->create() : User::factory()->create();
    if ($member === 'admin') {
        $this->seed(RolePermissionSeeder::class);
        $user->assignRole('administrador');
    }

    $experience = detailPageExperience(owner: $member === 'owner' ? $user : null);
    detailPageRevision($experience);

    $this->actingAs($user)->get(route('community.experiences.show', $experience))
        ->assertOk()->assertSee('Grabado comunitario')->assertSee('Descripción completa');
})->with(['verified', 'unverified', 'owner', 'admin']);

test('authorizes before reading the detail on the initial request', function () {
    $user = User::factory()->create();
    $this->mock(ExperiencePolicy::class)->shouldReceive('viewAny')->once()->with($user)->andReturnFalse();
    $this->mock(GetApprovedExperienceDetail::class)->shouldNotReceive('execute');

    $this->actingAs($user)->get(route('community.experiences.show', 1))->assertForbidden();
});

test('reauthorizes Livewire updates before reading the detail', function () {
    $user = User::factory()->create();
    $experience = detailPageExperience();
    detailPageRevision($experience);
    $detail = app(GetApprovedExperienceDetail::class)->execute($experience->id);
    $this->mock(GetApprovedExperienceDetail::class)->shouldReceive('execute')->once()->with($experience->id)->andReturn($detail);
    $this->mock(ExperiencePolicy::class)->shouldReceive('viewAny')->twice()->with($user)->andReturn(true, false);

    Livewire::actingAs($user)->test('pages::experiences.show', ['experience' => (string) $experience->id])
        ->assertStatus(200)->call('$refresh')->assertForbidden();
});

test('rejects a Livewire update after logout before reading the detail', function () {
    $experience = detailPageExperience();
    detailPageRevision($experience);

    $html = $this->actingAs(User::factory()->create())->get(route('community.experiences.show', $experience))
        ->assertOk()->getContent();
    $snapshot = detailPageSnapshot($html);
    expect($snapshot)->not->toBeEmpty();

    Auth::guard()->logout();
    Auth::forgetGuards();
    $this->flushSession();
    $this->mock(GetApprovedExperienceDetail::class)->shouldNotReceive('execute');

    $this->postJson(Livewire::getUpdateUri(), detailPageUpdate($snapshot), ['X-Livewire' => 'true'])->assertUnauthorized();
});

test('rejects invalid identifiers without invoking the action', function (string $id) {
    $this->mock(GetApprovedExperienceDetail::class)->shouldNotReceive('execute');

    $this->actingAs(User::factory()->create())->get('/experiencias/'.$id)->assertNotFound();
})->with(['0', '-1', '01', 'abc', '1.5', '1e2', '99999999999999999999999']);

test('returns not found for an unknown positive identifier', function () {
    $this->actingAs(User::factory()->create())->get(route('community.experiences.show', 99999))->assertNotFound();
});

test('excludes experiences that lack a current approved publication', function (string $state) {
    $experience = detailPageExperience(match ($state) {
        'pending' => Experience::STATUS_PENDING,
        'rejected' => Experience::STATUS_REJECTED,
        default => Experience::STATUS_APPROVED,
    });

    if ($state !== 'no revisions') {
        detailPageRevision($experience);
    }
    if ($state === 'new unapproved revision') {
        detailPageRevision($experience, version: 2, approved: false);
    }
    if ($state === 'deleted') {
        $experience->delete();
    }

    $this->actingAs(User::factory()->create())
        ->get(route('community.experiences.show', ['experience' => $experience, 'from' => 'dashboard']))
        ->assertNotFound();
})->with(['pending', 'rejected', 'deleted', 'no revisions', 'new unapproved revision']);

test('grants no community publication exception to an owner or moderator', function (string $member) {
    $this->seed(RolePermissionSeeder::class);
    $user = User::factory()->create();
    $user->assignRole($member === 'owner' ? 'usuario' : 'administrador');
    $experience = detailPageExperience(Experience::STATUS_PENDING, $member === 'owner' ? $user : null);
    detailPageRevision($experience, approved: false);

    $this->actingAs($user)->get(route('community.experiences.show', $experience))->assertNotFound();
})->with(['owner', 'moderator']);

test('loads current data on each render and returns 404 when publication is lost', function () {
    $experience = detailPageExperience();
    detailPageRevision($experience);
    $page = Livewire::actingAs(User::factory()->create())
        ->test('pages::experiences.show', ['experience' => (string) $experience->id])
        ->assertSee('Grabado comunitario');

    detailPageRevision($experience, version: 2, attributes: ['title' => 'Segunda publicación']);
    $page->call('$refresh')->assertSee('Segunda publicación')->assertDontSee('Grabado comunitario');

    detailPageRevision($experience, version: 3, approved: false);
    $page->call('$refresh')->assertStatus(404);
});

test('blocks client changes to the experience ID and the return context', function (string $property) {
    $experience = detailPageExperience();
    detailPageRevision($experience);
    $page = Livewire::actingAs(User::factory()->create())
        ->withQueryParams(['page' => '3', 'search' => 'madera', 'material_id' => '11', 'work_type_id' => '22', 'from' => 'dashboard'])
        ->test('pages::experiences.show', ['experience' => (string) $experience->id])
        ->assertSet('experienceId', $experience->id)->assertSet('returnPage', 3)->assertSet('returnSearch', 'madera')
        ->assertSet('returnMaterialId', 11)->assertSet('returnWorkTypeId', 22)->assertSet('returnToDashboard', true);

    expect(fn () => $page->set($property, $property === 'returnToDashboard' ? false : 99))->toThrow(CannotUpdateLockedPropertyException::class);
    $page->call('$refresh')->assertSet('experienceId', $experience->id)->assertSet('returnPage', 3)->assertSet('returnSearch', 'madera')
        ->assertSet('returnMaterialId', 11)->assertSet('returnWorkTypeId', 22)->assertSet('returnToDashboard', true);
})->with(['experienceId', 'returnPage', 'returnSearch', 'returnMaterialId', 'returnWorkTypeId', 'returnToDashboard']);

test('keeps the technical detail out of the Livewire snapshot and marks both menu links as current location', function () {
    $experience = detailPageExperience();
    detailPageRevision($experience);

    $html = $this->actingAs(User::factory()->create())
        ->get(route('community.experiences.show', ['experience' => $experience, 'page' => 3]))
        ->assertOk()->getContent();

    $snapshot = json_decode(detailPageSnapshot($html), true, flags: JSON_THROW_ON_ERROR);
    expect($snapshot['data'])->toMatchArray([
        'experienceId' => $experience->id,
        'returnPage' => 3,
        'returnSearch' => null,
        'returnMaterialId' => null,
        'returnWorkTypeId' => null,
        'returnToDashboard' => false,
    ])->and($snapshot['data'])->toHaveCount(6);

    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $links = new DOMXPath($dom);
    $index = route('community.experiences.index');
    expect($links->query('//a[@href="'.$index.'" and @aria-current="location"]')->length)->toBe(2);
    expect($links->query('//a[@href="'.$index.'?page=3" and @*[name()="wire:navigate"]]')->length)->toBe(1);
});

test('falls back to the base listing for absent or invalid page context', function (array $query) {
    $experience = detailPageExperience();
    detailPageRevision($experience);

    $this->actingAs(User::factory()->create())
        ->get(route('community.experiences.show', ['experience' => $experience] + $query))
        ->assertOk()->assertSee('href="'.route('community.experiences.index').'" wire:navigate class="inline-flex', false);
})->with([
    'absent' => [[]],
    'zero' => [['page' => '0']],
    'negative' => [['page' => '-1']],
    'decimal' => [['page' => '1.5']],
    'text' => [['page' => 'abc']],
    'array' => [['page' => ['3']]],
    'overflow' => [['page' => '99999999999999999999999']],
    'over maximum' => [['page' => '10001']],
]);

test('returns to the community with the validated search and page', function (string $search, string $expectedSearch) {
    $experience = detailPageExperience();
    detailPageRevision($experience);

    $returnUrl = route('community.experiences.index', ['page' => 3, 'search' => $expectedSearch]);

    $this->actingAs(User::factory()->create())
        ->get(route('community.experiences.show', ['experience' => $experience, 'page' => 3, 'search' => $search]))
        ->assertOk()
        ->assertSee('href="'.e($returnUrl).'" wire:navigate class="inline-flex', false);
})->with([
    'trimmed text' => ['  MDF & madera  ', 'MDF & madera'],
    'zero' => ['0', '0'],
]);

test('returns with validated context to one of the two named destinations', function (array $origin, string $destination) {
    $experience = detailPageExperience();
    detailPageRevision($experience);
    $context = ['page' => 3, 'search' => 'MDF & madera', 'material_id' => 11, 'work_type_id' => 22];
    $returnUrl = route($destination, $context);

    $this->actingAs(User::factory()->create())
        ->get(route('community.experiences.show', ['experience' => $experience] + $context + $origin))
        ->assertOk()
        ->assertSee('href="'.e($returnUrl).'" wire:navigate class="inline-flex', false);
})->with([
    'absent' => [[], 'community.experiences.index'],
    'dashboard' => [['from' => 'dashboard'], 'dashboard'],
    'arbitrary route name' => [['from' => 'administration.index'], 'community.experiences.index'],
    'external URL' => [['from' => 'https://example.test/dashboard'], 'community.experiences.index'],
    'array' => [['from' => ['dashboard']], 'community.experiences.index'],
]);

test('discards invalid return searches and preserves a valid return page', function (mixed $search) {
    $experience = detailPageExperience();
    detailPageRevision($experience);

    $returnUrl = route('community.experiences.index', ['page' => 3]);

    $this->actingAs(User::factory()->create())
        ->get(route('community.experiences.show', ['experience' => $experience, 'page' => 3, 'search' => $search]))
        ->assertOk()
        ->assertSee('href="'.e($returnUrl).'" wire:navigate class="inline-flex', false);
})->with([
    'array' => [['madera']],
    'too long' => [str_repeat('á', 101)],
    'blank' => ['   '],
]);

test('renders the complete current technical detail in order with protected photos and escaped content', function () {
    $experience = detailPageExperience();
    $historical = detailPageRevision($experience, attributes: ['title' => 'Versión histórica oculta']);
    $material = Material::create(['name' => 'Acrílico inactivo', 'active' => false]);
    $workType = WorkType::create(['name' => 'Corte inactivo', 'active' => false]);
    $technology = LaserTechnology::create(['name' => 'CO2 inactivo', 'active' => false]);
    $directTechnology = LaserTechnology::create(['name' => 'Tecnología directa excluida']);
    $machine = Machine::create([
        'name' => 'Cortadora inactiva', 'brand' => 'Marca técnica', 'nominal_power' => '60',
        'laser_technology_id' => $technology->id, 'active' => false,
    ]);
    $software = Software::create(['name' => 'Software inactivo', 'version' => '2.5', 'active' => false]);
    $revision = detailPageRevision($experience, version: 2, attributes: [
        'title' => 'Corte actual',
        'description' => "<script>alert(1)</script>\nSegunda línea",
        'result' => 'Acabado uniforme',
        'observations' => 'Extracción activa',
        'design_characteristics' => 'Contornos cerrados',
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'laser_technology_id' => $directTechnology->id,
        'machine_id' => $machine->id,
        'software_id' => $software->id,
        'material_color' => 'Negro mate',
        'material_variant' => 'Colado',
        'material_thickness' => '0.000',
        'material_thickness_unit' => 'mm',
    ]);
    foreach ([
        ['Velocidad decimal', '12.5', 'number', 2, 'mm/s'],
        ['Número cero', '0', 'number', 1, null],
        ['Booleano positivo', '1', 'boolean', 1, null],
        ['Booleano negativo', '0', 'boolean', 2, null],
        ['Booleano heredado', 'false', 'boolean', 3, null],
        ['Texto de ajuste', 'modo preciso', 'text', 4, null],
        ['Orden nulo', '0', 'string', null, null],
    ] as [$name, $value, $type, $order, $unit]) {
        $revision->technicalParameters()->create([
            'name' => $name, 'value' => $value, 'value_type' => $type, 'display_order' => $order, 'unit' => $unit,
            'observation' => $name === 'Velocidad decimal' ? 'Primera pasada' : null,
        ]);
    }
    $emptyHatch = $revision->hatchConfigurations()->create(['name' => 'Hatch vacío', 'display_order' => 2]);
    $hatch = $revision->hatchConfigurations()->create(['name' => 'Hatch principal', 'observation' => 'Observación Hatch', 'display_order' => 1]);
    foreach ([['Ángulo Hatch', '15', '°', 2], ['Separación Hatch', '0.15', 'mm', 1]] as [$name, $value, $unit, $order]) {
        $hatch->hatchParameters()->create(['name' => $name, 'value' => $value, 'unit' => $unit, 'value_type' => 'number', 'display_order' => $order]);
    }

    $photoAttributes = ['path' => 'foto-privada.jpg', 'file_name' => 'foto.jpg', 'mime_type' => 'image/jpeg', 'file_size' => 128];
    $oldPhoto = $historical->photos()->create($photoAttributes);
    $secondPhoto = $revision->photos()->create($photoAttributes + ['display_order' => 2]);
    $firstPhoto = $revision->photos()->create($photoAttributes + ['display_order' => 1, 'alt_text' => 'Detalle "preciso" <pieza>']);

    $this->actingAs(User::factory()->create())
        ->get(route('community.experiences.show', ['experience' => $experience, 'revision' => $historical->id, 'version' => 1]))
        ->assertOk()
        ->assertSee('Corte actual')
        ->assertSee("<script>alert(1)</script>\nSegunda línea")
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertDontSee('Versión histórica oculta')
        ->assertDontSee('Tecnología directa excluida')
        ->assertDontSee('foto-privada.jpg')
        ->assertDontSee(route('experience-photos.show', $oldPhoto))
        ->assertSeeText(['Acabado uniforme', 'Extracción activa', 'Contornos cerrados', 'Acrílico inactivo', 'Negro mate', 'Colado',
            '0 mm', 'Corte inactivo', 'CO2 inactivo', 'Cortadora inactiva', 'Marca técnica', '60', 'Software inactivo', '2.5'])
        ->assertSeeInOrder(['Orden nulo', 'Número cero', 'Booleano positivo', 'Velocidad decimal', 'Booleano negativo', 'Booleano heredado', 'Texto de ajuste'])
        ->assertSeeInOrder(['Hatch principal', 'Observación Hatch', 'Separación Hatch', 'Ángulo Hatch', $emptyHatch->name])
        ->assertSeeInOrder([route('experience-photos.show', $firstPhoto), route('experience-photos.show', $secondPhoto)])
        ->assertSee('alt="Detalle &quot;preciso&quot; &lt;pieza&gt;"', false)
        ->assertSee('alt="Fotografía de Corte actual"', false)
        ->assertSee('<dd>Sí</dd>', false)
        ->assertSee('<dd>No</dd>', false)
        ->assertSee('<dd>false</dd>', false)
        ->assertSee('<dd>0</dd>', false)
        ->assertSeeText(['12.5 mm/s', 'Primera pasada', 'modo preciso', '0.15 mm', '15 °', 'No se registraron parámetros para esta configuración.']);
});

test('returns to the community with both filters or discards only the malformed filter', function (array $filters, array $expected) {
    $experience = detailPageExperience();
    detailPageRevision($experience);
    $query = ['page' => 3, 'search' => 'MDF & madera'];
    $returnUrl = route('community.experiences.index', $query + $expected);

    $this->actingAs(User::factory()->create())
        ->get(route('community.experiences.show', ['experience' => $experience] + $query + $filters))
        ->assertOk()
        ->assertSee('href="'.e($returnUrl).'" wire:navigate class="inline-flex', false);
})->with([
    'both valid' => [['material_id' => '11', 'work_type_id' => '22'], ['material_id' => 11, 'work_type_id' => 22]],
    'material array' => [['material_id' => ['11'], 'work_type_id' => '22'], ['work_type_id' => 22]],
    'material overflow' => [['material_id' => '99999999999999999999999', 'work_type_id' => '22'], ['work_type_id' => 22]],
    'work type decimal' => [['material_id' => '11', 'work_type_id' => '2.5'], ['material_id' => 11]],
    'work type zero' => [['material_id' => '11', 'work_type_id' => '0'], ['material_id' => 11]],
]);

test('shows the author with initials and the approval date of the published version', function () {
    $owner = User::factory()->create(['name' => 'María Laura Riveros']);
    $experience = detailPageExperience(owner: $owner);
    $revision = detailPageRevision($experience, approved: false);
    $revision->moderations()->create([
        'moderator_id' => $owner->id,
        'decision' => Experience::STATUS_APPROVED,
        'reviewed_at' => '2026-12-10 15:00:00',
    ]);

    $this->actingAs(User::factory()->create())->get(route('community.experiences.show', $experience))
        ->assertOk()
        ->assertSeeText(['María Laura Riveros', 'ML', '10 de diciembre de 2026'])
        ->assertSee('datetime="2026-12-10"', false)
        ->assertDontSee(route('users.photo', $owner), false);
});

test('shows the author profile photo through the public author route', function () {
    $owner = User::factory()->create();
    $owner->forceFill(['avatar_path' => "users/{$owner->id}/foto.jpg"])->save();
    $experience = detailPageExperience(owner: $owner);
    detailPageRevision($experience);

    $this->actingAs(User::factory()->create())->get(route('community.experiences.show', $experience))
        ->assertOk()
        ->assertSee(e(route('users.photo', ['user' => $owner->id, 'v' => substr(md5($owner->avatar_path), 0, 10)])), false);
});

test('renders optional and empty data independently of persistence errors', function () {
    $experience = detailPageExperience();
    detailPageRevision($experience);

    $this->actingAs(User::factory()->create())->get(route('community.experiences.show', $experience))
        ->assertOk()->assertSeeText([
            'Sin especificar',
            'No se registraron fotografías.',
            'No se registraron parámetros técnicos.',
            'No se registraron configuraciones Hatch.',
        ])->assertDontSee('Reintentar');
});

test('reports a read failure and retries against current publication', function (bool $stillPublishable) {
    $experience = detailPageExperience();
    detailPageRevision($experience);

    $action = app(GetApprovedExperienceDetail::class);
    $failure = new QueryException('sqlite', 'select sensitive_details', [], new PDOException('private diagnostic'));
    $this->mock(GetApprovedExperienceDetail::class)->shouldReceive('execute')->once()->with($experience->id)->andThrow($failure);
    $exceptions = Exceptions::fake();

    $html = $this->actingAs(User::factory()->create())->get(route('community.experiences.show', $experience))
        ->assertOk()
        ->assertSee('No pudimos cargar la experiencia.')
        ->assertSee('Reintentar')
        ->assertDontSee('sensitive_details')
        ->assertDontSee('private diagnostic')
        ->assertDontSee('Grabado comunitario')
        ->getContent();
    $exceptions->assertReported(QueryException::class);

    $this->app->instance(GetApprovedExperienceDetail::class, $action);
    if (! $stillPublishable) {
        $experience->update(['status' => Experience::STATUS_PENDING]);
    }

    $response = $this->postJson(Livewire::getUpdateUri(), detailPageUpdate(detailPageSnapshot($html)), ['X-Livewire' => 'true']);
    if ($stillPublishable) {
        $response->assertOk()->assertJsonPath('components.0.effects.html', fn (string $html): bool => str_contains($html, 'Grabado comunitario'));
    } else {
        $response->assertNotFound();
    }
})->with([true, false]);
