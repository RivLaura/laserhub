<?php

/*
 * SCRUM-216 (commit 3) — Detalle propio de una experiencia (pages::my-experiences.show, ruta my-experiences.show).
 * Las aserciones usan data-*, href, aria-current, base de datos y códigos de estado; no dependen del idioma.
 */

use App\Actions\Experiences\ListApprovedExperiences;
use App\Actions\Moderations\RejectExperienceRevision;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use App\Services\Ai\Knowledge\PublishableExperiences;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function scrum216ShowAuthor(bool $verified = true, bool $withRole = true): User
{
    $factory = User::factory();
    $user = ($verified ? $factory : $factory->unverified())->create();

    if ($withRole) {
        $user->assignRole('usuario');
    }

    return $user;
}

function scrum216ShowRevision(Experience $experience, int $version, string $title, bool $submitted): ExperienceRevision
{
    return $experience->revisions()->create([
        'version_number' => $version,
        'material_id' => Material::firstOrCreate(['name' => 'MDF SCRUM-216 detalle'], ['active' => true])->id,
        'work_type_id' => WorkType::firstOrCreate(['name' => 'Grabado SCRUM-216 detalle'], ['active' => true])->id,
        'title' => $title,
        'description' => "Descripción {$title}",
        'result' => "Resultado {$title}",
        'submitted_at' => $submitted ? now()->subDays(3 - $version) : null,
    ]);
}

/** Borrador editable de una sola versión. */
function scrum216ShowDraft(User $owner, string $title = 'Borrador SCRUM-216'): array
{
    $experience = Experience::create(['user_id' => $owner->id, 'status' => Experience::STATUS_PENDING]);

    return [$experience, scrum216ShowRevision($experience, 1, $title, submitted: false)];
}

/**
 * Rechazada con corrección: v1 enviada y rechazada (con parámetros, Hatch y una moderación) y v2 vigente sin enviar.
 *
 * @return array{Experience, ExperienceRevision, ExperienceRevision}
 */
function scrum216ShowCorrected(User $owner): array
{
    $experience = Experience::create(['user_id' => $owner->id, 'status' => Experience::STATUS_REJECTED]);
    $v1 = scrum216ShowRevision($experience, 1, 'Primera versión SCRUM-216', submitted: true);
    $v2 = scrum216ShowRevision($experience, 2, 'Segunda versión SCRUM-216', submitted: false);

    $v1->technicalParameters()->create(['name' => 'Potencia-v1', 'value' => '60', 'unit' => '%', 'value_type' => 'number', 'display_order' => 1]);
    $v2->technicalParameters()->create(['name' => 'Potencia-v2', 'value' => '70', 'unit' => '%', 'value_type' => 'number', 'display_order' => 1]);

    $hatch = $v1->hatchConfigurations()->create(['name' => 'Hatch-v1', 'display_order' => 1]);
    $hatch->hatchParameters()->create(['name' => 'Velocidad-v1', 'value' => '100', 'unit' => 'mm/s', 'value_type' => 'number', 'display_order' => 1]);

    $v1->moderations()->create([
        'moderator_id' => User::factory()->create()->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Ajustar la potencia del grabado',
        'observation' => 'Revisar el acabado de los bordes',
        'reviewed_at' => now()->subDay(),
    ]);

    return [$experience, $v1, $v2];
}

function scrum216ShowPage(User $user, Experience $experience, ?int $revision = null)
{
    // withQueryParams siempre: si no, el ?revision= de un render anterior del mismo test sigue activo.
    return Livewire::withQueryParams($revision === null ? [] : ['revision' => $revision])
        ->actingAs($user)
        ->test('pages::my-experiences.show', ['experience' => $experience->id]);
}

/** @return array{Experience, ExperienceRevision} */
function scrum217ShowRejected(User $owner, bool $withEarlierRevision = false): array
{
    $experience = $owner->experiences()->create(['status' => Experience::STATUS_REJECTED]);
    if ($withEarlierRevision) {
        scrum216ShowRevision($experience, 1, 'Revisión histórica', submitted: true);
    }
    $revision = scrum216ShowRevision($experience, $withEarlierRevision ? 2 : 1, 'Revisión rechazada', submitted: true);
    $revision->moderations()->create([
        'moderator_id' => User::factory()->create()->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Indicar el material utilizado',
        'reviewed_at' => now(),
    ]);

    return [$experience, $revision];
}

it('completa el circuito de corrección y reenvío y conserva cada rechazo para la siguiente corrección', function () {
    $owner = scrum216ShowAuthor();
    [$experience, $source] = scrum217ShowRejected($owner);
    $disk = Storage::fake((string) config('photos.disk'));
    $originalPath = "experiences/{$experience->id}/revisions/{$source->id}/foto-original.jpg";
    $disk->put($originalPath, 'contenido histórico');
    $source->technicalParameters()->create(['name' => 'Potencia', 'value' => '60', 'unit' => '%', 'value_type' => 'number', 'display_order' => 1]);
    $hatch = $source->hatchConfigurations()->create(['name' => 'Hatch original', 'display_order' => 1]);
    $hatch->hatchParameters()->create(['name' => 'Velocidad', 'value' => '100', 'unit' => 'mm/s', 'value_type' => 'number', 'display_order' => 1]);
    $photo = $source->photos()->create([
        'path' => $originalPath,
        'file_name' => 'foto-original.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 1000,
        'display_order' => 1,
    ]);
    $history = [$source->fresh()->getAttributes(), $source->moderations()->sole()->getAttributes(), $photo->fresh()->getAttributes()];
    $assertPrivate = function () use ($experience): void {
        expect(app(ListApprovedExperiences::class)->execute()->whereKey($experience->id)->exists())->toBeFalse()
            ->and(app(PublishableExperiences::class)->isPublishable($experience->fresh()))->toBeFalse();
    };
    $assertPrivate();

    $page = scrum216ShowPage($owner, $experience, $source->id);
    expect($page->html())->toContain('id="corregir"', 'data-action="correct"', 'data-correction-modal');
    $page->call('createCorrection')->assertHasNoErrors();

    $correction = $experience->latestRevision()->sole();
    $edit = route('my-experiences.edit', ['experience' => $experience->id, 'revision' => $correction->id]);
    $page->assertRedirect($edit);
    expect(session('my-experience-correction-revision'))->toBe($correction->id)
        ->and($correction->id)->not->toBe($source->id)
        ->and($correction->version_number)->toBe(2)
        ->and($correction->title)->toBe($source->title)
        ->and($correction->submitted_at)->toBeNull()
        ->and($correction->moderations()->count())->toBe(0)
        ->and($correction->photos()->count())->toBe(0)
        ->and($correction->technicalParameters()->sole()->value)->toBe('60')
        ->and($correction->hatchConfigurations()->sole()->name)->toBe('Hatch original')
        ->and($experience->fresh()->status)->toBe(Experience::STATUS_REJECTED);

    $this->withSession(['my-experience-correction-revision' => $correction->id, '_flash.old' => ['my-experience-correction-revision']])
        ->get($edit)->assertOk()->assertSee('data-correction-created', false)
        ->assertSee('data-correction-photo-requirement', false)
        ->assertSee('Cargá al menos una fotografía válida')
        ->assertDontSee('data-new-version-notice', false);
    $this->withSession(['my-experience-correction-revision' => $correction->id, '_flash.old' => ['my-experience-correction-revision']])
        ->get(route('my-experiences.edit', ['experience' => $experience->id, 'revision' => $source->id]))
        ->assertOk()->assertDontSee('data-correction-created', false)
        ->assertDontSee('data-correction-photo-requirement', false);
    $this->get($edit)->assertOk()->assertDontSee('data-correction-created', false)
        ->assertSee('data-correction-photo-requirement', false)
        ->assertSeeLivewire('experience-form.submission')
        ->assertSee('Corregir experiencia')
        ->assertSee('data-rejection-panel', false)
        ->assertSee('data-submission-checklist', false)
        ->assertSee('data-step="photos" data-step-state="missing"', false);
    $assertPrivate();

    $content = Livewire::actingAs($owner)->test('experience-form.revision-content', [
        'experienceId' => $experience->id,
        'revisionId' => $correction->id,
    ]);
    $content->set('material_id', '')->call('save')->assertHasErrors('material_id');
    $content->set('material_id', (string) $source->material_id)
        ->set('title', 'Título corregido')->set('material_color', 'Negro')
        ->call('save')->assertHasNoErrors();
    $editor = Livewire::withQueryParams(['revision' => (string) $correction->id])
        ->actingAs($owner)->test('pages::experiences.edit', ['experience' => $experience->id])
        ->assertStatus(200)
        ->assertSet('revisionId', $correction->id);
    $editor->set('parameters.0.value', '65')->call('saveParameters')->assertHasNoErrors();
    $editor->set('configurations.0.name', 'Hatch corregido')->call('saveConfigurations')->assertHasNoErrors();

    $submit = Livewire::actingAs($owner)->test('experience-form.submission', [
        'experienceId' => $experience->id,
        'revisionId' => $correction->id,
        'isResubmission' => true,
    ]);
    $submit->call('submit')->assertHasErrors('photos')->assertNoRedirect();
    expect($experience->fresh()->status)->toBe(Experience::STATUS_REJECTED)
        ->and($correction->fresh()->submitted_at)->toBeNull();

    Livewire::actingAs($owner)->test('experience-form.photos', [
        'experienceId' => $experience->id,
        'revisionId' => $correction->id,
        'canEdit' => true,
    ])->set('photos', [UploadedFile::fake()->image('corregida.jpg', 120, 80)])
        ->call('uploadPhotos')->assertHasNoErrors();
    $correctedPhoto = $correction->photos()->sole();
    $disk->assertExists([$originalPath, $correctedPhoto->path]);

    $detail = route('my-experiences.show', ['experience' => $experience->id, 'revision' => $correction->id]);
    $submit->call('submit')->assertHasNoErrors()->assertRedirect($detail);
    expect($experience->fresh()->status)->toBe(Experience::STATUS_PENDING)
        ->and($correction->fresh()->submitted_at)->not->toBeNull()
        ->and($correction->moderations()->count())->toBe(0)
        ->and(session('my-experience-notice'))->toBe('resubmitted');
    $this->get($detail)->assertOk()
        ->assertSee('data-notice="resubmitted"', false)
        ->assertSee('data-status="in_review"', false)
        ->assertSee('data-revision-id="'.$source->id.'"', false)
        ->assertDontSee('data-action="edit"', false)
        ->assertDontSee('data-decision="rejected"', false)
        ->assertDontSeeLivewire('experience-form.submission');
    $this->get($edit)->assertOk()->assertDontSeeLivewire('experience-form.submission')
        ->assertDontSee('data-correction-photo-requirement', false);
    $assertPrivate();

    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');
    app(RejectExperienceRevision::class)->execute($moderator, $correction, 'Revisar de nuevo el resultado');
    $secondRejection = $correction->moderations()->sole()->getAttributes();

    $nextPage = scrum216ShowPage($owner, $experience, $correction->id);
    expect($nextPage->html())->toContain('data-action="correct"', 'Revisar de nuevo el resultado');
    $nextPage->call('createCorrection')->assertHasNoErrors();
    $next = $experience->latestRevision()->sole();
    $nextPage->assertRedirect(route('my-experiences.edit', ['experience' => $experience->id, 'revision' => $next->id]));

    expect($next->version_number)->toBe(3)
        ->and($next->submitted_at)->toBeNull()
        ->and($next->photos()->count())->toBe(0)
        ->and($next->moderations()->count())->toBe(0)
        ->and($next->title)->toBe('Título corregido')
        ->and($next->material_color)->toBe('Negro')
        ->and($next->technicalParameters()->sole()->value)->toBe('65')
        ->and($next->hatchConfigurations()->sole()->name)->toBe('Hatch corregido')
        ->and($source->technicalParameters()->sole()->value)->toBe('60')
        ->and($source->hatchConfigurations()->sole()->name)->toBe('Hatch original')
        ->and([$source->fresh()->getAttributes(), $source->moderations()->sole()->getAttributes(), $photo->fresh()->getAttributes()])->toBe($history)
        ->and($correction->moderations()->sole()->getAttributes())->toBe($secondRejection);
    $disk->assertExists([$originalPath, $correctedPhoto->path]);
    $assertPrivate();
});

it('conserva el origen ante un segundo intento desde una pantalla obsoleta', function (bool $explicitSelector) {
    $owner = scrum216ShowAuthor();
    [$experience, $source] = scrum217ShowRejected($owner);
    $stalePage = scrum216ShowPage($owner, $experience, $explicitSelector ? $source->id : null);
    scrum216ShowPage($owner, $experience)->call('createCorrection')->assertHasNoErrors();

    $stalePage->call('createCorrection')->assertHasErrors('revision')->assertNoRedirect();

    expect($stalePage->html())->toContain(
        'data-correction-errors',
        __('experiences.correction_requires_current_revision'),
        'data-correction-latest-link',
        'href="'.route('my-experiences.show', $experience).'"',
    )->not->toContain('data-action="correct"');
    expect($experience->revisions()->count())->toBe(2);
})->with([false, true]);

it('rechaza llamadas directas desde una histórica, un borrador de corrección o una experiencia pendiente', function () {
    $owner = scrum216ShowAuthor();
    [$experience, $source] = scrum216ShowCorrected($owner);
    [$pending] = scrum216ShowDraft($owner);

    foreach ([[$experience, $source->id, 'revision'], [$experience, null, 'revision'], [$pending, null, 'experience']] as [$target, $revision, $error]) {
        $page = scrum216ShowPage($owner, $target, $revision);
        expect($page->html())->not->toContain('data-action="correct"');
        $page->call('createCorrection')->assertHasErrors($error)->assertNoRedirect();
    }

    expect($experience->revisions()->count())->toBe(2)
        ->and($pending->revisions()->count())->toBe(1);
});

it('protege los identificadores de escritura con Locked', function (string $property) {
    $owner = scrum216ShowAuthor();
    [$experience] = scrum217ShowRejected($owner);
    $page = scrum216ShowPage($owner, $experience);

    expect(fn () => $page->set($property, 987654))->toThrow(CannotUpdateLockedPropertyException::class);
    expect($experience->revisions()->count())->toBe(1);
})->with(['experience', 'correctionSourceRevisionId']);

it('impide reorientar una corrección mediante el selector público', function () {
    $owner = scrum216ShowAuthor();
    [$experience, $current] = scrum217ShowRejected($owner, withEarlierRevision: true);
    $historical = $experience->revisions()->where('version_number', 1)->sole();
    $page = scrum216ShowPage($owner, $experience, $historical->id)->set('revision', $current->id);
    expect($page->html())->not->toContain('data-action="correct"');
    $page->call('createCorrection')->assertNotFound();

    expect($experience->revisions()->count())->toBe(2);
});

it('rechaza un selector que apunta a una revisión de otra experiencia', function () {
    $owner = scrum216ShowAuthor();
    [$experience] = scrum217ShowRejected($owner);
    [, $otherRevision] = scrum217ShowRejected($owner);

    scrum216ShowPage($owner, $experience)->set('revision', $otherRevision->id)->assertNotFound();
    expect($experience->revisions()->count())->toBe(1);
});

it('revalida propiedad, existencia, verificación y permiso al confirmar la corrección', function (string $change, int $status) {
    $owner = scrum216ShowAuthor();
    [$experience] = scrum217ShowRejected($owner);
    $page = scrum216ShowPage($owner, $experience);

    match ($change) {
        'ajena' => $this->actingAs(scrum216ShowAuthor()),
        'eliminada' => $experience->delete(),
        'sin permiso' => $owner->syncRoles([]),
        'sin verificar' => $owner->forceFill(['email_verified_at' => null])->save(),
    };

    $page->call('createCorrection')->assertStatus($status);
    expect($experience->revisions()->count())->toBe(1);
})->with([
    ['ajena', 404],
    ['eliminada', 404],
    ['sin permiso', 403],
    ['sin verificar', 403],
]);

// --- Acceso ---

it('manda al visitante al login', function () {
    [$experience] = scrum216ShowDraft(scrum216ShowAuthor());

    $this->get(route('my-experiences.show', $experience))->assertRedirect(route('login'));
});

it('manda al no verificado a la verificación del correo', function () {
    $owner = scrum216ShowAuthor(verified: false);
    [$experience] = scrum216ShowDraft($owner);

    $this->actingAs($owner)->get(route('my-experiences.show', $experience))->assertRedirect(route('verification.notice'));
});

it('responde 403 al dueño verificado sin experiences.update-own', function () {
    $owner = scrum216ShowAuthor(withRole: false);
    [$experience] = scrum216ShowDraft($owner);

    $this->actingAs($owner)->get(route('my-experiences.show', $experience))->assertForbidden();
});

it('responde 200 al autor', function () {
    $owner = scrum216ShowAuthor();
    [$experience] = scrum216ShowDraft($owner);

    $this->actingAs($owner)->get(route('my-experiences.show', $experience))
        ->assertOk()
        ->assertSeeLivewire('pages::my-experiences.show');
});

it('responde 404 con una experiencia ajena', function () {
    [$foreign] = scrum216ShowDraft(scrum216ShowAuthor());

    $this->actingAs(scrum216ShowAuthor())->get(route('my-experiences.show', $foreign))->assertNotFound();
});

it('responde 404 con una experiencia borrada', function () {
    $owner = scrum216ShowAuthor();
    [$experience] = scrum216ShowDraft($owner);
    $experience->delete();

    $this->actingAs($owner)->get(route('my-experiences.show', ['experience' => $experience->id]))->assertNotFound();
});

it('responde 404 con una revisión de otra experiencia', function () {
    $owner = scrum216ShowAuthor();
    [$experience] = scrum216ShowDraft($owner);
    [, $otherRevision] = scrum216ShowDraft($owner, 'Otra SCRUM-216');

    $this->actingAs($owner)
        ->get(route('my-experiences.show', ['experience' => $experience->id, 'revision' => $otherRevision->id]))
        ->assertNotFound();
});

it('responde 404 con un identificador no numérico', function () {
    $this->actingAs(scrum216ShowAuthor())->get('/mis-experiencias/abc')->assertNotFound();
});

it('ignora un ?revision= no numérico y muestra la vigente', function () {
    $owner = scrum216ShowAuthor();
    [$experience] = scrum216ShowDraft($owner);

    $this->actingAs($owner)
        ->get(route('my-experiences.show', ['experience' => $experience->id]).'?revision=abc')
        ->assertOk()
        ->assertSee('data-version-line="latest"', false)
        ->assertDontSee('data-historical', false);
});

it('no le quita sus rutas a nueva ni a editar', function () {
    $owner = scrum216ShowAuthor();
    [$experience] = scrum216ShowDraft($owner);

    $this->actingAs($owner)->get('/mis-experiencias/nueva')
        ->assertOk()
        ->assertSeeLivewire('pages::experiences.create');

    $this->actingAs($owner)->get("/mis-experiencias/{$experience->id}/editar")
        ->assertOk()
        ->assertSeeLivewire('pages::experiences.edit');
});

// --- Vigente e histórica ---

it('muestra la vigente editable con Editar y sin la marca de histórica', function () {
    $owner = scrum216ShowAuthor();
    [$experience, $revision] = scrum216ShowDraft($owner);

    $html = scrum216ShowPage($owner, $experience)->html();

    expect($html)->toContain('href="'.route('my-experiences.edit', ['experience' => $experience->id, 'revision' => $revision->id]).'"')
        ->and(substr_count($html, 'data-action="edit"'))->toBe(1)
        ->and($html)->toContain('data-version-line="latest"')
        ->and($html)->toContain('data-status="draft"')
        ->and($html)->not->toContain('data-historical')
        ->and(substr_count($html, '<h1'))->toBe(1);
});

it('no ofrece Editar en la vigente cuando can_edit es falso (ya enviada)', function () {
    $owner = scrum216ShowAuthor();
    $experience = Experience::create(['user_id' => $owner->id, 'status' => Experience::STATUS_PENDING]);
    scrum216ShowRevision($experience, 1, 'Enviada SCRUM-216', submitted: true);

    $html = scrum216ShowPage($owner, $experience)->html();

    expect($html)->not->toContain('data-action="edit"')
        ->and($html)->not->toContain(route('my-experiences.edit', $experience))
        ->and($html)->toContain('data-status="in_review"')
        ->and($html)->not->toContain('data-historical');
});

it('muestra una versión histórica de solo lectura con enlace a la vigente y su propio contenido', function () {
    $owner = scrum216ShowAuthor();
    [$experience, $v1] = scrum216ShowCorrected($owner);

    $html = scrum216ShowPage($owner, $experience, $v1->id)->html();

    expect($html)->toContain('data-historical')
        ->and($html)->toContain('role="note"')
        ->and($html)->toContain('data-version-line="historical"')
        ->and($html)->toMatch('/href="'.preg_quote(route('my-experiences.show', $experience), '/').'"\s+data-latest-link/')
        ->and($html)->not->toContain('data-action="edit"')
        ->and($html)->not->toContain('data-actions')
        ->and($html)->toMatch('/<h1[^>]*>\s*Primera versión SCRUM-216\s*<\/h1>/')
        ->and($html)->toContain('Potencia-v1')
        ->and($html)->not->toContain('Potencia-v2');
});

it('muestra la vigente de una rechazada corregida con Editar, porque can_edit es verdadero', function () {
    $owner = scrum216ShowAuthor();
    [$experience] = scrum216ShowCorrected($owner);

    $html = scrum216ShowPage($owner, $experience)->html();

    expect($html)->toContain('data-action="edit"')
        ->and($html)->not->toContain('data-historical')
        ->and($html)->toMatch('/<h1[^>]*>\s*Segunda versión SCRUM-216\s*<\/h1>/')
        ->and($html)->toContain('Potencia-v2');
});

it('rotula la etiqueta como estado de la experiencia en la vigente y en la histórica', function () {
    $owner = scrum216ShowAuthor();
    [$experience, $v1] = scrum216ShowCorrected($owner);
    $labelled = '/<span data-experience-status-label[^>]*>.*?data-status="([a-z_]+)".*?<\/span>\s*<\/span>/s';

    foreach ([scrum216ShowPage($owner, $experience)->html(), scrum216ShowPage($owner, $experience, $v1->id)->html()] as $html) {
        expect(substr_count($html, 'data-experience-status-label'))->toBe(1)
            ->and(preg_match($labelled, $html, $match))->toBe(1)
            ->and($match[1])->toBe('rejected');
    }
});

it('distingue el estado de la experiencia de la decisión de la versión mostrada', function () {
    $owner = scrum216ShowAuthor();
    $moderator = User::factory()->create();
    $experience = Experience::create(['user_id' => $owner->id, 'status' => Experience::STATUS_APPROVED]);
    $v1 = scrum216ShowRevision($experience, 1, 'Rechazada v1 SCRUM-216', submitted: true);
    $v2 = scrum216ShowRevision($experience, 2, 'Aprobada v2 SCRUM-216', submitted: true);

    foreach ([[$v1, Experience::STATUS_REJECTED], [$v2, Experience::STATUS_APPROVED]] as [$revision, $decision]) {
        $revision->moderations()->create([
            'moderator_id' => $moderator->id,
            'decision' => $decision,
            'reviewed_at' => now(),
        ]);
    }

    $labelled = '/<span data-experience-status-label[^>]*>.*?data-status="([a-z_]+)".*?<\/span>\s*<\/span>/s';
    $decisions = static function (string $html): array {
        preg_match_all('/data-decision="([a-z_]+)"/', $html, $matches);

        return $matches[1];
    };

    $historical = scrum216ShowPage($owner, $experience, $v1->id)->html();
    $latest = scrum216ShowPage($owner, $experience)->html();

    expect($historical)->toContain('data-historical')
        ->and(preg_match($labelled, $historical, $historicalStatus))->toBe(1)
        ->and($historicalStatus[1])->toBe('approved')
        ->and($decisions($historical))->toBe(['rejected'])
        ->and($latest)->not->toContain('data-historical')
        ->and(preg_match($labelled, $latest, $latestStatus))->toBe(1)
        ->and($latestStatus[1])->toBe('approved')
        ->and($decisions($latest))->toBe(['approved']);
});

it('muestra el estado general según el envío de la vigente al consultar una histórica aprobada', function (bool $submitted, string $expectedStatus) {
    $owner = scrum216ShowAuthor();
    $experience = $owner->experiences()->create(['status' => Experience::STATUS_PENDING]);
    $v1 = scrum216ShowRevision($experience, 1, 'Primera versión aprobada', submitted: true);
    scrum216ShowRevision($experience, 2, 'Segunda versión vigente', $submitted);
    $v1->moderations()->create([
        'moderator_id' => User::factory()->create()->id,
        'decision' => Experience::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);
    $labelled = '/<span data-experience-status-label[^>]*>.*?data-status="([a-z_]+)".*?<\/span>\s*<\/span>/s';

    $historical = scrum216ShowPage($owner, $experience, $v1->id)->html();
    $latest = scrum216ShowPage($owner, $experience)->html();

    expect($historical)->toContain('data-historical', 'data-decision="approved"')
        ->not->toContain('data-action="edit"')
        ->not->toContain('data-submission-open')
        ->not->toContain('data-action="delete"')
        ->not->toContain('data-action="version"')
        ->and(preg_match($labelled, $historical, $historicalStatus))->toBe(1)
        ->and($historicalStatus[1])->toBe($expectedStatus);

    expect($latest)->toContain('data-version-line="latest"', 'data-action="delete"')
        ->not->toContain('data-action="version"')
        ->and(preg_match($labelled, $latest, $latestStatus))->toBe(1)
        ->and($latestStatus[1])->toBe($expectedStatus)
        ->and(str_contains($latest, 'data-action="edit"'))->toBe(! $submitted)
        ->and(str_contains($latest, 'data-submission-open'))->toBe(! $submitted);
})->with([
    'vigente en borrador' => [false, 'draft'],
    'vigente enviada' => [true, 'in_review'],
]);

// --- Historial, moderaciones, parámetros y fotos ---

it('muestra el historial en orden, con aria-current en la que se mira y la marca de vigente', function () {
    $owner = scrum216ShowAuthor();
    [$experience, $v1, $v2] = scrum216ShowCorrected($owner);
    $base = route('my-experiences.show', $experience);

    $html = scrum216ShowPage($owner, $experience, $v1->id)->html();

    preg_match_all('/<li[^>]*data-revision-id="(\d+)"/', $html, $matches);

    expect(array_map('intval', $matches[1]))->toBe([$v2->id, $v1->id])
        ->and($html)->toContain('href="'.$base.'?revision='.$v2->id.'"')
        ->and($html)->toMatch('/href="'.preg_quote($base.'?revision='.$v1->id, '/').'"\s+aria-current="page"/')
        ->and(substr_count($html, 'aria-current="page"'))->toBe(1)
        ->and($html)->toMatch('/data-revision-id="'.$v2->id.'"[^>]*data-latest/');
});

it('muestra el motivo y las observaciones de la revisión vigente rechazada', function () {
    $owner = scrum216ShowAuthor();
    $experience = $owner->experiences()->create(['status' => Experience::STATUS_REJECTED]);
    $revision = scrum216ShowRevision($experience, 1, 'Versión vigente rechazada', submitted: true);
    $revision->moderations()->create([
        'moderator_id' => User::factory()->create()->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Indicar el material utilizado',
        'observation' => 'Revisar los datos de la muestra',
        'reviewed_at' => now(),
    ]);

    $html = scrum216ShowPage($owner, $experience)->html();

    expect($html)->toContain('data-version-line="latest"', 'data-decision="rejected"', 'Indicar el material utilizado', 'Revisar los datos de la muestra');
});

it('conserva los datos del rechazo en la revisión histórica que se consulta', function (string $status, bool $submitted) {
    $owner = scrum216ShowAuthor();
    [$experience, $v1, $v2] = scrum216ShowCorrected($owner);
    $experience->update(['status' => $status]);
    $v2->update(['submitted_at' => $submitted ? now() : null]);

    if ($status === Experience::STATUS_APPROVED) {
        $v2->moderations()->create([
            'moderator_id' => User::factory()->create()->id,
            'decision' => Experience::STATUS_APPROVED,
            'reviewed_at' => now(),
        ]);
    }

    $historical = scrum216ShowPage($owner, $experience, $v1->id)->html();
    $latest = scrum216ShowPage($owner, $experience)->html();

    expect($historical)->toContain('data-version-line="historical"', 'data-decision="rejected"', 'Ajustar la potencia del grabado', 'Revisar el acabado de los bordes')
        ->toMatch('/data-decision="rejected".*?<time datetime="\d{4}-\d{2}-\d{2}T/s')
        ->not->toContain('data-decision="approved"');

    expect($latest)->toContain('data-version-line="latest"')
        ->not->toContain('Ajustar la potencia del grabado')
        ->not->toContain('Revisar el acabado de los bordes');

    if ($status === Experience::STATUS_APPROVED) {
        expect($latest)->toContain('data-decision="approved"')
            ->not->toContain('data-decision="rejected"');
    } else {
        expect($latest)->toContain('data-moderations-empty')
            ->not->toContain('data-decision=');
    }
})->with([
    'corrección en preparación' => [Experience::STATUS_REJECTED, false],
    'corrección reenviada' => [Experience::STATUS_PENDING, true],
    'corrección aprobada' => [Experience::STATUS_APPROVED, true],
]);

it('muestra los parámetros técnicos y Hatch de la revisión', function () {
    $owner = scrum216ShowAuthor();
    [$experience, $v1] = scrum216ShowCorrected($owner);
    $parameter = $v1->technicalParameters()->first();
    $configuration = $v1->hatchConfigurations()->first();

    $html = scrum216ShowPage($owner, $experience, $v1->id)->html();

    expect($html)->toContain('data-revision-parameters')
        ->and($html)->toContain('data-technical-parameter-id="'.$parameter->id.'"')
        ->and($html)->toContain('data-hatch-configuration-id="'.$configuration->id.'"')
        ->and($html)->toContain('Velocidad-v1');
});

it('muestra las fotos por la URL protegida, sin la ruta física', function () {
    $owner = scrum216ShowAuthor();
    [$experience, $revision] = scrum216ShowDraft($owner);
    $photo = $revision->photos()->create([
        'path' => 'experiences/ruta-fisica-secreta-216.jpg',
        'file_name' => 'foto.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 1000,
        'display_order' => 1,
    ]);

    $html = scrum216ShowPage($owner, $experience)->html();

    expect($html)->toContain('data-photo-id="'.$photo->id.'"')
        ->and($html)->toContain('src="'.route('experience-photos.show', $photo).'"')
        ->and($html)->not->toContain('ruta-fisica-secreta-216');
});

it('escapa el título de la revisión', function () {
    $owner = scrum216ShowAuthor();
    [$experience] = scrum216ShowDraft($owner, '<script>alert(1)</script>');

    $html = scrum216ShowPage($owner, $experience)->html();

    expect($html)->not->toContain('<script>alert(1)</script>')
        ->and($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
});

it('ofrece eliminar en la revisión vigente aun cuando una enviada no sea editable', function (bool $submitted) {
    $owner = scrum216ShowAuthor();
    $experience = $owner->experiences()->create(['status' => Experience::STATUS_PENDING]);
    scrum216ShowRevision($experience, 1, 'Vigente', $submitted);

    $page = scrum216ShowPage($owner, $experience)->assertSeeHtml('data-action="delete"');

    if ($submitted) {
        $page->assertDontSeeHtml('data-action="edit"')->assertDontSeeHtml('data-submission-open');
    } else {
        $page->assertSeeHtml('data-action="edit"')->assertSeeHtml('data-submission-open');
    }
})->with([false, true]);

it('oculta eliminar si la revisión es histórica o falta el permiso efectivo', function () {
    $owner = scrum216ShowAuthor();
    [$experience, $historical] = scrum216ShowCorrected($owner);

    scrum216ShowPage($owner, $experience, $historical->id)->assertDontSeeHtml('data-action="delete"');

    Role::findByName('usuario')->revokePermissionTo('experiences.delete-own');

    scrum216ShowPage($owner->fresh(), $experience)
        ->assertDontSeeHtml('data-action="delete"')
        ->assertSeeHtml('data-action="edit"');
});

it('presenta el flujo de versionado únicamente en la aprobada vigente del propietario', function () {
    $owner = scrum216ShowAuthor();
    $experience = $owner->experiences()->create(['status' => 'approved']);
    $previous = scrum216ShowRevision($experience, 1, 'Anterior', true);
    $current = scrum216ShowRevision($experience, 2, 'Vigente', true);

    scrum216ShowPage($owner, $experience, $current->id)
        ->assertSeeHtml('href="#nueva-version"')
        ->assertSeeHtml('x-show="editing"')
        ->assertSeeHtml('data-approved-version')
        ->assertSeeHtml('data-action="delete"');
    scrum216ShowPage($owner, $experience, $previous->id)
        ->assertDontSeeHtml('data-action="version"')
        ->assertDontSeeHtml('data-approved-version');
});
