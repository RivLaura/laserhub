<?php

use App\Actions\Experiences\StorePhoto;
use App\Actions\Experiences\SubmitExperienceRevision;
use App\Actions\Experiences\UpdateExperienceRevision;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('owner can update their experience revision', function () {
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

    $owner->assignRole('usuario');
    $otherUser->assignRole('usuario');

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

function createRevisionForActionAuthorizationTest(
    User $owner
): ExperienceRevision {
    $material = Material::create([
        'name' => 'Material autorización',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Trabajo autorización',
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
        'title' => 'Versión original',
        'description' => 'Descripción original',
        'result' => 'Resultado original',
    ]);
}

test('historical revision cannot be modified through the action', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $historical = createRevisionForActionAuthorizationTest($owner);

    $current = $historical->replicate();
    $current->version_number = 2;
    $current->save();

    expect(
        fn () => app(UpdateExperienceRevision::class)->execute(
            $owner,
            $historical,
            ['title' => 'Cambio no permitido']
        )
    )->toThrow(AuthorizationException::class);

    expect($historical->fresh()->title)
        ->toBe('Versión original');
});

test('moderated revision cannot be modified through the action', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $revision = createRevisionForActionAuthorizationTest($owner);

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
        fn () => app(UpdateExperienceRevision::class)->execute(
            $owner,
            $revision,
            ['title' => 'Modificación indebida']
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->fresh()->title)
        ->toBe('Versión original');
});

test('owner without permission cannot modify revision', function () {
    $owner = User::factory()->create();

    $revision = createRevisionForActionAuthorizationTest($owner);

    expect(
        fn () => app(UpdateExperienceRevision::class)->execute(
            $owner,
            $revision,
            ['title' => 'Cambio sin permisos']
        )
    )->toThrow(AuthorizationException::class);

    expect($revision->fresh()->title)
        ->toBe('Versión original');
});

test('a stale revision cannot be edited after submission', function () {
    Storage::fake('experience_photos');
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $revision = createRevisionForActionAuthorizationTest($owner);
    $photo = app(StorePhoto::class)->execute($owner, $revision, UploadedFile::fake()->image('resultado.jpg'));
    $staleRevision = ExperienceRevision::query()->findOrFail($revision->id)->load('experience');

    app(SubmitExperienceRevision::class)->execute($owner, $revision);
    $submitted = $revision->fresh();

    expect($submitted->submitted_at)->not->toBeNull()
        ->and($submitted->experience->status)->toBe(Experience::STATUS_PENDING)
        ->and($submitted->moderations()->count())->toBe(0)
        ->and($staleRevision->submitted_at)->toBeNull()
        ->and($staleRevision->isDirty())->toBeFalse();

    $snapshot = fn () => [
        'revision' => $revision->fresh()->getAttributes(),
        'experience' => $revision->experience()->firstOrFail()->getAttributes(),
        'photos' => $revision->photos()->get()->map->getAttributes()->all(),
        'moderations' => $revision->moderations()->get()->map->getAttributes()->all(),
    ];
    $before = $snapshot();
    $exception = null;
    $this->travel(2)->seconds();

    try {
        app(UpdateExperienceRevision::class)->execute($owner, $staleRevision, ['title' => 'Edición después del envío']);
    } catch (AuthorizationException $denied) {
        $exception = $denied::class;
    }

    expect(['exception' => $exception, 'persisted' => $snapshot()])
        ->toBe(['exception' => AuthorizationException::class, 'persisted' => $before]);
    Storage::disk('experience_photos')->assertExists($photo->path);
});

test('dirty attributes outside the payload are not persisted', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $revision = createRevisionForActionAuthorizationTest($owner);
    $revision->description = 'Cambio fuera del payload';
    $revision->version_number = 2;
    $input = $revision->getAttributes();

    $updated = app(UpdateExperienceRevision::class)->execute($owner, $revision, ['title' => 'Título permitido']);
    $persisted = $revision->fresh();

    expect([
        'id' => $persisted->id,
        'title' => $persisted->title,
        'description' => $persisted->description,
        'version' => $persisted->version_number,
    ])->toBe([
        'id' => $revision->id,
        'title' => 'Título permitido',
        'description' => 'Descripción original',
        'version' => 1,
    ]);
    expect($updated->id)->toBe($revision->id)
        ->and($updated)->not->toBe($revision)
        ->and($revision->getAttributes())->toBe($input);
});

test('partial updates preserve recent persisted content and related records', function () {
    $disk = Storage::fake('experience_photos');
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $revision = createRevisionForActionAuthorizationTest($owner);
    $photo = app(StorePhoto::class)->execute($owner, $revision, UploadedFile::fake()->image('muestra.jpg'));
    $parameterData = ['name' => 'Velocidad', 'value' => '120', 'unit' => 'mm/s', 'value_type' => 'number'];
    $parameter = $revision->technicalParameters()->create($parameterData);
    $hatch = $revision->hatchConfigurations()->create(['name' => 'Relleno']);
    $hatchParameter = $hatch->hatchParameters()->create($parameterData);

    $revision->fresh()->update([
        'description' => 'Descripción guardada por otra instancia',
        'result' => 'Resultado guardado por otra instancia',
        'observations' => 'Observación reciente',
        'design_characteristics' => 'Diseño reciente',
        'material_color' => 'Azul',
    ]);

    $related = [$revision->experience, $photo, $parameter, $hatch, $hatchParameter];
    $snapshot = fn () => array_map(fn ($record) => $record->fresh()->getAttributes(), $related);
    $before = $snapshot();
    $expected = $revision->fresh()->getAttributes();

    $updated = app(UpdateExperienceRevision::class)->execute($owner, $revision, [
        'title' => 'Título parcial',
        'observations' => null,
    ]);

    $expected['title'] = 'Título parcial';
    $expected['observations'] = null;
    unset($expected['updated_at']);

    expect($updated->getAttributes())->toBe($revision->fresh()->getAttributes())
        ->and($updated->getAttributes())->toMatchArray($expected)
        ->and($snapshot())->toBe($before);
    $disk->assertExists($photo->path);
});

test('an empty payload preserves the revision and still requires authorization', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $otherUser = User::factory()->create();
    $otherUser->assignRole('usuario');
    $revision = createRevisionForActionAuthorizationTest($owner);
    $before = $revision->fresh()->getAttributes();
    $action = app(UpdateExperienceRevision::class);
    $this->travel(2)->seconds();

    $updated = $action->execute($owner, $revision, []);

    expect($updated->getAttributes())->toBe($before);
    expect(fn () => $action->execute($otherUser, $revision, []))
        ->toThrow(AuthorizationException::class);
    expect($revision->fresh()->getAttributes())->toBe($before);
});

test('an unsaved revision cannot be used to update a persisted row', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $revision = createRevisionForActionAuthorizationTest($owner);
    $before = $revision->fresh()->getAttributes();
    $unsaved = $revision->replicate();
    $unsaved->id = $revision->id;
    $unsaved->syncOriginal();

    expect(fn () => app(UpdateExperienceRevision::class)->execute($owner, $unsaved, ['title' => 'Cambio']))
        ->toThrow(ModelNotFoundException::class);
    expect($revision->fresh()->getAttributes())->toBe($before);
});

test('an inconsistent revision identity is rejected without changing either record', function (string $identity) {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $revision = createRevisionForActionAuthorizationTest($owner);
    $otherExperience = $owner->experiences()->create(['status' => Experience::STATUS_PENDING]);
    $otherRevision = $otherExperience->revisions()->save($revision->replicate());

    $records = [$revision, $otherRevision, $revision->experience, $otherExperience];
    $snapshot = fn (): array => array_map(fn ($record) => $record->fresh()->getAttributes(), $records);
    $before = $snapshot();
    $input = $revision->fresh();

    if ($identity === 'id') {
        $input->id = $otherRevision->id;
    } else {
        $input->experience_id = $otherExperience->id;
    }

    if ($identity === 'original pair') {
        $input->syncOriginal();
    }

    expect($input->exists)->toBeTrue()
        ->and($input->getRawOriginal('id'))->toBe($revision->id)
        ->and($input->getRawOriginal('experience_id'))
        ->toBe($identity === 'original pair' ? $otherExperience->id : $revision->experience_id)
        ->and($input->isDirty(['id', 'experience_id']))->toBe($identity !== 'original pair');

    expect(fn () => app(UpdateExperienceRevision::class)->execute($owner, $input, ['title' => 'Cambio no permitido']))
        ->toThrow(function (ModelNotFoundException $exception): void {
            expect($exception->getModel())->toBe(ExperienceRevision::class);
        });
    expect($snapshot())->toBe($before);
})->with(['id', 'experience_id', 'original pair']);

test('a deleted revision is not replaced by a surviving revision', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $missing = createRevisionForActionAuthorizationTest($owner);
    $surviving = $missing->replicate();
    $surviving->version_number = 2;
    $surviving->save();
    $before = $surviving->fresh()->getAttributes();

    $stale = $missing->fresh();
    $missing->delete();

    expect(fn () => app(UpdateExperienceRevision::class)->execute($owner, $stale, ['title' => 'Cambio']))
        ->toThrow(ModelNotFoundException::class);
    expect($surviving->fresh()->getAttributes())->toBe($before);
    $this->assertDatabaseMissing('experience_revisions', ['id' => $stale->id]);
});

test('a soft-deleted experience makes its revision unavailable for updates', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $revision = createRevisionForActionAuthorizationTest($owner)->load('experience');
    $before = $revision->fresh()->getAttributes();
    Experience::query()->findOrFail($revision->experience_id)->delete();

    expect(fn () => app(UpdateExperienceRevision::class)->execute($owner, $revision, ['title' => 'Cambio']))
        ->toThrow(ModelNotFoundException::class);

    $this->assertSoftDeleted('experiences', ['id' => $revision->experience_id]);
    expect($revision->fresh()->getAttributes())->toBe($before);
});

test('a failure after the revision update rolls back the persisted content', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $revision = createRevisionForActionAuthorizationTest($owner);
    $experience = $revision->experience;
    $before = $revision->fresh()->getAttributes();
    $experienceBefore = $experience->fresh()->getAttributes();
    $this->travel(2)->seconds();

    $dispatcher = ExperienceRevision::getEventDispatcher();
    ExperienceRevision::setEventDispatcher(clone $dispatcher);

    try {
        ExperienceRevision::updated(function (ExperienceRevision $updated) use ($revision): never {
            expect($updated->id)->toBe($revision->id)
                ->and($revision->fresh()->title)->toBe('Título antes del fallo');

            throw new RuntimeException('Controlled failure after revision UPDATE');
        });

        expect(fn () => app(UpdateExperienceRevision::class)->execute($owner, $revision, [
            'title' => 'Título antes del fallo',
        ]))->toThrow(RuntimeException::class, 'Controlled failure after revision UPDATE');
    } finally {
        ExperienceRevision::setEventDispatcher($dispatcher);
    }

    expect($revision->fresh()->getAttributes())->toBe($before)
        ->and($experience->fresh()->getAttributes())->toBe($experienceBefore);
});

test('direct descriptive updates reject invalid supplied content', function (string $field, mixed $value) {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $revision = createRevisionForActionAuthorizationTest($owner);
    $before = $revision->fresh()->getAttributes();

    try {
        app(UpdateExperienceRevision::class)->execute($owner, $revision, [$field => $value]);
        $this->fail('Expected descriptive validation errors.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
    }

    expect($revision->fresh()->getAttributes())->toBe($before);
})->with([
    ['title', null],
    ['title', str_repeat('a', 256)],
    ['description', '   '],
    ['description', "\u{2003}"],
    ['result', 123],
    ['result', null],
    ['result', ''],
    ['observations', []],
    ['design_characteristics', false],
]);
