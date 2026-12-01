<?php

use App\Actions\Experiences\ListApprovedExperiences;
use App\Jobs\IndexExperienceEmbedding;
use App\Models\Category;
use App\Models\Experience;
use App\Models\ExperienceEmbedding;
use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Moderation;
use App\Models\Photo;
use App\Models\Software;
use App\Models\User;
use App\Services\Ai\EvidenceEvaluator;
use App\Services\Ai\Knowledge\PublishableExperiences;
use App\Services\Ai\Retrieval\StructuredRetriever;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SampleDataSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('experience_photos');
    Http::preventStrayRequests();
});

test('carga el recorrido completo y recupera las mismas experiencias para la comunidad y el asistente', function () {
    Queue::fake([IndexExperienceEmbedding::class]);
    Notification::fake();
    config(['ai.embeddings.auto_generate' => true, 'ai.embeddings.queue_connection' => 'database']);

    $this->seed(SampleDataSeeder::class);

    $this->assertDatabaseCount('users', 4);
    $this->assertDatabaseCount('materials', 13);
    $this->assertDatabaseCount('work_types', 4);
    expect(LaserTechnology::pluck('name')->sort()->values()->all())->toBe(['CO2', 'Diodo', 'Fibra', 'UV']);
    expect(Machine::with('laserTechnology')->get()->pluck('laserTechnology.name')->sort()->values()->all())
        ->toBe(['CO2', 'Diodo', 'Fibra', 'UV']);
    expect(Software::orderBy('name')->pluck('name')->all())->toBe(['EzCad2', 'LaserGRBL', 'LightBurn']);
    $this->assertDatabaseCount('categories', 5);
    $this->assertDatabaseCount('category_material', 6);
    $this->assertDatabaseCount('category_work_type', 4);
    expect(Category::where('name', 'Materiales transparentes')->firstOrFail()->materials()->orderBy('name')->pluck('name')->all())
        ->toBe(['Acrílico', 'Vidrio']);
    expect(Category::where('name', 'Diseños sobre superficie')->firstOrFail()->workTypes()->orderBy('name')->pluck('name')->all())
        ->toBe(['Grabado', 'Marcado']);

    $users = User::all()->keyBy('email');
    expect($users[UserSeeder::ADMIN_EMAIL]->hasRole('administrador'))->toBeTrue()
        ->and($users[UserSeeder::ADMIN_EMAIL]->hasVerifiedEmail())->toBeTrue()
        ->and($users[UserSeeder::UNVERIFIED_EMAIL]->hasVerifiedEmail())->toBeFalse()
        ->and($users[UserSeeder::UNVERIFIED_EMAIL]->experiences()->withTrashed()->count())->toBe(0);

    $all = Experience::withTrashed()->with(['user', 'latestRevision', 'revisions.moderations'])->get();
    expect($all)->toHaveCount(19)
        ->and($all->pluck('user.email')->unique()->sort()->values()->all())
        ->toBe([UserSeeder::FIRST_AUTHOR_EMAIL, UserSeeder::SECOND_AUTHOR_EMAIL])
        ->and($all->every(fn (Experience $experience): bool => $experience->user->hasVerifiedEmail()))->toBeTrue()
        ->and(Moderation::distinct()->pluck('moderator_id')->all())->toBe([$users[UserSeeder::ADMIN_EMAIL]->id]);

    $experiences = $all->keyBy('latestRevision.title');
    $ceramic = $experiences['Azulejo decorativo de cerámica con una flor'];
    expect($ceramic->revisions->flatMap->moderations->pluck('decision')->all())->toBe(['rejected', 'approved'])
        ->and($ceramic->latestRevision->version_number)->toBe(2)
        ->and($ceramic->latestRevision->observations)->toContain('sin esmalte');
    $modified = $experiences['Cartel decorativo de haya para la entrada del taller'];
    expect($modified->status)->toBe('pending')
        ->and($modified->latestRevision->version_number)->toBe(2)
        ->and($modified->latestRevision->submitted_at)->not->toBeNull()
        ->and($modified->latestRevision->moderations)->toBeEmpty();
    expect($experiences['Llavero de bambú con un sol grabado']->latestRevision->submitted_at)->not->toBeNull()
        ->and($experiences['Adorno de goma EVA con forma de estrella']->status)->toBe('rejected')
        ->and($experiences['Adorno de goma EVA con forma de estrella']->latestRevision->technicalParameters()->pluck('name')->all())->toBe(['Modo'])
        ->and($experiences['Placa de aluminio anodizado para el inventario del taller']->status)->toBe('rejected')
        ->and($experiences['Primer recorte de un llavero de acrílico negro']->latestRevision->submitted_at)->toBeNull()
        ->and($experiences['Estrella colgante de acrílico espejado dorado']->trashed())->toBeTrue();
    expect($modified->revisions->first()->moderations->sole()->decision)->toBe('approved');
    expect($experiences['Estrella colgante de acrílico espejado dorado']->status)->toBe('approved');
    foreach ([
        'Taza de borosilicato personalizada con un nombre y una estrella' => 'UV',
        'Caja de cartón con encastres para un emprendimiento' => 'Diodo',
    ] as $title => $technology) {
        $revision = $experiences[$title]->latestRevision;
        expect($revision->machine_id)->toBeNull()
            ->and($revision->laserTechnology->name)->toBe($technology);
    }
    foreach (['Cajita de MDF para presentar un regalo', 'Maqueta de vivienda en MDF con ambientes a la vista'] as $title) {
        expect($experiences[$title]->latestRevision->material_variant)->toBe('Fibra de densidad media');
    }
    $this->assertDatabaseCount('hatch_configurations', 5);

    $public = app(PublishableExperiences::class)->query()->orderBy('id')->get();
    expect($public)->toHaveCount(13);
    expect(app(ListApprovedExperiences::class)->execute()->orderBy('id')->get()->modelKeys())->toBe($public->modelKeys());

    $retriever = app(StructuredRetriever::class);
    $evaluator = app(EvidenceEvaluator::class);
    $questions = [
        'grabar llaveros de pino con diodo' => 'Llaveros de pino con nombres para regalar',
        'marcar placas de acero inoxidable con fibra' => 'Placa de acero inoxidable para identificar una pieza del taller',
        'cortar una caja de MDF de 6 mm con CO2' => 'Cajita de MDF para presentar un regalo',
        'grabar un vaso de vidrio sodocálcico con CO2' => 'Vaso personalizado con montañas para un cumpleaños',
        'marcar una taza de vidrio borosilicato con UV' => 'Taza de borosilicato personalizada con un nombre y una estrella',
        'corte y grabado de cartón con diodo' => 'Caja de cartón con encastres para un emprendimiento',
        'grabar azulejos de cerámica' => 'Azulejo decorativo de cerámica con una flor',
        'cortar y grabar numeradores de acrílico transparente con CO2' => 'Numeradores de mesa en acrílico para un evento',
        'grabar etiquetas de cuero con CO2' => 'Etiquetas de cuero vegetal con nombres',
        'grabar posavasos de pizarra' => 'Posavasos de pizarra con una brújula grabada',
        'marcar un termo de acero inoxidable con fibra' => 'Termo de acero inoxidable con nombre y montañas',
        'marcar un mate de acero inoxidable con fibra' => 'Mate de acero inoxidable con iniciales',
        'cortar una maqueta de vivienda en MDF con CO2' => 'Maqueta de vivienda en MDF con ambientes a la vista',
    ];
    expect($public->pluck('latestRevision.title')->all())->toEqualCanonicalizing(array_values($questions));

    foreach ($questions as $question => $title) {
        $evaluation = $evaluator->evaluate($question, $retriever->retrieve($question));
        expect(collect($evaluation['hits'])->pluck('revision.title')->all())->toContain($title);
    }

    foreach ([
        'grabar corcho', 'grabar madera de roble', 'marcar aluminio con fibra', 'grabar madera de algarrobo',
        'grabar madera de bambú', 'grabar madera de haya', 'grabar goma EVA',
    ] as $question) {
        expect($evaluator->evaluate($question, $retriever->retrieve($question))['hits'])->toBeEmpty();
    }

    Queue::assertNotPushed(IndexExperienceEmbedding::class);
    Notification::assertNothingSent();
    expect(ExperienceEmbedding::count())->toBe(0);
});

test('asocia archivos legibles y diferentes por experiencia y conserva las fotos entre revisiones del mismo trabajo', function () {
    $this->seed(SampleDataSeeder::class);

    $photos = Photo::with('experienceRevision')->get();
    $disk = Storage::disk('experience_photos');
    expect($photos)->toHaveCount(21);

    $hashes = [];
    foreach ($photos as $photo) {
        $source = database_path('seeders/images/'.$photo->file_name);
        $hash = hash_file('sha256', $disk->path($photo->path));
        $experienceId = $photo->experienceRevision->experience_id;

        expect($photo->alt_text)->toStartWith('Imagen simulada:')
            ->and($photo->mime_type)->toBe('image/jpeg')
            ->and($hash)->toBe(hash_file('sha256', $source));
        $hashes[$experienceId][] = $hash;
    }

    expect($hashes)->toHaveCount(19)
        ->and(array_unique(array_merge(...array_values($hashes))))->toHaveCount(19);

    foreach ($hashes as $revisions) {
        expect(array_unique($revisions))->toHaveCount(1);
    }
});

test('una repetición preserva los registros y los archivos existentes', function () {
    $this->seed([RolePermissionSeeder::class, UserSeeder::class, SampleDataSeeder::class]);
    $tables = ['users', 'roles', 'role_has_permissions', 'category_material', 'category_work_type', 'categories', 'machines', 'software',
        'experiences', 'experience_revisions', 'moderations', 'photos', 'technical_parameters', 'hatch_configurations'];
    $snapshot = fn (): array => array_map(fn (string $table): array => DB::table($table)->get()->map(fn (object $row): array => (array) $row)->all(), $tables);
    $before = $snapshot();
    $files = Storage::disk('experience_photos')->allFiles();

    $this->seed(SampleDataSeeder::class);

    expect($snapshot())->toBe($before);
    expect(Storage::disk('experience_photos')->allFiles())->toBe($files);
});

test('rechaza una cuenta incompatible antes de escribir los catálogos o crear cuentas', function () {
    $account = User::factory()->unverified()->create(['email' => UserSeeder::ADMIN_EMAIL]);

    expect(fn () => $this->seed(SampleDataSeeder::class))->toThrow(RuntimeException::class, 'incompatible');

    $this->assertModelExists($account);
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('roles', 0);
    $this->assertDatabaseCount('materials', 0);
    $this->assertDatabaseCount('experiences', 0);
});

test('rechaza una base con publicaciones ajenas a la demostración', function () {
    $account = User::factory()->create();
    $published = $account->experiences()->create(['status' => Experience::STATUS_PENDING]);

    expect(fn () => $this->seed(SampleDataSeeder::class))->toThrow(RuntimeException::class, 'experiencias incompatibles');

    $this->assertModelExists($published);
    $this->assertDatabaseCount('roles', 0);
    $this->assertDatabaseCount('materials', 0);
});

test('revierte la inicialización cuando encuentra una categoría con asociaciones incompatibles', function () {
    $category = Category::create(['name' => 'Materiales transparentes', 'type' => 'material', 'active' => true]);

    expect(fn () => $this->seed(SampleDataSeeder::class))->toThrow(RuntimeException::class, 'Materiales transparentes');

    $this->assertModelExists($category);
    $this->assertDatabaseCount('categories', 1);
    foreach (['roles', 'users', 'materials', 'machines', 'experiences', 'category_material'] as $table) {
        $this->assertDatabaseCount($table, 0);
    }
});

test('impide la carga de demostración en producción aunque se fuerce Artisan', function () {
    $this->app->detectEnvironment(fn (): string => 'production');

    $this->artisan('db:seed', ['--class' => SampleDataSeeder::class, '--force' => true])
        ->expectsOutputToContain('SampleDataSeeder solo se ejecuta en local o testing.')
        ->assertSuccessful();

    foreach (['roles', 'materials', 'machines', 'users', 'categories', 'experiences'] as $table) {
        $this->assertDatabaseCount($table, 0);
    }
});
