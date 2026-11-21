<?php

use App\Actions\Experiences\DetectTechnicalChanges;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function createRevisionForTechnicalChangeTest(): ExperienceRevision
{
    $user = User::factory()->create();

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

    return ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'material_color' => 'Natural',
        'material_variant' => 'Premium',
        'material_thickness' => 3,
        'material_thickness_unit' => 'mm',
        'work_type_id' => $workType->id,
        'title' => 'Experiencia aprobada',
        'description' => 'Descripción original',
        'result' => 'Resultado original',
        'observations' => 'Observación original',
        'design_characteristics' => 'Diseño original',
    ]);
}

test('detects a relevant technical modification', function () {
    $revision = createRevisionForTechnicalChangeTest();

    $hasChanges = app(DetectTechnicalChanges::class)->execute(
        $revision,
        [
            'material_color' => 'Negro',
        ]
    );

    expect($hasChanges)->toBeTrue();
});

test('does not detect changes when technical information remains the same', function () {
    $revision = createRevisionForTechnicalChangeTest();

    $hasChanges = app(DetectTechnicalChanges::class)->execute(
        $revision,
        [
            'material_id' => $revision->material_id,
            'material_color' => 'Natural',
            'material_variant' => 'Premium',
            'material_thickness' => 3,
            'material_thickness_unit' => 'mm',
            'work_type_id' => $revision->work_type_id,
            'observations' => 'Observación original',
            'design_characteristics' => 'Diseño original',
        ]
    );

    expect($hasChanges)->toBeFalse();
});

test('detects when a nullable technical field is cleared', function () {
    $revision = createRevisionForTechnicalChangeTest();

    $hasChanges = app(DetectTechnicalChanges::class)->execute(
        $revision,
        [
            'material_color' => null,
        ]
    );

    expect($hasChanges)->toBeTrue();
});

test('ignores descriptive fields because they are not technical changes', function () {
    $revision = createRevisionForTechnicalChangeTest();

    $hasChanges = app(DetectTechnicalChanges::class)->execute(
        $revision,
        [
            'title' => 'Nuevo título',
            'description' => 'Nueva descripción',
            'result' => 'Nuevo resultado',
        ]
    );

    expect($hasChanges)->toBeFalse();
});

test('only evaluates technical fields included in the modification', function () {
    $revision = createRevisionForTechnicalChangeTest();

    $hasChanges = app(DetectTechnicalChanges::class)->execute(
        $revision,
        [
            'material_color' => 'Natural',
        ]
    );

    expect($hasChanges)->toBeFalse();
});
