<?php

use App\Models\Experience;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function createScrum211HatchHttpFixture(): array
{
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $material = Material::firstOrCreate(
        ['name' => 'MDF Hatch HTTP'],
        ['active' => true]
    );

    $workType = WorkType::firstOrCreate(
        ['name' => 'Grabado Hatch HTTP'],
        ['active' => true]
    );

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Experiencia con Hatch',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado satisfactorio',
    ]);

    return [$owner, $experience, $revision];
}

function scrum211HatchUrl(
    Experience $experience,
    int $revisionId
): string {
    return route('experiences.own.revisions.hatch.update', [
        'experience' => $experience->id,
        'revision' => $revisionId,
    ]);
}

test('owner stores ordered Hatch configurations and parameters', function () {
    [$owner, $experience, $revision] =
        createScrum211HatchHttpFixture();

    $this->actingAs($owner)
        ->putJson(
            scrum211HatchUrl($experience, $revision->id),
            [
                'configurations' => [
                    [
                        'name' => 'Hatch secundario',
                        'display_order' => 2,
                        'parameters' => [
                            [
                                'name' => 'Espaciado',
                                'value' => 0.08,
                                'value_type' => 'number',
                                'unit' => 'mm',
                                'display_order' => 2,
                            ],
                            [
                                'name' => 'Pasadas',
                                'value' => 2,
                                'value_type' => 'number',
                                'display_order' => 1,
                            ],
                        ],
                    ],
                    [
                        'name' => 'Hatch principal',
                        'display_order' => 1,
                        'parameters' => [
                            [
                                'name' => 'Activado',
                                'value' => true,
                                'value_type' => 'boolean',
                                'display_order' => 1,
                            ],
                        ],
                    ],
                ],
            ]
        )
        ->assertOk()
        ->assertJsonPath('experience_id', $experience->id)
        ->assertJsonPath('revision_id', $revision->id)
        ->assertJsonCount(2, 'configurations')
        ->assertJsonPath(
            'configurations.0.name',
            'Hatch principal'
        )
        ->assertJsonPath(
            'configurations.0.parameters.0.value',
            '1'
        )
        ->assertJsonPath(
            'configurations.1.name',
            'Hatch secundario'
        )
        ->assertJsonPath(
            'configurations.1.parameters.0.name',
            'Pasadas'
        )
        ->assertJsonPath(
            'configurations.1.parameters.1.name',
            'Espaciado'
        );

    expect($revision->hatchConfigurations()->count())
        ->toBe(2);
});

test('owner can replace and clear Hatch configurations', function () {
    [$owner, $experience, $revision] =
        createScrum211HatchHttpFixture();

    $url = scrum211HatchUrl(
        $experience,
        $revision->id
    );

    $firstResponse = $this->actingAs($owner)
        ->putJson($url, [
            'configurations' => [
                [
                    'name' => 'Hatch original',
                    'parameters' => [
                        [
                            'name' => 'Frecuencia',
                            'value' => 30,
                            'value_type' => 'number',
                        ],
                    ],
                ],
            ],
        ]);

    $firstResponse->assertOk()
        ->assertJsonCount(1, 'configurations');

    $originalId = $firstResponse->json(
        'configurations.0.id'
    );

    $this->putJson($url, [
        'configurations' => [
            [
                'name' => 'Hatch reemplazado',
                'parameters' => [],
            ],
        ],
    ])
        ->assertOk()
        ->assertJsonCount(1, 'configurations')
        ->assertJsonPath(
            'configurations.0.name',
            'Hatch reemplazado'
        )
        ->assertJsonCount(
            0,
            'configurations.0.parameters'
        );

    $this->assertDatabaseMissing('hatch_configurations', [
        'id' => $originalId,
    ]);

    $this->assertDatabaseMissing('hatch_parameters', [
        'hatch_configuration_id' => $originalId,
    ]);

    // Un arreglo vacío elimina todas las configuraciones.
    $this->putJson($url, [
        'configurations' => [],
    ])
        ->assertOk()
        ->assertJsonCount(0, 'configurations');

    expect($revision->hatchConfigurations()->count())
        ->toBe(0);
});

test('invalid nested Hatch parameters preserve existing data', function () {
    [$owner, $experience, $revision] =
        createScrum211HatchHttpFixture();

    $url = scrum211HatchUrl(
        $experience,
        $revision->id
    );

    $this->actingAs($owner)
        ->putJson($url, [
            'configurations' => [
                [
                    'name' => 'Hatch válido',
                    'parameters' => [
                        [
                            'name' => 'Espaciado',
                            'value' => 0.05,
                            'value_type' => 'number',
                        ],
                    ],
                ],
            ],
        ])
        ->assertOk();

    $hatchConfigurationsBefore = DB::table('hatch_configurations')->orderBy('id')->get()->all();
    $hatchParametersBefore = DB::table('hatch_parameters')->orderBy('id')->get()->all();

    $this->putJson($url, [
        'configurations' => [
            [
                'name' => 42,
                'parameters' => [
                    [
                        'name' => 'Espaciado',
                        'value' => 'valor incorrecto',
                        'observation' => 'No admitida',
                        'value_type' => 'number',
                    ],
                ],
            ],
            [
                'name' => 'Otro Hatch',
                'parameters' => [['name' => 'Aire', 'value' => 'false', 'value_type' => 'boolean']],
            ],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(
            [
                'configurations.0.name',
                'configurations.0.parameters.0.value',
                'configurations.0.parameters.0.observation',
                'configurations.1.parameters.0.value',
            ]
        );

    $this->assertDatabaseHas('hatch_configurations', [
        'experience_revision_id' => $revision->id,
        'name' => 'Hatch válido',
    ]);

    expect($revision->hatchConfigurations()->count())
        ->toBe(1);

    expect(DB::table('hatch_configurations')->orderBy('id')->get()->all())->toEqual($hatchConfigurationsBefore);

    expect(DB::table('hatch_parameters')->orderBy('id')->get()->all())->toEqual($hatchParametersBefore);
});

test('Hatch rejects observations inside individual parameters', function () {
    [$owner, $experience, $revision] =
        createScrum211HatchHttpFixture();

    $this->actingAs($owner)
        ->putJson(
            scrum211HatchUrl($experience, $revision->id),
            [
                'configurations' => [
                    [
                        'name' => 'Hatch inválido',
                        'parameters' => [
                            [
                                'name' => 'Espaciado',
                                'value' => 0.05,
                                'value_type' => 'number',
                                'observation' => 'No permitido',
                            ],
                        ],
                    ],
                ],
            ]
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors(
            'configurations.0.parameters.0.observation'
        );

    expect($revision->hatchConfigurations()->count())
        ->toBe(0);
});

test('another user and mismatched revision cannot update Hatch', function () {
    [$owner, $experience, $revision] =
        createScrum211HatchHttpFixture();

    $other = User::factory()->create();
    $other->assignRole('usuario');

    $payload = ['configurations' => []];

    $this->actingAs($other)
        ->putJson(
            scrum211HatchUrl($experience, $revision->id),
            $payload
        )
        ->assertNotFound();

    $secondExperience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $this->actingAs($owner)
        ->putJson(
            scrum211HatchUrl(
                $secondExperience,
                $revision->id
            ),
            $payload
        )
        ->assertNotFound();
});

test('historical and submitted revisions cannot update Hatch', function () {
    [$owner, $experience, $original] =
        createScrum211HatchHttpFixture();

    $current = $original->replicate();
    $current->version_number = 2;
    $current->save();

    $url = scrum211HatchUrl(
        $experience,
        $original->id
    );

    $this->actingAs($owner)
        ->putJson($url, ['configurations' => []])
        ->assertForbidden();

    $current->update([
        'submitted_at' => now(),
    ]);

    $this->putJson(
        scrum211HatchUrl($experience, $current->id),
        ['configurations' => []]
    )
        ->assertForbidden();

    expect($original->hatchConfigurations()->count())
        ->toBe(0)
        ->and($current->hatchConfigurations()->count())
        ->toBe(0);
});

test('Hatch endpoint requires authentication and verification', function () {
    [$owner, $experience, $revision] =
        createScrum211HatchHttpFixture();

    $url = scrum211HatchUrl(
        $experience,
        $revision->id
    );

    $this->putJson($url, [
        'configurations' => [],
    ])->assertUnauthorized();

    $owner->forceFill([
        'email_verified_at' => null,
    ])->save();

    $this->actingAs($owner)
        ->putJson($url, [
            'configurations' => [],
        ])->assertForbidden();
});

test('Hatch endpoint validates the list and prevents field injection', function () {
    [$owner, $experience, $revision] =
        createScrum211HatchHttpFixture();

    $url = scrum211HatchUrl(
        $experience,
        $revision->id
    );

    $this->actingAs($owner)
        ->putJson($url, [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('configurations');

    $this->putJson($url, [
        'configurations' => 'valor incorrecto',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('configurations');

    $this->putJson($url, [
        'configurations' => [
            [
                'name' => 'Hatch manipulado',
                'experience_revision_id' => 999999,
            ],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(
            'configurations.0'
        );

    expect($revision->hatchConfigurations()->count())
        ->toBe(0);
});
