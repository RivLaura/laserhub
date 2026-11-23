<?php

use App\Models\Experience;
use App\Models\LaserTechnology;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('experience_photos');
});

test('flujo HTTP completo: creación, rechazo, corrección, reenvío y aprobación conserva el historial', function () {
    $author = User::factory()->create();
    $author->assignRole('usuario');

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $material = Material::create([
        'name' => 'MDF integración Sprint 2',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado integración Sprint 2',
        'active' => true,
    ]);

    $technology = LaserTechnology::create([
        'name' => 'CO2 integración Sprint 2',
        'active' => true,
    ]);

    // 1. Crear una experiencia desde la ruta HTTP de su autor.
    $creation = $this->actingAs($author)->postJson(
        route('experiences.own.store'),
        [
            'material_id' => $material->id,
            'work_type_id' => $workType->id,
            'laser_technology_id' => $technology->id,
            'title' => 'Grabado inicial en MDF',
            'description' => 'Documentación original del trabajo.',
            'result' => 'Resultado original del grabado.',
        ]
    );

    $creation->assertCreated()
        ->assertJsonPath('experience.status', Experience::STATUS_PENDING)
        ->assertJsonPath('revision.version_number', 1);

    $experienceId = $creation->json('experience.id');
    $originalId = $creation->json('revision.id');

    $routeParams = [
        'experience' => $experienceId,
        'revision' => $originalId,
    ];

    // 2. Completar datos técnicos, parámetros y configuración Hatch.
    $this->putJson(
        route('experiences.own.revisions.technical.update', $routeParams),
        [
            'material_id' => $material->id,
            'work_type_id' => $workType->id,
            'laser_technology_id' => $technology->id,
            'material_color' => 'Natural',
            'material_thickness' => 3,
            'material_thickness_unit' => 'mm',
        ]
    )->assertOk();

    $this->putJson(
        route('experiences.own.revisions.parameters.update', $routeParams),
        [
            'parameters' => [[
                'name' => 'Potencia',
                'value' => 80,
                'value_type' => 'number',
                'unit' => '%',
            ]],
        ]
    )->assertOk();

    $this->putJson(
        route('experiences.own.revisions.hatch.update', $routeParams),
        [
            'configurations' => [[
                'name' => 'Hatch inicial',
                'parameters' => [[
                    'name' => 'Espaciado',
                    'value' => 0.08,
                    'value_type' => 'number',
                    'unit' => 'mm',
                ]],
            ]],
        ]
    )->assertOk();

    $this->withHeaders(['Accept' => 'application/json'])
        ->post(
            route('experiences.own.revisions.photos.store', $routeParams),
            [
                'photo' => UploadedFile::fake()->image('original.jpg'),
                'alt_text' => 'Foto del grabado original',
            ]
        )->assertCreated();

    // 3. Enviar la revisión original a moderación.
    $this->postJson(
        route('experiences.own.revisions.submissions.store', $routeParams)
    )->assertOk()
        ->assertJsonPath('experience.status', Experience::STATUS_PENDING);

    // 4. El moderador rechaza la revisión y registra el motivo.
    $this->actingAs($moderator)->postJson(
        route('moderation.revisions.reject', $routeParams),
        [
            'reason' => 'Corregir la potencia documentada.',
            'observation' => 'Revisar la configuración técnica.',
        ]
    )->assertOk()
        ->assertJsonPath('experience.status', Experience::STATUS_REJECTED)
        ->assertJsonPath('moderation.decision', Experience::STATUS_REJECTED);

    $this->assertDatabaseHas('moderations', [
        'experience_revision_id' => $originalId,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Corregir la potencia documentada.',
    ]);

    // 5. El autor crea una revisión editable sin modificar la rechazada.
    $correction = $this->actingAs($author)->postJson(
        route('experiences.own.revisions.corrections.store', $routeParams)
    );

    $correction->assertCreated()
        ->assertJsonPath('experience.status', Experience::STATUS_REJECTED)
        ->assertJsonPath('revision.version_number', 2)
        ->assertJsonPath('revision.submitted_at', null);

    $correctedId = $correction->json('revision.id');
    expect($correctedId)->not->toBe($originalId);

    $correctedParams = [
        'experience' => $experienceId,
        'revision' => $correctedId,
    ];

    // 6. Corregir datos descriptivos y parámetros de la nueva revisión.
    $this->patchJson(
        route('experiences.own.revisions.update', $correctedParams),
        ['description' => 'Documentación corregida tras la moderación.']
    )->assertOk();

    $this->putJson(
        route('experiences.own.revisions.parameters.update', $correctedParams),
        [
            'parameters' => [[
                'name' => 'Potencia',
                'value' => 60,
                'value_type' => 'number',
                'unit' => '%',
            ]],
        ]
    )->assertOk();

    // Las fotos NO se copian automáticamente a la revisión corregida.
    $this->withHeaders(['Accept' => 'application/json'])
        ->post(
            route('experiences.own.revisions.photos.store', $correctedParams),
            [
                'photo' => UploadedFile::fake()->image('corregida.jpg'),
                'alt_text' => 'Foto de la corrección',
            ]
        )->assertCreated();

    $this->postJson(
        route('experiences.own.revisions.submissions.store', $correctedParams)
    )->assertOk()
        ->assertJsonPath('experience.status', Experience::STATUS_PENDING);

    // 7. Moderar la revisión corregida.
    $this->actingAs($moderator)->postJson(
        route('moderation.revisions.approve', $correctedParams),
        ['observation' => 'Correcciones verificadas.']
    )->assertOk()
        ->assertJsonPath('experience.status', Experience::STATUS_APPROVED)
        ->assertJsonPath('moderation.decision', Experience::STATUS_APPROVED);

    // 8. Verificar integridad y trazabilidad de ambas revisiones.
    $this->assertDatabaseHas('experiences', [
        'id' => $experienceId,
        'user_id' => $author->id,
        'status' => Experience::STATUS_APPROVED,
    ]);

    $this->assertDatabaseHas('experience_revisions', [
        'id' => $originalId,
        'experience_id' => $experienceId,
        'version_number' => 1,
        'description' => 'Documentación original del trabajo.',
    ]);

    $this->assertDatabaseHas('experience_revisions', [
        'id' => $correctedId,
        'experience_id' => $experienceId,
        'version_number' => 2,
        'description' => 'Documentación corregida tras la moderación.',
    ]);

    $this->assertDatabaseHas('technical_parameters', [
        'experience_revision_id' => $originalId,
        'name' => 'Potencia',
        'value' => '80',
    ]);

    $this->assertDatabaseHas('technical_parameters', [
        'experience_revision_id' => $correctedId,
        'name' => 'Potencia',
        'value' => '60',
    ]);

    $this->assertDatabaseHas('moderations', [
        'experience_revision_id' => $originalId,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Corregir la potencia documentada.',
    ]);

    $this->assertDatabaseHas('moderations', [
        'experience_revision_id' => $correctedId,
        'decision' => Experience::STATUS_APPROVED,
    ]);

    $experience = Experience::findOrFail($experienceId);
    expect($experience->revisions()->count())->toBe(2)
        ->and($experience->revisions()->firstWhere('id', $originalId)->moderations()->count())->toBe(1)
        ->and($experience->revisions()->firstWhere('id', $correctedId)->moderations()->count())->toBe(1);
});


test('flujo HTTP: editar experiencia aprobada genera nueva version y conserva historial', function () {
    // 1. Preparar usuarios y catálogos.
    $author = User::factory()->create();
    $author->assignRole('usuario');

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $material = Material::create([
        'name' => 'MDF versionado Sprint 2',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado versionado Sprint 2',
        'active' => true,
    ]);

    $technology = LaserTechnology::create([
        'name' => 'CO2 versionado Sprint 2',
        'active' => true,
    ]);

    // 2. Crear la experiencia original desde HTTP.
    $creation = $this->actingAs($author)->postJson(
        route('experiences.own.store'),
        [
            'material_id' => $material->id,
            'work_type_id' => $workType->id,
            'laser_technology_id' => $technology->id,
            'title' => 'Grabado original en MDF',
            'description' => 'Primera version del trabajo.',
            'result' => 'Resultado original.',
        ]
    );

    $creation->assertCreated()
        ->assertJsonPath(
            'experience.status',
            Experience::STATUS_PENDING
        )
        ->assertJsonPath('revision.version_number', 1);

    $experienceId = $creation->json('experience.id');
    $originalId = $creation->json('revision.id');

    $originalParams = [
        'experience' => $experienceId,
        'revision' => $originalId,
    ];

    // 3. Registrar parametros tecnicos originales.
    $this->putJson(
        route(
            'experiences.own.revisions.parameters.update',
            $originalParams
        ),
        [
            'parameters' => [
                [
                    'name' => 'Potencia',
                    'value' => 80,
                    'value_type' => 'number',
                    'unit' => '%',
                ],
            ],
        ]
    )->assertOk();

    // 4. Incorporar una fotografia valida.
    $this->withHeaders(['Accept' => 'application/json'])
        ->post(
            route(
                'experiences.own.revisions.photos.store',
                $originalParams
            ),
            [
                'photo' => UploadedFile::fake()
                    ->image('version-original.jpg'),
                'alt_text' => 'Resultado de la primera version',
            ]
        )->assertCreated();

    // 5. Enviar la primera revision a moderacion.
    $this->postJson(
        route(
            'experiences.own.revisions.submissions.store',
            $originalParams
        )
    )->assertOk();

    // 6. Aprobar la primera revision.
    $this->actingAs($moderator)->postJson(
        route(
            'moderation.revisions.approve',
            $originalParams
        ),
        [
            'observation' => 'Primera version aprobada.',
        ]
    )->assertOk()
        ->assertJsonPath(
            'experience.status',
            Experience::STATUS_APPROVED
        )
        ->assertJsonPath(
            'moderation.decision',
            Experience::STATUS_APPROVED
        );

    // Comprobar que la primera version esta aprobada.
    $this->assertDatabaseHas('experiences', [
        'id' => $experienceId,
        'status' => Experience::STATUS_APPROVED,
    ]);

    $this->assertDatabaseHas('moderations', [
        'experience_revision_id' => $originalId,
        'decision' => Experience::STATUS_APPROVED,
    ]);

    // 7. El autor modifica una experiencia aprobada.
    // Esta operacion debe crear una nueva revision.
    $newVersion = $this->actingAs($author)->postJson(
        route(
            'experiences.own.revisions.versions.store',
            $originalParams
        ),
        [
            'title' => 'Grabado mejorado en MDF',
            'description' => 'Segunda version con mejoras tecnicas.',
            'result' => 'Resultado mejorado.',
        ]
    );

    $newVersion->assertCreated()
        ->assertJsonPath('created', true)
        ->assertJsonPath(
            'experience.status',
            Experience::STATUS_PENDING
        )
        ->assertJsonPath('revision.version_number', 2)
        ->assertJsonPath('revision.submitted_at', null);

    $newRevisionId = $newVersion->json('revision.id');

    expect($newRevisionId)->not->toBe($originalId);

    $newParams = [
        'experience' => $experienceId,
        'revision' => $newRevisionId,
    ];

    // 8. Comprobar que la revision original permanece intacta.
    $this->assertDatabaseHas('experience_revisions', [
        'id' => $originalId,
        'experience_id' => $experienceId,
        'version_number' => 1,
        'title' => 'Grabado original en MDF',
        'description' => 'Primera version del trabajo.',
        'result' => 'Resultado original.',
    ]);

    $this->assertDatabaseHas('experience_revisions', [
        'id' => $newRevisionId,
        'experience_id' => $experienceId,
        'version_number' => 2,
        'title' => 'Grabado mejorado en MDF',
        'description' => 'Segunda version con mejoras tecnicas.',
        'result' => 'Resultado mejorado.',
        'submitted_at' => null,
    ]);

    // La aprobacion de la primera version se conserva.
    $this->assertDatabaseHas('moderations', [
        'experience_revision_id' => $originalId,
        'decision' => Experience::STATUS_APPROVED,
    ]);

    // 9. Impedir cambios sobre la revision historica.
    $this->patchJson(
        route(
            'experiences.own.revisions.update',
            $originalParams
        ),
        [
            'title' => 'Modificacion indebida',
        ]
    )->assertForbidden();

    // 10. Completar los parametros de la nueva revision.
    $this->putJson(
        route(
            'experiences.own.revisions.parameters.update',
            $newParams
        ),
        [
            'parameters' => [
                [
                    'name' => 'Potencia',
                    'value' => 60,
                    'value_type' => 'number',
                    'unit' => '%',
                ],
            ],
        ]
    )->assertOk();

    // Incorporar una fotografia a la revision nueva.
    $this->withHeaders(['Accept' => 'application/json'])
        ->post(
            route(
                'experiences.own.revisions.photos.store',
                $newParams
            ),
            [
                'photo' => UploadedFile::fake()
                    ->image('version-mejorada.jpg'),
                'alt_text' => 'Resultado de la segunda version',
            ]
        )->assertCreated();

    // 11. Enviar la nueva revision.
    $this->postJson(
        route(
            'experiences.own.revisions.submissions.store',
            $newParams
        )
    )->assertOk()
        ->assertJsonPath(
            'experience.status',
            Experience::STATUS_PENDING
        )
        ->assertJsonPath('revision.version_number', 2);

    // 12. Aprobar la segunda revision.
    $this->actingAs($moderator)->postJson(
        route(
            'moderation.revisions.approve',
            $newParams
        ),
        [
            'observation' => 'Segunda version aprobada.',
        ]
    )->assertOk()
        ->assertJsonPath(
            'experience.status',
            Experience::STATUS_APPROVED
        )
        ->assertJsonPath(
            'moderation.decision',
            Experience::STATUS_APPROVED
        );

    // 13. Verificar el estado definitivo de la experiencia.
    $this->assertDatabaseHas('experiences', [
        'id' => $experienceId,
        'user_id' => $author->id,
        'status' => Experience::STATUS_APPROVED,
    ]);

    // Verificar que las dos versiones siguen almacenadas.
    $experience = Experience::findOrFail($experienceId);

    expect($experience->revisions()->count())->toBe(2);

    // Verificar parametros originales.
    $this->assertDatabaseHas('technical_parameters', [
        'experience_revision_id' => $originalId,
        'name' => 'Potencia',
        'value' => '80',
    ]);

    // Verificar parametros de la nueva version.
    $this->assertDatabaseHas('technical_parameters', [
        'experience_revision_id' => $newRevisionId,
        'name' => 'Potencia',
        'value' => '60',
    ]);

    // Las dos aprobaciones deben conservarse.
    $this->assertDatabaseHas('moderations', [
        'experience_revision_id' => $originalId,
        'decision' => Experience::STATUS_APPROVED,
        'observation' => 'Primera version aprobada.',
    ]);

    $this->assertDatabaseHas('moderations', [
        'experience_revision_id' => $newRevisionId,
        'decision' => Experience::STATUS_APPROVED,
        'observation' => 'Segunda version aprobada.',
    ]);

    // Solo debe existir una moderacion por revision.
    expect(
        $experience->revisions()
            ->findOrFail($originalId)
            ->moderations()
            ->count()
    )->toBe(1);

    expect(
        $experience->revisions()
            ->findOrFail($newRevisionId)
            ->moderations()
            ->count()
    )->toBe(1);

    // 14. Consultar el detalle desde HTTP.
    $this->actingAs($author)
        ->getJson(
            route('experiences.own.show', $experienceId)
        )
        ->assertOk()
        ->assertJsonPath('revision.id', $newRevisionId)
        ->assertJsonCount(2, 'revision_history');
});
