<?php

use App\Actions\Experiences\DeleteExperience;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\RolePermissionSeeder;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('owner can soft delete their experience', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $experience = Experience::create([
        'user_id' => $user->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $experienceId = $experience->id;

    app(DeleteExperience::class)->execute($user, $experience);

    expect(Experience::find($experienceId))->toBeNull();

    $this->assertSoftDeleted('experiences', [
        'id' => $experienceId,
    ]);

    expect(
        Experience::withTrashed()->find($experienceId)
    )->not->toBeNull();
});

test('user cannot delete an experience that belongs to another user', function () {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    expect(
        fn () => app(DeleteExperience::class)->execute(
            $otherUser,
            $experience
        )
    )->toThrow(AuthorizationException::class);

    $experience->refresh();

    expect($experience->deleted_at)->toBeNull();

    $this->assertDatabaseHas('experiences', [
        'id' => $experience->id,
        'user_id' => $owner->id,
    ]);
});

test('soft deleting an experience keeps its revisions', function () {
    $user = User::factory()->create();
    $user->assignRole('usuario');

    $material = Material::create([
        'name' => 'MDF',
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
        'title' => 'Experiencia de prueba',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);

    app(DeleteExperience::class)->execute($user, $experience);

    $this->assertSoftDeleted('experiences', [
        'id' => $experience->id,
    ]);

    $this->assertDatabaseHas('experience_revisions', [
        'id' => $revision->id,
        'experience_id' => $experience->id,
        'version_number' => 1,
    ]);
});


test('unverified users and owners without permission cannot delete', function () {
    $unverified = User::factory()->unverified()->create();
    $unverified->assignRole('usuario');

    $withoutRole = User::factory()->create();

    $firstExperience = Experience::create([
        'user_id' => $unverified->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $secondExperience = Experience::create([
        'user_id' => $withoutRole->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    expect(
        fn () => app(DeleteExperience::class)->execute(
            $unverified,
            $firstExperience
        )
    )->toThrow(AuthorizationException::class);

    expect(
        fn () => app(DeleteExperience::class)->execute(
            $withoutRole,
            $secondExperience
        )
    )->toThrow(AuthorizationException::class);

    $this->assertDatabaseHas('experiences', [
        'id' => $firstExperience->id,
        'deleted_at' => null,
    ]);

    $this->assertDatabaseHas('experiences', [
        'id' => $secondExperience->id,
        'deleted_at' => null,
    ]);
});
