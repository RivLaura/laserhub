<?php

use App\Models\Category;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\Photo;
use App\Models\User;
use App\Models\WorkType;
use App\Policies\ExperiencePolicy;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

/** @param array<string, mixed> $attributes */
function addCommunityRevision(Experience $experience, int $version = 1, array $attributes = []): ExperienceRevision
{
    return $experience->revisions()->create($attributes + [
        'version_number' => $version,
        'title' => 'Grabado en MDF',
        'description' => 'Descripción técnica',
        'result' => 'Resultado técnico',
        'material_id' => Material::firstOrCreate(['name' => 'MDF'], ['active' => true])->id,
        'work_type_id' => WorkType::firstOrCreate(['name' => 'Grabado'], ['active' => true])->id,
        'submitted_at' => now(),
    ]);
}

function approveCommunityRevision(ExperienceRevision $revision): void
{
    $revision->moderations()->create([
        'moderator_id' => User::factory()->create()->id,
        'decision' => Experience::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);
}

/** @param array<string, mixed> $attributes */
function createCommunityExperience(User $owner, array $attributes = []): Experience
{
    $experience = $owner->experiences()->create(['status' => Experience::STATUS_APPROVED]);
    approveCommunityRevision(addCommunityRevision($experience, attributes: $attributes));

    return $experience;
}

function addCommunityPhoto(ExperienceRevision $revision, string $fileName): Photo
{
    $path = "experiences/{$revision->experience_id}/revisions/{$revision->id}/{$fileName}";
    $contents = UploadedFile::fake()->image($fileName)->getContent();
    Storage::disk('experience_photos')->put($path, $contents);

    return $revision->photos()->create([
        'file_name' => $fileName,
        'mime_type' => 'image/jpeg',
        'file_size' => strlen($contents),
        'path' => $path,
    ]);
}

test('authenticated users can consult all three community endpoints', function (bool $verified) {
    $user = $verified ? User::factory()->create() : User::factory()->unverified()->create();
    $experience = createCommunityExperience(User::factory()->create());

    $this->actingAs($user)
        ->getJson(route('experiences.index'))
        ->assertOk()
        ->assertJsonPath('data.0.id', $experience->id)
        ->assertJsonPath('current_page', 1)
        ->assertJsonPath('per_page', 15);

    $this->getJson(route('experiences.filter-options.index'))->assertOk();
    $this->getJson(route('experiences.show', $experience->id))->assertOk();
})->with(['verified' => [true], 'unverified' => [false]]);

test('an approved experience remains visible and filterable after category deactivation', function (string $type, string $filter, string $optionsKey) {
    $this->seed(RolePermissionSeeder::class);
    $administrator = User::factory()->create()->assignRole('administrador');
    $owner = User::factory()->create()->assignRole('usuario');
    $experience = createCommunityExperience($owner)->refresh();
    $revision = $experience->latestRevision()->firstOrFail();
    $approval = $revision->moderations()->sole();
    $material = $revision->material()->firstOrFail();
    $workType = $revision->workType()->firstOrFail();
    $category = Category::create(['name' => 'Catálogo de prueba', 'type' => $type, 'active' => true]);
    $catalog = $type === 'material' ? $material : $workType;
    $association = $type === 'material' ? $category->materials() : $category->workTypes();
    $association->attach($catalog);

    $listUrl = route('experiences.index', [$filter => $catalog->id]);
    $detailUrl = route('experiences.show', $experience);
    $optionsUrl = route('experiences.filter-options.index');

    $this->actingAs($owner);
    $this->getJson($listUrl)->assertOk()
        ->assertJsonPath('data.0.id', $experience->id);
    $this->getJson($detailUrl)->assertOk()
        ->assertJsonPath('revision.id', $revision->id);
    $this->getJson($optionsUrl)->assertOk()
        ->assertJsonPath($optionsKey.'.0.id', $catalog->id);

    $this->actingAs($administrator)
        ->patchJson(route('admin.categories.status.update', $category), ['active' => false])
        ->assertOk()
        ->assertJsonPath('category.active', false);

    $this->actingAs($owner);
    $this->getJson($listUrl)->assertOk()
        ->assertJsonPath('data.0.id', $experience->id)
        ->assertJsonPath('data.0.latest_revision.id', $revision->id);
    $this->getJson($detailUrl)->assertOk()
        ->assertJsonPath('experience.status', Experience::STATUS_APPROVED)
        ->assertJsonPath('revision.id', $revision->id)
        ->assertJsonPath('revision.material.id', $material->id)
        ->assertJsonPath('revision.work_type.id', $workType->id);
    $this->getJson($optionsUrl)->assertOk()
        ->assertJsonPath($optionsKey, [$catalog->only(['id', 'name'])]);

    $this->assertDatabaseHas('categories', ['id' => $category->id, 'active' => false]);
    $this->assertDatabaseHas($association->getTable(), ['category_id' => $category->id, $filter => $catalog->id]);
    $this->assertDatabaseCount($association->getTable(), 1);
    foreach ([$experience, $revision, $approval, $material, $workType] as $record) {
        expect($record->fresh()->getAttributes())->toBe($record->getAttributes());
    }
})->with([
    'material category' => ['material', 'material_id', 'materials'],
    'work type category' => ['work_type', 'work_type_id', 'work_types'],
]);

test('guests receive a JSON authentication error on all community endpoints', function () {
    foreach ([
        route('experiences.index'),
        route('experiences.filter-options.index'),
        route('experiences.show', 1),
    ] as $url) {
        $this->getJson($url)->assertUnauthorized()->assertJsonStructure(['message']);
    }

    $this->get(route('experiences.index'))->assertRedirect(route('login'));
});

test('listing and filter options honor a denial of viewAny before validation', function () {
    $user = User::factory()->create();
    $this->mock(ExperiencePolicy::class)
        ->shouldReceive('viewAny')
        ->twice()
        ->with($user)
        ->andReturnFalse();

    $this->actingAs($user)
        ->getJson(route('experiences.index', ['per_page' => 0]))
        ->assertForbidden()
        ->assertJsonStructure(['message']);
    $this->getJson(route('experiences.filter-options.index'))
        ->assertForbidden()
        ->assertJsonStructure(['message']);
});

test('only the current approved revision is exposed in the list and detail', function () {
    $this->seed(RolePermissionSeeder::class);
    $owner = User::factory()->create()->assignRole('usuario');
    $moderator = User::factory()->create()->assignRole('administrador');

    $visible = createCommunityExperience($owner, ['title' => 'Título histórico']);
    $current = addCommunityRevision($visible, 2);
    approveCommunityRevision($current);

    $pending = createCommunityExperience($owner);
    $pending->update(['status' => Experience::STATUS_PENDING]);
    $rejected = createCommunityExperience($owner);
    $rejected->update(['status' => Experience::STATUS_REJECTED]);
    $deleted = createCommunityExperience($owner);
    $deleted->delete();
    $historical = createCommunityExperience($owner);
    addCommunityRevision($historical, 2);
    $neverApproved = $owner->experiences()->create(['status' => Experience::STATUS_APPROVED]);
    addCommunityRevision($neverApproved);

    $this->actingAs($owner)
        ->getJson(route('experiences.index'))
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data', [[
            'id' => $visible->id,
            'status' => 'approved',
            'created_at' => $visible->created_at->toISOString(),
            'latest_revision' => [
                'id' => $current->id,
                'version_number' => 2,
                'title' => $current->title,
                'material' => ['id' => $current->material_id, 'name' => 'MDF'],
                'work_type' => ['id' => $current->work_type_id, 'name' => 'Grabado'],
            ],
        ]]);

    $this->getJson(route('experiences.index', ['search' => 'histórico']))
        ->assertOk()
        ->assertJsonPath('data', []);

    foreach ([$owner, $moderator] as $reader) {
        $this->actingAs($reader);
        foreach ([$pending, $rejected, $deleted, $historical, $neverApproved] as $hidden) {
            $this->getJson(route('experiences.show', $hidden->id))->assertNotFound();
        }
    }
});

test('search and filters select the current revision independently and in combination', function () {
    $user = User::factory()->create();
    $material = Material::create(['name' => 'Madera', 'active' => false]);
    $workType = WorkType::create(['name' => 'Corte', 'active' => false]);
    $matching = createCommunityExperience($user, [
        'title' => 'Corte fino en madera',
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
    ]);
    $sameMaterial = createCommunityExperience($user, [
        'title' => 'Grabado fino',
        'material_id' => $material->id,
    ]);
    $sameWorkType = createCommunityExperience($user, [
        'title' => 'Corte grueso',
        'work_type_id' => $workType->id,
    ]);
    $sameFilters = createCommunityExperience($user, [
        'title' => 'Corte ancho',
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
    ]);
    $filters = ['material_id' => $material->id, 'work_type_id' => $workType->id];

    $this->actingAs($user);
    foreach ([
        [['search' => '  fino  '], [$sameMaterial->id, $matching->id]],
        [['material_id' => $material->id], [$sameFilters->id, $sameMaterial->id, $matching->id]],
        [['work_type_id' => $workType->id], [$sameFilters->id, $sameWorkType->id, $matching->id]],
        [$filters, [$sameFilters->id, $matching->id]],
        [$filters + ['search' => 'fino'], [$matching->id]],
        [['material_id' => 99999], []],
        [['work_type_id' => 99999], []],
    ] as [$query, $expected]) {
        $response = $this->getJson(route('experiences.index', $query))->assertOk();
        expect(array_column($response->json('data'), 'id'))->toBe($expected);
    }
});

test('rejects invalid listing parameters with structured JSON errors', function (string $key, string|array $value) {
    $this->actingAs(User::factory()->create())
        ->getJson(route('experiences.index', [$key => $value]))
        ->assertUnprocessable()
        ->assertJsonStructure(['message', 'errors'])
        ->assertJsonValidationErrors($key);
})->with([
    'search array' => ['search', ['MDF']],
    'search too long' => ['search', str_repeat('á', 101)],
    'material zero' => ['material_id', '0'],
    'material blank' => ['material_id', ''],
    'work type negative' => ['work_type_id', '-1'],
    'work type decimal' => ['work_type_id', '1.5'],
    'page zero' => ['page', '0'],
    'page above maximum' => ['page', '10001'],
    'page array' => ['page', ['1']],
    'page size zero' => ['per_page', '0'],
    'page size above maximum' => ['per_page', '101'],
]);

test('paginates by creation date and then ID and preserves only validated query parameters in links', function () {
    $user = User::factory()->create();
    $first = createCommunityExperience($user);
    $last = createCommunityExperience($user);
    $second = createCommunityExperience($user);

    $first->forceFill(['created_at' => '2026-11-24 10:00:00'])->save();
    $last->forceFill(['created_at' => '2026-11-23 10:00:00'])->save();
    $second->forceFill(['created_at' => '2026-11-23 10:00:00'])->save();

    $filters = [
        'search' => 'MDF',
        'material_id' => Material::sole()->id,
        'work_type_id' => WorkType::sole()->id,
        'per_page' => 1,
    ];

    $this->actingAs($user);
    $page = $this->getJson(route('experiences.index', [
        'search' => '  MDF  ',
        'page' => 2,
        'revision_id' => 45,
    ] + $filters))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $second->id)
        ->assertJsonPath('current_page', 2)
        ->assertJsonPath('per_page', 1)
        ->assertJsonPath('total', 3)
        ->assertJsonPath('last_page', 3)
        ->assertJsonPath('first_page_url', route('experiences.index', $filters + ['page' => 1]))
        ->assertJsonPath('last_page_url', route('experiences.index', $filters + ['page' => 3]));

    $this->getJson($page->json('prev_page_url'))->assertJsonPath('data.0.id', $first->id);
    $this->getJson($page->json('next_page_url'))->assertJsonPath('data.0.id', $last->id);
});

test('caps navigation at page 10000 while preserving the actual pagination metadata', function () {
    $this->app->bind(LengthAwarePaginator::class, static fn ($app, array $parameters) => new LengthAwarePaginator(
        $parameters['items'],
        20003,
        $parameters['perPage'],
        $parameters['currentPage'],
        $parameters['options'],
    ));

    $filters = [
        'search' => 'MDF',
        'material_id' => 12,
        'work_type_id' => 34,
        'per_page' => 2,
    ];
    $lastAccessibleUrl = route('experiences.index', $filters + ['page' => 10000]);

    $page = $this->actingAs(User::factory()->create())
        ->getJson(route('experiences.index', $filters + ['page' => 9999]))
        ->assertOk()
        ->assertJsonPath('current_page', 9999)
        ->assertJsonPath('per_page', 2)
        ->assertJsonPath('total', 20003)
        ->assertJsonPath('last_page', 10002)
        ->assertJsonPath('first_page_url', route('experiences.index', $filters + ['page' => 1]))
        ->assertJsonPath('prev_page_url', route('experiences.index', $filters + ['page' => 9998]))
        ->assertJsonPath('next_page_url', $lastAccessibleUrl)
        ->assertJsonPath('last_page_url', $lastAccessibleUrl);

    $this->getJson($page->json('last_page_url'))
        ->assertOk()
        ->assertJsonPath('current_page', 10000)
        ->assertJsonPath('total', 20003)
        ->assertJsonPath('last_page', 10002)
        ->assertJsonPath('prev_page_url', route('experiences.index', $filters + ['page' => 9999]))
        ->assertJsonPath('last_page_url', $lastAccessibleUrl)
        ->assertJsonPath('next_page_url', null);
});

test('returns an empty JSON array and pagination metadata when no experiences match', function () {
    $this->actingAs(User::factory()->create())
        ->getJson(route('experiences.index', ['search' => 'sin coincidencias', 'page' => 10000, 'per_page' => 100]))
        ->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('current_page', 10000)
        ->assertJsonPath('per_page', 100)
        ->assertJsonPath('total', 0)
        ->assertJsonPath('last_page', 1)
        ->assertJsonPath('next_page_url', null);
});

test('detail preserves technical data and protected photo URLs while ignoring historical revision selection', function () {
    $disk = Storage::fake('experience_photos');
    $owner = User::factory()->create();
    $experience = createCommunityExperience($owner, ['title' => 'Título privado histórico']);
    $historical = $experience->revisions()->sole();
    $historicalPhoto = addCommunityPhoto($historical, 'historica.jpg');
    $current = addCommunityRevision($experience, 2);
    approveCommunityRevision($current);

    $parameter = ['name' => 'Velocidad', 'value' => '120', 'unit' => 'mm/s', 'value_type' => 'number'];
    $current->technicalParameters()->create($parameter);
    $hatch = $current->hatchConfigurations()->create(['name' => 'Relleno']);
    $hatch->hatchParameters()->create($parameter);
    $photo = addCommunityPhoto($current, 'muestra.jpg');

    $response = $this->actingAs(User::factory()->unverified()->create())
        ->getJson(route('experiences.show', [$experience->id, 'revision_id' => $historical->id]))
        ->assertOk()
        ->assertJsonPath('experience', ['id' => $experience->id, 'status' => 'approved'])
        ->assertJsonPath('revision.id', $current->id)
        ->assertJsonPath('revision.version_number', 2)
        ->assertJsonPath('revision.title', $current->title)
        ->assertJsonPath('revision.description', $current->description)
        ->assertJsonPath('revision.result', $current->result)
        ->assertJsonPath('revision.material.name', 'MDF')
        ->assertJsonPath('revision.work_type.name', 'Grabado')
        ->assertJsonPath('revision.technical_parameters.0.name', 'Velocidad')
        ->assertJsonPath('revision.hatch_configurations.0.parameters.0.value', '120')
        ->assertJsonPath('revision.photos', [[
            'id' => $photo->id,
            'file_name' => 'muestra.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => $photo->file_size,
            'alt_text' => null,
            'display_order' => null,
            'url' => route('experience-photos.show', $photo),
        ]])
        ->assertJsonMissingPath('revision.moderations')
        ->assertJsonMissingPath('experience.user_id')
        ->assertJsonMissingPath('experience.revisions');

    expect(json_encode($response->json(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
        ->not->toContain($owner->email, $historical->title, $historicalPhoto->file_name, $photo->path, 'experience_photos');

    $download = $this->get($response->json('revision.photos.0.url'))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertStreamedContent($disk->get($photo->path));

    expect($download->headers->get('Cache-Control'))->toContain('private', 'no-store', 'max-age=0');
    expect($download->headers->get('Content-Disposition'))->toStartWith('inline');

    $this->get(route('experience-photos.show', $historicalPhoto))->assertForbidden();
});

test('a previously published photo URL is denied on a new request after the revision loses publication', function () {
    $disk = Storage::fake('experience_photos');
    $experience = createCommunityExperience(User::factory()->create());
    $photo = addCommunityPhoto($experience->revisions()->sole(), 'publicada.jpg');
    $detailUrl = route('experiences.show', $experience->id);

    $photoUrl = $this->actingAs(User::factory()->create())
        ->getJson($detailUrl)
        ->assertOk()
        ->json('revision.photos.0.url');

    $this->get($photoUrl)->assertOk();

    addCommunityRevision($experience, 2);
    $disk->assertExists($photo->path);

    $this->getJson($detailUrl)->assertNotFound();
    $this->get($photoUrl)->assertForbidden();
});

test('rejects an otherwise authorized photo with invalid storage metadata', function (string $attribute, string $value) {
    $disk = Storage::fake('experience_photos');
    $experience = createCommunityExperience(User::factory()->create());
    $photo = addCommunityPhoto($experience->revisions()->sole(), 'muestra.jpg');

    if ($attribute === 'path') {
        $disk->copy($photo->path, $value);
    }

    $photo->update([$attribute => $value]);
    $disk->assertExists($photo->path);

    $this->actingAs(User::factory()->create())
        ->get(route('experience-photos.show', $photo))
        ->assertNotFound();
})->with([
    'outside the revision directory' => ['path', 'unrelated/muestra.jpg'],
    'unsupported MIME type' => ['mime_type', 'text/plain'],
]);

test('invalid or nonexistent detail identifiers return JSON 404', function (string $id) {
    $this->actingAs(User::factory()->create())
        ->getJson('/experiences/'.$id)
        ->assertNotFound()
        ->assertJsonStructure(['message']);
})->with(['0', '-1', 'abc', '1.5', '1e2', '99999999999999999999999', '99999']);

test('filter options return active catalogs in name order and support empty catalogs', function () {
    $url = route('experiences.filter-options.index');
    $this->actingAs(User::factory()->unverified()->create())
        ->getJson($url)
        ->assertOk()
        ->assertExactJson(['materials' => [], 'work_types' => []]);

    $lastMaterial = Material::create(['name' => 'Vidrio', 'active' => true]);
    Material::create(['name' => 'Papel', 'active' => false]);
    $firstMaterial = Material::create(['name' => 'MDF', 'active' => true]);

    $lastWorkType = WorkType::create(['name' => 'Grabado', 'active' => true]);
    WorkType::create(['name' => 'Decapado', 'active' => false]);
    $firstWorkType = WorkType::create(['name' => 'Corte', 'active' => true]);

    $this->getJson($url)->assertOk()->assertExactJson([
        'materials' => [
            ['id' => $firstMaterial->id, 'name' => 'MDF'],
            ['id' => $lastMaterial->id, 'name' => 'Vidrio'],
        ],
        'work_types' => [
            ['id' => $firstWorkType->id, 'name' => 'Corte'],
            ['id' => $lastWorkType->id, 'name' => 'Grabado'],
        ],
    ]);
});

test('a publication change during eager loading leaves a short JSON list and preserves the original total', function () {
    $user = User::factory()->create();
    createCommunityExperience($user);
    $visible = createCommunityExperience($user);
    $losesPublication = createCommunityExperience($user);
    $inserted = false;

    Event::listen('eloquent.retrieved: '.Experience::class, function (Experience $selected) use ($losesPublication, &$inserted): void {
        if (! $inserted && $selected->is($losesPublication)) {
            $inserted = true;
            addCommunityRevision($selected, 2, ['title' => 'Revisión pendiente durante la precarga']);
        }
    });

    $this->actingAs($user)
        ->getJson(route('experiences.index', ['per_page' => 2, 'search' => 'MDF']))
        ->assertOk()
        ->assertJsonPath('total', 3)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $visible->id);

    expect($inserted)->toBeTrue();
});

test('detail returns 404 if the publication is lost during eager loading', function () {
    $user = User::factory()->create();
    $experience = createCommunityExperience($user);
    $inserted = false;

    Event::listen('eloquent.retrieved: '.Experience::class, function (Experience $selected) use ($experience, &$inserted): void {
        if (! $inserted && $selected->is($experience)) {
            $inserted = true;
            addCommunityRevision($selected, 2);
        }
    });

    $this->actingAs($user)
        ->getJson(route('experiences.show', $experience->id))
        ->assertNotFound();

    expect($inserted)->toBeTrue();
});
