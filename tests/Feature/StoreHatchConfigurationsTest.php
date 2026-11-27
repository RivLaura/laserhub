<?php

use App\Actions\Experiences\StoreHatchConfigurations;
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

test('it stores hatch configurations with their parameters', function () {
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
        'title' => 'Prueba Hatch',
        'description' => 'Descripción inicial',
        'result' => 'Resultado inicial',
    ]);

    $configurations = app(StoreHatchConfigurations::class)->execute($user, $revision, [
        [
            'name' => 'Hatch principal',
            'observation' => 'Configuración base',
            'display_order' => 1,
            'parameters' => [
                [
                    'name' => 'Distancia',
                    'value' => 0.08,
                    'unit' => 'mm',
                    'value_type' => 'number',
                    'display_order' => 1,
                ],
                [
                    'name' => 'Ángulo',
                    'value' => 0,
                    'unit' => '°',
                    'value_type' => 'number',
                    'display_order' => 2,
                ],
            ],
        ],
        [
            'name' => 'Hatch cruzado',
            'observation' => 'Segunda pasada',
            'display_order' => 2,
            'parameters' => [
                [
                    'name' => 'Distancia',
                    'value' => 0.10,
                    'unit' => 'mm',
                    'value_type' => 'number',
                    'display_order' => 1,
                ],
                [
                    'name' => 'Ángulo',
                    'value' => 90,
                    'unit' => '°',
                    'value_type' => 'number',
                    'display_order' => 2,
                ],
            ],
        ],
    ]);

    expect($configurations)->toHaveCount(2)
        ->and($configurations[0]->name)->toBe('Hatch principal')
        ->and($configurations[0]->hatchParameters)->toHaveCount(2)
        ->and($configurations[0]->hatchParameters[0]->name)->toBe('Distancia')
        ->and($configurations[0]->hatchParameters[0]->value)->toBe('0.08')
        ->and($configurations[1]->name)->toBe('Hatch cruzado')
        ->and($configurations[1]->hatchParameters)->toHaveCount(2)
        ->and($configurations[1]->hatchParameters[1]->value)->toBe('90');

    $this->assertDatabaseHas('hatch_configurations', [
        'experience_revision_id' => $revision->id,
        'name' => 'Hatch principal',
    ]);

    $this->assertDatabaseHas('hatch_parameters', [
        'name' => 'Distancia',
        'value' => '0.08',
        'unit' => 'mm',
        'value_type' => 'number',
    ]);
});

test('it replaces hatch configurations of the same revision', function () {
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
        'status' => Experience::STATUS_PENDING,
    ]);

    $revision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Reemplazo Hatch',
        'description' => 'Descripción inicial',
        'result' => 'Resultado inicial',
    ]);

    app(StoreHatchConfigurations::class)->execute($user, $revision, [
        [
            'name' => 'Hatch inicial',
            'parameters' => [
                [
                    'name' => 'Ángulo',
                    'value' => 0,
                    'unit' => '°',
                    'value_type' => 'number',
                ],
            ],
        ],
    ]);

    app(StoreHatchConfigurations::class)->execute($user, $revision, [
        [
            'name' => 'Hatch reemplazado',
            'parameters' => [
                [
                    'name' => 'Ángulo',
                    'value' => 45,
                    'unit' => '°',
                    'value_type' => 'number',
                ],
            ],
        ],
    ]);

    expect($revision->hatchConfigurations()->count())->toBe(1);

    $this->assertDatabaseMissing('hatch_configurations', [
        'experience_revision_id' => $revision->id,
        'name' => 'Hatch inicial',
    ]);

    $this->assertDatabaseHas('hatch_configurations', [
        'experience_revision_id' => $revision->id,
        'name' => 'Hatch reemplazado',
    ]);

    $this->assertDatabaseHas('hatch_parameters', [
        'name' => 'Ángulo',
        'value' => '45',
    ]);
});

test('hatch configurations remain independent between revisions', function () {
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

    // Crear la primera revisión.
    $firstRevision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Versión 1',
        'description' => 'Primera versión',
        'result' => 'Resultado inicial',
    ]);

    // Guardar los Hatch antes de crear una nueva revisión.
    app(StoreHatchConfigurations::class)->execute($user, $firstRevision, [
        [
            'name' => 'Hatch V1',
            'parameters' => [
                [
                    'name' => 'Distancia',
                    'value' => 0.08,
                    'unit' => 'mm',
                    'value_type' => 'number',
                ],
            ],
        ],
    ]);

    // Crear la segunda revisión.
    $secondRevision = ExperienceRevision::create([
        'experience_id' => $experience->id,
        'version_number' => 2,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Versión 2',
        'description' => 'Segunda versión',
        'result' => 'Resultado inicial',
    ]);

    // Guardar los Hatch de la revisión vigente.
    app(StoreHatchConfigurations::class)->execute($user, $secondRevision, [
        [
            'name' => 'Hatch V2',
            'parameters' => [
                [
                    'name' => 'Distancia',
                    'value' => 0.12,
                    'unit' => 'mm',
                    'value_type' => 'number',
                ],
            ],
        ],
    ]);

    // Verificar que los datos siguen siendo independientes.
    expect($firstRevision->hatchConfigurations()->count())->toBe(1)
        ->and($secondRevision->hatchConfigurations()->count())->toBe(1)
        ->and($firstRevision->hatchConfigurations()->first()->name)->toBe('Hatch V1')
        ->and($secondRevision->hatchConfigurations()->first()->name)->toBe('Hatch V2');
});

function createRevisionForHatchAuthorizationTest(
    User $owner
): ExperienceRevision {
    $material = Material::create([
        'name' => 'Material para Hatch',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado para Hatch',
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
        'title' => 'Experiencia Hatch',
        'description' => 'Descripción inicial',
        'result' => 'Resultado inicial',
    ]);
}

test('another user cannot replace hatch configurations', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $otherUser = User::factory()->create();
    $otherUser->assignRole('usuario');

    $revision = createRevisionForHatchAuthorizationTest($owner);

    app(StoreHatchConfigurations::class)->execute(
        $owner,
        $revision,
        [['name' => 'Hatch original']]
    );

    expect(
        fn () => app(StoreHatchConfigurations::class)->execute(
            $otherUser,
            $revision,
            []
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->hatchConfigurations()->count())->toBe(1)
        ->and($revision->hatchConfigurations()->first()->name)
        ->toBe('Hatch original');
});

test('historical revision hatch configurations cannot be replaced', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $historical = createRevisionForHatchAuthorizationTest($owner);

    app(StoreHatchConfigurations::class)->execute(
        $owner,
        $historical,
        [['name' => 'Hatch histórico']]
    );

    $current = $historical->replicate();
    $current->version_number = 2;
    $current->save();

    expect(
        fn () => app(StoreHatchConfigurations::class)->execute(
            $owner,
            $historical,
            []
        )
    )->toThrow(AuthorizationException::class);

    expect($historical->hatchConfigurations()->count())->toBe(1)
        ->and($historical->hatchConfigurations()->first()->name)
        ->toBe('Hatch histórico');
});

test('moderated revision hatch configurations cannot be modified', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $revision = createRevisionForHatchAuthorizationTest($owner);

    app(StoreHatchConfigurations::class)->execute(
        $owner,
        $revision,
        [['name' => 'Hatch protegido']]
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
        fn () => app(StoreHatchConfigurations::class)->execute(
            $owner,
            $revision,
            []
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->hatchConfigurations()->count())->toBe(1)
        ->and($revision->hatchConfigurations()->first()->name)
        ->toBe('Hatch protegido');
});

test('invalid hatch configurations preserve previously stored data', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $revision = createRevisionForHatchAuthorizationTest($user);

    $original = [
        [
            'name' => 'Hatch original',
            'parameters' => [
                [
                    'name' => 'Distancia',
                    'value' => 0.08,
                    'unit' => 'mm',
                    'value_type' => 'number',
                ],
            ],
        ],
    ];

    app(StoreHatchConfigurations::class)->execute($user, $revision, $original);

    $otherExperience = $revision->experience()->firstOrFail()->replicate();
    $otherExperience->save();
    $otherRevision = $revision->replicate();
    $otherRevision->experience()->associate($otherExperience);
    $otherRevision->save();

    app(StoreHatchConfigurations::class)->execute($user, $otherRevision, $original);

    $hatchConfigurationsBefore = DB::table('hatch_configurations')->orderBy('id')->get()->all();
    $hatchParametersBefore = DB::table('hatch_parameters')->orderBy('id')->get()->all();

    try {
        app(StoreHatchConfigurations::class)->execute(
            $user,
            $revision,
            [
                [
                    'name' => 'Hatch nuevo',
                    'parameters' => [
                        [
                            'name' => 'Distancia',
                            'value' => 'inválido',
                            'value_type' => 'number',
                        ],
                    ],
                ],
                [
                    'name' => 'Hatch válido',
                    'parameters' => [['name' => 'Modo', 'value' => 'suave', 'value_type' => 'text']],
                ],
                [
                    'name' => 'Otro Hatch inválido',
                    'parameters' => [['name' => 'Aire', 'value' => 'false', 'value_type' => 'boolean']],
                ],
            ]
        );

        $this->fail('Se esperaba un error de validación.');
    } catch (ValidationException $exception) {
        expect($exception->errors())
            ->toHaveKeys(['configurations.0.parameters.0.value', 'configurations.2.parameters.0.value']);
    }

    expect($revision->hatchConfigurations()->count())->toBe(1);

    $this->assertDatabaseHas('hatch_configurations', [
        'experience_revision_id' => $revision->id,
        'name' => 'Hatch original',
    ]);

    $this->assertDatabaseMissing('hatch_configurations', [
        'experience_revision_id' => $revision->id,
        'name' => 'Hatch nuevo',
    ]);

    $this->assertDatabaseHas('hatch_parameters', [
        'name' => 'Distancia',
        'value' => '0.08',
        'unit' => 'mm',
    ]);

    expect(DB::table('hatch_configurations')->orderBy('id')->get()->all())->toEqual($hatchConfigurationsBefore);

    expect(DB::table('hatch_parameters')->orderBy('id')->get()->all())->toEqual($hatchParametersBefore);
});

test('hatch stores false boolean parameters as zero', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $revision = createRevisionForHatchAuthorizationTest($user);

    $configurations = app(StoreHatchConfigurations::class)
        ->execute($user, $revision, [
            [
                'name' => 'Hatch booleano',
                'parameters' => [
                    [
                        'name' => 'Activado',
                        'value' => false,
                        'value_type' => 'boolean',
                    ],
                ],
            ],
        ]);

    expect($configurations)->toHaveCount(1)
        ->and($configurations[0]->hatchParameters)->toHaveCount(1)
        ->and($configurations[0]->hatchParameters[0]->value)
        ->toBe('0');

    $this->assertDatabaseHas('hatch_parameters', [
        'name' => 'Activado',
        'value' => '0',
        'value_type' => 'boolean',
    ]);
});

test('submitted revision hatch configurations cannot be modified', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $revision = createRevisionForHatchAuthorizationTest($user);

    app(StoreHatchConfigurations::class)->execute(
        $user,
        $revision,
        [
            ['name' => 'Hatch antes del envío'],
        ]
    );

    $revision->update([
        'submitted_at' => now(),
    ]);

    expect(
        fn () => app(StoreHatchConfigurations::class)->execute(
            $user,
            $revision,
            []
        )
    )->toThrow(AuthorizationException::class);

    $this->assertDatabaseHas('hatch_configurations', [
        'experience_revision_id' => $revision->id,
        'name' => 'Hatch antes del envío',
    ]);
});
