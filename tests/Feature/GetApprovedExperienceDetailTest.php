<?php

use App\Actions\Experiences\GetApprovedExperienceDetail;
use App\Actions\Experiences\ResubmitApprovedExperience;
use App\Actions\Experiences\StorePhoto;
use App\Actions\Experiences\SubmitExperienceRevision;
use App\Actions\Moderations\ApproveExperienceRevision;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\Software;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

function experienceForApprovedDetail(string $status = Experience::STATUS_APPROVED): Experience
{
    return Experience::create(['user_id' => User::factory()->create()->id, 'status' => $status]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function revisionForApprovedDetail(Experience $experience, int $version = 1, array $attributes = []): ExperienceRevision
{
    return $experience->revisions()->create($attributes + [
        'version_number' => $version,
        'material_id' => Material::firstOrCreate(['name' => 'MDF'])->id,
        'work_type_id' => WorkType::firstOrCreate(['name' => 'Grabado'])->id,
        'title' => 'Grabado en MDF',
        'description' => 'Descripción técnica',
        'result' => 'Grabado uniforme',
        'submitted_at' => now(),
    ]);
}

function moderateForApprovedDetail(ExperienceRevision $revision, string $decision = Experience::STATUS_APPROVED): void
{
    $revision->moderations()->create([
        'moderator_id' => User::factory()->create()->id,
        'decision' => $decision,
        'reason' => 'Motivo interno de moderación',
        'reviewed_at' => now(),
    ]);
}

test('returns the complete technical detail with inactive catalogs and the machine technology', function () {
    $experience = experienceForApprovedDetail();
    $material = Material::create(['name' => 'Acrílico', 'active' => false]);
    $workType = WorkType::create(['name' => 'Corte', 'active' => false]);
    $directTechnology = LaserTechnology::create(['name' => 'Diodo']);
    $machineTechnology = LaserTechnology::create(['name' => 'CO2', 'active' => false]);
    $machine = Machine::create([
        'name' => 'Cortadora',
        'brand' => 'Marca',
        'nominal_power' => '60 W',
        'laser_technology_id' => $machineTechnology->id,
        'active' => false,
    ]);
    $software = Software::create(['name' => 'LightBurn', 'version' => '2.0', 'active' => false]);
    $revision = revisionForApprovedDetail($experience, attributes: [
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'laser_technology_id' => $directTechnology->id,
        'machine_id' => $machine->id,
        'software_id' => $software->id,
        'observations' => 'Usar extracción',
        'design_characteristics' => 'Contornos cerrados',
        'material_color' => 'Negro',
        'material_variant' => 'Colado',
        'material_thickness' => 3.25,
        'material_thickness_unit' => 'mm',
    ]);
    moderateForApprovedDetail($revision);

    expect(app(GetApprovedExperienceDetail::class)->execute($experience->id))->toBe([
        'experience' => ['id' => $experience->id, 'status' => Experience::STATUS_APPROVED],
        'revision' => [
            'id' => $revision->id,
            'version_number' => 1,
            'title' => 'Grabado en MDF',
            'description' => 'Descripción técnica',
            'result' => 'Grabado uniforme',
            'observations' => 'Usar extracción',
            'design_characteristics' => 'Contornos cerrados',
            'material_color' => 'Negro',
            'material_variant' => 'Colado',
            'material_thickness' => '3.250',
            'material_thickness_unit' => 'mm',
            'material' => ['id' => $material->id, 'name' => 'Acrílico', 'active' => false],
            'work_type' => ['id' => $workType->id, 'name' => 'Corte', 'active' => false],
            'laser_technology' => ['id' => $machineTechnology->id, 'name' => 'CO2', 'active' => false],
            'machine' => [
                'id' => $machine->id,
                'name' => 'Cortadora',
                'brand' => 'Marca',
                'nominal_power' => '60 W',
                'laser_technology_id' => $machineTechnology->id,
                'active' => false,
            ],
            'software' => ['id' => $software->id, 'name' => 'LightBurn', 'version' => '2.0', 'active' => false],
            'technical_parameters' => [],
            'hatch_configurations' => [],
            'photos' => [],
            'author' => ['name' => $experience->user->name, 'avatar_url' => null],
            'published_at' => $revision->moderations()->sole()->reviewed_at->toIso8601String(),
        ],
    ]);
});

test('selects the highest approved current version and excludes historical contents', function () {
    $experience = experienceForApprovedDetail();
    $technology = LaserTechnology::create(['name' => 'Fibra', 'active' => false]);
    $current = revisionForApprovedDetail($experience, 2, [
        'laser_technology_id' => $technology->id,
        'title' => 'Versión vigente',
    ]);
    $historical = revisionForApprovedDetail($experience, 1, ['title' => 'Versión histórica']);
    $historical->technicalParameters()->create(['name' => 'Histórico', 'value' => '1', 'value_type' => 'number']);
    moderateForApprovedDetail($historical);
    moderateForApprovedDetail($current);

    $detail = app(GetApprovedExperienceDetail::class)->execute($experience->id)['revision'];

    expect($detail['id'])->toBe($current->id)
        ->and($detail['version_number'])->toBe(2)
        ->and($detail['title'])->toBe('Versión vigente')
        ->and($detail['laser_technology'])->toBe(['id' => $technology->id, 'name' => 'Fibra', 'active' => false])
        ->and($detail['machine'])->toBeNull()
        ->and($detail['software'])->toBeNull()
        ->and($detail['material_thickness'])->toBeNull()
        ->and($detail['material_color'])->toBeNull()
        ->and($detail['material_variant'])->toBeNull()
        ->and($detail['material_thickness_unit'])->toBeNull()
        ->and($detail['observations'])->toBeNull()
        ->and($detail['design_characteristics'])->toBeNull()
        ->and($detail['technical_parameters'])->toBe([])
        ->and($detail['hatch_configurations'])->toBe([])
        ->and($detail['photos'])->toBe([]);
});

test('returns the same model not found exception for missing and unavailable experiences', function (string $case) {
    $experience = experienceForApprovedDetail(match ($case) {
        'pending' => Experience::STATUS_PENDING,
        'rejected' => Experience::STATUS_REJECTED,
        default => Experience::STATUS_APPROVED,
    });
    moderateForApprovedDetail(revisionForApprovedDetail($experience));

    match ($case) {
        'deleted' => $experience->delete(),
        'unreviewed current' => revisionForApprovedDetail($experience, 2),
        'rejected current' => moderateForApprovedDetail(revisionForApprovedDetail($experience, 2), Experience::STATUS_REJECTED),
        default => null,
    };
    $id = $case === 'missing' ? $experience->id + 1 : $experience->id;

    expect(fn () => app(GetApprovedExperienceDetail::class)->execute($id))
        ->toThrow(ModelNotFoundException::class, (new ModelNotFoundException)->setModel(Experience::class, $id)->getMessage());
})->with(['missing', 'pending', 'rejected', 'deleted', 'unreviewed current', 'rejected current']);

test('rejects an unapproved revision that becomes current between lookup and eager loading', function () {
    $experience = experienceForApprovedDetail();
    moderateForApprovedDetail(revisionForApprovedDetail($experience));

    Event::listen('eloquent.retrieved: '.Experience::class, function (Experience $retrieved) use ($experience): void {
        if ($retrieved->id === $experience->id) {
            revisionForApprovedDetail($retrieved, 2);
        }
    });

    expect(fn () => app(GetApprovedExperienceDetail::class)->execute($experience->id))
        ->toThrow(ModelNotFoundException::class);
});

test('hides a resubmitted experience until its new revision is approved even for the owner', function () {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('experience_photos');
    $experience = experienceForApprovedDetail();
    $owner = $experience->user;
    $owner->assignRole('usuario');
    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');
    $original = revisionForApprovedDetail($experience);
    moderateForApprovedDetail($original);
    $this->actingAs($owner);
    $action = app(GetApprovedExperienceDetail::class);

    expect($action->execute($experience->id)['revision']['id'])->toBe($original->id);

    $current = app(ResubmitApprovedExperience::class)->execute($owner, $original, ['title' => 'Grabado actualizado']);
    app(StorePhoto::class)->execute($owner, $current, UploadedFile::fake()->image('actualizada.jpg'));
    app(SubmitExperienceRevision::class)->execute($owner, $current);

    expect(fn () => $action->execute($experience->id))->toThrow(ModelNotFoundException::class);

    app(ApproveExperienceRevision::class)->execute($moderator, $current);

    expect($action->execute($experience->id)['revision']['id'])->toBe($current->id);
    Storage::disk('experience_photos')->assertExists($current->photos()->sole()->path);
});

test('orders every technical collection and loads Hatch parameters in one query', function () {
    $experience = experienceForApprovedDetail();
    $revision = revisionForApprovedDetail($experience);
    moderateForApprovedDetail($revision);
    $parameterData = ['name' => 'Velocidad', 'value' => '120', 'unit' => 'mm/s', 'value_type' => 'number'];
    $photoData = ['file_name' => 'muestra.jpg', 'mime_type' => 'image/jpeg', 'file_size' => 512, 'alt_text' => 'Resultado'];
    $parameters = $configurations = $photos = $hatchParameters = [];

    foreach ([2, 1, 1] as $index => $order) {
        $parameters[] = $revision->technicalParameters()->create($parameterData + [
            'observation' => 'Pasada inicial',
            'display_order' => $order,
        ]);
        $configuration = $revision->hatchConfigurations()->create([
            'name' => "Hatch {$index}",
            'observation' => 'Relleno',
            'display_order' => $order,
        ]);
        $configurations[] = $configuration;
        foreach ([2, 1, 1] as $parameterOrder) {
            $hatchParameters[$index][] = $configuration->hatchParameters()->create($parameterData + ['display_order' => $parameterOrder]);
        }
        $photos[] = $revision->photos()->create($photoData + [
            'path' => "private/revision/{$index}.jpg",
            'display_order' => $order,
        ]);
    }

    // 10: incluye la consulta del autor (nombre y foto de perfil) que muestra el detalle.
    $this->expectsDatabaseQueryCount(10);

    $detail = app(GetApprovedExperienceDetail::class)->execute($experience->id);
    $technical = $detail['revision'];

    expect(array_column($technical['technical_parameters'], 'id'))->toBe([$parameters[1]->id, $parameters[2]->id, $parameters[0]->id])
        ->and($technical['technical_parameters'][0])->toEqual($parameterData + [
            'id' => $parameters[1]->id,
            'observation' => 'Pasada inicial',
            'display_order' => 1,
        ])
        ->and(array_column($technical['hatch_configurations'], 'id'))->toBe([$configurations[1]->id, $configurations[2]->id, $configurations[0]->id])
        ->and(array_column($technical['photos'], 'id'))->toBe([$photos[1]->id, $photos[2]->id, $photos[0]->id]);

    foreach ([1, 2, 0] as $position => $index) {
        $hatch = $technical['hatch_configurations'][$position];
        $items = $hatchParameters[$index];
        expect($hatch['name'])->toBe("Hatch {$index}")
            ->and($hatch['observation'])->toBe('Relleno')
            ->and(array_column($hatch['parameters'], 'id'))->toBe([$items[1]->id, $items[2]->id, $items[0]->id])
            ->and($hatch['parameters'][0])->toEqual($parameterData + ['id' => $items[1]->id, 'display_order' => 1]);
    }

    expect($technical['photos'][0])->toEqual($photoData + [
        'id' => $photos[1]->id,
        'display_order' => 1,
        'url' => route('experience-photos.show', $photos[1]),
    ]);
    expect(json_encode($detail, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES))->not->toContain(
        'private/revision',
        'revision_history',
        'moderations',
        'Motivo interno de moderación',
        'can_edit',
    );
    expect($technical['laser_technology'])->toBeNull();
});
