<?php

use App\Actions\Experiences\StoreTechnicalParameters;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('it stores variable technical parameters for a revision', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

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
        'title' => 'Prueba de parámetros',
        'description' => 'Descripción inicial',
        'result' => 'Resultado inicial',
    ]);

    $parameters = app(StoreTechnicalParameters::class)->execute($user, $revision, [
        [
            'name' => 'Potencia',
            'value' => 60,
            'unit' => '%',
            'value_type' => 'number',
            'display_order' => 2,
        ],
        [
            'name' => 'Velocidad',
            'value' => 300,
            'unit' => 'mm/s',
            'value_type' => 'number',
            'observation' => 'Velocidad utilizada para grabado.',
            'display_order' => 1,
        ],
        [
            'name' => 'Modo aire',
            'value' => true,
            'value_type' => 'boolean',
            'display_order' => 3,
        ],
    ]);

    expect($parameters)->toHaveCount(3)
        ->and($parameters[0]->name)->toBe('Velocidad')
        ->and($parameters[0]->value)->toBe('300')
        ->and($parameters[0]->unit)->toBe('mm/s')
        ->and($parameters[1]->name)->toBe('Potencia')
        ->and($parameters[1]->value)->toBe('60')
        ->and($parameters[1]->unit)->toBe('%')
        ->and($parameters[2]->name)->toBe('Modo aire')
        ->and($parameters[2]->value)->toBe('1')
        ->and($parameters[2]->unit)->toBeNull();

    $this->assertDatabaseHas('technical_parameters', [
        'experience_revision_id' => $revision->id,
        'name' => 'Potencia',
        'value' => '60',
        'unit' => '%',
        'value_type' => 'number',
    ]);

    $this->assertDatabaseHas('technical_parameters', [
        'experience_revision_id' => $revision->id,
        'name' => 'Velocidad',
        'value' => '300',
        'unit' => 'mm/s',
        'value_type' => 'number',
    ]);
});

test('it replaces the parameter set of the same revision', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $material = Material::create([
        'name' => 'MDF',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Corte',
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
        'title' => 'Prueba reemplazo',
        'description' => 'Descripción inicial',
        'result' => 'Resultado inicial',
    ]);

    app(StoreTechnicalParameters::class)->execute($user, $revision, [
        [
            'name' => 'Potencia',
            'value' => 50,
            'unit' => '%',
            'value_type' => 'number',
        ],
        [
            'name' => 'Velocidad',
            'value' => 200,
            'unit' => 'mm/s',
            'value_type' => 'number',
        ],
    ]);

    app(StoreTechnicalParameters::class)->execute($user, $revision, [
        [
            'name' => 'Frecuencia',
            'value' => 20,
            'unit' => 'kHz',
            'value_type' => 'number',
        ],
    ]);

    expect($revision->technicalParameters()->count())->toBe(1);

    $this->assertDatabaseMissing('technical_parameters', [
        'experience_revision_id' => $revision->id,
        'name' => 'Potencia',
    ]);

    $this->assertDatabaseMissing('technical_parameters', [
        'experience_revision_id' => $revision->id,
        'name' => 'Velocidad',
    ]);

    $this->assertDatabaseHas('technical_parameters', [
        'experience_revision_id' => $revision->id,
        'name' => 'Frecuencia',
        'value' => '20',
        'unit' => 'kHz',
    ]);
});

test('parameters remain independent between revisions', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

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

    // PASO 1: Crear la primera revisión.
    $firstRevision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Versión 1',
        'description' => 'Primera versión',
        'result' => 'Resultado inicial',
    ]);

    // PASO 2: Guardar los parámetros de la versión 1.
    app(StoreTechnicalParameters::class)->execute($user, $firstRevision, [
        [
            'name' => 'Potencia',
            'value' => 40,
            'unit' => '%',
            'value_type' => 'number',
        ],
    ]);

    // PASO 3: Crear la segunda revisión.
    $secondRevision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 2,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Versión 2',
        'description' => 'Segunda versión',
        'result' => 'Resultado inicial',
    ]);

    // PASO 4: Guardar los parámetros de la versión 2.
    app(StoreTechnicalParameters::class)->execute($user, $secondRevision, [
        [
            'name' => 'Potencia',
            'value' => 70,
            'unit' => '%',
            'value_type' => 'number',
        ],
        [
            'name' => 'Velocidad',
            'value' => 250,
            'unit' => 'mm/s',
            'value_type' => 'number',
        ],
    ]);

    // PASO 5: Comprobar que los datos sean independientes.
    expect($firstRevision->technicalParameters()->count())->toBe(1)
        ->and($secondRevision->technicalParameters()->count())->toBe(2)
        ->and($firstRevision->technicalParameters()->first()->value)->toBe('40')
        ->and($secondRevision->technicalParameters()->where('name', 'Potencia')->first()->value)->toBe('70');
});

function createRevisionForParametersAuthorizationTest(
    User $owner
): ExperienceRevision {
    $material = Material::create([
        'name' => 'Material para autorización',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado para autorización',
        'active' => true,
    ]);

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    return $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Experiencia de parámetros',
        'description' => 'Descripción inicial',
        'result' => 'Resultado inicial',
    ]);
}

test('another user cannot replace technical parameters', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $otherUser = User::factory()->create();
    $otherUser->assignRole('usuario');

    $revision = createRevisionForParametersAuthorizationTest($owner);

    app(StoreTechnicalParameters::class)->execute(
        $owner,
        $revision,
        [
            [
                'name' => 'Potencia',
                'value' => 60,
                'unit' => '%',
                'value_type' => 'number',
            ],
        ]
    );

    expect(
        fn () => app(StoreTechnicalParameters::class)->execute(
            $otherUser,
            $revision,
            []
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->technicalParameters()->count())->toBe(1)
        ->and($revision->technicalParameters()->first()->value)
        ->toBe('60');
});

test('historical revision parameters cannot be replaced', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $historical = createRevisionForParametersAuthorizationTest($owner);

    app(StoreTechnicalParameters::class)->execute(
        $owner,
        $historical,
        [
            [
                'name' => 'Potencia',
                'value' => 40,
                'value_type' => 'number',
            ],
        ]
    );

    $current = $historical->replicate();
    $current->version_number = 2;
    $current->save();

    expect(
        fn () => app(StoreTechnicalParameters::class)->execute(
            $owner,
            $historical,
            []
        )
    )->toThrow(AuthorizationException::class);

    expect($historical->technicalParameters()->count())->toBe(1)
        ->and($historical->technicalParameters()->first()->value)
        ->toBe('40');
});

test('moderated revision parameters cannot be modified', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $revision = createRevisionForParametersAuthorizationTest($owner);

    app(StoreTechnicalParameters::class)->execute(
        $owner,
        $revision,
        [
            [
                'name' => 'Velocidad',
                'value' => 200,
                'value_type' => 'number',
            ],
        ]
    );

    $revision->experience->update([
        'status' => Experience::STATUS_REJECTED,
    ]);

    $revision->moderations()->create([
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Requiere correcciones.',
        'reviewed_at' => now(),
    ]);

    expect(
        fn () => app(StoreTechnicalParameters::class)->execute(
            $owner,
            $revision,
            []
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->technicalParameters()->count())->toBe(1)
        ->and($revision->technicalParameters()->first()->value)
        ->toBe('200');
});

test('invalid parameters do not delete previously stored values', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $revision = createRevisionForParametersAuthorizationTest($user);

    $original = [
        [
            'name' => 'Potencia',
            'value' => 60,
            'unit' => '%',
            'value_type' => 'number',
        ],
    ];

    app(StoreTechnicalParameters::class)->execute($user, $revision, $original);

    $otherExperience = $revision->experience()->firstOrFail()->replicate();
    $otherExperience->save();
    $otherRevision = $revision->replicate();
    $otherRevision->experience()->associate($otherExperience);
    $otherRevision->save();

    app(StoreTechnicalParameters::class)->execute($user, $otherRevision, $original);

    $technicalParametersBefore = DB::table('technical_parameters')->orderBy('id')->get()->all();

    try {
        app(StoreTechnicalParameters::class)->execute(
            $user,
            $revision,
            [
                [
                    'name' => 'Velocidad',
                    'value' => 300,
                    'unit' => 'mm/s',
                    'value_type' => 'number',
                ],
                [
                    'name' => 'Frecuencia',
                    'value' => 'valor inválido',
                    'value_type' => 'number',
                ],
                ['name' => 'Aire', 'value' => 'false', 'value_type' => 'boolean'],
            ]
        );

        $this->fail('Se esperaba un error de validación.');
    } catch (ValidationException $exception) {
        expect($exception->errors())
            ->toHaveKeys(['parameters.1.value', 'parameters.2.value']);
    }

    expect($revision->technicalParameters()->count())->toBe(1);

    $this->assertDatabaseHas('technical_parameters', [
        'experience_revision_id' => $revision->id,
        'name' => 'Potencia',
        'value' => '60',
        'unit' => '%',
    ]);

    $this->assertDatabaseMissing('technical_parameters', [
        'experience_revision_id' => $revision->id,
        'name' => 'Velocidad',
    ]);

    expect(DB::table('technical_parameters')->orderBy('id')->get()->all())->toEqual($technicalParametersBefore);
});

test('false boolean parameters are stored as zero', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $revision = createRevisionForParametersAuthorizationTest($user);

    $parameters = app(StoreTechnicalParameters::class)->execute(
        $user,
        $revision,
        [
            [
                'name' => 'Aire asistido',
                'value' => false,
                'value_type' => 'boolean',
            ],
        ]
    );

    expect($parameters)->toHaveCount(1)
        ->and($parameters[0]->value)->toBe('0')
        ->and($parameters[0]->value_type)->toBe('boolean');

    $this->assertDatabaseHas('technical_parameters', [
        'experience_revision_id' => $revision->id,
        'name' => 'Aire asistido',
        'value' => '0',
        'value_type' => 'boolean',
    ]);
});

test('submitted revision technical parameters cannot be modified', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $revision = createRevisionForParametersAuthorizationTest($user);

    app(StoreTechnicalParameters::class)->execute(
        $user,
        $revision,
        [
            [
                'name' => 'Potencia',
                'value' => 60,
                'unit' => '%',
                'value_type' => 'number',
            ],
        ]
    );

    $revision->update([
        'submitted_at' => now(),
    ]);

    expect(
        fn () => app(StoreTechnicalParameters::class)->execute(
            $user,
            $revision,
            [
                [
                    'name' => 'Potencia',
                    'value' => 80,
                    'unit' => '%',
                    'value_type' => 'number',
                ],
            ]
        )
    )->toThrow(AuthorizationException::class);

    $this->assertDatabaseHas('technical_parameters', [
        'experience_revision_id' => $revision->id,
        'name' => 'Potencia',
        'value' => '60',
    ]);

    $this->assertDatabaseMissing('technical_parameters', [
        'experience_revision_id' => $revision->id,
        'name' => 'Potencia',
        'value' => '80',
    ]);
});
