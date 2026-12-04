
<?php

use App\Actions\Experiences\CreateRejectedExperienceCorrection;
use App\Actions\Experiences\GetOwnExperienceDetail;
use App\Actions\Experiences\StorePhoto;
use App\Models\Experience;
use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\Software;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    Storage::fake('experience_photos');
});

function createOwnExperienceDetailFixture(User $owner): array
{
    $material = Material::firstOrCreate(
        ['name' => 'MDF detalle'],
        ['active' => true]
    );

    $workType = WorkType::firstOrCreate(
        ['name' => 'Grabado detalle'],
        ['active' => true]
    );

    $technology = LaserTechnology::firstOrCreate(
        ['name' => 'CO2 detalle'],
        ['active' => true]
    );

    $machine = Machine::firstOrCreate(
        ['name' => 'Máquina detalle'],
        [
            'laser_technology_id' => $technology->id,
            'brand' => 'Marca de prueba',
            'active' => true,
        ]
    );

    $software = Software::firstOrCreate(
        ['name' => 'Software detalle'],
        ['version' => '1.0', 'active' => true]
    );

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'material_color' => 'Natural',
        'material_thickness' => 3,
        'material_thickness_unit' => 'mm',
        'work_type_id' => $workType->id,
        'machine_id' => $machine->id,
        'software_id' => $software->id,
        'title' => 'Grabado sobre MDF',
        'description' => 'Descripción del trabajo',
        'result' => 'Resultado satisfactorio',
    ]);

    $parameter = $revision->technicalParameters()->create([
        'name' => 'Velocidad',
        'value' => '150',
        'unit' => 'mm/s',
        'value_type' => 'number',
        'display_order' => 1,
    ]);

    $hatch = $revision->hatchConfigurations()->create([
        'name' => 'Hatch principal',
        'display_order' => 1,
    ]);

    $hatchParameter = $hatch->hatchParameters()->create([
        'name' => 'Distancia entre líneas',
        'value' => '0.05',
        'unit' => 'mm',
        'value_type' => 'number',
        'display_order' => 1,
    ]);

    $photo = app(StorePhoto::class)->execute(
        $owner,
        $revision,
        UploadedFile::fake()->image('resultado.jpg')
    );

    return [
        'experience' => $experience,
        'revision' => $revision,
        'technology' => $technology,
        'machine' => $machine,
        'material' => $material,
        'parameter' => $parameter,
        'hatch' => $hatch,
        'hatch_parameter' => $hatchParameter,
        'photo' => $photo,
    ];
}

test('owner receives complete data of the current revision', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $fixture = createOwnExperienceDetailFixture($owner);

    $result = app(GetOwnExperienceDetail::class)->execute(
        $owner,
        $fixture['experience']->id
    );

    $revision = $result['revision'];

    expect($result['experience']['id'])
        ->toBe($fixture['experience']->id)
        ->and($revision['id'])
        ->toBe($fixture['revision']->id)
        ->and($revision['title'])
        ->toBe('Grabado sobre MDF')
        ->and($revision['material_color'])
        ->toBe('Natural')
        ->and($revision['material']['id'])
        ->toBe($fixture['material']->id)
        ->and($revision['machine']['id'])
        ->toBe($fixture['machine']->id)
        ->and($revision['laser_technology']['id'])
        ->toBe($fixture['technology']->id)
        ->and($revision['technical_parameters'])
        ->toHaveCount(1)
        ->and($revision['technical_parameters'][0]['id'])
        ->toBe($fixture['parameter']->id)
        ->and($revision['hatch_configurations'])
        ->toHaveCount(1)
        ->and($revision['hatch_configurations'][0]['parameters'])
        ->toHaveCount(1)
        ->and($revision['hatch_configurations'][0]['parameters'][0]['id'])
        ->toBe($fixture['hatch_parameter']->id)
        ->and($revision['photos'])
        ->toHaveCount(1)
        ->and($revision['photos'][0]['id'])
        ->toBe($fixture['photo']->id)
        ->and($result['can_edit'])
        ->toBeTrue();
});

test('photo details expose authorized URL but not private path', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $fixture = createOwnExperienceDetailFixture($owner);

    $result = app(GetOwnExperienceDetail::class)->execute(
        $owner,
        $fixture['experience']->id
    );

    $photo = $result['revision']['photos'][0];

    expect($photo)->toHaveKey('url')
        ->and($photo)->not->toHaveKey('path')
        ->and($photo['url'])
        ->toBe(route(
            'experience-photos.show',
            $fixture['photo']
        ));

    Storage::disk('experience_photos')
        ->assertExists($fixture['photo']->path);
});

test('owner cannot retrieve another users experience detail', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $otherUser = User::factory()->create();
    $otherUser->assignRole('usuario');

    $fixture = createOwnExperienceDetailFixture($owner);

    expect(
        fn () => app(GetOwnExperienceDetail::class)->execute(
            $otherUser,
            $fixture['experience']->id
        )
    )->toThrow(ModelNotFoundException::class);
});

test('owner can retrieve historical revision without editing it', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $fixture = createOwnExperienceDetailFixture($owner);

    $original = $fixture['revision'];

    $newRevision = $original->replicate();
    $newRevision->version_number = 2;
    $newRevision->title = 'Grabado actualizado';
    $newRevision->save();

    $action = app(GetOwnExperienceDetail::class);

    $current = $action->execute(
        $owner,
        $fixture['experience']->id
    );

    $historical = $action->execute(
        $owner,
        $fixture['experience']->id,
        $original->id
    );

    expect($current['revision']['id'])
        ->toBe($newRevision->id)
        ->and($current['is_latest_revision'])
        ->toBeTrue()
        ->and($current['revision_history'])
        ->toHaveCount(2)
        ->and($historical['revision']['id'])
        ->toBe($original->id)
        ->and($historical['revision']['photos'])
        ->toHaveCount(1)
        ->and($historical['is_latest_revision'])
        ->toBeFalse()
        ->and($historical['can_edit'])
        ->toBeFalse();
});

test('cannot select a revision belonging to another experience', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $first = createOwnExperienceDetailFixture($owner);
    $second = createOwnExperienceDetailFixture($owner);

    expect(
        fn () => app(GetOwnExperienceDetail::class)->execute(
            $owner,
            $first['experience']->id,
            $second['revision']->id
        )
    )->toThrow(ModelNotFoundException::class);
});

test('deleted experience details are not available', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $fixture = createOwnExperienceDetailFixture($owner);

    $fixture['experience']->delete();

    expect(
        fn () => app(GetOwnExperienceDetail::class)->execute(
            $owner,
            $fixture['experience']->id
        )
    )->toThrow(ModelNotFoundException::class);
});

test('unverified owner cannot retrieve private experience detail', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $fixture = createOwnExperienceDetailFixture($owner);

    $owner->forceFill([
        'email_verified_at' => null,
    ])->save();

    expect(
        fn () => app(GetOwnExperienceDetail::class)->execute(
            $owner,
            $fixture['experience']->id
        )
    )->toThrow(AuthorizationException::class);
});

test('submitted pending revision is visible but cannot be edited', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $fixture = createOwnExperienceDetailFixture($owner);

    $fixture['revision']->update([
        'submitted_at' => now(),
    ]);

    $result = app(GetOwnExperienceDetail::class)->execute(
        $owner,
        $fixture['experience']->id
    );

    expect($result['experience']['status'])
        ->toBe(Experience::STATUS_PENDING)
        ->and($result['revision']['submitted_at'])
        ->not->toBeNull()
        ->and($result['is_latest_revision'])
        ->toBeTrue()
        ->and($result['can_edit'])
        ->toBeFalse()
        ->and($result['can_start_new_revision'])
        ->toBeFalse()
        ->and($result['can_create_correction'])
        ->toBeFalse();
});

test('approved experience allows a new version but not direct editing', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $fixture = createOwnExperienceDetailFixture($owner);

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $fixture['revision']->update([
        'submitted_at' => now(),
    ]);

    $fixture['revision']->moderations()->create([
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);

    $fixture['experience']->update([
        'status' => Experience::STATUS_APPROVED,
    ]);

    $result = app(GetOwnExperienceDetail::class)->execute(
        $owner,
        $fixture['experience']->id
    );

    expect($result['experience']['status'])
        ->toBe(Experience::STATUS_APPROVED)
        ->and($result['revision']['moderations'])
        ->toHaveCount(1)
        ->and($result['revision']['moderations'][0]['decision'])
        ->toBe(Experience::STATUS_APPROVED)
        ->and($result['can_edit'])
        ->toBeFalse()
        ->and($result['can_start_new_revision'])
        ->toBeTrue()
        ->and($result['can_create_correction'])
        ->toBeFalse();
});

test('rejected experience allows a correction and preserves moderation history', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $fixture = createOwnExperienceDetailFixture($owner);

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $fixture['revision']->update([
        'submitted_at' => now(),
    ]);

    $moderation = $fixture['revision']->moderations()->create([
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Corregir parámetros técnicos.',
        'observation' => 'Revisar la potencia utilizada.',
        'reviewed_at' => now(),
    ]);

    $fixture['experience']->update([
        'status' => Experience::STATUS_REJECTED,
    ]);

    $action = app(GetOwnExperienceDetail::class);

    $rejected = $action->execute(
        $owner,
        $fixture['experience']->id
    );

    expect($rejected['can_edit'])
        ->toBeFalse()
        ->and($rejected['can_create_correction'])
        ->toBeTrue()
        ->and($rejected['revision']['id'])
        ->toBe($fixture['revision']->id)
        ->and($rejected['revision']['moderations'])
        ->toHaveCount(1);

    expect($rejected['revision']['moderations'][0])->toEqual([
        'id' => $moderation->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Corregir parámetros técnicos.',
        'observation' => 'Revisar la potencia utilizada.',
        'reviewed_at' => $moderation->reviewed_at,
    ]);

    $correction = app(
        CreateRejectedExperienceCorrection::class
    )->execute(
        $owner,
        $fixture['revision']
    );

    $current = $action->execute(
        $owner,
        $fixture['experience']->id
    );

    $historical = $action->execute(
        $owner,
        $fixture['experience']->id,
        $fixture['revision']->id
    );

    expect($current['revision']['id'])
        ->toBe($correction->id)
        ->and($current['revision']['version_number'])
        ->toBe(2)
        ->and($current['can_edit'])
        ->toBeTrue()
        ->and($current['can_create_correction'])
        ->toBeFalse()
        ->and($current['revision_history'])
        ->toHaveCount(2)
        ->and($historical['is_latest_revision'])
        ->toBeFalse()
        ->and($historical['can_edit'])
        ->toBeFalse()
        ->and($current['revision']['moderations'])
        ->toBeEmpty()
        ->and($historical['revision']['id'])
        ->toBe($fixture['revision']->id)
        ->and($historical['revision']['moderations'])
        ->toEqual($rejected['revision']['moderations']);

    expect($moderation->fresh()->experience_revision_id)->toBe($fixture['revision']->id);
});

test('detail resolves laser technology selected without a machine', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $fixture = createOwnExperienceDetailFixture($owner);

    $fixture['revision']->update([
        'machine_id' => null,
        'laser_technology_id' => $fixture['technology']->id,
    ]);

    $result = app(GetOwnExperienceDetail::class)->execute(
        $owner,
        $fixture['experience']->id
    );

    $revision = $result['revision'];

    expect($revision['machine_id'])
        ->toBeNull()
        ->and($revision['machine'])
        ->toBeNull()
        ->and($revision['laser_technology_id'])
        ->toBe($fixture['technology']->id)
        ->and($revision['laser_technology']['id'])
        ->toBe($fixture['technology']->id)
        ->and($revision['laser_technology']['name'])
        ->toBe('CO2 detalle')
        ->and($result['can_edit'])
        ->toBeTrue();
});

test('historical revision preserves inactive technical catalog references', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $fixture = createOwnExperienceDetailFixture($owner);

    $original = $fixture['revision'];

    // Crear una segunda versión para conservar la primera
    // como revisión histórica.
    $newRevision = $original->replicate();
    $newRevision->version_number = 2;
    $newRevision->title = 'Nueva versión';
    $newRevision->save();

    // Desactivar los catálogos utilizados en la versión original.
    $fixture['material']->update([
        'active' => false,
    ]);

    $original->workType->update([
        'active' => false,
    ]);

    $fixture['technology']->update([
        'active' => false,
    ]);

    $fixture['machine']->update([
        'active' => false,
    ]);

    $original->software->update([
        'active' => false,
    ]);

    $result = app(GetOwnExperienceDetail::class)->execute(
        $owner,
        $fixture['experience']->id,
        $original->id
    );

    $revision = $result['revision'];

    expect($revision['material']['id'])
        ->toBe($fixture['material']->id)
        ->and($revision['material']['active'])
        ->toBeFalse()
        ->and($revision['work_type']['active'])
        ->toBeFalse()
        ->and($revision['laser_technology']['id'])
        ->toBe($fixture['technology']->id)
        ->and($revision['laser_technology']['active'])
        ->toBeFalse()
        ->and($revision['machine']['id'])
        ->toBe($fixture['machine']->id)
        ->and($revision['machine']['active'])
        ->toBeFalse()
        ->and($revision['software']['active'])
        ->toBeFalse()
        ->and($revision['photos'])
        ->toHaveCount(1)
        ->and($result['revision_history'])
        ->toHaveCount(2)
        ->and($result['is_latest_revision'])
        ->toBeFalse()
        ->and($result['can_edit'])
        ->toBeFalse();
});

test('delete availability is independent of editing and of the selected revision', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    ['experience' => $experience, 'revision' => $first] = createOwnExperienceDetailFixture($owner);
    $detail = app(GetOwnExperienceDetail::class);

    expect($detail->execute($owner, $experience->id))->toMatchArray(['can_delete' => true, 'can_edit' => true]);

    $second = $first->replicate();
    $second->forceFill(['version_number' => 2, 'submitted_at' => now()])->save();

    expect($detail->execute($owner, $experience->id))->toMatchArray(['can_delete' => true, 'can_edit' => false])
        ->and($detail->execute($owner, $experience->id, $first->id))
        ->toMatchArray(['can_delete' => true, 'can_edit' => false, 'is_latest_revision' => false]);

    Role::findByName('usuario')->revokePermissionTo('experiences.delete-own');
    $second->update(['submitted_at' => null]);

    expect($detail->execute($owner->fresh(), $experience->id))->toMatchArray(['can_delete' => false, 'can_edit' => true]);
});
