<?php

use App\Actions\Experiences\LockExperienceRevision;
use App\Actions\Experiences\UpdateExperienceRevisionContent;
use App\Actions\Experiences\UpdateTechnicalInformation;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('the revision lock exposes only identity and authorized resolution', function () {
    expect(get_class_methods(LockExperienceRevision::class))->toEqualCanonicalizing(['identity', 'editable']);
});

function combinedRevisionFixture(): array
{
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $experience = $owner->experiences()->create(['status' => Experience::STATUS_PENDING]);
    $technology = LaserTechnology::create(['name' => 'CO2', 'active' => true]);
    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'title' => 'Título original',
        'description' => 'Descripción original',
        'result' => 'Resultado original',
        'material_id' => Material::create(['name' => 'MDF', 'active' => true])->id,
        'work_type_id' => WorkType::create(['name' => 'Corte', 'active' => true])->id,
        'laser_technology_id' => $technology->id,
        'observations' => 'Observación original',
        'design_characteristics' => 'Diseño original',
        'material_color' => 'Natural',
    ]);

    return [$owner, $revision, [
        'title' => 'Título nuevo',
        'description' => 'Descripción nueva',
        'result' => 'Resultado nuevo',
        'material_id' => (string) $revision->material_id,
        'work_type_id' => $revision->work_type_id,
    ]];
}

test('combined content is persisted once and shared fields can be omitted or cleared', function () {
    [$owner, $revision, $payload] = combinedRevisionFixture();
    DB::enableQueryLog();

    try {
        $updated = app(UpdateExperienceRevisionContent::class)->execute($owner, $revision->experience_id, $revision->id, [
            ...$payload,
            'material_color' => 'Negro',
            'observations' => null,
            'id' => $revision->id + 1,
            'version_number' => 99,
            'submitted_at' => now(),
            'status' => Experience::STATUS_APPROVED,
        ]);
        $updates = collect(DB::getQueryLog())->filter(
            fn (array $query): bool => preg_match('/^update .*experience_revisions/i', $query['query']) === 1
        );
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    expect($updates)->toHaveCount(1)
        ->and($updated->id)->toBe($revision->id)
        ->and($updated->title)->toBe($payload['title'])
        ->and($updated->material_color)->toBe('Negro')
        ->and($updated->observations)->toBeNull()
        ->and($updated->design_characteristics)->toBe('Diseño original')
        ->and($updated->version_number)->toBe(1)
        ->and($updated->submitted_at)->toBeNull()
        ->and($updated->experience->status)->toBe(Experience::STATUS_PENDING)
        ->and($updated->laser_technology_id)->toBe($revision->laser_technology_id);
});

test('combined validation reports descriptive and technical errors without writing', function () {
    [$owner, $revision, $payload] = combinedRevisionFixture();
    $incompatible = LaserTechnology::create(['name' => 'Fibra', 'active' => true]);
    $machine = Machine::create(['name' => 'Máquina CO2', 'laser_technology_id' => $revision->laser_technology_id, 'active' => true]);
    $before = $revision->fresh()->getAttributes();

    try {
        app(UpdateExperienceRevisionContent::class)->execute($owner, $revision->experience_id, $revision->id, [
            ...$payload,
            'title' => "\u{00A0}",
            'description' => ['invalid'],
            'result' => null,
            'material_id' => null,
            'material_thickness' => '',
            'machine_id' => $machine->id,
            'laser_technology_id' => $incompatible->id,
            'design_characteristics' => 42,
        ]);

        $this->fail('Expected combined validation errors.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKeys([
            'title', 'description', 'result', 'material_id', 'material_thickness',
            'laser_technology_id', 'design_characteristics',
        ])->and($exception->errors()['laser_technology_id'])->toContain(__('experiences.machine_technology_mismatch'));
    }

    expect($revision->fresh()->getAttributes())->toBe($before);
});

test('combined updates accept omitted historical equipment and reject explicit inactive selections', function () {
    [$owner, $revision, $payload] = combinedRevisionFixture();
    $revision->laserTechnology()->update(['active' => false]);
    $action = app(UpdateExperienceRevisionContent::class);

    expect($action->execute($owner, $revision->experience_id, $revision->id, $payload)->laser_technology_id)
        ->toBe($revision->laser_technology_id);

    $revision->material()->update(['active' => false]);
    $revision->workType()->update(['active' => false]);

    try {
        $action->execute($owner, $revision->experience_id, $revision->id, [
            ...$payload,
            'laser_technology_id' => $revision->laser_technology_id,
        ]);

        $this->fail('Expected inactive catalog errors.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKeys(['material_id', 'work_type_id', 'laser_technology_id']);
    }
});

test('combined persistence failure leaves both groups unchanged', function (bool $cancel) {
    [$owner, $revision, $payload] = combinedRevisionFixture();
    $before = $revision->fresh()->getAttributes();
    $dispatcher = ExperienceRevision::getEventDispatcher();
    ExperienceRevision::setEventDispatcher(clone $dispatcher);

    try {
        if ($cancel) {
            ExperienceRevision::updating(fn (): bool => false);
        } else {
            ExperienceRevision::updated(function (ExperienceRevision $updated) use ($payload): never {
                expect($updated->fresh()->title)->toBe($payload['title'])
                    ->and($updated->fresh()->material_color)->toBe('Negro');

                throw new RuntimeException('Controlled failure after UPDATE');
            });
        }

        expect(fn () => app(UpdateExperienceRevisionContent::class)->execute($owner, $revision->experience_id, $revision->id, [
            ...$payload,
            'material_color' => 'Negro',
        ]))->toThrow(RuntimeException::class, $cancel
            ? 'Experience revision update was cancelled.'
            : 'Controlled failure after UPDATE');
    } finally {
        ExperienceRevision::setEventDispatcher($dispatcher);
    }

    expect($revision->fresh()->getAttributes())->toBe($before);
})->with([false, true]);

test('combined updates require the exact own editable revision', function (string $scenario, string $exception) {
    [$owner, $revision, $payload] = combinedRevisionFixture();
    $experienceId = $revision->experience_id;

    match ($scenario) {
        'foreign' => $owner = User::factory()->create(),
        'crossed' => $experienceId = $owner->experiences()->create(['status' => Experience::STATUS_PENDING])->id,
        'unverified' => $owner->forceFill(['email_verified_at' => null])->save(),
        'no permission' => $owner->removeRole('usuario'),
        'historical' => $revision->replicate()->fill(['version_number' => 2])->save(),
        'submitted' => $revision->update(['submitted_at' => now()]),
        'moderated' => $revision->moderations()->create([
            'moderator_id' => User::factory()->create()->id,
            'decision' => Experience::STATUS_REJECTED,
            'reviewed_at' => now(),
        ]),
        'deleted' => $revision->experience()->firstOrFail()->delete(),
    };

    $before = $revision->fresh()->getAttributes();
    expect(fn () => app(UpdateExperienceRevisionContent::class)->execute($owner, $experienceId, $revision->id, $payload))
        ->toThrow($exception)
        ->and($revision->fresh()->getAttributes())->toBe($before);
})->with([
    ['foreign', ModelNotFoundException::class],
    ['crossed', ModelNotFoundException::class],
    ['unverified', AuthorizationException::class],
    ['no permission', AuthorizationException::class],
    ['historical', AuthorizationException::class],
    ['submitted', AuthorizationException::class],
    ['moderated', AuthorizationException::class],
    ['deleted', ModelNotFoundException::class],
]);

test('technical replacement clears omitted optionals and rejects a modified model identity', function () {
    [$owner, $revision] = combinedRevisionFixture();
    $data = $revision->only(['material_id', 'work_type_id', 'laser_technology_id']);
    $originalId = $revision->id;
    $revision->id++;
    $action = app(UpdateTechnicalInformation::class);

    expect(fn () => $action->execute($owner, $revision, $data))->toThrow(ModelNotFoundException::class)
        ->and(ExperienceRevision::findOrFail($originalId)->observations)->toBe('Observación original');

    $updated = $action->execute($owner, ExperienceRevision::findOrFail($originalId), $data);

    expect($updated->observations)->toBeNull()
        ->and($updated->design_characteristics)->toBeNull()
        ->and($updated->material_color)->toBeNull()
        ->and($updated->title)->toBe('Título original');
});
