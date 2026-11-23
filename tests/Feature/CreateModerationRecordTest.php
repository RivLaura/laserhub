<?php

use App\Actions\Moderations\CreateModerationRecord;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    Storage::fake('experience_photos');
});

function createRevisionForModerationRecordTest(
    ?User $author = null,
    int $versionNumber = 1
): ExperienceRevision {
    $author ??= User::factory()->create();

    $material = Material::firstOrCreate(
        ['name' => 'MDF'],
        ['active' => true]
    );

    $workType = WorkType::firstOrCreate(
        ['name' => 'Grabado'],
        ['active' => true]
    );

    $experience = Experience::create([
        'user_id' => $author->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $revision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => $versionNumber,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Experiencia para moderar',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);

    $revision->submitted_at = now();
    $revision->save();

    $file = UploadedFile::fake()->image('resultado.jpg');

    $path = Storage::disk('experience_photos')->putFileAs(
        "experiences/{$experience->id}/revisions/{$revision->id}",
        $file,
        'resultado.jpg'
    );

    $revision->photos()->create([
        'path' => $path,
        'file_name' => 'resultado.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => $file->getSize(),
        'alt_text' => 'Resultado del trabajo',
        'display_order' => 1,
    ]);

    return $revision;
}

test('it creates a moderation record linked to the exact revision and moderator', function () {
    $revision = createRevisionForModerationRecordTest();
    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $reviewedAt = Carbon::parse('2026-11-21 10:00:00');
    Carbon::setTestNow($reviewedAt);

    $moderation = app(CreateModerationRecord::class)->execute(
        $revision,
        $moderator,
        'approved'
    );

    expect($moderation->experience_revision_id)->toBe($revision->id)
        ->and($moderation->moderator_id)->toBe($moderator->id)
        ->and($moderation->decision)->toBe('approved')
        ->and($moderation->reviewed_at->equalTo($reviewedAt))->toBeTrue();

    Carbon::setTestNow();
});

test('moderation belongs to the exact evaluated revision', function () {
    $revision = createRevisionForModerationRecordTest();
    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $moderation = app(CreateModerationRecord::class)->execute(
        $revision,
        $moderator,
        'approved'
    );

    expect($moderation->experienceRevision->is($revision))->toBeTrue()
        ->and($revision->moderations()->count())->toBe(1);
});

test('moderation belongs to the responsible moderator', function () {
    $revision = createRevisionForModerationRecordTest();
    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $moderation = app(CreateModerationRecord::class)->execute(
        $revision,
        $moderator,
        'approved'
    );

    expect($moderation->moderator->is($moderator))->toBeTrue()
        ->and($moderator->moderations()->count())->toBe(1);
});

test('a revision cannot receive two moderation decisions', function () {
    $revision = createRevisionForModerationRecordTest();

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $firstModeration = app(CreateModerationRecord::class)->execute(
        $revision,
        $moderator,
        Experience::STATUS_REJECTED,
        'Debe corregir la experiencia.'
    );

    expect(
        fn () => app(CreateModerationRecord::class)->execute(
            $revision,
            $moderator,
            Experience::STATUS_APPROVED
        )
    )->toThrow(ValidationException::class);

    expect($revision->moderations()->count())->toBe(1)
        ->and($firstModeration->fresh()->decision)
        ->toBe(Experience::STATUS_REJECTED);
});

test('moderations of different experiences remain independent', function () {
    $firstRevision = createRevisionForModerationRecordTest();
    $secondRevision = createRevisionForModerationRecordTest();

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    app(CreateModerationRecord::class)->execute(
        $firstRevision,
        $moderator,
        Experience::STATUS_REJECTED,
        'Debe corregir la experiencia.'
    );

    app(CreateModerationRecord::class)->execute(
        $secondRevision,
        $moderator,
        Experience::STATUS_APPROVED
    );

    expect($firstRevision->moderations()->count())->toBe(1)
        ->and($secondRevision->moderations()->count())->toBe(1)
        ->and($firstRevision->experience->fresh()->status)
        ->toBe(Experience::STATUS_REJECTED)
        ->and($secondRevision->experience->fresh()->status)
        ->toBe(Experience::STATUS_APPROVED);
});

test('it stores reason and observation when provided', function () {
    $revision = createRevisionForModerationRecordTest();
    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $moderation = app(CreateModerationRecord::class)->execute(
        $revision,
        $moderator,
        'rejected',
        'Motivo de rechazo.',
        'Observación adicional.'
    );

    expect($moderation->reason)->toBe('Motivo de rechazo.')
        ->and($moderation->observation)->toBe('Observación adicional.');
});

test('regular user cannot create moderation records directly', function () {
    $revision = createRevisionForModerationRecordTest();

    $user = User::factory()->create();
    $user->assignRole('usuario');

    expect(
        fn () => app(CreateModerationRecord::class)->execute(
            $revision,
            $user,
            Experience::STATUS_APPROVED
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->moderations()->count())->toBe(0);
});

test('unverified administrator cannot create moderation records', function () {
    $revision = createRevisionForModerationRecordTest();

    $administrator = User::factory()->unverified()->create();

    expect(
        fn () => app(CreateModerationRecord::class)->execute(
            $revision,
            $administrator,
            Experience::STATUS_REJECTED,
            'Intento de rechazo'
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->moderations()->count())->toBe(0);
});

test('moderation permission without administrator role cannot create records', function () {
    $revision = createRevisionForModerationRecordTest();

    $user = User::factory()->create();
    $user->assignRole('usuario');
    $user->givePermissionTo('experiences.moderate');

    expect(
        fn () => app(CreateModerationRecord::class)->execute(
            $revision,
            $user,
            Experience::STATUS_APPROVED
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->moderations()->count())->toBe(0);
});

test('administrator cannot create moderation records for deleted experiences', function () {
    $revision = createRevisionForModerationRecordTest();

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $revision->experience->delete();

    expect(
        fn () => app(CreateModerationRecord::class)->execute(
            $revision,
            $administrator,
            Experience::STATUS_APPROVED
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->moderations()->count())->toBe(0);
});

test('invalid moderation decision cannot be stored', function () {
    $revision = createRevisionForModerationRecordTest();

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    expect(
        fn () => app(CreateModerationRecord::class)->execute(
            $revision,
            $administrator,
            'cancelled'
        )
    )->toThrow(ValidationException::class);

    expect($revision->moderations()->count())->toBe(0);
});

test('empty moderation decision cannot be stored', function () {
    $revision = createRevisionForModerationRecordTest();

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    expect(
        fn () => app(CreateModerationRecord::class)->execute(
            $revision,
            $administrator,
            ''
        )
    )->toThrow(ValidationException::class);

    expect($revision->moderations()->count())->toBe(0);
});

test('database prevents duplicate moderation records for the same revision', function () {
    $revision = createRevisionForModerationRecordTest();

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    DB::table('moderations')->insert([
        'experience_revision_id' => $revision->id,
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_APPROVED,
        'reviewed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(
        fn () => DB::table('moderations')->insert([
            'experience_revision_id' => $revision->id,
            'moderator_id' => $moderator->id,
            'decision' => Experience::STATUS_REJECTED,
            'reason' => 'Intento de segunda moderación.',
            'reviewed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ])
    )->toThrow(QueryException::class);

    expect($revision->moderations()->count())->toBe(1);
});

test('direct moderation cannot evaluate an unsubmitted revision', function () {
    $revision = createRevisionForModerationRecordTest();
    $revision->submitted_at = null;
    $revision->save();

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    expect($revision->submitted_at)->toBeNull();

    expect(
        fn () => app(CreateModerationRecord::class)->execute(
            $revision,
            $moderator,
            Experience::STATUS_APPROVED
        )
    )->toThrow(ValidationException::class);

    expect($revision->moderations()->count())->toBe(0)
        ->and($revision->experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING);
});

test('direct rejection must update the experience status', function () {
    $revision = createRevisionForModerationRecordTest();

    $revision->submitted_at = now();
    $revision->save();

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    app(CreateModerationRecord::class)->execute(
        $revision,
        $moderator,
        Experience::STATUS_REJECTED,
        'La experiencia requiere correcciones.'
    );

    expect($revision->experience->fresh()->status)
        ->toBe(Experience::STATUS_REJECTED)
        ->and($revision->moderations()->count())
        ->toBe(1);
});
