<?php

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\Moderation;
use App\Models\Photo;
use App\Models\Software;
use App\Models\TechnicalParameter;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

// Test for main experience relations
test('main experience relations can be persisted and retrieved', function () {
    $user = User::factory()->create();

    $moderator = User::factory()->create();

    $material = Material::create([
        'name' => 'Acrílico',
        'description' => 'Material de prueba',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado',
        'description' => 'Trabajo de grabado',
        'active' => true,
    ]);

    $laserTechnology = LaserTechnology::create([
        'name' => 'CO2',
        'description' => 'Tecnología láser CO2',
        'active' => true,
    ]);

    $machine = Machine::create([
        'laser_technology_id' => $laserTechnology->id,
        'name' => 'Máquina de prueba',
        'brand' => 'Test',
        'nominal_power' => '60W',
        'active' => true,
    ]);

    $software = Software::create([
        'name' => 'LightBurn',
        'version' => '1.0',
        'active' => true,
    ]);

    $experience = Experience::create([
        'user_id' => $user->id,
        'status' => 'pending',
    ]);

    $revision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'material_color' => 'Transparente',
        'material_variant' => 'Colado',
        'material_thickness' => 3,
        'material_thickness_unit' => 'mm',
        'work_type_id' => $workType->id,
        'laser_technology_id' => null,
        'machine_id' => $machine->id,
        'software_id' => $software->id,
        'title' => 'Grabado sobre acrílico',
        'description' => 'Experiencia técnica de prueba.',
        'result' => 'Resultado satisfactorio.',
    ]);

    $parameter = TechnicalParameter::create([
        'experience_revision_id' => $revision->id,
        'name' => 'Potencia',
        'value' => '50',
        'unit' => '%',
        'value_type' => 'numeric',
        'display_order' => 1,
    ]);

    $photo = Photo::create([
        'experience_revision_id' => $revision->id,
        'path' => 'experiences/test.jpg',
        'file_name' => 'test.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 1024,
        'alt_text' => 'Resultado del grabado',
        'display_order' => 1,
    ]);

    $moderation = Moderation::create([
        'experience_revision_id' => $revision->id,
        'moderator_id' => $moderator->id,
        'decision' => 'approved',
        'reviewed_at' => now(),
    ]);

    expect($experience->user->is($user))->toBeTrue()
        ->and($experience->revisions)->toHaveCount(1)
        ->and($revision->experience->is($experience))->toBeTrue()
        ->and($revision->material->is($material))->toBeTrue()
        ->and($revision->workType->is($workType))->toBeTrue()
        ->and($revision->machine->is($machine))->toBeTrue()
        ->and($revision->software->is($software))->toBeTrue()
        ->and($revision->technicalParameters)->toHaveCount(1)
        ->and($revision->photos)->toHaveCount(1)
        ->and($revision->moderations)->toHaveCount(1)
        ->and($parameter->experienceRevision->is($revision))->toBeTrue()
        ->and($photo->experienceRevision->is($revision))->toBeTrue()
        ->and($moderation->experienceRevision->is($revision))->toBeTrue()
        ->and($moderation->moderator->is($moderator))->toBeTrue()
        ->and($machine->laserTechnology->is($laserTechnology))->toBeTrue();
});

// Test for unique revision version number within the same experience
test('revision version must be unique inside the same experience', function () {
    $user = User::factory()->create();

    $material = Material::create([
        'name' => 'Madera',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Corte',
        'active' => true,
    ]);

    $laserTechnology = LaserTechnology::create([
        'name' => 'Diodo',
        'active' => true,
    ]);

    $experience = Experience::create([
        'user_id' => $user->id,
        'status' => 'pending',
    ]);

    $data = [
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'laser_technology_id' => $laserTechnology->id,
        'title' => 'Prueba',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ];

    $firstRevision = ExperienceRevision::create($data);

    $otherExperience = Experience::create([
        'user_id' => $user->id,
        'status' => 'pending',
    ]);

    $otherRevision = ExperienceRevision::create([
        ...$data,
        'experience_id' => $otherExperience->id,
    ]);

    expect($otherRevision->fresh()->version_number)->toBe($firstRevision->version_number)
        ->and($otherRevision->experience->is($otherExperience))->toBeTrue();

    expect(fn () => ExperienceRevision::create($data))
        ->toThrow(function (UniqueConstraintViolationException $exception) {
            expect($exception->errorInfo[2])
                ->toMatch('/experience_revisions[._]experience_id.*version_number/i');
        });
});

test('database rejects orphaned experience relations', function (string $table, array $attributes) {
    expect(fn () => DB::table($table)->insert($attributes))
        ->toThrow(function (QueryException $exception) {
            expect($exception->errorInfo[0])->toBe('23000')
                ->and($exception->errorInfo[2])->toMatch('/foreign key constraint fail/i');
        });

    $this->assertDatabaseMissing($table, $attributes);
})->with([
    'experience without an existing author' => [
        'experiences',
        ['user_id' => 1, 'status' => 'pending'],
    ],
    'technical parameter without an existing revision' => [
        'technical_parameters',
        ['experience_revision_id' => 1, 'name' => 'Potencia', 'value' => '50', 'value_type' => 'numeric'],
    ],
    'Hatch configuration without an existing revision' => [
        'hatch_configurations',
        ['experience_revision_id' => 1, 'name' => 'Relleno'],
    ],
    'Hatch parameter without an existing configuration' => [
        'hatch_parameters',
        ['hatch_configuration_id' => 1, 'name' => 'Ángulo', 'value' => '45', 'value_type' => 'numeric'],
    ],
    'photo without an existing revision' => [
        'photos',
        [
            'experience_revision_id' => 1,
            'path' => 'experiences/test.jpg',
            'file_name' => 'test.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 1024,
        ],
    ],
]);
