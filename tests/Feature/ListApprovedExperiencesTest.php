<?php

use App\Actions\Experiences\GetApprovedExperienceDetail;
use App\Actions\Experiences\ListApprovedExperiences;
use App\Actions\Experiences\ResubmitApprovedExperience;
use App\Actions\Experiences\StorePhoto;
use App\Actions\Experiences\SubmitExperienceRevision;
use App\Actions\Moderations\ApproveExperienceRevision;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

/**
 * @param  array<string, mixed>  $attributes
 */
function createRevisionForApprovedList(Experience $experience, int $version, array $attributes = []): ExperienceRevision
{
    return $experience->revisions()->create($attributes + [
        'version_number' => $version,
        'material_id' => Material::firstOrCreate(['name' => 'MDF'], ['active' => true])->id,
        'work_type_id' => WorkType::firstOrCreate(['name' => 'Grabado'], ['active' => true])->id,
        'title' => 'Grabado en MDF',
        'description' => 'Descripción del trabajo',
        'result' => 'Resultado del trabajo',
        'material_thickness' => 3,
        'material_thickness_unit' => 'mm',
    ]);
}

function recordApprovalForApprovedList(ExperienceRevision $revision): void
{
    $revision->update(['submitted_at' => now()]);
    $revision->moderations()->create([
        'moderator_id' => User::factory()->create()->id,
        'decision' => Experience::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);
}

function insertPendingRevisionDuringApprovedLookup(Experience $experience): void
{
    $inserted = false;
    Event::listen('eloquent.retrieved: '.Experience::class, function (Experience $selected) use ($experience, &$inserted): void {
        if (! $inserted && $selected->is($experience)) {
            $inserted = true;
            createRevisionForApprovedList($selected, 2, [
                'submitted_at' => now(),
                'design_characteristics' => 'Configuración técnica sin aprobar',
            ]);
        }
    });
}

test('returns each approved experience once with data from its current approved revision', function () {
    $experience = Experience::create([
        'user_id' => User::factory()->create()->id,
        'status' => Experience::STATUS_APPROVED,
    ]);
    recordApprovalForApprovedList(createRevisionForApprovedList($experience, 1));

    $material = Material::create(['name' => 'Acrílico', 'active' => true]);
    $workType = WorkType::create(['name' => 'Corte', 'active' => true]);
    $current = createRevisionForApprovedList($experience, 2, [
        'title' => 'Corte en acrílico',
        'description' => 'Descripción actualizada',
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'material_thickness' => 5,
    ]);
    recordApprovalForApprovedList($current);

    $results = app(ListApprovedExperiences::class)->execute()->whereKey($experience->id)->get();

    expect($results->modelKeys())->toBe([$experience->id]);
    expect(app(ListApprovedExperiences::class)->execute('Grabado')->exists())->toBeFalse()
        ->and(app(ListApprovedExperiences::class)->execute('Corte')->get()->modelKeys())->toBe([$experience->id]);
    $revision = $results->sole()->latestRevision;
    expect($revision->id)->toBe($current->id)
        ->and($revision->title)->toBe('Corte en acrílico')
        ->and($revision->description)->toBe('Descripción actualizada')
        ->and($revision->material->name)->toBe('Acrílico')
        ->and($revision->workType->name)->toBe('Corte')
        ->and($revision->material_thickness)->toBe('5.000');
});

test('excludes an experience whose current state is not approved even with a recorded approval', function (string $status) {
    $experience = Experience::create([
        'user_id' => User::factory()->create()->id,
        'status' => $status,
    ]);
    recordApprovalForApprovedList(createRevisionForApprovedList($experience, 1));

    expect(app(ListApprovedExperiences::class)->execute()->whereKey($experience->id)->exists())->toBeFalse();
    expect(app(ListApprovedExperiences::class)->execute('Grabado')->exists())->toBeFalse();
    expect(app(ListApprovedExperiences::class)->execute(materialId: Material::sole()->id)->exists())->toBeFalse();
    expect(app(ListApprovedExperiences::class)->execute(workTypeId: WorkType::sole()->id)->exists())->toBeFalse();
    expect(app(ListApprovedExperiences::class)->execute(materialId: Material::sole()->id, workTypeId: WorkType::sole()->id)->exists())->toBeFalse();
})->with([
    'pending' => Experience::STATUS_PENDING,
    'rejected' => Experience::STATUS_REJECTED,
]);

test('excludes a soft deleted approved experience', function () {
    $experience = Experience::create([
        'user_id' => User::factory()->create()->id,
        'status' => Experience::STATUS_APPROVED,
    ]);
    recordApprovalForApprovedList(createRevisionForApprovedList($experience, 1));
    $experience->delete();

    expect(app(ListApprovedExperiences::class)->execute()->whereKey($experience->id)->exists())->toBeFalse();
    expect(app(ListApprovedExperiences::class)->execute('Grabado')->exists())->toBeFalse();
    expect(app(ListApprovedExperiences::class)->execute(materialId: Material::sole()->id)->exists())->toBeFalse();
    expect(app(ListApprovedExperiences::class)->execute(workTypeId: WorkType::sole()->id)->exists())->toBeFalse();
    expect(app(ListApprovedExperiences::class)->execute(materialId: Material::sole()->id, workTypeId: WorkType::sole()->id)->exists())->toBeFalse();
});

test('excludes historical approvals when the current revision is pending or rejected', function (?string $decision) {
    $experience = Experience::create([
        'user_id' => User::factory()->create()->id,
        'status' => Experience::STATUS_APPROVED,
    ]);
    recordApprovalForApprovedList(createRevisionForApprovedList($experience, 1));
    $current = createRevisionForApprovedList($experience, 2, ['submitted_at' => now()]);
    if ($decision !== null) {
        $current->moderations()->create([
            'moderator_id' => User::factory()->create()->id,
            'decision' => $decision,
            'reason' => 'Se requiere corregir la experiencia.',
            'reviewed_at' => now(),
        ]);
    }

    expect(app(ListApprovedExperiences::class)->execute()->whereKey($experience->id)->exists())->toBeFalse();
    expect(app(ListApprovedExperiences::class)->execute('Grabado')->exists())->toBeFalse();
    expect(app(ListApprovedExperiences::class)->execute(materialId: Material::sole()->id)->exists())->toBeFalse();
    expect(app(ListApprovedExperiences::class)->execute(workTypeId: WorkType::sole()->id)->exists())->toBeFalse();
    expect(app(ListApprovedExperiences::class)->execute(materialId: Material::sole()->id, workTypeId: WorkType::sole()->id)->exists())->toBeFalse();
})->with([
    'pending' => [null],
    'rejected' => [Experience::STATUS_REJECTED],
]);

test('does not expose a revision inserted between the experience query and eager loading', function (?string $title) {
    $experience = Experience::create([
        'user_id' => User::factory()->create()->id,
        'status' => Experience::STATUS_APPROVED,
    ]);
    recordApprovalForApprovedList(createRevisionForApprovedList($experience, 1));

    insertPendingRevisionDuringApprovedLookup($experience);

    $result = app(ListApprovedExperiences::class)->execute($title)->whereKey($experience->id)->sole();

    expect($result->relationLoaded('latestRevision'))->toBeTrue();
    expect($result->latestRevision)->toBeNull();
    expect($result->toJson())->not->toContain('Configuración técnica sin aprobar');
})->with([
    'unfiltered' => [null],
    'filtered' => ['Grabado'],
]);

test('does not load the new current revision when it no longer matches or lacks approval', function (string $title, string $decision, bool $changeMaterial = false, bool $changeWorkType = false, bool $combined = false) {
    $experience = Experience::create([
        'user_id' => User::factory()->create()->id,
        'status' => Experience::STATUS_APPROVED,
    ]);
    recordApprovalForApprovedList(createRevisionForApprovedList($experience, 1));

    $materialId = Material::sole()->id;
    $newMaterialId = $changeMaterial ? Material::create(['name' => 'Acrílico', 'active' => true])->id : $materialId;

    $workTypeId = WorkType::sole()->id;
    $newWorkTypeId = $changeWorkType ? WorkType::create(['name' => 'Corte', 'active' => true])->id : $workTypeId;

    Event::listen('eloquent.retrieved: '.Experience::class, function (Experience $selected) use ($experience, $title, $decision, $newMaterialId, $newWorkTypeId): void {
        if ($selected->is($experience)) {
            $current = createRevisionForApprovedList($selected, 2, [
                'title' => $title,
                'design_characteristics' => 'Configuración de la revisión intercalada',
                'material_id' => $newMaterialId,
                'work_type_id' => $newWorkTypeId,
                'submitted_at' => now(),
            ]);
            $current->moderations()->create([
                'moderator_id' => User::factory()->create()->id,
                'decision' => $decision,
                'reason' => $decision === Experience::STATUS_REJECTED ? 'Se requiere corregir la experiencia.' : null,
                'reviewed_at' => now(),
            ]);
        }
    });

    $action = app(ListApprovedExperiences::class);
    $query = match (true) {
        $combined => $action->execute(materialId: $materialId, workTypeId: $workTypeId),
        $changeWorkType => $action->execute(workTypeId: $workTypeId),
        default => $action->execute('Grabado', $materialId),
    };
    $page = $query->paginate(1);
    $selected = $page->getCollection()->sole();

    expect($page->total())->toBe(1)
        ->and($selected->relationLoaded('latestRevision'))->toBeTrue()
        ->and($selected->latestRevision)->toBeNull();
    expect($selected->toJson())->not->toContain('Configuración de la revisión intercalada', 'Grabado en MDF');
})->with([
    'approved without a work type match' => ['Grabado actualizado', Experience::STATUS_APPROVED, false, true],
    'approved without a material match' => ['Grabado actualizado', Experience::STATUS_APPROVED, true],
    'approved without a title match' => ['Corte en MDF', Experience::STATUS_APPROVED],
    'rejected with a title match' => ['Grabado actualizado', Experience::STATUS_REJECTED],
    'combined filters with a changed material' => ['Grabado actualizado', Experience::STATUS_APPROVED, true, false, true],
    'combined filters with a changed work type' => ['Grabado actualizado', Experience::STATUS_APPROVED, false, true, true],
    'combined filters with a rejected revision' => ['Grabado actualizado', Experience::STATUS_REJECTED, false, false, true],
]);

test('hides approved revision data when its experience becomes unavailable before eager loading', function (?string $status) {
    $experience = Experience::create([
        'user_id' => User::factory()->create()->id,
        'status' => Experience::STATUS_APPROVED,
    ]);
    $revision = createRevisionForApprovedList($experience, 1, [
        'design_characteristics' => 'Configuración técnica de la revisión aprobada',
    ]);
    recordApprovalForApprovedList($revision);

    Event::listen('eloquent.retrieved: '.Experience::class, function (Experience $selected) use ($experience, $status): void {
        if (! $selected->is($experience)) {
            return;
        }

        if ($status === null) {
            $experience->delete();
        } else {
            $experience->update(['status' => $status]);
        }
    });

    $page = app(ListApprovedExperiences::class)->execute()->whereKey($experience->id)->paginate(1);
    $selected = $page->getCollection()->sole();

    expect($page->total())->toBe(1);
    expect($selected->id)->toBe($experience->id);
    expect($selected->relationLoaded('latestRevision'))->toBeTrue();
    expect($selected->latestRevision)->toBeNull();
    expect($selected->toJson())->not->toContain('Configuración técnica de la revisión aprobada');
})->with([
    'changed to pending' => [Experience::STATUS_PENDING],
    'changed to rejected' => [Experience::STATUS_REJECTED],
    'soft deleted' => [null],
]);

test('refuses to return technical detail when its experience becomes unavailable before eager loading', function (?string $status) {
    $experience = Experience::create([
        'user_id' => User::factory()->create()->id,
        'status' => Experience::STATUS_APPROVED,
    ]);
    recordApprovalForApprovedList(createRevisionForApprovedList($experience, 1));

    Event::listen('eloquent.retrieved: '.Experience::class, function (Experience $selected) use ($experience, $status): void {
        if (! $selected->is($experience)) {
            return;
        }

        if ($status === null) {
            $experience->delete();
        } else {
            $experience->update(['status' => $status]);
        }
    });

    expect(fn () => app(GetApprovedExperienceDetail::class)->execute($experience->id))
        ->toThrow(ModelNotFoundException::class);

    expect($experience->trashed())->toBe($status === null);
    expect($experience->status)->toBe($status ?? Experience::STATUS_APPROVED);
})->with([
    'changed to pending' => [Experience::STATUS_PENDING],
    'changed to rejected' => [Experience::STATUS_REJECTED],
    'soft deleted' => [null],
]);

test('refuses to return detail when a pending revision becomes current during the lookup', function () {
    $experience = Experience::create([
        'user_id' => User::factory()->create()->id,
        'status' => Experience::STATUS_APPROVED,
    ]);
    recordApprovalForApprovedList(createRevisionForApprovedList($experience, 1));
    insertPendingRevisionDuringApprovedLookup($experience);

    expect(fn () => app(GetApprovedExperienceDetail::class)->execute($experience->id))
        ->toThrow(ModelNotFoundException::class);
});

test('preserves builder composition and provides the same approved revision as the detail', function () {
    $owner = User::factory()->create();
    $revisions = [];
    foreach ([$owner, $owner, User::factory()->create(), $owner] as $index => $author) {
        $experience = Experience::create([
            'user_id' => $author->id,
            'status' => Experience::STATUS_APPROVED,
        ]);
        $revision = createRevisionForApprovedList($experience, 1, [
            'title' => $index === 3 ? 'Corte en MDF' : 'Grabado en MDF',
        ]);
        recordApprovalForApprovedList($revision);
        $revisions[] = $revision;
    }

    $query = app(ListApprovedExperiences::class)->execute('grabado', workTypeId: WorkType::sole()->id);
    expect($query)->toBeInstanceOf(Builder::class);

    $page = $query->whereBelongsTo($owner, 'user')->orderByDesc('id')->paginate(1);
    $listed = $page->getCollection()->sole();
    $detail = app(GetApprovedExperienceDetail::class);

    expect($page->total())->toBe(2);
    expect($listed->latestRevision->id)->toBe($revisions[1]->id);
    expect($detail->execute($listed->id)['revision']['id'])->toBe($revisions[1]->id);
});

test('matches only the requested literal substring in current approved titles', function (?string $term, array $matchingTitles) {
    $owner = User::factory()->create();
    $titles = ["Grabado  50%_! O'Brien C:\\Laser", 'Grabado  en MDF', 'Grabado 50 en MDF'];
    $experienceIds = [];

    foreach ($titles as $title) {
        $experience = Experience::create([
            'user_id' => $owner->id,
            'status' => Experience::STATUS_APPROVED,
        ]);
        recordApprovalForApprovedList(createRevisionForApprovedList($experience, 1, [
            'title' => $title,
            'description' => 'Prueba en aluminio',
        ]));
        $experienceIds[] = $experience->id;
    }

    $results = app(ListApprovedExperiences::class)->execute($term)->orderBy('id')->get();
    $expectedIds = array_map(static fn (int $index): int => $experienceIds[$index], $matchingTitles);

    expect($results->modelKeys())->toBe($expectedIds)
        ->and($results->pluck('latestRevision.title')->all())->toBe(
            array_map(static fn (int $index): string => $titles[$index], $matchingTitles),
        );
})->with([
    'partial match with mixed ASCII case and trimmed edges' => ["  aBaDo\t", [0, 1, 2]],
    'internal spaces are preserved' => ['grabado  50', [0]],
    'no match' => ['acero', []],
    'description only' => ['aluminio', []],
    'null' => [null, [0, 1, 2]],
    'empty' => ['', [0, 1, 2]],
    'whitespace only' => [" \t\n", [0, 1, 2]],
    'zero' => ['0', [0, 2]],
    'literal percent' => ['%', [0]],
    'literal underscore' => ['_', [0]],
    'literal exclamation mark' => ['!', [0]],
    'apostrophe' => ["O'Brien", [0]],
    'backslash' => ['C:\\', [0]],
]);

test('hides a resubmitted experience until its new revision is approved', function () {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('experience_photos');

    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');
    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_APPROVED,
    ]);
    $original = createRevisionForApprovedList($experience, 1);
    recordApprovalForApprovedList($original);

    $action = app(ListApprovedExperiences::class);
    expect($action->execute()->whereKey($experience->id)->sole()->latestRevision->id)->toBe($original->id);

    $newRevision = app(ResubmitApprovedExperience::class)->execute($owner, $original, ['title' => 'Grabado actualizado']);

    expect($action->execute()->whereKey($experience->id)->exists())->toBeFalse();

    app(StorePhoto::class)->execute($owner, $newRevision, UploadedFile::fake()->image('actualizada.jpg'));
    app(SubmitExperienceRevision::class)->execute($owner, $newRevision);
    app(ApproveExperienceRevision::class)->execute($moderator, $newRevision);

    expect($action->execute()->whereKey($experience->id)->sole()->latestRevision->id)->toBe($newRevision->id);
});

test('loads the current revision and both catalogs without queries per experience', function (bool $combined) {
    $owner = User::factory()->create();
    foreach ([1, 2, 3] as $index) {
        $experience = Experience::create([
            'user_id' => $owner->id,
            'status' => Experience::STATUS_APPROVED,
        ]);
        recordApprovalForApprovedList(createRevisionForApprovedList($experience, 1, ['title' => "Grabado {$index}"]));
    }

    $materialId = Material::sole()->id;
    $workTypeId = WorkType::sole()->id;
    $this->expectsDatabaseQueryCount(4);

    $results = app(ListApprovedExperiences::class)->execute(materialId: $combined ? $materialId : null, workTypeId: $workTypeId)->get();

    expect($results)->toHaveCount(3);
    foreach ($results as $experience) {
        expect($experience->latestRevision->material->name)->toBe('MDF')
            ->and($experience->latestRevision->workType->name)->toBe('Grabado');
    }
})->with(['work type only' => [false], 'material and work type' => [true]]);

test('filters by the exact material on the same current revision as the partial title', function () {
    $owner = User::factory()->create();
    $acrylic = Material::create(['name' => 'Acrílico', 'active' => false]);
    $matching = Experience::create(['user_id' => $owner->id, 'status' => Experience::STATUS_APPROVED]);
    $historical = Experience::create(['user_id' => $owner->id, 'status' => Experience::STATUS_APPROVED]);

    recordApprovalForApprovedList(createRevisionForApprovedList($matching, 1));
    recordApprovalForApprovedList(createRevisionForApprovedList($matching, 2, [
        'material_id' => $acrylic->id,
        'title' => 'Corte en acrílico',
    ]));
    recordApprovalForApprovedList(createRevisionForApprovedList($historical, 1, [
        'material_id' => $acrylic->id,
        'title' => 'Corte en acrílico',
    ]));
    $current = createRevisionForApprovedList($historical, 2);
    recordApprovalForApprovedList($current);

    $action = app(ListApprovedExperiences::class);
    expect($action->execute(materialId: $acrylic->id)->get()->modelKeys())->toBe([$matching->id]);
    expect($action->execute(title: 'orTe', materialId: $acrylic->id)->get()->modelKeys())->toBe([$matching->id]);
    expect($action->execute('orTe', $acrylic->id)->get()->modelKeys())->toBe([$matching->id]);
    expect($action->execute('Grabado', $acrylic->id)->exists())->toBeFalse();
    expect($action->execute('Corte', $current->material_id)->exists())->toBeFalse();
    $missingMaterialId = (int) Material::max('id') + 1;
    expect($action->execute(materialId: $missingMaterialId)->exists())->toBeFalse();
    expect($action->execute()->orderBy('id')->get()->modelKeys())->toBe([$matching->id, $historical->id]);
    expect($action->execute(materialId: null)->orderBy('id')->get()->modelKeys())->toBe([$matching->id, $historical->id]);
});

test('filters by the exact work type of the current approved revision', function () {
    $owner = User::factory()->create();
    $inactiveWorkType = WorkType::create(['name' => 'Corte', 'active' => false]);
    $matching = Experience::create(['user_id' => $owner->id, 'status' => Experience::STATUS_APPROVED]);
    $historical = Experience::create(['user_id' => $owner->id, 'status' => Experience::STATUS_APPROVED]);

    recordApprovalForApprovedList(createRevisionForApprovedList($matching, 1));
    recordApprovalForApprovedList(createRevisionForApprovedList($matching, 2, [
        'work_type_id' => $inactiveWorkType->id,
        'title' => 'Corte en MDF',
    ]));
    recordApprovalForApprovedList(createRevisionForApprovedList($historical, 1, [
        'work_type_id' => $inactiveWorkType->id,
        'title' => 'Corte histórico en MDF',
    ]));
    recordApprovalForApprovedList(createRevisionForApprovedList($historical, 2));

    $action = app(ListApprovedExperiences::class);
    $result = $action->execute(workTypeId: $inactiveWorkType->id)->sole();

    expect($result->id)->toBe($matching->id)
        ->and($result->latestRevision->workType->id)->toBe($inactiveWorkType->id);
    expect($action->execute(title: 'orTe', workTypeId: $inactiveWorkType->id)->get()->modelKeys())->toBe([$matching->id]);
    expect($action->execute(title: 'Grabado', workTypeId: $inactiveWorkType->id)->exists())->toBeFalse();

    $missingWorkTypeId = (int) WorkType::max('id') + 1;
    expect($action->execute(workTypeId: $missingWorkTypeId)->exists())->toBeFalse();
    expect($action->execute()->orderBy('id')->get()->modelKeys())->toBe([$matching->id, $historical->id]);
    expect($action->execute(workTypeId: null)->orderBy('id')->get()->modelKeys())->toBe([$matching->id, $historical->id]);
});

test('combines filters on the current approved revision and paginates only matching experiences', function () {
    $owner = User::factory()->create();
    $material = Material::create(['name' => 'Acrílico', 'active' => false]);
    $workType = WorkType::create(['name' => 'Corte', 'active' => false]);
    $filters = ['material_id' => $material->id, 'work_type_id' => $workType->id];

    $revisionHistories = [
        'first match' => [[], $filters + ['title' => 'Corte de placa']],
        'material only' => [['material_id' => $material->id, 'title' => 'Corte de placa']],
        'historical match' => [$filters + ['title' => 'Corte de placa'], []],
        'second match with historical title' => [['title' => 'Corte de placa'], $filters],
        'work type only' => [['work_type_id' => $workType->id, 'title' => 'Corte de placa']],
        'split across revisions' => [['work_type_id' => $workType->id], ['material_id' => $material->id]],
    ];

    $currentRevisions = [];
    foreach ($revisionHistories as $scenario => $history) {
        $experience = Experience::create(['user_id' => $owner->id, 'status' => Experience::STATUS_APPROVED]);
        foreach ($history as $index => $attributes) {
            $revision = createRevisionForApprovedList($experience, $index + 1, $attributes);
            recordApprovalForApprovedList($revision);
            $currentRevisions[$scenario] = $revision;
        }
    }

    $first = $currentRevisions['first match'];
    $second = $currentRevisions['second match with historical title'];
    $action = app(ListApprovedExperiences::class);
    $query = $action->execute(materialId: $material->id, workTypeId: $workType->id)->orderByDesc('id');

    $firstPage = (clone $query)->paginate(1, ['*'], 'page', 1);
    $secondPage = (clone $query)->paginate(1, ['*'], 'page', 2);

    expect($firstPage->total())->toBe(2)
        ->and($firstPage->lastPage())->toBe(2)
        ->and($firstPage->getCollection()->modelKeys())->toBe([$second->experience_id])
        ->and($secondPage->total())->toBe(2)
        ->and($secondPage->getCollection()->modelKeys())->toBe([$first->experience_id]);

    $matching = $action->execute(title: 'de pla', materialId: $material->id, workTypeId: $workType->id)->sole();

    expect($matching->id)->toBe($first->experience_id)
        ->and($matching->latestRevision->id)->toBe($first->id)
        ->and($matching->latestRevision->material->id)->toBe($material->id)
        ->and($matching->latestRevision->workType->id)->toBe($workType->id);
});

test('handles missing and omitted catalog filters when combining them', function () {
    $owner = User::factory()->create();
    $matching = Experience::create(['user_id' => $owner->id, 'status' => Experience::STATUS_APPROVED]);
    $revision = createRevisionForApprovedList($matching, 1);
    recordApprovalForApprovedList($revision);

    $other = Experience::create(['user_id' => $owner->id, 'status' => Experience::STATUS_APPROVED]);
    recordApprovalForApprovedList(createRevisionForApprovedList($other, 1, [
        'material_id' => Material::create(['name' => 'Acrílico', 'active' => true])->id,
        'work_type_id' => WorkType::create(['name' => 'Corte', 'active' => true])->id,
    ]));

    $materialId = $revision->material_id;
    $workTypeId = $revision->work_type_id;
    $missingMaterialId = (int) Material::max('id') + 1;
    $missingWorkTypeId = (int) WorkType::max('id') + 1;
    $action = app(ListApprovedExperiences::class);

    expect($action->execute(materialId: $missingMaterialId, workTypeId: $workTypeId)->get()->modelKeys())->toBe([])
        ->and($action->execute(materialId: $materialId, workTypeId: $missingWorkTypeId)->get()->modelKeys())->toBe([]);

    expect($action->execute(materialId: $materialId)->get()->modelKeys())->toBe([$matching->id])
        ->and($action->execute(materialId: $materialId, workTypeId: null)->get()->modelKeys())->toBe([$matching->id])
        ->and($action->execute(workTypeId: $workTypeId)->get()->modelKeys())->toBe([$matching->id])
        ->and($action->execute(materialId: null, workTypeId: $workTypeId)->get()->modelKeys())->toBe([$matching->id]);
});
