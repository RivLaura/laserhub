<?php

use App\Actions\Experiences\ResubmitApprovedExperience;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\TechnicalParameter;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function createApprovedRevisionForResubmitTest(): array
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
        'status' => Experience::STATUS_APPROVED,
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
        'title' => 'Experiencia original',
        'description' => 'Descripción original',
        'result' => 'Resultado original',
        'observations' => 'Observación original',
        'design_characteristics' => 'Diseño original',
    ]);

    return [$user, $experience, $revision];
}

test('technical change creates a new revision and sets experience to pending', function () {
    [$user, $experience, $revision] = createApprovedRevisionForResubmitTest();

    $newRevision = app(ResubmitApprovedExperience::class)->execute(
        $user,
        $revision,
        [
            'material_color' => 'Negro',
        ]
    );

    $experience->refresh();
    $revision->refresh();

    expect($newRevision->id)->not->toBe($revision->id)
        ->and($newRevision->version_number)->toBe(2)
        ->and($newRevision->material_color)->toBe('Negro')
        ->and($experience->status)->toBe(Experience::STATUS_PENDING)
        ->and($revision->material_color)->toBe('Natural');
});

test('descriptive change creates a new revision', function () {
    [$user, $experience, $revision] = createApprovedRevisionForResubmitTest();

    $newRevision = app(ResubmitApprovedExperience::class)->execute(
        $user,
        $revision,
        [
            'title' => 'Título actualizado',
        ]
    );

    $experience->refresh();

    expect($newRevision->version_number)->toBe(2)
        ->and($newRevision->title)->toBe('Título actualizado')
        ->and($newRevision->description)->toBe('Descripción original')
        ->and($experience->status)->toBe(Experience::STATUS_PENDING);
});

test('original revision remains unchanged', function () {
    [$user, $experience, $revision] = createApprovedRevisionForResubmitTest();

    app(ResubmitApprovedExperience::class)->execute(
        $user,
        $revision,
        [
            'description' => 'Descripción modificada',
            'material_color' => 'Negro',
        ]
    );

    $revision->refresh();

    expect($revision->version_number)->toBe(1)
        ->and($revision->description)->toBe('Descripción original')
        ->and($revision->material_color)->toBe('Natural');
});

test('no relevant changes do not create a new revision', function () {
    [$user, $experience, $revision] = createApprovedRevisionForResubmitTest();

    $result = app(ResubmitApprovedExperience::class)->execute(
        $user,
        $revision,
        [
            'material_color' => 'Natural',
            'title' => 'Experiencia original',
        ]
    );

    $experience->refresh();

    expect($result->id)->toBe($revision->id)
        ->and($experience->revisions()->count())->toBe(1)
        ->and($experience->status)->toBe(Experience::STATUS_APPROVED);
});

test('another user cannot resubmit the experience', function () {
    [$owner, $experience, $revision] = createApprovedRevisionForResubmitTest();

    $otherUser = User::factory()->create();

    expect(
        fn () => app(ResubmitApprovedExperience::class)->execute(
            $otherUser,
            $revision,
            [
                'title' => 'Intento no autorizado',
            ]
        )
    )->toThrow(AuthorizationException::class);

    expect($experience->revisions()->count())->toBe(1);
});

test('non approved experience cannot use this flow', function () {
    [$user, $experience, $revision] = createApprovedRevisionForResubmitTest();

    $experience->update([
        'status' => Experience::STATUS_PENDING,
    ]);

    expect(
        fn () => app(ResubmitApprovedExperience::class)->execute(
            $user,
            $revision,
            [
                'title' => 'Nuevo título',
            ]
        )
    )->toThrow(ValidationException::class);
});

test('technical parameters are copied to the new revision', function () {
    [$user, $experience, $revision] = createApprovedRevisionForResubmitTest();

    $revision->technicalParameters()->create([
        'name' => 'Potencia',
        'value' => '80',
        'unit' => '%',
        'value_type' => 'number',
        'observation' => 'Parámetro original',
        'display_order' => 1,
    ]);

    $newRevision = app(ResubmitApprovedExperience::class)->execute(
        $user,
        $revision,
        [
            'material_color' => 'Negro',
        ]
    );

    expect($revision->technicalParameters()->count())->toBe(1)
        ->and($newRevision->technicalParameters()->count())->toBe(1);

    $copiedParameter = $newRevision->technicalParameters()->first();

    expect($copiedParameter->name)->toBe('Potencia')
        ->and($copiedParameter->value)->toBe('80')
        ->and($copiedParameter->unit)->toBe('%')
        ->and($copiedParameter->observation)->toBe('Parámetro original');
});

test('hatch configurations and parameters are copied to the new revision', function () {
    [$user, $experience, $revision] = createApprovedRevisionForResubmitTest();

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

    $newRevision = app(ResubmitApprovedExperience::class)->execute(
        $user,
        $revision,
        [
            'material_color' => 'Negro',
        ]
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
        ->and($copiedConfiguration->hatchParameters->first()->name)->toBe('Distancia')
        ->and($copiedConfiguration->hatchParameters->first()->value)->toBe('0.05');
});

test('photos remain associated only with the original revision', function () {
    [$user, $experience, $revision] = createApprovedRevisionForResubmitTest();

    $revision->photos()->create([
        'path' => 'experiences/test/photo.jpg',
        'file_name' => 'photo.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 1024,
        'alt_text' => 'Foto original',
        'display_order' => 1,
    ]);

    $newRevision = app(ResubmitApprovedExperience::class)->execute(
        $user,
        $revision,
        [
            'material_color' => 'Negro',
        ]
    );

    expect($revision->photos()->count())->toBe(1)
        ->and($newRevision->photos()->count())->toBe(0);
});

test('unverified owner cannot resubmit an approved experience', function () {
    [$owner, $experience, $revision] =
        createApprovedRevisionForResubmitTest();

    $owner->email_verified_at = null;
    $owner->save();

    expect(
        fn () => app(ResubmitApprovedExperience::class)->execute(
            $owner,
            $revision,
            ['title' => 'Cambio no autorizado']
        )
    )->toThrow(AuthorizationException::class);

    expect($experience->revisions()->count())->toBe(1)
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_APPROVED);
});

test('administrator cannot resubmit another authors approved experience', function () {
    [$owner, $experience, $revision] =
        createApprovedRevisionForResubmitTest();

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    expect(
        fn () => app(ResubmitApprovedExperience::class)->execute(
            $administrator,
            $revision,
            ['title' => 'Modificación administrativa indebida']
        )
    )->toThrow(AuthorizationException::class);

    expect($experience->revisions()->count())->toBe(1);
});

test('historical approved revision cannot generate another version', function () {
    [$owner, $experience, $historical] =
        createApprovedRevisionForResubmitTest();

    $current = $historical->replicate();
    $current->version_number = 2;
    $current->save();

    expect(
        fn () => app(ResubmitApprovedExperience::class)->execute(
            $owner,
            $historical,
            ['title' => 'Cambio desde versión histórica']
        )
    )->toThrow(ValidationException::class);

    expect($experience->revisions()->count())->toBe(2)
        ->and($historical->fresh()->title)
        ->toBe('Experiencia original')
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_APPROVED);
});

test('same approved revision cannot generate two new versions', function () {
    [$owner, $experience, $revision] =
        createApprovedRevisionForResubmitTest();

    $revision->submitted_at = now();
    $revision->save();

    $newRevision = app(ResubmitApprovedExperience::class)
        ->execute(
            $owner,
            $revision,
            ['title' => 'Experiencia actualizada']
        );

    expect($newRevision->version_number)->toBe(2)
        ->and($newRevision->submitted_at)->toBeNull()
        ->and($revision->fresh()->submitted_at)->not->toBeNull()
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING);

    expect(
        fn () => app(ResubmitApprovedExperience::class)
            ->execute(
                $owner,
                $revision,
                ['title' => 'Otro cambio']
            )
    )->toThrow(ValidationException::class);

    expect($experience->revisions()->count())->toBe(2)
        ->and($revision->fresh()->title)
        ->toBe('Experiencia original')
        ->and($newRevision->fresh()->title)
        ->toBe('Experiencia actualizada');
});

test('approved resubmission rejects an inactive material', function () {
    [$user, $experience, $revision] =
        createApprovedRevisionForResubmitTest();

    $inactiveMaterial = Material::create([
        'name' => 'Material desactivado',
        'active' => false,
    ]);

    try {
        app(ResubmitApprovedExperience::class)->execute(
            $user,
            $revision,
            ['material_id' => $inactiveMaterial->id]
        );

        $this->fail('Se esperaba un error de validación.');
    } catch (ValidationException $exception) {
        expect($exception->errors())
            ->toHaveKey('material_id');
    }

    expect($experience->revisions()->count())->toBe(1)
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_APPROVED);
});

test('approved resubmission rejects incompatible machine technology', function () {
    [$user, $experience, $revision] =
        createApprovedRevisionForResubmitTest();

    $machineTechnology = LaserTechnology::create([
        'name' => 'CO2',
        'active' => true,
    ]);

    $differentTechnology = LaserTechnology::create([
        'name' => 'Fibra',
        'active' => true,
    ]);

    $machine = Machine::create([
        'name' => 'Máquina CO2',
        'laser_technology_id' => $machineTechnology->id,
        'active' => true,
    ]);

    try {
        app(ResubmitApprovedExperience::class)->execute(
            $user,
            $revision,
            [
                'machine_id' => $machine->id,
                'laser_technology_id' => $differentTechnology->id,
            ]
        );

        $this->fail('Se esperaba un error de validación.');
    } catch (ValidationException $exception) {
        expect($exception->errors())
            ->toHaveKey('laser_technology_id');
    }

    expect($experience->revisions()->count())->toBe(1)
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_APPROVED);
});

test('selecting a machine replaces inherited direct technology', function () {
    [$user, $experience, $revision] =
        createApprovedRevisionForResubmitTest();

    $originalTechnology = LaserTechnology::create([
        'name' => 'Fibra',
        'active' => true,
    ]);

    $machineTechnology = LaserTechnology::create([
        'name' => 'CO2',
        'active' => true,
    ]);

    $revision->update([
        'laser_technology_id' => $originalTechnology->id,
    ]);

    $machine = Machine::create([
        'name' => 'Máquina CO2',
        'laser_technology_id' => $machineTechnology->id,
        'active' => true,
    ]);

    $newRevision = app(ResubmitApprovedExperience::class)
        ->execute($user, $revision, [
            'machine_id' => $machine->id,
        ]);

    expect($newRevision->machine_id)->toBe($machine->id)
        ->and($newRevision->laser_technology_id)->toBeNull()
        ->and($newRevision->machine->laserTechnology->id)
        ->toBe($machineTechnology->id)
        ->and($revision->fresh()->laser_technology_id)
        ->toBe($originalTechnology->id);
});

test('resubmission preserves an inherited inactive material', function () {
    [$user, $experience, $revision] =
        createApprovedRevisionForResubmitTest();

    $originalMaterialId = $revision->material_id;

    $revision->material->update([
        'active' => false,
    ]);

    $newRevision = app(ResubmitApprovedExperience::class)
        ->execute($user, $revision, [
            'title' => 'Experiencia con descripción actualizada',
        ]);

    expect($newRevision->version_number)->toBe(2)
        ->and($newRevision->material_id)->toBe($originalMaterialId)
        ->and($revision->fresh()->material_id)
        ->toBe($originalMaterialId)
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING);
});

test('approved resubmission rejects invalid material thickness', function () {
    [$user, $experience, $revision] =
        createApprovedRevisionForResubmitTest();

    try {
        app(ResubmitApprovedExperience::class)->execute(
            $user,
            $revision,
            [
                'material_thickness' => -2,
                'material_thickness_unit' => 'mm',
            ]
        );

        $this->fail('Se esperaba un error de validación.');
    } catch (ValidationException $exception) {
        expect($exception->errors())
            ->toHaveKey('material_thickness');
    }

    expect($experience->revisions()->count())->toBe(1)
        ->and($revision->fresh()->material_thickness)
        ->toBe('3.000')
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_APPROVED);
});

test('version requests validate supplied values before comparing', function (string $field, mixed $value) {
    [$user, $experience, $revision] = createApprovedRevisionForResubmitTest();
    $value = $field === 'material_id' ? $revision->material_id.$value : $value;

    try {
        app(ResubmitApprovedExperience::class)->execute($user, $revision, [$field => $value]);
        $this->fail('Expected version validation errors.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
    }

    expect($experience->fresh()->status)->toBe(Experience::STATUS_APPROVED)
        ->and($experience->revisions()->count())->toBe(1);
})->with([
    ['material_id', 'invalid'],
    ['material_thickness', '3invalid'],
    ['software_id', ''],
    ['title', null],
    ['description', "\u{2003}"],
    ['result', new stdClass],
]);

test('an unchanged version request validates explicit catalogs but leaves omitted history intact', function () {
    [$user, $experience, $revision] = createApprovedRevisionForResubmitTest();
    $revision->material()->update(['active' => false]);
    $revision->update(['material_thickness_unit' => null]);
    $action = app(ResubmitApprovedExperience::class);

    expect($action->execute($user, $revision, ['title' => $revision->title])->id)->toBe($revision->id)
        ->and(fn () => $action->execute($user, $revision, ['material_id' => (string) $revision->material_id]))
        ->toThrow(ValidationException::class)
        ->and($experience->revisions()->count())->toBe(1);
});

test('explicit compatible technology with an unchanged machine retains the existing version trigger', function () {
    [$user, $experience, $revision] = createApprovedRevisionForResubmitTest();
    $technology = LaserTechnology::create(['name' => 'CO2', 'active' => true]);
    $machine = Machine::create(['name' => 'Máquina CO2', 'laser_technology_id' => $technology->id, 'active' => true]);
    $revision->update(['machine_id' => $machine->id]);

    $next = app(ResubmitApprovedExperience::class)->execute($user, $revision, [
        'machine_id' => (string) $machine->id,
        'laser_technology_id' => (string) $technology->id,
    ]);

    expect($next->version_number)->toBe(2)
        ->and($next->laser_technology_id)->toBeNull()
        ->and($next->machine_id)->toBe($machine->id)
        ->and($experience->fresh()->status)->toBe(Experience::STATUS_PENDING);
});

test('version creation rejects inconsistent model identity', function () {
    [$user, $experience, $revision] = createApprovedRevisionForResubmitTest();
    $revision->experience_id++;

    expect(fn () => app(ResubmitApprovedExperience::class)->execute($user, $revision, ['title' => 'Nuevo título']))
        ->toThrow(ModelNotFoundException::class)
        ->and($experience->fresh()->status)->toBe(Experience::STATUS_APPROVED)
        ->and($experience->revisions()->count())->toBe(1);
});

test('cancelling the copy rolls back the new version and preserves its source', function () {
    [$user, $experience, $revision] = createApprovedRevisionForResubmitTest();
    $parameter = $revision->technicalParameters()->create([
        'name' => 'Potencia',
        'value' => '30',
        'value_type' => 'number',
        'display_order' => 1,
    ]);

    $dispatcher = TechnicalParameter::getEventDispatcher();
    TechnicalParameter::setEventDispatcher(clone $dispatcher);

    try {
        TechnicalParameter::creating(fn (): bool => false);

        expect(fn () => app(ResubmitApprovedExperience::class)->execute($user, $revision, ['title' => 'Nuevo título']))
            ->toThrow(RuntimeException::class, 'Technical parameter copy was cancelled.');
    } finally {
        TechnicalParameter::setEventDispatcher($dispatcher);
    }

    expect($experience->fresh()->status)->toBe(Experience::STATUS_APPROVED)
        ->and($experience->revisions()->count())->toBe(1)
        ->and($revision->technicalParameters()->sole()->id)->toBe($parameter->id);
});
