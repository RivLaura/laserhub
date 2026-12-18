<?php

/*
 * SCRUM-216 (commit 4) — Envío a moderación (<livewire:experience-form.submission>) y su montaje en
 * "Mis experiencias" (⚡show) y en "Editar experiencia" (⚡edit).
 * Las aserciones usan data-*, claves de error, base de datos y códigos de estado; no dependen del idioma.
 * Las fotos se crean igual que en ExperiencePhotosManageTest (scrum93Photo): archivo real en el disco falso
 * de config('photos.disk') y registro en la revisión.
 */

use App\Actions\Experiences\CreateRejectedExperienceCorrection;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\Photo;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake((string) config('photos.disk'));
});

function scrum216SubmitOwner(): User
{
    $user = User::factory()->create();
    $user->assignRole('usuario');

    return $user;
}

/** @return array{Experience, ExperienceRevision} */
function scrum216SubmitExperience(User $owner, string $status = Experience::STATUS_PENDING, bool $submitted = false): array
{
    $experience = Experience::create(['user_id' => $owner->id, 'status' => $status]);

    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => Material::firstOrCreate(['name' => 'MDF envío SCRUM-216'], ['active' => true])->id,
        'work_type_id' => WorkType::firstOrCreate(['name' => 'Grabado envío SCRUM-216'], ['active' => true])->id,
        'title' => 'Experiencia envío SCRUM-216',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
        'submitted_at' => $submitted ? now() : null,
    ]);

    return [$experience, $revision];
}

/** Foto con su archivo en el disco privado falso (mismo mecanismo que scrum93Photo). */
function scrum216SubmitPhoto(ExperienceRevision $revision, bool $withFile = true): Photo
{
    $directory = "experiences/{$revision->experience_id}/revisions/{$revision->id}";
    $path = $withFile
        ? (string) Storage::disk((string) config('photos.disk'))->putFileAs($directory, UploadedFile::fake()->image('resultado.jpg'), 'resultado.jpg')
        : "{$directory}/no-existe.jpg";

    return $revision->photos()->create([
        'path' => $path,
        'file_name' => 'resultado.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 2048,
        'display_order' => 1,
    ]);
}

function scrum216Submission(User $user, ExperienceRevision $revision, bool $isResubmission = false): Testable
{
    return Livewire::actingAs($user)->test('experience-form.submission', [
        'experienceId' => $revision->experience_id,
        'revisionId' => $revision->id,
        'isResubmission' => $isResubmission,
    ]);
}

/** @return array{Experience, ExperienceRevision, ExperienceRevision} */
function scrum217SubmissionCorrection(User $owner): array
{
    [$experience, $source] = scrum216SubmitExperience($owner, Experience::STATUS_REJECTED, submitted: true);
    $source->moderations()->create([
        'moderator_id' => User::factory()->create()->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Ampliar el resultado',
        'reviewed_at' => now(),
    ]);

    return [$experience, $source, app(CreateRejectedExperienceCorrection::class)->execute($owner, $source)];
}

// --- Confirmación ---

it('tiene el modal de confirmación y no envía nada sin confirmar', function () {
    $owner = scrum216SubmitOwner();
    [, $revision] = scrum216SubmitExperience($owner);
    scrum216SubmitPhoto($revision);

    $html = scrum216Submission($owner, $revision)->html();

    expect($html)->toContain('data-submission-open')
        ->and($html)->toContain(__('Enviar a revisión'), __('¿Enviar a revisión?'), __('Confirmar envío'))
        ->and($html)->not->toContain(__('Reenviar a revisión'))
        ->and($html)->toContain('data-modal="confirm-revision-submission"')
        ->and($html)->toMatch('/data-submission-confirm[^>]*wire:click="submit"|wire:click="submit"[^>]*data-submission-confirm/')
        ->and($html)->toContain('wire:loading.attr="disabled"')
        ->and($html)->not->toContain('data-submission-errors')
        ->and($revision->fresh()->submitted_at)->toBeNull();
});

// --- Errores de la Action ---

it('sin fotos muestra el error en photos y no envía', function () {
    $owner = scrum216SubmitOwner();
    [, $revision] = scrum216SubmitExperience($owner);

    $page = scrum216Submission($owner, $revision)
        ->call('submit')
        ->assertHasErrors(['photos'])
        ->assertDispatched('revision-submission-failed')
        ->assertNoRedirect();

    expect($revision->fresh()->submitted_at)->toBeNull()
        ->and($page->html())->toContain('data-error-key="photos"')
        ->and($page->html())->toContain('href="'.route('my-experiences.edit', ['experience' => $revision->experience_id, 'revision' => $revision->id]).'#fotografias"');
});

it('con una foto cuyo archivo no existe muestra el error en photos', function () {
    $owner = scrum216SubmitOwner();
    [, $revision] = scrum216SubmitExperience($owner);
    scrum216SubmitPhoto($revision, withFile: false);

    scrum216Submission($owner, $revision)
        ->call('submit')
        ->assertHasErrors(['photos'])
        ->assertNoRedirect();

    expect($revision->fresh()->submitted_at)->toBeNull();
});

it('con contenido vacío muestra el error en la clave del campo, sin enviar', function (string $field) {
    $owner = scrum216SubmitOwner();
    [, $revision] = scrum216SubmitExperience($owner);
    scrum216SubmitPhoto($revision);
    $revision->update([$field => '   ']);

    $page = scrum216Submission($owner, $revision)
        ->call('submit')
        ->assertHasErrors([$field])
        ->assertNoRedirect();

    expect($revision->fresh()->submitted_at)->toBeNull()
        ->and($page->html())->toContain('data-error-key="'.$field.'"')
        ->and($page->html())->not->toContain('data-photos-link');
})->with(['title', 'description', 'result']);

it('mantiene la corrección rechazada si le falta una foto válida propia', function (bool $missingFileRecord) {
    $owner = scrum216SubmitOwner();
    [$experience, $source, $correction] = scrum217SubmissionCorrection($owner);
    $originalPhoto = scrum216SubmitPhoto($source);
    if ($missingFileRecord) {
        scrum216SubmitPhoto($correction, withFile: false);
    }
    $original = $source->fresh()->getAttributes();
    $before = $correction->fresh()->getAttributes();

    $page = scrum216Submission($owner, $correction, isResubmission: true)
        ->call('submit')->assertHasErrors(['photos'])
        ->assertDispatched('revision-submission-failed')->assertNoRedirect();

    expect($page->html())->toContain(
        __('No se pudo reenviar a revisión:'),
        'data-error-key="photos"',
        'href="'.route('my-experiences.edit', ['experience' => $experience->id, 'revision' => $correction->id]).'#fotografias"',
    )->toMatch('/<div[^>]*id="revision-submission-errors"[^>]*role="alert"[^>]*tabindex="-1"/');
    expect($experience->fresh()->status)->toBe(Experience::STATUS_REJECTED)
        ->and($correction->fresh()->getAttributes())->toBe($before)
        ->and($source->fresh()->getAttributes())->toBe($original)
        ->and($source->moderations()->sole()->reason)->toBe('Ampliar el resultado');
    Storage::disk((string) config('photos.disk'))->assertExists($originalPhoto->path);
})->with(['solo foto histórica' => [false], 'archivo faltante en la corrección' => [true]]);

it('con una foto válida muestra los errores descriptivos de la corrección sin reenviarla', function (string $field) {
    $owner = scrum216SubmitOwner();
    [$experience, , $correction] = scrum217SubmissionCorrection($owner);
    scrum216SubmitPhoto($correction);
    $correction->update([$field => ' ']);

    $page = scrum216Submission($owner, $correction, isResubmission: true)
        ->call('submit')->assertHasErrors([$field])->assertNoRedirect();

    expect($page->html())->toContain('data-error-key="'.$field.'"')->not->toContain('data-photos-link');
    expect($correction->fresh()->submitted_at)->toBeNull()
        ->and($experience->fresh()->status)->toBe(Experience::STATUS_REJECTED);
})->with(['title', 'description', 'result']);

it('muestra el aviso de error con role alert y tabindex -1', function () {
    $owner = scrum216SubmitOwner();
    [, $revision] = scrum216SubmitExperience($owner);

    $html = scrum216Submission($owner, $revision)->call('submit')->html();

    expect($html)->toMatch('/<div[^>]*id="revision-submission-errors"[^>]*role="alert"[^>]*tabindex="-1"[^>]*data-submission-errors/');
});

// --- Éxito ---

it('envía, redirige al detalle con el aviso y el detalle refleja el nuevo estado', function () {
    $owner = scrum216SubmitOwner();
    [$experience, $revision] = scrum216SubmitExperience($owner);
    scrum216SubmitPhoto($revision);

    scrum216Submission($owner, $revision)
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirect(route('my-experiences.show', ['experience' => $experience->id, 'revision' => $revision->id]));

    expect($revision->fresh()->submitted_at)->not->toBeNull()
        ->and($experience->fresh()->status)->toBe(Experience::STATUS_PENDING)
        ->and(session('my-experience-notice'))->toBe('submitted');

    $html = $this->actingAs($owner)->get(route('my-experiences.show', ['experience' => $experience->id]))
        ->assertOk()
        ->getContent();

    expect($html)->toMatch('/role="status"\s+tabindex="-1"\s+data-notice="submitted"/')
        ->and($html)->toContain('data-status="in_review"')
        ->and($html)->toMatch('/<li[^>]*data-submitted="true"/')
        ->and($html)->not->toContain('data-action="edit"')
        ->and($html)->not->toContain('data-submission-open');
});

// --- Revisión que ya no es editable ---

it('no ofrece el envío de una revisión ya enviada y, si se fuerza, responde 403', function () {
    $owner = scrum216SubmitOwner();
    [$experience, $revision] = scrum216SubmitExperience($owner, submitted: true);
    scrum216SubmitPhoto($revision);

    $html = $this->actingAs($owner)->get(route('my-experiences.show', ['experience' => $experience->id]))->getContent();

    expect($html)->not->toContain('data-submission-open');

    scrum216Submission($owner, $revision)->call('submit')->assertForbidden();
});

it('responde 403 si después de montar aparece una versión nueva', function () {
    $owner = scrum216SubmitOwner();
    [$experience, $revision] = scrum216SubmitExperience($owner);
    scrum216SubmitPhoto($revision);
    $page = scrum216Submission($owner, $revision);

    $experience->revisions()->create([
        'version_number' => 2,
        'material_id' => $revision->material_id,
        'work_type_id' => $revision->work_type_id,
        'title' => 'Versión 2',
        'description' => 'Descripción',
        'result' => 'Resultado',
    ]);

    $page->call('submit')->assertForbidden();

    expect($revision->fresh()->submitted_at)->toBeNull();
});

it('responde 404 si la experiencia se borra después de montar', function () {
    $owner = scrum216SubmitOwner();
    [$experience, $revision] = scrum216SubmitExperience($owner);
    scrum216SubmitPhoto($revision);
    $page = scrum216Submission($owner, $revision);

    $experience->delete();

    $page->call('submit')->assertNotFound();

    expect($revision->fresh()->submitted_at)->toBeNull();
});

it('resuelve el reenvío por el estado persistido aunque el rótulo inicial sea de primer envío', function () {
    $owner = scrum216SubmitOwner();
    [$experience, , $correction] = scrum217SubmissionCorrection($owner);
    scrum216SubmitPhoto($correction);
    $page = scrum216Submission($owner, $correction);

    $page->call('submit')->assertHasNoErrors()->assertRedirect(route('my-experiences.show', [
        'experience' => $experience->id,
        'revision' => $correction->id,
    ]));
    expect($experience->fresh()->status)->toBe(Experience::STATUS_PENDING)
        ->and($correction->fresh()->submitted_at)->not->toBeNull()
        ->and(session('my-experience-notice'))->toBe('resubmitted');

    $page->call('submit')->assertForbidden();
});

it('protege los identificadores de la corrección en el componente de envío', function (string $property) {
    $owner = scrum216SubmitOwner();
    [, $source, $correction] = scrum217SubmissionCorrection($owner);
    $page = scrum216Submission($owner, $correction, isResubmission: true);

    expect(fn () => $page->set($property, $source->id + 10000))->toThrow(CannotUpdateLockedPropertyException::class);
    expect($correction->fresh()->submitted_at)->toBeNull();
})->with(['experienceId', 'revisionId']);

it('deniega el envío forzado de una revisión rechazada histórica, ajena o cruzada', function () {
    $owner = scrum216SubmitOwner();
    [$experience, $source, $correction] = scrum217SubmissionCorrection($owner);
    [, $otherRevision] = scrum216SubmitExperience($owner);

    scrum216Submission($owner, $source, isResubmission: true)->call('submit')->assertForbidden();
    scrum216Submission(scrum216SubmitOwner(), $correction, isResubmission: true)->call('submit')->assertNotFound();
    Livewire::actingAs($owner)->test('experience-form.submission', [
        'experienceId' => $experience->id,
        'revisionId' => $otherRevision->id,
    ])->call('submit')->assertNotFound();

    expect($correction->fresh()->submitted_at)->toBeNull();
});

it('revalida permiso y correo verificado al confirmar el reenvío', function (string $change) {
    $owner = scrum216SubmitOwner();
    [$experience, , $correction] = scrum217SubmissionCorrection($owner);
    scrum216SubmitPhoto($correction);
    $page = scrum216Submission($owner, $correction, isResubmission: true);

    match ($change) {
        'permiso' => $owner->syncRoles([]),
        'verificación' => $owner->forceFill(['email_verified_at' => null])->save(),
    };

    $page->call('submit')->assertForbidden();
    expect($experience->fresh()->status)->toBe(Experience::STATUS_REJECTED)
        ->and($correction->fresh()->submitted_at)->toBeNull();
})->with(['permiso', 'verificación']);

// --- Montaje en ⚡show y ⚡edit ---

it('monta el envío en el detalle y en la edición de un borrador pending editable', function () {
    $owner = scrum216SubmitOwner();
    [$experience, $revision] = scrum216SubmitExperience($owner);

    $this->actingAs($owner)->get(route('my-experiences.show', ['experience' => $experience->id]))
        ->assertOk()
        ->assertSeeLivewire('experience-form.submission');

    $this->actingAs($owner)->get(route('my-experiences.edit', ['experience' => $experience->id]))
        ->assertOk()
        ->assertSeeLivewire('experience-form.submission')
        ->assertSee('id="fotografias"', false)
        ->assertSee('href="'.route('my-experiences.show', ['experience' => $experience->id, 'revision' => $revision->id]).'"', false);
});

it('monta el reenvío de una corrección editable en el detalle y en el editor', function () {
    $owner = scrum216SubmitOwner();
    [$experience] = scrum217SubmissionCorrection($owner);

    $this->actingAs($owner)->get(route('my-experiences.show', ['experience' => $experience->id]))
        ->assertOk()
        ->assertSee('data-action="edit"', false)
        ->assertSeeLivewire('experience-form.submission')
        ->assertSee(__('Reenviar a revisión'))
        ->assertSee(__('¿Reenviar a revisión?'))
        ->assertSee(__('Confirmar reenvío'))
        ->assertSee(__('Se reenviarán los datos guardados. Guardá antes tus cambios pendientes. La revisión quedará bloqueada para edición al reenviarla.'));

    $this->actingAs($owner)->get(route('my-experiences.edit', ['experience' => $experience->id]))
        ->assertOk()
        ->assertSeeLivewire('experience-form.submission')
        ->assertSee(__('Confirmar reenvío'));
});

it('no monta el envío sin can_edit ni en una versión histórica', function () {
    $owner = scrum216SubmitOwner();
    [$experience, $v1] = scrum216SubmitExperience($owner, submitted: true);

    $this->actingAs($owner)->get(route('my-experiences.edit', ['experience' => $experience->id]))
        ->assertOk()
        ->assertDontSeeLivewire('experience-form.submission');

    // Nueva versión de una aprobada: la experiencia queda pending y la v2 es la vigente editable.
    $experience->update(['status' => Experience::STATUS_PENDING]);
    $experience->revisions()->create([
        'version_number' => 2,
        'material_id' => $v1->material_id,
        'work_type_id' => $v1->work_type_id,
        'title' => 'Versión 2 SCRUM-216',
        'description' => 'Descripción',
        'result' => 'Resultado',
    ]);

    $this->actingAs($owner)
        ->get(route('my-experiences.show', ['experience' => $experience->id, 'revision' => $v1->id]))
        ->assertOk()
        ->assertDontSeeLivewire('experience-form.submission');

    $this->actingAs($owner)->get(route('my-experiences.show', ['experience' => $experience->id]))
        ->assertOk()
        ->assertSeeLivewire('experience-form.submission');
});
