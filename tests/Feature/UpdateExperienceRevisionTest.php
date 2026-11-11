<?php

use App\Actions\Experiences\UpdateExperienceRevision;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('owner can update their experience revision', function () {
    $user = User::factory()->create();

    $material = Material::create([
        'name' => 'Acrílico',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado',
        'active' => true,
    ]);

    $experience = Experience::create([
        'user_id' => $user->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $revision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Título original',
        'description' => 'Descripción original',
        'result' => 'Resultado original',
        'observations' => 'Observación original',
        'design_characteristics' => 'Diseño original',
    ]);

    $updatedRevision = app(UpdateExperienceRevision::class)->execute(
        $user,
        $revision,
        [
            'title' => 'Título actualizado',
            'description' => 'Descripción actualizada',
            'result' => 'Resultado actualizado',
            'observations' => 'Nueva observación',
            'design_characteristics' => 'Nuevo diseño',
        ]
    );

    expect($updatedRevision->title)->toBe('Título actualizado')
        ->and($updatedRevision->description)->toBe('Descripción actualizada')
        ->and($updatedRevision->result)->toBe('Resultado actualizado')
        ->and($updatedRevision->observations)->toBe('Nueva observación')
        ->and($updatedRevision->design_characteristics)->toBe('Nuevo diseño');

    $this->assertDatabaseHas('experience_revisions', [
        'id' => $revision->id,
        'title' => 'Título actualizado',
        'description' => 'Descripción actualizada',
        'result' => 'Resultado actualizado',
    ]);
});

test('user cannot update an experience that belongs to another user', function () {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();

    $material = Material::create([
        'name' => 'MDF',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Corte',
        'active' => true,
    ]);

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $revision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Título original',
        'description' => 'Descripción original',
        'result' => 'Resultado original',
    ]);

    expect(
        fn () => app(UpdateExperienceRevision::class)->execute(
            $otherUser,
            $revision,
            [
                'title' => 'Intento de modificación',
            ]
        )
    )->toThrow(AuthorizationException::class);

    $revision->refresh();

    expect($revision->title)->toBe('Título original');

    $this->assertDatabaseHas('experience_revisions', [
        'id' => $revision->id,
        'title' => 'Título original',
    ]);
});

test('updating one revision does not modify another revision', function () {
    $user = User::factory()->create();

    $material = Material::create([
        'name' => 'Madera',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado',
        'active' => true,
    ]);

    $experience = Experience::create([
        'user_id' => $user->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $firstRevision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Versión 1',
        'description' => 'Descripción V1',
        'result' => 'Resultado V1',
    ]);

    $secondRevision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 2,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Versión 2',
        'description' => 'Descripción V2',
        'result' => 'Resultado V2',
    ]);

    app(UpdateExperienceRevision::class)->execute(
        $user,
        $secondRevision,
        [
            'title' => 'Versión 2 actualizada',
            'description' => 'Descripción V2 actualizada',
        ]
    );

    $firstRevision->refresh();
    $secondRevision->refresh();

    expect($firstRevision->title)->toBe('Versión 1')
        ->and($firstRevision->description)->toBe('Descripción V1')
        ->and($secondRevision->title)->toBe('Versión 2 actualizada')
        ->and($secondRevision->description)->toBe('Descripción V2 actualizada');
});

test('nullable fields can be cleared explicitly', function () {
    $user = User::factory()->create();

    $material = Material::create([
        'name' => 'Acrílico',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado',
        'active' => true,
    ]);

    $experience = Experience::create([
        'user_id' => $user->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $revision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Experiencia',
        'description' => 'Descripción',
        'result' => 'Resultado',
        'observations' => 'Observación existente',
        'design_characteristics' => 'Características existentes',
    ]);

    $updatedRevision = app(UpdateExperienceRevision::class)->execute(
        $user,
        $revision,
        [
            'observations' => null,
            'design_characteristics' => null,
        ]
    );

    expect($updatedRevision->observations)->toBeNull()
        ->and($updatedRevision->design_characteristics)->toBeNull()
        ->and($updatedRevision->title)->toBe('Experiencia')
        ->and($updatedRevision->description)->toBe('Descripción');
});
