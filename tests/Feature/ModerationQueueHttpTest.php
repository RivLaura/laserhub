
<?php

use App\Actions\Moderations\GetModerationRevisionDetail;
use App\Models\Category;
use App\Models\Experience;
use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\Software;
use App\Models\User;
use App\Models\WorkType;
use Carbon\CarbonInterface;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    Storage::fake('experience_photos');
});

function createScrum212QueueRevision(
    string $title,
    string $status = Experience::STATUS_PENDING,
    bool $submitted = true,
    int $version = 1,
): array {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $material = Material::firstOrCreate(
        ['name' => 'MDF moderación HTTP'],
        ['active' => true]
    );

    $workType = WorkType::firstOrCreate(
        ['name' => 'Grabado moderación HTTP'],
        ['active' => true]
    );

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => $status,
    ]);

    $revision = $experience->revisions()->create([
        'version_number' => $version,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => $title,
        'description' => 'Descripción completa',
        'result' => 'Resultado satisfactorio',
        'submitted_at' => $submitted ? now() : null,
    ]);

    $file = UploadedFile::fake()->image('resultado.jpg');

    $path = Storage::disk('experience_photos')->putFileAs(
        "experiences/{$experience->id}/revisions/{$revision->id}",
        $file,
        'resultado.jpg'
    );

    $revision->photos()->create([
        'path' => $path,
        'file_name' => 'resultado.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => $file->getSize(),
        'alt_text' => 'Resultado del trabajo',
        'display_order' => 1,
    ]);

    return [$owner, $experience, $revision];
}

test('administrator can view the moderation queue through HTTP', function () {
    [$owner, $experience, $revision] =
        createScrum212QueueRevision('Experiencia pendiente');

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $this->actingAs($administrator)
        ->getJson(route('moderation.revisions.index'))
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.experience_id', $experience->id)
        ->assertJsonPath('data.0.revision_id', $revision->id)
        ->assertJsonPath('data.0.title', 'Experiencia pendiente')
        ->assertJsonPath('data.0.author.id', $owner->id)
        ->assertJsonPath('data.0.material', 'MDF moderación HTTP')
        ->assertJsonPath('data.0.work_type', 'Grabado moderación HTTP')
        ->assertJsonPath('data.0.photo_count', 1)
        ->assertJsonMissingPath('data.0.path')
        ->assertJsonMissingPath('data.0.photos');
});

test('a submitted revision and its history remain accessible after category deactivation', function () {
    [$owner, $experience, $current] = createScrum212QueueRevision('Revisión enviada', version: 2);
    $administrator = User::factory()->create()->assignRole('administrador');
    $historical = $experience->revisions()->create([
        ...$current->only(['material_id', 'work_type_id', 'description', 'result']),
        'title' => 'Revisión histórica',
        'version_number' => 1,
        'submitted_at' => now()->subDays(2),
    ])->refresh();
    $rejection = $historical->moderations()->create([
        'moderator_id' => $administrator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Se requieren correcciones.',
        'reviewed_at' => now()->subDay(),
    ])->refresh();

    $experience->refresh();
    $current->refresh();
    $photo = $current->photos()->sole();
    $material = $current->material()->firstOrFail();
    $workType = $current->workType()->firstOrFail();
    $materialCategory = Category::create(['name' => 'Maderas', 'type' => 'material', 'active' => true]);
    $workCategory = Category::create(['name' => 'Técnicas', 'type' => 'work_type', 'active' => true]);
    $materialCategory->materials()->attach($material);
    $workCategory->workTypes()->attach($workType);

    $this->actingAs($administrator);
    foreach ([$materialCategory, $workCategory] as $category) {
        $this->patchJson(route('admin.categories.status.update', $category), ['active' => false])
            ->assertOk()
            ->assertJsonPath('category.active', false);
        $this->assertDatabaseHas('categories', ['id' => $category->id, 'active' => false]);
    }

    $this->getJson(route('moderation.revisions.index'))
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.experience_id', $experience->id)
        ->assertJsonPath('data.0.revision_id', $current->id);

    $this->getJson(route('moderation.revisions.show', ['experience' => $experience, 'revision' => $current]))
        ->assertOk()
        ->assertJsonPath('experience.status', Experience::STATUS_PENDING)
        ->assertJsonPath('revision.id', $current->id)
        ->assertJsonPath('revision.version_number', 2)
        ->assertJsonPath('revision.material.id', $material->id)
        ->assertJsonPath('revision.work_type.id', $workType->id)
        ->assertJsonPath('revision.photos.0.id', $photo->id);

    $this->actingAs($owner)
        ->getJson(route('experiences.own.show', ['experience' => $experience, 'revision_id' => $historical->id]))
        ->assertOk()
        ->assertJsonPath('experience.id', $experience->id)
        ->assertJsonPath('experience.status', Experience::STATUS_PENDING)
        ->assertJsonPath('revision.id', $historical->id)
        ->assertJsonPath('revision.version_number', 1)
        ->assertJsonPath('revision.material.id', $material->id)
        ->assertJsonPath('revision.work_type.id', $workType->id);

    $this->assertDatabaseHas('category_material', ['category_id' => $materialCategory->id, 'material_id' => $material->id]);
    $this->assertDatabaseHas('category_work_type', ['category_id' => $workCategory->id, 'work_type_id' => $workType->id]);
    $this->assertDatabaseCount('category_material', 1);
    $this->assertDatabaseCount('category_work_type', 1);
    $this->assertDatabaseCount('experience_revisions', 2);
    $this->assertDatabaseCount('moderations', 1);
    foreach ([$experience, $current, $historical, $rejection, $photo, $material, $workType] as $record) {
        expect($record->fresh()->getAttributes())->toBe($record->getAttributes());
    }
});

test('moderation queue excludes revisions that are not pending review', function () {
    [, $pendingExperience] =
        createScrum212QueueRevision('Pendiente válida');

    createScrum212QueueRevision('Borrador', submitted: false);

    createScrum212QueueRevision(
        'Experiencia aprobada',
        Experience::STATUS_APPROVED
    );

    createScrum212QueueRevision(
        'Experiencia rechazada',
        Experience::STATUS_REJECTED
    );

    [, $deletedExperience] =
        createScrum212QueueRevision('Experiencia eliminada');

    $deletedExperience->delete();

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $this->actingAs($administrator)
        ->getJson(route('moderation.revisions.index'))
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath(
            'data.0.experience_id',
            $pendingExperience->id
        );
});

test('moderation queue supports pagination through HTTP', function () {
    [, , $firstRevision] =
        createScrum212QueueRevision('Primera pendiente');

    [, , $secondRevision] =
        createScrum212QueueRevision('Segunda pendiente');

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $url = route('moderation.revisions.index');

    $this->actingAs($administrator)
        ->getJson($url.'?per_page=1')
        ->assertOk()
        ->assertJsonPath('total', 2)
        ->assertJsonPath('per_page', 1)
        ->assertJsonPath('data.0.revision_id', $firstRevision->id);

    $this->getJson($url.'?per_page=1&page=2')
        ->assertOk()
        ->assertJsonPath('data.0.revision_id', $secondRevision->id);
});

test('guests and unauthorized users cannot view the moderation queue', function () {
    $url = route('moderation.revisions.index');

    $this->getJson($url)->assertUnauthorized();

    $regularUser = User::factory()->create();
    $regularUser->assignRole('usuario');

    $this->actingAs($regularUser)
        ->getJson($url)
        ->assertForbidden();

    $unverifiedAdministrator = User::factory()
        ->unverified()
        ->create();

    $unverifiedAdministrator->assignRole('administrador');

    $this->actingAs($unverifiedAdministrator)
        ->getJson($url)
        ->assertForbidden();
});

test('moderation queue rejects invalid pagination parameters', function () {
    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $url = route('moderation.revisions.index');

    $this->actingAs($administrator)
        ->getJson($url.'?per_page=0')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('per_page');

    $this->getJson($url.'?per_page=101')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('per_page');

    $this->getJson($url.'?per_page=invalid')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('per_page');
});

test('administrator can view complete moderation revision detail', function () {
    [$owner, $experience, $revision] =
        createScrum212QueueRevision('Grabado láser en MDF');

    $directTechnology = LaserTechnology::create(['name' => 'Diodo']);
    $machineTechnology = LaserTechnology::create(['name' => 'CO2']);
    $machine = Machine::create([
        'name' => 'Equipo de prueba',
        'brand' => null,
        'nominal_power' => '40 W',
        'laser_technology_id' => $machineTechnology->id,
    ]);
    $software = Software::create(['name' => 'Editor', 'version' => '1.0']);
    $revision->update([
        'observations' => 'Observación técnica',
        'material_thickness' => '3.5',
        'material_thickness_unit' => 'mm',
        'laser_technology_id' => $directTechnology->id,
        'machine_id' => $machine->id,
        'software_id' => $software->id,
        'submitted_at' => '2026-11-23 12:00:00',
    ]);

    $technical = [];
    $configurations = [];
    $photos = [];
    $photo = $revision->photos()->sole();
    $photo->update(['file_size' => 12500, 'display_order' => 2]);

    foreach ([2, 1, 1] as $index => $order) {
        $parameter = [
            'name' => "Potencia {$index}",
            'value' => '60',
            'unit' => '%',
            'value_type' => 'number',
        ];
        $technicalData = $parameter + ['observation' => null, 'display_order' => $order];
        $technicalId = $revision->technicalParameters()->create($technicalData)->id;
        $technical[$index] = ['id' => $technicalId] + $technicalData;

        $hatchData = ['name' => "Hatch {$index}", 'observation' => null, 'display_order' => $order];
        $hatch = $revision->hatchConfigurations()->create($hatchData);
        $parameters = [];
        foreach ([2, 1, 1] as $hatchOrder) {
            $data = $parameter + ['display_order' => $hatchOrder];
            $parameters[] = ['id' => $hatch->hatchParameters()->create($data)->id] + $data;
        }
        $configurations[$index] = ['id' => $hatch->id] + $hatchData
            + ['parameters' => [$parameters[1], $parameters[2], $parameters[0]]];

        $photoData = [
            'file_name' => $index === 0 ? 'resultado.jpg' : "resultado-{$index}.jpg",
            'mime_type' => 'image/jpeg',
            'file_size' => 12500,
            'alt_text' => $index === 0 ? 'Resultado del trabajo' : null,
            'display_order' => $order,
        ];
        $photoId = $index === 0
            ? $photo->id
            : $revision->photos()->create($photoData + ['path' => "private/{$index}.jpg"])->id;
        $photos[$index] = ['id' => $photoId] + $photoData
            + ['url' => url("/experience-photos/{$photoId}")];
    }

    $expected = [
        'experience' => [
            'id' => $experience->id,
            'status' => 'pending',
            'author' => ['id' => $owner->id, 'name' => $owner->name],
        ],
        'revision' => [
            'id' => $revision->id,
            'version_number' => 1,
            'title' => 'Grabado láser en MDF',
            'description' => 'Descripción completa',
            'result' => 'Resultado satisfactorio',
            'observations' => 'Observación técnica',
            'design_characteristics' => null,
            'material_id' => $revision->material_id,
            'material_color' => null,
            'material_variant' => null,
            'material_thickness' => '3.500',
            'material_thickness_unit' => 'mm',
            'work_type_id' => $revision->work_type_id,
            'laser_technology_id' => $directTechnology->id,
            'machine_id' => $machine->id,
            'software_id' => $software->id,
            'submitted_at' => '2026-11-23T12:00:00.000000Z',
            'material' => ['id' => $revision->material_id, 'name' => 'MDF moderación HTTP'],
            'work_type' => ['id' => $revision->work_type_id, 'name' => 'Grabado moderación HTTP'],
            'laser_technology' => ['id' => $machineTechnology->id, 'name' => 'CO2'],
            'machine' => [
                'id' => $machine->id,
                'name' => 'Equipo de prueba',
                'brand' => null,
                'nominal_power' => '40 W',
                'laser_technology_id' => $machineTechnology->id,
            ],
            'software' => ['id' => $software->id, 'name' => 'Editor', 'version' => '1.0'],
            'technical_parameters' => [$technical[1], $technical[2], $technical[0]],
            'hatch_configurations' => [$configurations[1], $configurations[2], $configurations[0]],
            'photos' => [$photos[1], $photos[2], $photos[0]],
        ],
    ];

    $administrator = User::factory()->create()->assignRole('administrador');
    $detail = app(GetModerationRevisionDetail::class)->execute($administrator, $experience->id, $revision->id);

    expect($detail['revision']['submitted_at'])->toBeInstanceOf(CarbonInterface::class);
    expect(json_decode(json_encode($detail, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR))->toBe($expected);

    $response = $this->actingAs($administrator)
        ->getJson(route('moderation.revisions.show', [
            'experience' => $experience->id,
            'revision' => $revision->id,
        ]))
        ->assertOk();

    expect($response->json())->toBe($expected);
});

test('only verified administrators can view moderation detail', function () {
    [, $experience, $revision] =
        createScrum212QueueRevision('Experiencia protegida');

    $url = route('moderation.revisions.show', [
        'experience' => $experience->id,
        'revision' => $revision->id,
    ]);

    $this->getJson($url)->assertUnauthorized();

    $regularUser = User::factory()->create();
    $regularUser->assignRole('usuario');

    $this->actingAs($regularUser)
        ->getJson($url)
        ->assertForbidden();

    $unverifiedAdministrator = User::factory()
        ->unverified()
        ->create();

    $unverifiedAdministrator->assignRole('administrador');

    $this->actingAs($unverifiedAdministrator)
        ->getJson($url)
        ->assertForbidden();
});

test('moderation detail rejects revision from another experience', function () {
    [, $firstExperience] =
        createScrum212QueueRevision('Primera experiencia');

    [, , $secondRevision] =
        createScrum212QueueRevision('Segunda experiencia');

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $this->actingAs($administrator)
        ->getJson(route('moderation.revisions.show', [
            'experience' => $firstExperience->id,
            'revision' => $secondRevision->id,
        ]))
        ->assertNotFound();
});

test('draft and already decided experiences cannot be opened for moderation', function () {
    [, $draftExperience, $draftRevision] =
        createScrum212QueueRevision(
            'Borrador',
            submitted: false
        );

    [, $approvedExperience, $approvedRevision] =
        createScrum212QueueRevision(
            'Aprobada',
            Experience::STATUS_APPROVED
        );

    [, $rejectedExperience, $rejectedRevision] =
        createScrum212QueueRevision(
            'Rechazada',
            Experience::STATUS_REJECTED
        );

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $this->actingAs($administrator);

    foreach ([
        [$draftExperience, $draftRevision],
        [$approvedExperience, $approvedRevision],
        [$rejectedExperience, $rejectedRevision],
    ] as [$experience, $revision]) {
        $this->getJson(route('moderation.revisions.show', [
            'experience' => $experience->id,
            'revision' => $revision->id,
        ]))->assertNotFound();
    }
});

test('historical revisions cannot be opened as pending moderation', function () {
    [, $experience, $originalRevision] =
        createScrum212QueueRevision('Revisión original');

    $newRevision = $originalRevision->replicate();
    $newRevision->version_number = 2;
    $newRevision->submitted_at = null;
    $newRevision->save();

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $this->actingAs($administrator)
        ->getJson(route('moderation.revisions.show', [
            'experience' => $experience->id,
            'revision' => $originalRevision->id,
        ]))
        ->assertNotFound();
});

test('moderation detail excludes revisions with previous decisions', function () {
    [, $experience, $revision] =
        createScrum212QueueRevision('Experiencia moderada');

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $revision->moderations()->create([
        'moderator_id' => $administrator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Se requieren correcciones.',
        'reviewed_at' => now(),
    ]);

    $this->actingAs($administrator)
        ->getJson(route('moderation.revisions.show', [
            'experience' => $experience->id,
            'revision' => $revision->id,
        ]))
        ->assertNotFound();
});

test('soft deleted experiences cannot be opened for moderation', function () {
    [, $experience, $revision] =
        createScrum212QueueRevision('Experiencia eliminada');

    $experience->delete();

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $this->actingAs($administrator)
        ->getJson(route('moderation.revisions.show', [
            'experience' => $experience->id,
            'revision' => $revision->id,
        ]))
        ->assertNotFound();
});

test('moderation detail excludes incomplete revisions', function () {
    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $this->actingAs($administrator);

    foreach (['title', 'description', 'result'] as $field) {
        [, $experience, $revision] =
            createScrum212QueueRevision(
                'Experiencia incompleta'
            );

        $revision->update([
            $field => '   ',
        ]);

        $this->getJson(route('moderation.revisions.show', [
            'experience' => $experience->id,
            'revision' => $revision->id,
        ]))->assertNotFound();
    }

    $this->getJson(route('moderation.revisions.index'))
        ->assertOk()
        ->assertJsonPath('total', 0);
});

test('moderation detail excludes invalid photo metadata', function () {
    [, $experience, $revision] =
        createScrum212QueueRevision(
            'Fotografía con metadatos inválidos'
        );

    $revision->photos()->update([
        'mime_type' => 'application/pdf',
    ]);

    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $this->actingAs($administrator)
        ->getJson(route('moderation.revisions.show', [
            'experience' => $experience->id,
            'revision' => $revision->id,
        ]))
        ->assertNotFound();

    $this->getJson(route('moderation.revisions.index'))
        ->assertOk()
        ->assertJsonPath('total', 0);
});
