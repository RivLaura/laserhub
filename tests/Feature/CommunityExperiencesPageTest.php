<?php

use App\Actions\Experiences\ListApprovedExperiences;
use App\Actions\Experiences\ListCommunityFilterOptions;
use App\Actions\Experiences\ReorderExperiencePhotos;
use App\Actions\Experiences\StorePhoto;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\Photo;
use App\Models\User;
use App\Models\WorkType;
use App\Policies\ExperiencePolicy;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function communityPageRevision(
    Experience $experience,
    string $title,
    int $version = 1,
    bool $approved = true,
): ExperienceRevision {
    $revision = $experience->revisions()->create([
        'version_number' => $version,
        'title' => $title,
        'description' => 'Descripción privada de la tarjeta',
        'result' => 'Resultado técnico',
        'material_id' => Material::firstOrCreate(['name' => 'MDF'], ['active' => true])->id,
        'work_type_id' => WorkType::firstOrCreate(['name' => 'Grabado'], ['active' => true])->id,
        'submitted_at' => now(),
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

function communityPagePhoto(ExperienceRevision $revision, ?int $order, ?string $alt = null): Photo
{
    return $revision->photos()->create([
        'path' => 'ruta-fisica-privada.jpg',
        'file_name' => 'portada.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 100,
        'display_order' => $order,
        'alt_text' => $alt,
    ]);
}

function communityPageSnapshot(string $html): string
{
    $dom = new DOMDocument;
    @$dom->loadHTML($html);

    return $dom->getElementById('community-experiences-heading')->parentNode->parentNode->getAttribute('wire:snapshot');
}

test('lets a guest open the public catalog', function () {
    $this->get(route('community.experiences.index'))->assertOk()->assertSee('Explorador de experiencias');
});

test('allows every authenticated member to browse the community', function (string $member) {
    $user = $member === 'unverified' ? User::factory()->unverified()->create() : User::factory()->create();
    if ($member === 'admin') {
        $this->seed(RolePermissionSeeder::class);
        $user->assignRole('administrador');
    }

    $html = $this->actingAs($user)
        ->get(route('community.experiences.index'))
        ->assertOk()
        ->assertSee('Explorador de experiencias')
        ->assertSee('Parámetros de corte, grabado y marcado probados por la comunidad.')
        ->assertSee('Todavía no hay experiencias publicadas por la comunidad.')
        ->getContent();

    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $links = new DOMXPath($dom);

    expect($links->query('//a[@href="'.route('community.experiences.index').'" and @aria-current="page"]')->length)->toBe(2);
})->with(['verified', 'unverified', 'admin']);

test('honors a viewAny denial before querying the initial page', function () {
    $user = User::factory()->create();
    $this->mock(ExperiencePolicy::class)->shouldReceive('viewAny')->once()->with($user)->andReturnFalse();
    $this->mock(ListApprovedExperiences::class)->shouldNotReceive('execute');

    $this->actingAs($user)->get(route('community.experiences.index'))->assertForbidden();
});

test('revalidates community authorization on Livewire requests', function () {
    $user = User::factory()->create();
    $this->mock(ExperiencePolicy::class)->shouldReceive('viewAny')->times(3)->with($user)->andReturn(true, true, false);

    Livewire::actingAs($user)->test('pages::experiences.index')
        ->assertStatus(200)
        ->call('goToPage', 2)
        ->assertForbidden();
});

test('rejects invalid or unavailable filters before querying experiences', function (
    string $property,
    string $parameter,
    mixed $value,
    string $message,
    bool $checkUrl,
) {
    $user = User::factory()->create();
    $this->actingAs($user);
    $action = app(ListApprovedExperiences::class);
    $page = Livewire::test('pages::experiences.index');
    $this->mock(ListApprovedExperiences::class)->shouldNotReceive('execute');

    if ($checkUrl) {
        Livewire::withQueryParams([$parameter => $value])->test('pages::experiences.index')
            ->assertSee(__($message));
    }

    $page->set($property, $value)
        ->assertSee(__($message))
        ->assertSee(__('experiences.community_filter_clear'));

    $this->app->instance(ListApprovedExperiences::class, $action);
    $page->call('clearFilters')
        ->assertSet('materialId', '')
        ->assertSet('workTypeId', '')
        ->assertSet('page', 1)
        ->assertDontSee(__($message));
})->with([
    'array material' => ['materialId', 'material_id', ['1'], 'experiences.community_filter_invalid', true],
    'boolean work type' => ['workTypeId', 'work_type_id', true, 'experiences.community_filter_invalid', false],
    'decimal material' => ['materialId', 'material_id', '1.5', 'experiences.community_filter_invalid', true],
    'decimal work type update' => ['workTypeId', 'work_type_id', 1.5, 'experiences.community_filter_invalid', false],
    'negative work type' => ['workTypeId', 'work_type_id', '-1', 'experiences.community_filter_invalid', true],
    'zero material' => ['materialId', 'material_id', '0', 'experiences.community_filter_invalid', true],
    'overflow work type' => ['workTypeId', 'work_type_id', '99999999999999999999999', 'experiences.community_filter_invalid', true],
    'missing material' => ['materialId', 'material_id', '999999', 'experiences.community_filter_unavailable', true],
    'missing work type' => ['workTypeId', 'work_type_id', '999999', 'experiences.community_filter_unavailable', true],
]);

test('shows only active options and rejects inactive filters for an unverified member', function () {
    $user = User::factory()->unverified()->create();
    $activeMaterial = Material::create(['name' => 'Material elegible', 'active' => true]);
    $inactiveMaterial = Material::create(['name' => 'Material archivado', 'active' => false]);
    $activeWorkType = WorkType::create(['name' => 'Tipo elegible', 'active' => true]);
    $inactiveWorkType = WorkType::create(['name' => 'Tipo archivado', 'active' => false]);

    $page = Livewire::actingAs($user)->test('pages::experiences.index')
        ->assertSee($activeMaterial->name)
        ->assertSee($activeWorkType->name)
        ->assertDontSee($inactiveMaterial->name)
        ->assertDontSee($inactiveWorkType->name);

    $this->mock(ListApprovedExperiences::class)->shouldNotReceive('execute');
    $page->set('materialId', (string) $inactiveMaterial->id)
        ->assertSee(__('experiences.community_filter_unavailable'));

    Livewire::withQueryParams(['work_type_id' => $inactiveWorkType->id])->test('pages::experiences.index')
        ->assertSee(__('experiences.community_filter_unavailable'));
});

test('keeps title search available when both active catalogs are empty', function () {
    $user = User::factory()->create();
    $material = Material::create(['name' => 'Material inactivo sin reemplazo', 'active' => false]);
    $workType = WorkType::create(['name' => 'Tipo inactivo sin reemplazo', 'active' => false]);

    $html = $this->actingAs($user)->get(route('community.experiences.index'))
        ->assertOk()
        ->assertDontSee($material->name)
        ->assertDontSee($workType->name)
        ->getContent();

    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);

    foreach ([
        'materialId' => __('experiences.community_filter_all_materials'),
        'workTypeId' => __('experiences.community_filter_all_work_types'),
    ] as $property => $label) {
        // Cada filtro es un grupo de opciones únicas (radio) con "Todos…" como única opción disponible.
        $radios = $xpath->query('//input[@type="radio"][@*[name()="wire:model.live" and .="'.$property.'"]]');
        expect($radios->length)->toBe(1);

        $radio = $radios->item(0);
        expect($radio->hasAttribute('value'))->toBeTrue()
            ->and($radio->getAttribute('value'))->toBe('')
            ->and(trim($radio->parentNode->textContent))->toBe($label);
    }

    Livewire::actingAs($user)->test('pages::experiences.index')
        ->assertSee(__('experiences.community_filter_all_materials'))
        ->assertSee(__('experiences.community_filter_all_work_types'))
        ->assertSee('Todavía no hay experiencias publicadas por la comunidad.')
        ->set('search', 'madera')
        ->assertSee(__('experiences.community_search_empty'))
        ->assertDontSee(__('experiences.community_filter_options_failed'));
});

test('preserves criteria and retries after filter options fail to load', function () {
    $user = User::factory()->create();
    $material = Material::create(['name' => 'Material de prueba', 'active' => true]);
    $workType = WorkType::create(['name' => 'Tipo de prueba', 'active' => true]);
    $optionsAction = app(ListCommunityFilterOptions::class);
    $listingAction = app(ListApprovedExperiences::class);
    $this->mock(ListCommunityFilterOptions::class)
        ->shouldReceive('execute')->once()
        ->andThrow(new QueryException('testing', 'select options', [], new RuntimeException('fallo interno')));
    $this->mock(ListApprovedExperiences::class)->shouldNotReceive('execute');

    $page = Livewire::actingAs($user)->withQueryParams([
        'page' => 2,
        'search' => 'madera',
        'material_id' => (string) $material->id,
        'work_type_id' => (string) $workType->id,
    ])->test('pages::experiences.index')
        ->assertSee(__('experiences.community_filter_options_failed'))
        ->assertSee('Reintentar')
        ->assertDontSee('fallo interno')
        ->assertDontSee(__('experiences.community_filter_empty'));

    $this->app->instance(ListCommunityFilterOptions::class, $optionsAction);
    $this->app->instance(ListApprovedExperiences::class, $listingAction);
    $page->call('$refresh')
        ->assertSet('page', '2')
        ->assertSet('search', 'madera')
        ->assertSet('materialId', (string) $material->id)
        ->assertSet('workTypeId', (string) $workType->id)
        ->assertSee(__('experiences.community_filter_empty'))
        ->assertDontSee(__('experiences.community_filter_options_failed'));
});

test('keeps the public catalog working after the session is lost', function () {
    $user = User::factory()->create();
    $html = $this->actingAs($user)->get(route('community.experiences.index'))->assertOk()->getContent();

    $snapshot = communityPageSnapshot($html);
    expect($snapshot)->not->toBeEmpty();

    Auth::guard()->logout();
    Auth::forgetGuards();
    $this->flushSession();

    // v1.1: el catálogo es público, así que perder la sesión no corta la navegación.
    $this->postJson(Livewire::getUpdateUri(), [
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => ['page' => 2],
            'calls' => [],
        ]],
    ], ['X-Livewire' => 'true'])->assertOk();
});

test('shows only the exact current publishable revision and its public card data', function () {
    $user = User::factory()->create();
    $visible = $user->experiences()->create(['status' => Experience::STATUS_APPROVED]);
    $historical = communityPageRevision($visible, 'Título histórico excluido');
    $historicalPhoto = communityPagePhoto($historical, 1);
    communityPageRevision($visible, 'Título vigente visible', 2);

    foreach ([Experience::STATUS_PENDING, Experience::STATUS_REJECTED] as $status) {
        $hidden = $user->experiences()->create(['status' => $status]);
        communityPageRevision($hidden, 'Título excluido '.$status);
    }

    $deleted = $user->experiences()->create(['status' => Experience::STATUS_APPROVED]);
    communityPageRevision($deleted, 'Título eliminado');
    $deleted->delete();

    $superseded = $user->experiences()->create(['status' => Experience::STATUS_APPROVED]);
    communityPageRevision($superseded, 'Título aprobado anterior');
    communityPageRevision($superseded, 'Título nuevo sin aprobar', 2, approved: false);

    $this->actingAs($user)->get(route('community.experiences.index'))->assertOk()
        ->assertSee('Título vigente visible')
        ->assertSee('MDF')
        ->assertSee('Grabado')
        ->assertSee('Sin fotografía')
        ->assertDontSee('Título histórico excluido')
        ->assertDontSee('Título excluido')
        ->assertDontSee('Título eliminado')
        ->assertDontSee('Título aprobado anterior')
        ->assertDontSee('Título nuevo sin aprobar')
        ->assertDontSee('Descripción privada de la tarjeta')
        ->assertDontSee(route('experience-photos.show', $historicalPhoto));
});

test('discards a publication lost during eager loading and retains the original paginator total', function () {
    $user = User::factory()->create();
    $visible = $user->experiences()->create(['status' => Experience::STATUS_APPROVED]);
    communityPageRevision($visible, 'Publicación conservada');
    $withdrawn = $user->experiences()->create(['status' => Experience::STATUS_APPROVED]);
    $old = communityPageRevision($withdrawn, 'Publicación retirada');
    $oldPhoto = communityPagePhoto($old, 1);
    $inserted = false;

    Event::listen('eloquent.retrieved: '.Experience::class, function (Experience $selected) use ($withdrawn, &$inserted): void {
        if (! $inserted && $selected->is($withdrawn)) {
            $inserted = true;
            communityPageRevision($selected, 'Revisión pendiente durante la precarga', 2, approved: false);
        }
    });

    Livewire::actingAs($user)->test('pages::experiences.index')
        ->assertSee('Publicación conservada')
        ->assertDontSee('Publicación retirada')
        ->assertDontSee('Revisión pendiente durante la precarga')
        ->assertDontSee(route('experience-photos.show', $oldPhoto))
        ->assertViewHas('experiences', fn (LengthAwarePaginator $experiences): bool => $experiences->total() === 2 && $experiences->count() === 1);

    expect($inserted)->toBeTrue();
});

test('paginates fifteen at a time by descending creation date and ID', function () {
    $user = User::factory()->create();

    $experienceIds = [];
    foreach (range(1, 17) as $number) {
        $experience = $user->experiences()->create(['status' => Experience::STATUS_APPROVED]);
        $experience->forceFill([
            'created_at' => $number === 1 ? '2026-11-24 10:00:00' : '2026-11-23 10:00:00',
        ])->save();
        communityPageRevision($experience, sprintf('Trabajo comunitario %02d', $number));
        $experienceIds[$number] = $experience->id;
    }

    $firstPage = array_map(fn (int $number): string => sprintf('Trabajo comunitario %02d', $number), [1, ...range(17, 4)]);

    Livewire::actingAs($user)->test('pages::experiences.index')
        ->assertSeeInOrder($firstPage)
        ->assertSeeHtml('href="'.route('community.experiences.show', ['experience' => $experienceIds[1], 'page' => 1]).'" wire:navigate')
        ->assertDontSee('Trabajo comunitario 03')
        ->assertViewHas('experiences', fn (LengthAwarePaginator $experiences): bool => $experiences->count() === 15)
        ->call('goToPage', 2)
        ->assertSeeInOrder(['Trabajo comunitario 03', 'Trabajo comunitario 02'])
        ->assertSeeHtml('href="'.route('community.experiences.show', ['experience' => $experienceIds[3], 'page' => 2]).'" wire:navigate')
        ->assertDontSee('Trabajo comunitario 04')
        ->call('goToPage', 3)
        ->assertSee('No hay experiencias para mostrar en esta página.')
        ->assertSee('Volver a la primera página')
        ->call('goToPage', 1)
        ->assertSeeInOrder($firstPage);
});

test('searches titles for an unverified member and preserves the criterion while paginating', function () {
    $user = User::factory()->unverified()->create();
    $experience = $user->experiences()->create(['status' => Experience::STATUS_APPROVED]);
    $revision = communityPageRevision($experience, 'Grabado 0 en madera');
    $cover = communityPagePhoto($revision, 1, 'Portada del grabado');

    $matchingRevisions = [];
    foreach (range(1, 15) as $number) {
        $matching = $user->experiences()->create(['status' => Experience::STATUS_APPROVED]);
        $matchingRevisions[$number] = communityPageRevision($matching, sprintf('Trabajo en madera %02d', $number));
    }

    $other = $user->experiences()->create(['status' => Experience::STATUS_APPROVED]);
    $otherRevision = communityPageRevision($other, 'Corte en acrílico');

    $detailUrl = route('community.experiences.show', [
        'experience' => $experience->id,
        'page' => 2,
        'search' => 'madera',
    ]);

    Livewire::actingAs($user)->test('pages::experiences.index')
        ->assertSee('Corte en acrílico')
        ->call('goToPage', 2)
        ->set('search', '  madera  ')
        ->assertSet('page', 1)
        ->assertSee('Trabajo en madera 15')
        ->assertDontSee('Corte en acrílico')
        ->call('goToPage', 2)
        ->assertSee('Grabado 0 en madera')
        ->assertDontSee('Trabajo en madera 15')
        ->assertDontSee('Corte en acrílico')
        ->assertSeeHtml('href="'.e($detailUrl).'" wire:navigate')
        ->assertSeeHtml('src="'.route('experience-photos.show', $cover).'"')
        ->call('goToPage', 3)
        ->assertSee('No hay experiencias para mostrar en esta página.')
        ->assertDontSee(__('experiences.community_search_empty'))
        ->set('search', '0 en madera')
        ->assertSet('page', 1)
        ->assertSee('Grabado 0 en madera')
        ->set('search', '0')
        ->assertDontSee('Trabajo en madera 15')
        ->assertSee('Grabado 0 en madera')
        ->set('search', '   ')
        ->assertSee('Corte en acrílico')
        ->set('search', 'sin coincidencias')
        ->assertSee(__('experiences.community_search_empty'))
        ->assertSee(__('experiences.community_search_clear'))
        ->call('clearSearch')
        ->assertSet('search', '')
        ->assertSet('page', 1)
        ->assertSee('Corte en acrílico');

    Livewire::withQueryParams(['search' => 'madera', 'page' => 2])->test('pages::experiences.index')
        ->assertSee('Grabado 0 en madera')
        ->assertDontSee('Corte en acrílico')
        ->call('clearSearch')
        ->assertSet('page', 1)
        ->assertSee('Corte en acrílico');

    $material = Material::create(['name' => 'Material filtrable', 'active' => true]);
    $workType = WorkType::create(['name' => 'Tipo filtrable', 'active' => true]);
    foreach ([$revision, ...$matchingRevisions] as $matchingRevision) {
        $matchingRevision->update([
            'material_id' => $material->id,
            'work_type_id' => $workType->id,
        ]);
    }

    $filters = ['material_id' => (string) $material->id, 'work_type_id' => (string) $workType->id];
    $filteredDetailUrl = route('community.experiences.show', [
        'experience' => $experience->id,
        'page' => 2,
        'search' => 'madera',
    ] + $filters);

    $page = Livewire::withQueryParams(['page' => 2, 'search' => 'madera'] + $filters)
        ->test('pages::experiences.index')
        ->assertSeeHtml('href="'.e($filteredDetailUrl).'" wire:navigate')
        ->assertSet('materialId', (string) $material->id)
        ->assertSet('workTypeId', (string) $workType->id)
        ->set('materialId', '')
        ->assertSet('page', 1)
        ->assertSet('workTypeId', (string) $workType->id)
        ->call('goToPage', 2)
        ->assertSee('Grabado 0 en madera')
        ->set('workTypeId', '')
        ->assertSet('page', 1)
        ->set('materialId', (string) $material->id)
        ->call('goToPage', 2)
        ->set('workTypeId', (string) $workType->id)
        ->assertSet('page', 1)
        ->call('goToPage', 2)
        ->assertSeeHtml('href="'.e($filteredDetailUrl).'" wire:navigate')
        ->call('clearSearch')
        ->assertSet('page', 1)
        ->assertSet('search', '')
        ->assertSet('materialId', (string) $material->id)
        ->assertSet('workTypeId', (string) $workType->id)
        ->assertDontSee('Corte en acrílico')
        ->set('search', 'título sin coincidencias')
        ->assertSee(__('experiences.community_filter_empty'))
        ->assertDontSee(__('experiences.community_search_empty'))
        ->call('clearFilters')
        ->assertSet('page', 1)
        ->assertSet('search', 'título sin coincidencias')
        ->assertSet('materialId', '')
        ->assertSet('workTypeId', '')
        ->assertSee(__('experiences.community_search_empty'));

    $otherRevision->update(['material_id' => $material->id]);
    $otherMaterial = Material::create(['name' => 'Otro material filtrable', 'active' => true]);
    $matchingRevisions[15]->update(['material_id' => $otherMaterial->id]);
    $experience->delete();

    $page->call('clearSearch')
        ->set('materialId', (string) $material->id)
        ->assertSee('Corte en acrílico')
        ->assertDontSee('Trabajo en madera 15')
        ->set('materialId', '')
        ->set('workTypeId', (string) $workType->id)
        ->assertSee('Trabajo en madera 15')
        ->assertDontSee('Corte en acrílico')
        ->set('materialId', (string) $material->id)
        ->assertDontSee('Trabajo en madera 15')
        ->assertDontSee('Corte en acrílico')
        ->set('search', 'Grabado 0 en madera')
        ->assertSee(__('experiences.community_filter_empty'));

    $otherMaterial->update(['active' => false]);
    $unmatchedWorkType = WorkType::create(['name' => 'Tipo sin publicaciones', 'active' => true]);

    $page->call('clearSearch')
        ->call('clearFilters')
        ->assertSee('Trabajo en madera 15')
        ->set('workTypeId', (string) $unmatchedWorkType->id)
        ->assertSee(__('experiences.community_filter_empty'));
});

test('distinguishes a search without matches from an empty general listing', function () {
    $user = User::factory()->create();
    $emptyListing = 'Todavía no hay experiencias publicadas por la comunidad.';

    Livewire::actingAs($user)->test('pages::experiences.index')
        ->assertSee($emptyListing)
        ->assertDontSee(__('experiences.community_search_empty'))
        ->set('search', 'madera')
        ->assertSee(__('experiences.community_search_empty'))
        ->assertDontSee($emptyListing)
        ->call('clearSearch')
        ->assertSee($emptyListing);
});

test('rejects invalid search values from the URL and Livewire before querying', function (mixed $search, string $messageKey) {
    $user = User::factory()->create();
    $experience = $user->experiences()->create(['status' => Experience::STATUS_APPROVED]);
    communityPageRevision($experience, 'Grabado en madera');
    $message = __($messageKey);
    $action = app(ListApprovedExperiences::class);
    $this->mock(ListApprovedExperiences::class)->shouldNotReceive('execute');

    $this->actingAs($user)->get(route('community.experiences.index', ['search' => $search]))
        ->assertOk()->assertSee($message);

    $page = Livewire::withQueryParams(['search' => $search])->test('pages::experiences.index')
        ->assertSee($message)
        ->set('search', $search)
        ->assertSee($message);

    $this->app->instance(ListApprovedExperiences::class, $action);

    $page->set('search', 'madera')
        ->assertDontSee($message)
        ->assertSee('Grabado en madera');

    $this->mock(ListApprovedExperiences::class)->shouldNotReceive('execute');
    $page->set('search', $search)->assertSee($message);

    $this->app->instance(ListApprovedExperiences::class, $action);
    $page->call('clearSearch')
        ->assertDontSee($message)
        ->assertSee('Grabado en madera');
})->with([
    'array' => [['madera'], 'experiences.community_search_string'],
    'too long' => [str_repeat('á', 101), 'experiences.community_search_max'],
]);

test('rejects invalid page values before querying from both HTTP and Livewire', function (mixed $page) {
    $user = User::factory()->create();
    $message = 'Ingresá un número de página entero entre 1 y 10000.';
    $this->mock(ListApprovedExperiences::class)->shouldNotReceive('execute');

    $this->actingAs($user)->get(route('community.experiences.index', ['page' => $page]))
        ->assertOk()->assertSee($message);

    Livewire::withQueryParams(['page' => $page])->test('pages::experiences.index')
        ->assertSee($message)
        ->call('goToPage', $page)
        ->assertSee($message)
        ->set('page', $page)
        ->assertSee($message);
})->with([
    'empty' => [''],
    'zero' => [0],
    'negative' => [-1],
    'above the maximum' => [10_001],
    'decimal' => [1.5],
    'text' => ['abc'],
    'array' => [[1]],
    'overflow' => ['999999999999999999999999999999'],
]);

test('allows page 10000 and stops offering forward navigation there', function () {
    $user = User::factory()->create();
    $experience = $user->experiences()->create(['status' => Experience::STATUS_APPROVED]);
    communityPageRevision($experience, 'Publicación para comprobar el límite');
    $firstPage = app(ListApprovedExperiences::class)->execute()->get();

    $this->app->bind(LengthAwarePaginator::class, static fn ($app, array $parameters) => new LengthAwarePaginator(
        $firstPage,
        150_015,
        $parameters['perPage'],
        $parameters['currentPage'],
        $parameters['options'],
    ));

    Livewire::actingAs($user)->withQueryParams(['page' => '9999'])->test('pages::experiences.index')
        ->assertSee('Página 9999 de 10000')
        ->assertSee('Siguiente')
        ->call('goToPage', 10_000)
        ->assertSee('Página 10000 de 10000')
        ->assertSee('Anterior')
        ->assertDontSee('Siguiente')
        ->call('goToPage', 10_001)
        ->assertSee('Ingresá un número de página entero entre 1 y 10000.');
});

test('selects the ordered cover from each current revision in a single photo query', function () {
    $user = User::factory()->create();
    $first = communityPageRevision($user->experiences()->create(['status' => Experience::STATUS_APPROVED]), 'Primera tarjeta');
    $last = communityPagePhoto($first, 2);
    $ordered = communityPagePhoto($first, 1, 'Vista de la primera pieza');
    $tie = communityPagePhoto($first, 1);

    $second = communityPageRevision($user->experiences()->create(['status' => Experience::STATUS_APPROVED]), 'Segunda tarjeta');
    $numeric = communityPagePhoto($second, 1);
    $nullOrder = communityPagePhoto($second, null);

    $third = communityPageRevision($user->experiences()->create(['status' => Experience::STATUS_APPROVED]), 'Tarjeta sin portada');

    DB::enableQueryLog();
    try {
        $this->actingAs($user)->get(route('community.experiences.index'))
            ->assertOk()
            ->assertSee(route('experience-photos.show', $ordered))
            ->assertSee('alt="Vista de la primera pieza"', false)
            ->assertSee(route('experience-photos.show', $nullOrder))
            ->assertSee('alt="Fotografía de Segunda tarjeta"', false)
            ->assertSee($third->title)
            ->assertSee('Sin fotografía')
            ->assertDontSee(route('experience-photos.show', $last))
            ->assertDontSee(route('experience-photos.show', $tie))
            ->assertDontSee(route('experience-photos.show', $numeric))
            ->assertDontSee('ruta-fisica-privada.jpg');

        $photoQueries = collect(DB::getQueryLog())
            ->filter(fn (array $query): bool => preg_match('/\bfrom\s+["`]?photos\b/i', $query['query']) === 1);

        expect($photoQueries)->toHaveCount(1);
    } finally {
        DB::disableQueryLog();
    }
});

test('reports query errors without exposing details and allows a retry', function () {
    $user = User::factory()->create();
    $action = app(ListApprovedExperiences::class);
    $failure = new QueryException('sqlite', 'select sensitive_details', [], new PDOException('private diagnostic'));
    $this->mock(ListApprovedExperiences::class)->shouldReceive('execute')->once()->andThrow($failure);
    $exceptions = Exceptions::fake();

    $html = $this->actingAs($user)->get(route('community.experiences.index'))
        ->assertOk()
        ->assertSee('No pudimos cargar las experiencias.')
        ->assertSee('Reintentar')
        ->assertDontSee('sensitive_details')
        ->assertDontSee('private diagnostic')
        ->assertDontSee('Todavía no hay experiencias publicadas por la comunidad.')
        ->getContent();

    $exceptions->assertReported(QueryException::class);

    $this->app->instance(ListApprovedExperiences::class, $action);
    $this->postJson(Livewire::getUpdateUri(), [
        'components' => [[
            'snapshot' => communityPageSnapshot($html),
            'updates' => [],
            'calls' => [['method' => '$refresh', 'params' => []]],
        ]],
    ], ['X-Livewire' => 'true'])->assertOk()
        ->assertJsonPath('components.0.effects.html', fn (string $html): bool => str_contains($html, 'Todavía no hay experiencias publicadas por la comunidad.'));
});

test('uses the reordered cover after publication and keeps a later upload at the end', function () {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('experience_photos');
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $experience = $owner->experiences()->create(['status' => Experience::STATUS_PENDING]);
    $revision = communityPageRevision($experience, 'Portada reordenada', approved: false);
    $revision->update(['submitted_at' => null]);
    $first = communityPagePhoto($revision, null);
    $cover = communityPagePhoto($revision, 3);

    app(ReorderExperiencePhotos::class)->execute($owner, $revision, [$cover->id, $first->id]);
    $new = app(StorePhoto::class)->execute($owner, $revision, UploadedFile::fake()->image('final.jpg'));

    expect($new->display_order)->toBe(3);
    $revision->update(['submitted_at' => now()]);
    $revision->moderations()->create([
        'moderator_id' => $owner->id,
        'decision' => Experience::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);
    $experience->update(['status' => Experience::STATUS_APPROVED]);

    $this->actingAs($owner)->get(route('community.experiences.index'))
        ->assertOk()
        ->assertSee(route('experience-photos.show', $cover))
        ->assertDontSee(route('experience-photos.show', $first))
        ->assertDontSee(route('experience-photos.show', $new));
});
