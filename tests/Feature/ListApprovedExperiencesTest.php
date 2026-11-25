<?php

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
use Illuminate\Http\UploadedFile;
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
});

test('excludes historical approvals when the current revision has no decision', function () {
    $experience = Experience::create([
        'user_id' => User::factory()->create()->id,
        'status' => Experience::STATUS_APPROVED,
    ]);
    recordApprovalForApprovedList(createRevisionForApprovedList($experience, 1));
    createRevisionForApprovedList($experience, 2, ['submitted_at' => now()]);

    expect(app(ListApprovedExperiences::class)->execute()->whereKey($experience->id)->exists())->toBeFalse();
});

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

test('loads the current revision and both catalogs without queries per experience', function () {
    $owner = User::factory()->create();
    foreach ([1, 2, 3] as $index) {
        $experience = Experience::create([
            'user_id' => $owner->id,
            'status' => Experience::STATUS_APPROVED,
        ]);
        recordApprovalForApprovedList(createRevisionForApprovedList($experience, 1, ['title' => "Grabado {$index}"]));
    }

    $this->expectsDatabaseQueryCount(4);

    $results = app(ListApprovedExperiences::class)->execute()->get();

    expect($results)->toHaveCount(3);
    foreach ($results as $experience) {
        expect($experience->latestRevision->material->name)->toBe('MDF')
            ->and($experience->latestRevision->workType->name)->toBe('Grabado');
    }
});
