<?php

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
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    // Las fotos se guardan en un disco falso: el test no escribe archivos reales.
    Storage::fake('experience_photos');
});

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

test('en producción el seeder no crea nada', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('db:seed', ['--class' => AiExperienceSeeder::class, '--force' => true])
        ->expectsOutputToContain('no se ejecuta en producción')
        ->assertExitCode(0);

    expect(Experience::withTrashed()->count())->toBe(0)
        ->and(User::where('email', AiExperienceSeeder::AUTHOR_EMAIL)->exists())->toBeFalse();
});
