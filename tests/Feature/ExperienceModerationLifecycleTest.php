<?php

use App\Actions\Experiences\CreateRejectedExperienceCorrection;
use App\Actions\Experiences\ResubmitRejectedExperience;
use App\Actions\Experiences\StorePhoto;
use App\Actions\Experiences\SubmitExperienceRevision;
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
