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

function createScrum211ParametersHttpFixture(): array
{
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $material = Material::firstOrCreate(
        ['name' => 'MDF parámetros HTTP'],
        ['active' => true]
    );

    $workType = WorkType::firstOrCreate(
        ['name' => 'Grabado parámetros HTTP'],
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
        'title' => 'Experiencia con parámetros',
        'description' => 'Descripción original',
        'result' => 'Resultado original',
    ]);

    return [$owner, $experience, $revision];
}

function scrum211ParametersUrl(
    Experience $experience,
    int $revisionId
): string {
    return route('experiences.own.revisions.parameters.update', [
        'experience' => $experience->id,
        'revision' => $revisionId,
    ]);
}

test('owner stores ordered dynamic parameters through HTTP', function () {
    [$owner, $experience, $revision] =
        createScrum211ParametersHttpFixture();

    $this->actingAs($owner)
        ->putJson(
            scrum211ParametersUrl($experience, $revision->id),
            [
                'parameters' => [
                    [
                        'name' => 'Potencia',
                        'value' => 75,
                        'value_type' => 'number',
                        'unit' => '%',
                        'display_order' => 2,
                    ],
                    [
                        'name' => 'Velocidad',
                        'value' => 300,
                        'value_type' => 'number',
                        'unit' => 'mm/s',
                        'display_order' => 1,
                    ],
                    [
                        'name' => 'Aire asistido',
                        'value' => true,
                        'value_type' => 'boolean',
                        'display_order' => 3,
                    ],
                ],
            ]
        )
        ->assertOk()
        ->assertJsonPath('experience_id', $experience->id)
        ->assertJsonPath('revision_id', $revision->id)
        ->assertJsonCount(3, 'parameters')
        ->assertJsonStructure([
            'experience_id',
            'revision_id',
            'parameters' => [
                '*' => ['id', 'name', 'value', 'unit', 'value_type', 'observation', 'display_order'],
            ],
        ])
        ->assertJsonPath('parameters.0.name', 'Velocidad')
        ->assertJsonPath('parameters.0.value', '300')
        ->assertJsonPath('parameters.1.name', 'Potencia')
        ->assertJsonPath('parameters.1.value', '75')
        ->assertJsonPath('parameters.2.name', 'Aire asistido')
        ->assertJsonPath('parameters.2.value', '1');

    $this->assertDatabaseHas('technical_parameters', [
        'experience_revision_id' => $revision->id,
        'name' => 'Potencia',
        'value' => '75',
    ]);

    expect($revision->technicalParameters()->count())
        ->toBe(3);
});

test('owner can replace and clear parameters of an editable revision', function () {
    [$owner, $experience, $revision] =
        createScrum211ParametersHttpFixture();

    $url = scrum211ParametersUrl(
        $experience,
        $revision->id
    );

    $this->actingAs($owner)
        ->putJson($url, [
            'parameters' => [
                [
                    'name' => 'Potencia',
                    'value' => 50,
                    'value_type' => 'number',
                ],
            ],
        ])
        ->assertOk()
        ->assertJsonCount(1, 'parameters');

    $this->putJson($url, [
        'parameters' => [
            [
                'name' => 'Velocidad',
                'value' => 250,
                'value_type' => 'number',
            ],
        ],
    ])
        ->assertOk()
        ->assertJsonCount(1, 'parameters')
        ->assertJsonPath('parameters.0.name', 'Velocidad');

    $this->assertDatabaseMissing('technical_parameters', [
        'experience_revision_id' => $revision->id,
        'name' => 'Potencia',
    ]);

    // Un arreglo vacío elimina el conjunto de parámetros.
    $this->putJson($url, [
        'parameters' => [],
    ])
        ->assertOk()
        ->assertJsonCount(0, 'parameters');

    expect($revision->technicalParameters()->count())
        ->toBe(0);
});

test('invalid parameters do not replace previously stored data', function () {
    [$owner, $experience, $revision] =
        createScrum211ParametersHttpFixture();

    $url = scrum211ParametersUrl(
        $experience,
        $revision->id
    );

    $this->actingAs($owner)
        ->putJson($url, [
            'parameters' => [
                [
                    'name' => 'Potencia',
                    'value' => 60,
                    'value_type' => 'number',
                ],
            ],
        ])
        ->assertOk();

    $technicalParametersBefore = DB::table('technical_parameters')->orderBy('id')->get()->all();

    $this->putJson($url, [
        'parameters' => [
            [
                'value' => 'valor incorrecto',
                'value_type' => 'number',
            ],
            ['name' => 'Aire', 'value' => 'false', 'value_type' => 'boolean'],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(
            ['parameters.0.name', 'parameters.0.value', 'parameters.1.value']
        );

    $this->assertDatabaseHas('technical_parameters', [
        'experience_revision_id' => $revision->id,
        'name' => 'Potencia',
        'value' => '60',
    ]);

    expect($revision->technicalParameters()->count())
        ->toBe(1);

    expect(DB::table('technical_parameters')->orderBy('id')->get()->all())->toEqual($technicalParametersBefore);
});

test('another user and mismatched revision cannot modify parameters', function () {
    [$owner, $experience, $revision] =
        createScrum211ParametersHttpFixture();

    $other = User::factory()->create();
    $other->assignRole('usuario');

    $payload = [
        'parameters' => [
            [
                'name' => 'Potencia',
                'value' => 90,
                'value_type' => 'number',
            ],
        ],
    ];

    $this->actingAs($other)
        ->putJson(
            scrum211ParametersUrl($experience, $revision->id),
            $payload
        )
        ->assertNotFound();

    $secondExperience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $this->actingAs($owner)
        ->putJson(
            scrum211ParametersUrl(
                $secondExperience,
                $revision->id
            ),
            $payload
        )
        ->assertNotFound();

    expect($revision->technicalParameters()->count())
        ->toBe(0);
});

test('historical and submitted revisions cannot change parameters', function () {
    [$owner, $experience, $original] =
        createScrum211ParametersHttpFixture();

    $current = $original->replicate();
    $current->version_number = 2;
    $current->save();

    $payload = ['parameters' => []];

    $this->actingAs($owner)
        ->putJson(
            scrum211ParametersUrl(
                $experience,
                $original->id
            ),
            $payload
        )
        ->assertForbidden();

    $current->update([
        'submitted_at' => now(),
    ]);

    $this->putJson(
        scrum211ParametersUrl(
            $experience,
            $current->id
        ),
        $payload
    )
        ->assertForbidden();

    expect($original->technicalParameters()->count())
        ->toBe(0)
        ->and($current->technicalParameters()->count())
        ->toBe(0);
});

test('parameters endpoint rejects guests and unverified users', function () {
    [$owner, $experience, $revision] =
        createScrum211ParametersHttpFixture();

    $url = scrum211ParametersUrl(
        $experience,
        $revision->id
    );

    $this->putJson($url, ['parameters' => []])
        ->assertUnauthorized();

    $owner->forceFill([
        'email_verified_at' => null,
    ])->save();

    $this->actingAs($owner)
        ->putJson($url, ['parameters' => []])
        ->assertForbidden();
});

test('parameters endpoint requires a valid list', function () {
    [$owner, $experience, $revision] =
        createScrum211ParametersHttpFixture();

    $url = scrum211ParametersUrl(
        $experience,
        $revision->id
    );

    $this->actingAs($owner)
        ->putJson($url, [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('parameters');

    $this->putJson($url, [
        'parameters' => 'no es una lista',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('parameters');

    expect($revision->technicalParameters()->count())
        ->toBe(0);
});

test('parameters endpoint protects identity and rejects unexpected parameter fields', function () {
    [$owner, $experience, $revision] =
        createScrum211ParametersHttpFixture();

    $url = scrum211ParametersUrl(
        $experience,
        $revision->id
    );

    $this->actingAs($owner)
        ->putJson($url, [
            'parameters' => [
                [
                    'name' => 'Potencia',
                    'value' => 60,
                    'value_type' => 'number',
                    'experience_revision_id' => 999999,
                ],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('parameters.0');

    $this->putJson($url, [
        'parameters' => [
            [
                'name' => 'Potencia',
                'value' => 60,
                'value_type' => 'number',
            ],
        ],
        'status' => Experience::STATUS_APPROVED,
        'user_id' => 999999,
    ])
        ->assertOk();

    expect($experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING)
        ->and($experience->fresh()->user_id)
        ->toBe($owner->id)
        ->and($revision->technicalParameters()->count())
        ->toBe(1);
});

test('parameters endpoint resolves resources and authorizes before validating the payload', function (
    string $scenario,
    int $status
) {
    [$owner, $experience, $revision] = createScrum211ParametersHttpFixture();

    $experienceId = $experience->id;
    $revisionId = $revision->id;

    match ($scenario) {
        'missing experience' => $experienceId++,
        'other author' => $owner = User::factory()->create()->assignRole('usuario'),
        'missing revision' => $revisionId++,
        'other experience' => $experienceId = $owner->experiences()
            ->create(['status' => Experience::STATUS_PENDING])->id,
        'historical' => $revision->replicate()->fill(['version_number' => 2])->save(),
        'submitted' => $revision->update(['submitted_at' => now()]),
    };

    $this->actingAs($owner)
        ->putJson(route('experiences.own.revisions.parameters.update', [
            'experience' => $experienceId,
            'revision' => $revisionId,
        ]), ['parameters' => 'no es una lista'])
        ->assertStatus($status);

    $this->assertDatabaseCount('technical_parameters', 0);
})->with([
    'missing experience' => ['missing experience', 404],
    'other author' => ['other author', 404],
    'missing revision' => ['missing revision', 404],
    'other experience' => ['other experience', 404],
    'historical' => ['historical', 403],
    'submitted' => ['submitted', 403],
]);
