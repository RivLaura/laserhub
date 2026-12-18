<?php

use App\Actions\Experiences\CreateRejectedExperienceCorrection;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\Moderation;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function createRejectedRevisionForCorrectionTest(): array
{
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $material = Material::create([
        'name' => 'MDF',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado',
        'active' => true,
    ]);

    $experience = Experience::create([
        'user_id' => $user->id,
        'status' => Experience::STATUS_REJECTED,
    ]);

    $revision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'material_color' => 'Natural',
        'material_variant' => 'Premium',
        'material_thickness' => 3,
        'material_thickness_unit' => 'mm',
        'work_type_id' => $workType->id,
        'title' => 'Experiencia rechazada',
        'description' => 'Descripción original',
        'result' => 'Resultado original',
        'observations' => 'Observación original',
        'design_characteristics' => 'Diseño original',
    ]);

    $moderator = User::factory()->create();

    Moderation::create([
        'experience_revision_id' => $revision->id,
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'La experiencia requiere correcciones.',
        'reviewed_at' => now(),
    ]);

    return [$user, $experience, $revision];
}

test('owner can create a new correction revision from a rejected experience', function () {
    [$user, $experience, $revision] = createRejectedRevisionForCorrectionTest();

    $newRevision = app(CreateRejectedExperienceCorrection::class)->execute(
        $user,
        $revision
    );

    $experience->refresh();

    expect($newRevision->id)->not->toBe($revision->id)
        ->and($newRevision->experience_id)->toBe($experience->id)
        ->and($newRevision->version_number)->toBe(2)
        ->and($newRevision->title)->toBe($revision->title)
        ->and($newRevision->description)->toBe($revision->description)
        ->and($newRevision->result)->toBe($revision->result)
        ->and($experience->revisions()->count())->toBe(2)
        ->and($experience->status)->toBe(Experience::STATUS_REJECTED);
});

test('rejected revision remains unchanged after creating correction', function () {
    [$user, $experience, $revision] = createRejectedRevisionForCorrectionTest();

    app(CreateRejectedExperienceCorrection::class)->execute(
        $user,
        $revision
    );

    $revision->refresh();

    expect($revision->version_number)->toBe(1)
        ->and($revision->title)->toBe('Experiencia rechazada')
        ->and($revision->description)->toBe('Descripción original')
        ->and($revision->result)->toBe('Resultado original')
        ->and($revision->material_color)->toBe('Natural');
});

test('previous moderation remains associated only with rejected revision', function () {
    [$user, $experience, $revision] = createRejectedRevisionForCorrectionTest();

    $moderator = User::factory()->create();

    $revision->moderations()->firstOrFail()->update([
        'reason' => 'Parámetros incorrectos.',
        'observation' => 'Corregir configuración.',
    ]);

    $newRevision = app(CreateRejectedExperienceCorrection::class)->execute(
        $user,
        $revision
    );

    expect($revision->moderations()->count())->toBe(1)
        ->and($newRevision->moderations()->count())->toBe(0)
        ->and($revision->moderations()->first()->reason)
        ->toBe('Parámetros incorrectos.');
});

test('technical parameters are copied to correction revision', function () {
    [$user, $experience, $revision] = createRejectedRevisionForCorrectionTest();

    $revision->technicalParameters()->create([
        'name' => 'Potencia',
        'value' => '80',
        'unit' => '%',
        'value_type' => 'number',
        'observation' => 'Parámetro original',
        'display_order' => 1,
    ]);

    $newRevision = app(CreateRejectedExperienceCorrection::class)->execute(
        $user,
        $revision
    );

    expect($revision->technicalParameters()->count())->toBe(1)
        ->and($newRevision->technicalParameters()->count())->toBe(1);

    $copiedParameter = $newRevision->technicalParameters()->first();

    expect($copiedParameter->name)->toBe('Potencia')
        ->and($copiedParameter->value)->toBe('80')
        ->and($copiedParameter->unit)->toBe('%')
        ->and($copiedParameter->observation)->toBe('Parámetro original');
});

test('hatch configurations and parameters are copied to correction revision', function () {
    [$user, $experience, $revision] = createRejectedRevisionForCorrectionTest();

    $configuration = $revision->hatchConfigurations()->create([
        'name' => 'Hatch principal',
        'observation' => 'Configuración original',
        'display_order' => 1,
    ]);

    $configuration->hatchParameters()->create([
        'name' => 'Distancia',
        'value' => '0.05',
        'unit' => 'mm',
        'value_type' => 'number',
        'display_order' => 1,
    ]);

    $newRevision = app(CreateRejectedExperienceCorrection::class)->execute(
        $user,
        $revision
    );

    expect($revision->hatchConfigurations()->count())->toBe(1)
        ->and($newRevision->hatchConfigurations()->count())->toBe(1);

    $copiedConfiguration = $newRevision
        ->hatchConfigurations()
        ->with('hatchParameters')
        ->first();

    expect($copiedConfiguration->name)->toBe('Hatch principal')
        ->and($copiedConfiguration->observation)->toBe('Configuración original')
        ->and($copiedConfiguration->hatchParameters)->toHaveCount(1)
        ->and($copiedConfiguration->hatchParameters->first()->name)
        ->toBe('Distancia')
        ->and($copiedConfiguration->hatchParameters->first()->value)
        ->toBe('0.05');
});

test('photos remain associated only with rejected revision', function () {
    [$user, $experience, $revision] = createRejectedRevisionForCorrectionTest();

    $revision->photos()->create([
        'path' => 'experiences/test/photo.jpg',
        'file_name' => 'photo.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 1024,
        'alt_text' => 'Foto rechazada',
        'display_order' => 1,
    ]);

    $newRevision = app(CreateRejectedExperienceCorrection::class)->execute(
        $user,
        $revision
    );

    expect($revision->photos()->count())->toBe(1)
        ->and($newRevision->photos()->count())->toBe(0);
});

test('another user cannot create a correction revision', function () {
    [$owner, $experience, $revision] = createRejectedRevisionForCorrectionTest();

    $otherUser = User::factory()->create();

    expect(
        fn () => app(CreateRejectedExperienceCorrection::class)->execute(
            $otherUser,
            $revision
        )
    )->toThrow(AuthorizationException::class);

    expect($experience->revisions()->count())->toBe(1);
});

test('non rejected experience cannot use correction flow', function () {
    [$user, $experience, $revision] = createRejectedRevisionForCorrectionTest();

    $experience->update([
        'status' => Experience::STATUS_PENDING,
    ]);

    expect(
        fn () => app(CreateRejectedExperienceCorrection::class)->execute(
            $user,
            $revision
        )
    )->toThrow(ValidationException::class);

    expect($experience->revisions()->count())->toBe(1);
});

test('historical revision cannot be used to create another correction', function () {
    [$user, $experience, $revision] = createRejectedRevisionForCorrectionTest();

    $secondRevision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 2,
        'material_id' => $revision->material_id,
        'work_type_id' => $revision->work_type_id,
        'title' => 'Versión 2',
        'description' => 'Descripción V2',
        'result' => 'Resultado V2',
    ]);

    expect(
        fn () => app(CreateRejectedExperienceCorrection::class)->execute(
            $user,
            $revision
        )
    )->toThrow(ValidationException::class);

    expect($experience->revisions()->count())->toBe(2)
        ->and($secondRevision->version_number)->toBe(2);
});

test('unverified owner cannot create a correction revision', function () {
    [$owner, $experience, $revision] =
        createRejectedRevisionForCorrectionTest();

    $owner->email_verified_at = null;
    $owner->save();

    expect(
        fn () => app(CreateRejectedExperienceCorrection::class)->execute(
            $owner,
            $revision
        )
    )->toThrow(AuthorizationException::class);

    expect($experience->revisions()->count())->toBe(1);
});

test('administrator cannot correct another authors experience', function () {
    [$owner, $experience, $revision] =
        createRejectedRevisionForCorrectionTest();

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    expect(
        fn () => app(CreateRejectedExperienceCorrection::class)->execute(
            $administrator,
            $revision
        )
    )->toThrow(AuthorizationException::class);

    expect($experience->revisions()->count())->toBe(1);
});

test('same rejected revision cannot generate two corrections', function () {
    [$owner, $experience, $revision] =
        createRejectedRevisionForCorrectionTest();

    $firstCorrection = app(CreateRejectedExperienceCorrection::class)
        ->execute($owner, $revision);

    expect($firstCorrection->version_number)->toBe(2)
        ->and($firstCorrection->submitted_at)->toBeNull();

    expect(
        fn () => app(CreateRejectedExperienceCorrection::class)
            ->execute($owner, $revision)
    )->toThrow(ValidationException::class);

    expect($experience->revisions()->count())->toBe(2)
        ->and($revision->fresh()->version_number)->toBe(1)
        ->and($firstCorrection->fresh()->version_number)->toBe(2);
});

test('cannot create correction without an actual rejection decision', function () {
    [$owner, $experience, $revision] =
        createRejectedRevisionForCorrectionTest();

    // Simular una experiencia con estado rechazado,
    // pero sin decisión de moderación registrada.
    $revision->moderations()->delete();

    expect(
        fn () => app(CreateRejectedExperienceCorrection::class)
            ->execute($owner, $revision)
    )->toThrow(ValidationException::class);

    expect($experience->revisions()->count())
        ->toBe(1);
});

test('cannot create another correction from an unmoderated draft', function () {
    [$owner, $experience, $revision] =
        createRejectedRevisionForCorrectionTest();

    $correction = app(CreateRejectedExperienceCorrection::class)
        ->execute($owner, $revision);

    expect($correction->version_number)
        ->toBe(2)
        ->and($correction->submitted_at)
        ->toBeNull();

    // La versión 2 todavía es un borrador.
    // No puede generar otra corrección sin moderación.
    expect(
        fn () => app(CreateRejectedExperienceCorrection::class)
            ->execute($owner, $correction)
    )->toThrow(ValidationException::class);

    expect($experience->revisions()->count())
        ->toBe(2)
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_REJECTED);
});
