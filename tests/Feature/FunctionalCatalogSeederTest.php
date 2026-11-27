<?php

use App\Models\Category;
use App\Models\Experience;
use App\Models\LaserTechnology;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\FunctionalCatalogSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

test('loads only the approved active functional catalogs on an empty database', function () {
    Storage::fake('experience_photos');

    $this->seed(FunctionalCatalogSeeder::class);

    expect(Material::orderBy('id')->pluck('name')->all())->toBe([
        'Madera', 'MDF', 'Cartón', 'Papel', 'Corcho', 'Acrílico', 'Goma',
        'Metal', 'Vidrio', 'Cerámica', 'Piedra', 'Cuero', 'Tela',
    ])->and(WorkType::orderBy('id')->pluck('name')->all())->toBe(['Grabado', 'Marcado', 'Corte', 'Corte y grabado'])
        ->and(LaserTechnology::orderBy('id')->pluck('description', 'name')->all())->toBe([
            'Diodo' => 'Láser de semiconductor, habitual en equipos de escritorio. Graba madera, cuero y cartón; corta materiales finos.',
            'CO2' => 'Láser de gas. Corta y graba materiales orgánicos, acrílico, vidrio y cerámica; no marca metal desnudo.',
            'Fibra' => 'Láser de estado sólido. Marca metales y plásticos técnicos con alto contraste.',
            'UV' => 'Láser ultravioleta de baja carga térmica. Marca plásticos, vidrio y materiales sensibles al calor.',
        ]);

    foreach (['materials' => 13, 'work_types' => 4, 'laser_technologies' => 4] as $table => $count) {
        expect(DB::table($table)->where('active', true)->count())->toBe($count);
    }

    foreach (['machines', 'software', 'categories', 'users', 'experiences', 'roles', 'permissions', 'photos'] as $table) {
        $this->assertDatabaseCount($table, 0);
    }

    expect(Storage::disk('experience_photos')->allFiles())->toBe([]);
});

test('fills gaps and preserves historical rows, assignments and timestamps across repeated loads', function () {
    Storage::fake('experience_photos');
    $this->seed(RolePermissionSeeder::class);
    $owner = User::factory()->create()->assignRole('usuario')->givePermissionTo('users.view');
    $moderator = User::factory()->create()->assignRole('administrador');
    $historical = ['description' => 'Descripción administrativa', 'active' => false];
    $material = Material::create(['name' => 'MDF'] + $historical);
    $workType = WorkType::create(['name' => 'Grabado'] + $historical);
    $technology = LaserTechnology::create(['name' => 'CO2'] + $historical);
    $extra = Material::create(['name' => 'Material adicional', 'active' => true]);

    $materialCategory = Category::create(['name' => 'Materiales', 'type' => 'material']);
    $workCategory = Category::create(['name' => 'Trabajos', 'type' => 'work_type']);
    $materialCategory->materials()->attach($material);
    $workCategory->workTypes()->attach($workType);
    $experience = $owner->experiences()->create(['status' => Experience::STATUS_APPROVED]);
    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'laser_technology_id' => $technology->id,
        'title' => 'Experiencia histórica',
        'description' => 'Descripción',
        'result' => 'Resultado',
    ]);
    Storage::disk('experience_photos')->put('historia.jpg', 'foto histórica');
    $revision->photos()->create([
        'path' => 'historia.jpg', 'file_name' => 'historia.jpg', 'mime_type' => 'image/jpeg', 'file_size' => 10,
    ]);
    $revision->moderations()->create([
        'moderator_id' => $moderator->id, 'decision' => 'approved', 'reviewed_at' => now(),
    ]);

    $preservedTables = [
        'categories', 'category_material', 'category_work_type', 'users', 'roles', 'permissions',
        'model_has_roles', 'model_has_permissions', 'role_has_permissions', 'experiences',
        'experience_revisions', 'photos', 'moderations',
    ];
    $snapshot = fn (string $table): array => DB::table($table)->get()->map(fn (object $row): array => (array) $row)->sort()->values()->all();
    $before = array_map($snapshot, $preservedTables);
    $records = [$material, $workType, $technology, $extra];
    $originals = array_map(fn ($record) => $record->refresh()->getRawOriginal(), $records);
    $this->travel(1)->days();

    $this->seed(FunctionalCatalogSeeder::class);

    foreach ($records as $index => $record) {
        expect($record->refresh()->getRawOriginal())->toBe($originals[$index]);
    }

    $catalogTables = ['materials', 'work_types', 'laser_technologies'];
    $firstLoad = array_map($snapshot, $catalogTables);
    expect(array_map('count', $firstLoad))->toBe([14, 4, 4]);

    $this->travel(1)->days();
    $this->seed(FunctionalCatalogSeeder::class);

    expect(array_map($snapshot, $catalogTables))->toBe($firstLoad)
        ->and(array_map($snapshot, $preservedTables))->toBe($before)
        ->and(Storage::disk('experience_photos')->allFiles())->toBe(['historia.jpg'])
        ->and(Storage::disk('experience_photos')->get('historia.jpg'))->toBe('foto histórica');
});

test('rolls back catalog inserts when a later catalog fails', function () {
    $dispatcher = LaserTechnology::getEventDispatcher();
    LaserTechnology::setEventDispatcher(clone $dispatcher);

    try {
        LaserTechnology::creating(function (): never {
            expect(Material::count())->toBe(13)->and(WorkType::count())->toBe(4);

            throw new RuntimeException('Controlled catalog failure');
        });

        expect(fn () => $this->seed(FunctionalCatalogSeeder::class))
            ->toThrow(RuntimeException::class, 'Controlled catalog failure');
    } finally {
        LaserTechnology::setEventDispatcher($dispatcher);
    }

    foreach (['materials', 'work_types', 'laser_technologies'] as $table) {
        $this->assertDatabaseCount($table, 0);
    }
});

test('the general seeder is repeatable and initializes roles and catalogs without demo data', function (string $environment) {
    Storage::fake('experience_photos');
    $originalEnvironment = app()->environment();
    app()->detectEnvironment(fn () => $environment);

    try {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);
    } finally {
        app()->detectEnvironment(fn () => $originalEnvironment);
    }

    expect(Role::orderBy('name')->pluck('name')->all())->toBe(['administrador', 'usuario'])
        ->and(Permission::count())->toBe(7)
        ->and(Role::findByName('usuario')->hasPermissionTo('experiences.create'))->toBeTrue()
        ->and(Role::findByName('administrador')->hasPermissionTo('categories.manage'))->toBeTrue()
        ->and(Storage::disk('experience_photos')->allFiles())->toBe([]);

    foreach (['materials' => 13, 'work_types' => 4, 'laser_technologies' => 4, 'users' => 0, 'experiences' => 0, 'photos' => 0, 'machines' => 0, 'software' => 0] as $table => $count) {
        $this->assertDatabaseCount($table, $count);
    }
})->with(['local', 'testing']);

test('the experience API exposes seeded active options and accepts direct laser technology', function () {
    $this->seed([RolePermissionSeeder::class, FunctionalCatalogSeeder::class]);
    Material::where('name', 'Papel')->update(['active' => false]);
    WorkType::where('name', 'Marcado')->update(['active' => false]);
    LaserTechnology::where('name', 'UV')->update(['active' => false]);
    $user = User::factory()->create()->assignRole('usuario');

    $payload = [
        'material_id' => Material::where('name', 'MDF')->firstOrFail()->id,
        'work_type_id' => WorkType::where('name', 'Grabado')->firstOrFail()->id,
        'laser_technology_id' => LaserTechnology::where('name', 'CO2')->firstOrFail()->id,
        'title' => 'Grabado sobre MDF',
        'description' => 'Experiencia creada con catálogos funcionales.',
        'result' => 'Grabado completado.',
    ];

    $this->actingAs($user)->getJson(route('experiences.catalogs.index'))
        ->assertOk()
        ->assertJsonCount(12, 'materials')
        ->assertJsonCount(3, 'work_types')
        ->assertJsonCount(3, 'laser_technologies')
        ->assertJsonPath('machines', [])
        ->assertJsonPath('software', [])
        ->assertJsonFragment(['name' => 'MDF'])
        ->assertJsonFragment(['name' => 'Grabado'])
        ->assertJsonFragment(['name' => 'CO2'])
        ->assertJsonMissing(['name' => 'Papel'])
        ->assertJsonMissing(['name' => 'Marcado'])
        ->assertJsonMissing(['name' => 'UV']);

    $response = $this->postJson(route('experiences.own.store'), $payload)->assertCreated();
    $this->assertDatabaseHas('experience_revisions', $payload + [
        'id' => $response->json('revision.id'), 'machine_id' => null, 'software_id' => null,
    ]);
});

test('authorized readers can filter approved experiences using seeded options', function (bool $verified) {
    $this->seed(FunctionalCatalogSeeder::class);
    $reader = ($verified ? User::factory() : User::factory()->unverified())->create();
    Material::where('name', 'Papel')->update(['active' => false]);
    WorkType::where('name', 'Marcado')->update(['active' => false]);
    $filters = [
        'material_id' => Material::where('name', 'MDF')->firstOrFail()->id,
        'work_type_id' => WorkType::where('name', 'Grabado')->firstOrFail()->id,
    ];
    $experience = $reader->experiences()->create(['status' => Experience::STATUS_APPROVED]);
    $revision = $experience->revisions()->create($filters + [
        'version_number' => 1,
        'title' => 'Experiencia aprobada',
        'description' => 'Descripción',
        'result' => 'Resultado',
        'submitted_at' => now(),
    ]);
    $revision->moderations()->create([
        'moderator_id' => User::factory()->create()->id, 'decision' => 'approved', 'reviewed_at' => now(),
    ]);

    $this->actingAs($reader)->getJson(route('experiences.filter-options.index'))
        ->assertOk()
        ->assertJsonFragment(['id' => $filters['material_id'], 'name' => 'MDF'])
        ->assertJsonFragment(['id' => $filters['work_type_id'], 'name' => 'Grabado'])
        ->assertJsonMissing(['name' => 'Papel'])
        ->assertJsonMissing(['name' => 'Marcado']);

    $this->getJson(route('experiences.index', $filters))->assertOk()->assertJsonPath('data.*.id', [$experience->id]);
    $this->getJson(route('experiences.index', [
        'material_id' => Material::where('name', 'Madera')->firstOrFail()->id,
        'work_type_id' => $filters['work_type_id'],
    ]))->assertOk()->assertJsonPath('data', []);
})->with([true, false]);

test('category association options expose seeded candidates and preserve existing links', function (
    string $type,
    string $model,
    string $linkedName,
    string $inactiveName,
    string $candidateName,
    string $pivot
) {
    $this->seed([RolePermissionSeeder::class, FunctionalCatalogSeeder::class]);
    $category = Category::create(['name' => 'Categoría', 'type' => $type]);
    $linked = $model::where('name', $linkedName)->firstOrFail();
    $candidate = $model::where('name', $candidateName)->firstOrFail();
    $model::where('name', $inactiveName)->update(['active' => false]);
    $category->{$type === 'material' ? 'materials' : 'workTypes'}()->attach($linked);
    $links = DB::table($pivot)->get()->all();

    $this->seed(FunctionalCatalogSeeder::class);

    $this->actingAs(User::factory()->create()->assignRole('administrador'))
        ->getJson(route('admin.categories.association-options.index', $category))
        ->assertOk()
        ->assertJsonFragment(['id' => $candidate->id, 'name' => $candidateName])
        ->assertJsonMissing(['name' => $inactiveName])
        ->assertJsonMissing(['name' => $linkedName]);

    expect(DB::table($pivot)->get()->all())->toEqual($links);
})->with([
    ['material', Material::class, 'MDF', 'Papel', 'Madera', 'category_material'],
    ['work_type', WorkType::class, 'Grabado', 'Marcado', 'Corte', 'category_work_type'],
]);
