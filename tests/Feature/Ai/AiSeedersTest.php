<?php

use App\Actions\Experiences\DeleteExperience;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\HatchConfiguration;
use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\Moderation;
use App\Models\Photo;
use App\Models\Software;
use App\Models\TechnicalParameter;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\AiCatalogSeeder;
use Database\Seeders\AiExperienceSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    // Las fotos se guardan en un disco falso: el test no escribe archivos reales.
    Storage::fake('experience_photos');
    config(['ai.demo.demo_password' => null]);
});

/**
 * Ejecuta el callback simulando otro entorno y después restaura el original.
 */
function inEnvironment(string $environment, Closure $callback): mixed
{
    $original = app()->environment();
    app()->detectEnvironment(fn () => $environment);

    try {
        return $callback();
    } finally {
        app()->detectEnvironment(fn () => $original);
    }
}

/** Ningún dato del seeder: ni usuarios demo, ni roles, ni catálogos, ni experiencias, ni fotos. */
function expectNothingSeeded(): void
{
    expect(User::whereIn('email', [
        AiExperienceSeeder::AUTHOR_EMAIL,
        AiExperienceSeeder::SECOND_AUTHOR_EMAIL,
        AiExperienceSeeder::MODERATOR_EMAIL,
    ])->count())->toBe(0)
        ->and(Experience::withTrashed()->count())->toBe(0)
        ->and(LaserTechnology::count())->toBe(0)
        ->and(Material::count())->toBe(0)
        ->and(Storage::disk('experience_photos')->allFiles())->toBe([]);
}

function seededExperience(string $titleStart): Experience
{
    return Experience::withTrashed()
        ->whereHas('revisions', fn ($query) => $query->where('title', 'like', $titleStart.'%'))
        ->firstOrFail();
}

/** @return array<string, int> */
function seededCounts(): array
{
    return [
        'users' => User::count(),
        'experiences' => Experience::withTrashed()->count(),
        'revisions' => ExperienceRevision::count(),
        'moderations' => Moderation::count(),
        'photos' => Photo::count(),
        'parameters' => TechnicalParameter::count(),
        'hatch' => HatchConfiguration::count(),
        'technologies' => LaserTechnology::count(),
        'machines' => Machine::count(),
        'software' => Software::count(),
        'materials' => Material::count(),
        'work_types' => WorkType::count(),
    ];
}

test('crea experiencias en todos los estados', function () {
    $this->seed(AiExperienceSeeder::class);

    expect(Experience::where('status', Experience::STATUS_APPROVED)->count())->toBe(10)
        ->and(Experience::where('status', Experience::STATUS_PENDING)->count())->toBe(4)
        ->and(Experience::where('status', Experience::STATUS_REJECTED)->count())->toBe(2)
        ->and(Experience::onlyTrashed()->count())->toBe(1);

    // Pendientes: dos enviadas, un borrador y la modificada después de aprobada.
    $pending = Experience::where('status', Experience::STATUS_PENDING)->with('latestRevision')->get();

    expect($pending->filter(fn (Experience $e) => $e->latestRevision?->submitted_at !== null))->toHaveCount(3)
        ->and(seededExperience('Corte de acrílico 5 mm')->latestRevision?->submitted_at)->toBeNull();
});

test('cada aprobada tiene su revisión vigente aprobada y al menos una foto guardada', function () {
    $this->seed(AiExperienceSeeder::class);

    $approved = Experience::where('status', Experience::STATUS_APPROVED)->with('latestRevision.photos')->get();

    expect($approved)->not->toBeEmpty();

    foreach ($approved as $experience) {
        $revision = $experience->latestRevision;

        expect($revision?->moderations()->where('decision', Experience::STATUS_APPROVED)->exists())->toBeTrue()
            ->and($revision?->photos)->not->toBeEmpty();

        foreach ($revision?->photos ?? [] as $photo) {
            Storage::disk('experience_photos')->assertExists($photo->path);
        }
    }
});

test('la corregida tiene la revisión 1 rechazada y la 2 aprobada', function () {
    $this->seed(AiExperienceSeeder::class);

    $experience = seededExperience('Grabado en cerámica');
    $revisions = $experience->revisions()->orderBy('version_number')->get();

    expect($experience->status)->toBe(Experience::STATUS_APPROVED)
        ->and($revisions)->toHaveCount(2)
        ->and($revisions[0]->moderations()->value('decision'))->toBe(Experience::STATUS_REJECTED)
        ->and($revisions[0]->moderations()->value('reason'))->toBe('Faltan las precauciones de seguridad')
        ->and($revisions[1]->moderations()->value('decision'))->toBe(Experience::STATUS_APPROVED)
        ->and($revisions[1]->observations)->toContain('mascarilla FFP3')
        ->and($revisions[0]->observations)->not->toContain('mascarilla FFP3')
        ->and($experience->latestRevision?->id)->toBe($revisions[1]->id);
});

test('la modificada después de aprobada queda pendiente con la revisión 2 enviada', function () {
    $this->seed(AiExperienceSeeder::class);

    $experience = seededExperience('Grabado en madera de haya');
    $revisions = $experience->revisions()->orderBy('version_number')->get();
    $power = fn (ExperienceRevision $revision) => $revision->technicalParameters()->where('name', 'Potencia')->value('value');

    expect($experience->status)->toBe(Experience::STATUS_PENDING)
        ->and($revisions)->toHaveCount(2)
        ->and($revisions[0]->moderations()->value('decision'))->toBe(Experience::STATUS_APPROVED)
        ->and($revisions[1]->submitted_at)->not->toBeNull()
        ->and($revisions[1]->moderations()->exists())->toBeFalse()
        ->and($revisions[1]->photos()->exists())->toBeTrue()
        ->and($power($revisions[0]))->toBe('20')
        ->and($power($revisions[1]))->toBe('30');
});

test('las rechazadas tienen motivo y observación', function () {
    $this->seed(AiExperienceSeeder::class);

    $rejected = Experience::where('status', Experience::STATUS_REJECTED)->with('latestRevision.moderations')->get();

    expect($rejected)->toHaveCount(2);

    foreach ($rejected as $experience) {
        $moderation = $experience->latestRevision?->moderations->first();

        expect($moderation?->decision)->toBe(Experience::STATUS_REJECTED)
            ->and($moderation?->reason)->not->toBeEmpty()
            ->and($moderation?->observation)->not->toBeEmpty();
    }

    expect($rejected->map(fn (Experience $e) => $e->latestRevision?->moderations->first()?->reason)->sort()->values()->all())
        ->toBe(['Faltan parámetros de velocidad', 'La foto no corresponde al resultado']);
});

test('con máquina la revisión no guarda tecnología y sin máquina sí', function () {
    $this->seed(AiExperienceSeeder::class);

    $revisions = ExperienceRevision::all();

    foreach ($revisions as $revision) {
        if ($revision->machine_id !== null) {
            expect($revision->laser_technology_id)->toBeNull();
        } else {
            expect($revision->laser_technology_id)->not->toBeNull();
        }
    }

    expect($revisions->whereNotNull('machine_id'))->not->toBeEmpty()
        ->and($revisions->whereNull('machine_id'))->not->toBeEmpty();
});

test('al menos dos aprobadas tienen hatch con parámetros', function () {
    $this->seed(AiExperienceSeeder::class);

    $withHatch = Experience::where('status', Experience::STATUS_APPROVED)
        ->whereHas('latestRevision.hatchConfigurations.hatchParameters')
        ->count();

    expect($withHatch)->toBeGreaterThanOrEqual(2);
});

test('no hay experiencias de corcho ni de tela y goma solo tiene una rechazada', function () {
    $this->seed(AiExperienceSeeder::class);

    $byMaterial = fn (string $material) => Experience::withTrashed()
        ->whereHas('revisions.material', fn ($query) => $query->where('name', $material));

    expect($byMaterial('Corcho')->count())->toBe(0)
        ->and($byMaterial('Tela')->count())->toBe(0)
        ->and($byMaterial('Goma')->pluck('status')->all())->toBe([Experience::STATUS_REJECTED]);
});

test('crea los usuarios demo verificados y con su rol', function () {
    $this->seed(AiExperienceSeeder::class);

    $author = User::where('email', AiExperienceSeeder::AUTHOR_EMAIL)->firstOrFail();
    $moderator = User::where('email', AiExperienceSeeder::MODERATOR_EMAIL)->firstOrFail();

    expect($author->hasVerifiedEmail())->toBeTrue()
        ->and($author->hasRole('usuario'))->toBeTrue()
        ->and(User::where('email', AiExperienceSeeder::SECOND_AUTHOR_EMAIL)->firstOrFail()->hasRole('usuario'))->toBeTrue()
        ->and($moderator->hasVerifiedEmail())->toBeTrue()
        ->and($moderator->hasRole('administrador'))->toBeTrue();
});

test('correr el seeder dos veces no duplica nada', function () {
    $this->seed(AiExperienceSeeder::class);
    $first = seededCounts();

    $this->artisan('db:seed', ['--class' => AiExperienceSeeder::class])
        ->expectsOutputToContain('Los datos de prueba de IA ya existen')
        ->assertExitCode(0);

    expect(seededCounts())->toBe($first);
});

test('fuera de testing el seeder no escribe nada', function (string $environment) {
    inEnvironment($environment, function () use ($environment) {
        $this->artisan('db:seed', ['--class' => AiExperienceSeeder::class, '--force' => true])
            ->expectsOutputToContain("AiExperienceSeeder solo se ejecuta en testing (entorno actual: {$environment}).")
            ->assertExitCode(0);
    });

    expectNothingSeeded();
    expect(Role::count())->toBe(0);
})->with(['production', 'staging', 'local']);

test('en testing el seeder carga los datos', function () {
    $this->seed(AiExperienceSeeder::class);

    expect(Experience::withTrashed()->count())->toBe(17)
        ->and(Role::count())->toBeGreaterThan(0)
        ->and(Material::count())->toBeGreaterThan(0);
});

test('los fixtures de IA omiten una base que contiene una cuenta de la demostración del TIF', function () {
    User::factory()->create(['email' => UserSeeder::FIRST_AUTHOR_EMAIL]);
    $before = seededCounts();

    $this->seed([AiCatalogSeeder::class, AiExperienceSeeder::class]);

    expect(seededCounts())->toBe($before);
    expectNothingSeeded();
});

test('aborta sin tocar una cuenta existente con un correo demo sin verificar y sin rol', function () {
    $user = User::factory()->unverified()->create(['email' => AiExperienceSeeder::AUTHOR_EMAIL]);
    $before = $user->fresh()?->getAttributes();

    expect(fn () => $this->seed(AiExperienceSeeder::class))
        ->toThrow(RuntimeException::class, 'La cuenta '.AiExperienceSeeder::AUTHOR_EMAIL.' ya existe y no fue creada por este seeder');

    $after = $user->fresh();

    expect($after?->getAttributes())->toBe($before)
        ->and($after?->email_verified_at)->toBeNull()
        ->and($after?->getRoleNames()->all())->toBe([])
        ->and(Hash::check('password', (string) $after?->password))->toBeTrue()
        ->and(Experience::withTrashed()->count())->toBe(0)
        ->and(Role::count())->toBe(0)
        ->and(Material::count())->toBe(0);
});

test('aborta sin tocar una cuenta existente con un correo demo y otro rol', function () {
    $this->seed(RolePermissionSeeder::class);
    $user = User::factory()->create(['email' => AiExperienceSeeder::MODERATOR_EMAIL]);
    $user->assignRole('usuario');
    $before = $user->fresh()?->getAttributes();

    expect(fn () => $this->seed(AiExperienceSeeder::class))
        ->toThrow(RuntimeException::class, 'La cuenta '.AiExperienceSeeder::MODERATOR_EMAIL.' ya existe');

    expect($user->fresh()?->getAttributes())->toBe($before)
        ->and($user->fresh()?->getRoleNames()->all())->toBe(['usuario'])
        ->and(Experience::withTrashed()->count())->toBe(0)
        ->and(User::where('email', AiExperienceSeeder::AUTHOR_EMAIL)->exists())->toBeFalse();
});

test('aborta si las cuentas demo existen con su rol pero sin ninguna experiencia', function () {
    $this->seed(RolePermissionSeeder::class);
    User::factory()->create(['email' => AiExperienceSeeder::AUTHOR_EMAIL])->assignRole('usuario');

    expect(fn () => $this->seed(AiExperienceSeeder::class))
        ->toThrow(RuntimeException::class, 'ya existe y no fue creada por este seeder');

    expect(Experience::withTrashed()->count())->toBe(0);
});

test('con AI_DEMO_PASSWORD definida los usuarios demo usan esa contraseña', function () {
    config(['ai.demo.demo_password' => 'clave-demo-local-segura']);

    $this->seed(AiExperienceSeeder::class);

    foreach ([AiExperienceSeeder::AUTHOR_EMAIL, AiExperienceSeeder::SECOND_AUTHOR_EMAIL, AiExperienceSeeder::MODERATOR_EMAIL] as $email) {
        $password = (string) User::where('email', $email)->value('password');

        expect(Hash::check('clave-demo-local-segura', $password))->toBeTrue()
            ->and(Hash::check('password', $password))->toBeFalse();
    }
});

test('sin AI_DEMO_PASSWORD genera una contraseña fuerte y la muestra una sola vez', function () {
    Artisan::call('db:seed', ['--class' => AiExperienceSeeder::class]);
    $output = Artisan::output();

    expect(preg_match_all('/no se guarda en ningún lado\): (\S+)/', $output, $matches))->toBe(1);

    $generated = $matches[1][0];
    $password = (string) User::where('email', AiExperienceSeeder::AUTHOR_EMAIL)->value('password');

    expect(strlen($generated))->toBeGreaterThanOrEqual(20)
        ->and($generated)->not->toBe('password')
        ->and(Hash::check($generated, $password))->toBeTrue()
        ->and(Hash::check('password', $password))->toBeFalse();
});

test('rechaza una AI_DEMO_PASSWORD trivial sin escribir nada', function (string $password) {
    config(['ai.demo.demo_password' => $password]);

    expect(fn () => $this->seed(AiExperienceSeeder::class))
        ->toThrow(RuntimeException::class, 'AI_DEMO_PASSWORD es demasiado simple');

    expectNothingSeeded();
    expect(Role::count())->toBe(0);
})->with(['password', 'PASSWORD', 'corta123']);

test('si un escenario falla se revierte todo, incluidos usuarios y fotos', function () {
    // Falla forzada en el último escenario (g), cuando ya se crearon usuarios, experiencias y fotos.
    $this->mock(DeleteExperience::class)
        ->shouldReceive('execute')
        ->andThrow(new RuntimeException('Falla forzada del escenario g'));

    expect(fn () => $this->seed(AiExperienceSeeder::class))
        ->toThrow(RuntimeException::class, 'Falla forzada del escenario g');

    expect(User::whereIn('email', [
        AiExperienceSeeder::AUTHOR_EMAIL,
        AiExperienceSeeder::SECOND_AUTHOR_EMAIL,
        AiExperienceSeeder::MODERATOR_EMAIL,
    ])->count())->toBe(0)
        ->and(Experience::withTrashed()->count())->toBe(0)
        ->and(ExperienceRevision::count())->toBe(0)
        ->and(Photo::count())->toBe(0)
        ->and(Storage::disk('experience_photos')->allFiles())->toBe([]);
});

test('con una carga demo parcial aborta con el error de carga incompleta', function () {
    $this->seed(AiExperienceSeeder::class);

    // Se borra físicamente el borrador (las claves foráneas son restrictivas).
    $draft = seededExperience('Corte de acrílico 5 mm');
    foreach ($draft->revisions as $revision) {
        $revision->technicalParameters()->delete();
        $revision->delete();
    }
    $draft->forceDelete();
    $counts = seededCounts();

    expect(fn () => $this->seed(AiExperienceSeeder::class))
        ->toThrow(RuntimeException::class, 'Carga demo incompleta');

    expect(seededCounts())->toBe($counts);
});

test('direct AI catalog loads reuse functional records and preserve complementary records on repeat', function () {
    $existing = [
        Material::create(['name' => 'MDF', 'active' => false, 'description' => 'Material administrado']),
        WorkType::create(['name' => 'Corte', 'active' => false, 'description' => 'Trabajo administrado']),
        LaserTechnology::create(['name' => 'CO2', 'active' => false, 'description' => 'Tecnología administrada']),
        Software::create(['name' => 'LightBurn', 'version' => null, 'active' => false]),
    ];
    $originals = array_map(fn ($record) => $record->refresh()->getRawOriginal(), $existing);

    $this->seed(AiCatalogSeeder::class);

    $expectedMachines = [
        '60W CO2 (Ruida RDC6445)' => ['OMTech', '60W', 'CO2'],
        '80W CO2 (Ruida)' => ['OMTech', '80W', 'CO2'],
        '50W CO2 + Rotary Axis' => ['OMTech', '50W', 'CO2'],
        'Pro 45W' => ['Glowforge', '45W', 'CO2'],
        'Basic 40W' => ['Glowforge', '40W', 'CO2'],
        'Nova 51 80W' => ['Thunder Laser', '80W', 'CO2'],
        'Nova 35 60W' => ['Thunder Laser', '60W', 'CO2'],
        '20W Fibra (JPT MOPA)' => ['Raycus', '20W', 'Fibra'],
        'D1 10W' => ['xTool', '10W', 'Diodo'],
    ];
    $machines = Machine::with('laserTechnology')->orderBy('id')->get();
    expect($machines->mapWithKeys(fn (Machine $machine) => [
        $machine->name => [$machine->brand, $machine->nominal_power, $machine->laserTechnology?->name],
    ])->all())->toEqual($expectedMachines)
        ->and(Software::orderBy('id')->pluck('version', 'name')->all())->toEqual([
            'LightBurn' => null, 'Glowforge App' => null, 'EzCad2' => null, 'LaserGRBL' => null, 'Inkscape' => null,
        ]);

    $machine = $machines->firstOrFail();
    $machine->update(['active' => false, 'nominal_power' => '55W']);
    $existing[] = $machine;
    $originals[] = $machine->refresh()->getRawOriginal();
    $catalogs = [Material::class, WorkType::class, LaserTechnology::class, Machine::class, Software::class];
    $snapshot = fn (string $model): array => $model::orderBy('id')->get()->map(fn ($record) => $record->getRawOriginal())->all();
    $firstLoad = array_map($snapshot, $catalogs);
    expect(array_map('count', $firstLoad))->toBe([13, 4, 4, 9, 5]);

    $this->travel(1)->days();
    $this->seed(AiCatalogSeeder::class);

    expect(array_map($snapshot, $catalogs))->toBe($firstLoad);
    foreach ($existing as $index => $record) {
        expect($record->refresh()->getRawOriginal())->toBe($originals[$index]);
    }
    expect(User::count())->toBe(0)
        ->and(Experience::count())->toBe(0)
        ->and(Storage::disk('experience_photos')->allFiles())->toBe([]);
});

test('direct AI catalog seeding refuses other environments even when forced', function (string $environment) {
    inEnvironment($environment, function () use ($environment) {
        $this->artisan('db:seed', ['--class' => AiCatalogSeeder::class, '--force' => true])
            ->expectsOutput("AiCatalogSeeder solo se ejecuta en testing (entorno actual: {$environment}).")
            ->assertSuccessful();
    });

    expect(seededCounts())->each->toBe(0);
})->with(['production', 'staging', 'unrecognized', 'local']);
