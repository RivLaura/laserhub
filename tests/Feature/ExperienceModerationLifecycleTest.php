<?php

use App\Actions\Experiences\CreateRejectedExperienceCorrection;
use App\Actions\Experiences\ResubmitApprovedExperience;
use App\Actions\Experiences\ResubmitRejectedExperience;
use App\Actions\Experiences\StorePhoto;
use App\Actions\Experiences\SubmitExperienceRevision;
use App\Actions\Experiences\UpdateExperienceRevision;
use App\Actions\Moderations\ApproveExperienceRevision;
use App\Actions\Moderations\ListPendingModerationRevisions;
use App\Actions\Moderations\RejectExperienceRevision;
use App\Models\Experience;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    Storage::fake('experience_photos');
});

test('complete moderation cycle preserves revision and moderation history', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');

    $material = Material::create([
        'name' => 'MDF',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado',
        'active' => true,
    ]);

    // Crear la experiencia y su primera revisión.
    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $firstRevision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Grabado original',
        'description' => 'Primera versión de la experiencia',
        'result' => 'Resultado original',
    ]);

    $queue = app(ListPendingModerationRevisions::class);

    // El borrador no debe aparecer en moderación.
    expect($queue->execute($moderator)->total())->toBe(0);

    app(StorePhoto::class)->execute(
        $owner,
        $firstRevision,
        UploadedFile::fake()->image('original.jpg')
    );

    // Primer envío.
    app(SubmitExperienceRevision::class)->execute(
        $owner,
        $firstRevision
    );

    expect($firstRevision->fresh()->submitted_at)->not->toBeNull()
        ->and($queue->execute($moderator)->total())->toBe(1);

    // Rechazo de la primera revisión.
    app(RejectExperienceRevision::class)->execute(
        $moderator,
        $firstRevision,
        'Es necesario corregir los resultados.'
    );

    expect($experience->fresh()->status)
        ->toBe(Experience::STATUS_REJECTED)
        ->and($firstRevision->moderations()->count())->toBe(1)
        ->and($queue->execute($moderator)->total())->toBe(0);

    // El propietario genera una nueva revisión.
    $correction = app(CreateRejectedExperienceCorrection::class)
        ->execute($owner, $firstRevision);

    expect($correction->version_number)->toBe(2)
        ->and($correction->submitted_at)->toBeNull()
        ->and($correction->photos()->count())->toBe(0)
        ->and($correction->moderations()->count())->toBe(0);

    $correction->update([
        'title' => 'Grabado corregido',
        'result' => 'Resultado mejorado',
    ]);

    app(StorePhoto::class)->execute(
        $owner,
        $correction,
        UploadedFile::fake()->image('corregido.jpg')
    );

    // Reenviar la revisión corregida.
    $resubmitted = app(ResubmitRejectedExperience::class)
        ->execute($owner, $correction);

    expect($resubmitted->submitted_at)->not->toBeNull()
        ->and($experience->fresh()->status)
        ->toBe(Experience::STATUS_PENDING)
        ->and($queue->execute($moderator)->total())->toBe(1)
        ->and($queue->execute($moderator)
            ->getCollection()->first()->id)->toBe($correction->id);

    // Aprobar la segunda revisión.
    app(ApproveExperienceRevision::class)->execute(
        $moderator,
        $correction
    );

    // Comprobar estado final e historial.
    expect($experience->fresh()->status)
        ->toBe(Experience::STATUS_APPROVED)
        ->and($experience->revisions()->count())->toBe(2)
        ->and($firstRevision->fresh()->title)->toBe('Grabado original')
        ->and($correction->fresh()->title)->toBe('Grabado corregido')
        ->and($firstRevision->moderations()->first()->decision)
        ->toBe(Experience::STATUS_REJECTED)
        ->and($correction->moderations()->first()->decision)
        ->toBe(Experience::STATUS_APPROVED)
        ->and($firstRevision->photos()->count())->toBe(1)
        ->and($correction->photos()->count())->toBe(1)
        ->and($queue->execute($moderator)->total())->toBe(0);
});

test('rejecting a new version does not republish the previous approval and preserves history', function () {
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');
    $reader = User::factory()->create();
    $reader->assignRole('usuario');

    $material = Material::create(['name' => 'MDF', 'active' => true]);
    $workType = WorkType::create(['name' => 'Grabado', 'active' => true]);
    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);
    $original = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Grabado original',
        'description' => 'Descripción original',
        'result' => 'Resultado original',
    ]);

    app(StorePhoto::class)->execute($owner, $original, UploadedFile::fake()->image('original.jpg'));
    app(SubmitExperienceRevision::class)->execute($owner, $original);
    app(ApproveExperienceRevision::class)->execute($moderator, $original, 'Resultado aprobado.');

    $approvedContent = $original->fresh()->getAttributes();
    $approval = $original->moderations()->sole()->getAttributes();
    expect($experience->fresh()->status)->toBe(Experience::STATUS_APPROVED);
    expect($approval)->toMatchArray([
        'experience_revision_id' => $original->id,
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_APPROVED,
    ]);

    $this->actingAs($reader);
    $listUrl = route('experiences.index');
    $detailUrl = route('experiences.show', $experience->id);
    $this->getJson($listUrl)
        ->assertOk()
        ->assertJsonPath('data.0.id', $experience->id)
        ->assertJsonPath('data.0.latest_revision.id', $original->id);
    $this->getJson($detailUrl)
        ->assertOk()
        ->assertJsonPath('revision.id', $original->id);

    $newRevision = app(ResubmitApprovedExperience::class)->execute($owner, $original, [
        'title' => 'Grabado actualizado',
    ]);
    expect($newRevision->version_number)->toBe(2)
        ->and($experience->fresh()->status)->toBe(Experience::STATUS_PENDING);
    $this->getJson($listUrl)->assertOk()->assertJsonCount(0, 'data');
    $this->getJson($detailUrl)->assertNotFound();

    $newRevision = app(UpdateExperienceRevision::class)->execute($owner, $newRevision, [
        'result' => 'Resultado de la nueva prueba',
    ]);
    app(StorePhoto::class)->execute($owner, $newRevision, UploadedFile::fake()->image('actualizada.jpg'));
    app(SubmitExperienceRevision::class)->execute($owner, $newRevision);

    $submittedContent = $newRevision->fresh()->getAttributes();
    expect($submittedContent['submitted_at'])->not->toBeNull()
        ->and($submittedContent['result'])->toBe('Resultado de la nueva prueba')
        ->and(app(ListPendingModerationRevisions::class)->execute($moderator)->getCollection()->sole()->id)
        ->toBe($newRevision->id);

    app(RejectExperienceRevision::class)->execute($moderator, $newRevision, 'Falta justificar el resultado.');

    expect($experience->fresh()->status)->toBe(Experience::STATUS_REJECTED)
        ->and($experience->revisions()->count())->toBe(2)
        ->and($original->fresh()->getAttributes())->toBe($approvedContent)
        ->and($newRevision->fresh()->getAttributes())->toBe($submittedContent)
        ->and($original->moderations()->sole()->getAttributes())->toBe($approval);
    expect($newRevision->moderations()->sole()->getAttributes())->toMatchArray([
        'experience_revision_id' => $newRevision->id,
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Falta justificar el resultado.',
    ]);
    $this->getJson($listUrl)->assertOk()->assertJsonCount(0, 'data');
    $this->getJson($detailUrl)->assertNotFound();
});
