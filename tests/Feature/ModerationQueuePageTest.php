<?php

use App\Actions\Experiences\CreateRejectedExperienceCorrection;
use App\Actions\Experiences\StorePhoto;
use App\Actions\Experiences\SubmitOwnExperienceRevision;
use App\Actions\Moderations\ListPendingModerationRevisions;
use App\Actions\Moderations\RejectExperienceRevision;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\Photo;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function moderationQueuePageAdministrator(): User
{
    return User::factory()->create()->assignRole('administrador');
}

/** @param array<string, mixed> $attributes */
function moderationQueuePageRevision(string $title, array $attributes = [], ?Experience $experience = null): ExperienceRevision
{
    $experience ??= User::factory()->create(['name' => 'Ana'])->experiences()->create([
        'status' => Experience::STATUS_PENDING,
    ]);

    return $experience->revisions()->create($attributes + [
        'version_number' => 1,
        'material_id' => Material::firstOrCreate(['name' => 'MDF de prueba'], ['active' => true])->id,
        'work_type_id' => WorkType::firstOrCreate(['name' => 'Grabado de prueba'], ['active' => true])->id,
        'title' => $title,
        'description' => 'Descripción privada de prueba',
        'result' => 'Resultado satisfactorio',
        'submitted_at' => now(),
    ]);
}

function moderationQueuePagePhoto(ExperienceRevision $revision, string $name = 'resultado', int $order = 1): Photo
{
    return $revision->photos()->create([
        'path' => "experiences/{$revision->experience_id}/revisions/{$revision->id}/{$name}.jpg",
        'file_name' => $name.'.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 100,
        'alt_text' => 'Foto de '.$name,
        'display_order' => $order,
    ]);
}

it('permite navegar entre las dos vistas administrativas', function () {
    $this->actingAs(moderationQueuePageAdministrator());

    $this->get(route('administration.experiences.pending'))
        ->assertOk()
        ->assertSee('href="'.route('administration.experiences.index').'"', false)
        ->assertSeeText(__('administration.experiences.all_experiences'))
        ->assertSeeText(__('administration.experiences.review_queue.title'))
        ->assertSeeText(__('administration.experiences.review_queue.empty'))
        ->assertDontSee(route('moderation.revisions.index'));

    $this->get(route('administration.experiences.index'))
        ->assertOk()
        ->assertSee('href="'.route('administration.experiences.pending').'"', false)
        ->assertDontSee('href="'.route('administration.index').'"', false);
});

it('deniega la bandeja antes de consultar a perfiles sin acceso', function (string $profile, int $status) {
    $this->mock(ListPendingModerationRevisions::class)->shouldNotReceive('execute', 'countEligible');

    $actor = match ($profile) {
        'visitante' => null,
        'sin verificar' => User::factory()->unverified()->create()->assignRole('administrador'),
        'usuario común' => User::factory()->create()->assignRole('usuario'),
        'permisos directos' => User::factory()->create()->givePermissionTo('admin.access', 'experiences.moderate'),
        default => moderationQueuePageAdministrator(),
    };

    if (in_array($profile, ['admin.access', 'experiences.moderate'], true)) {
        Role::findByName('administrador')->revokePermissionTo($profile);
    }

    if ($actor !== null) {
        $this->actingAs($actor);
    }

    $response = $this->get(route('administration.experiences.pending'))->assertStatus($status);

    if ($status === 302) {
        $response->assertRedirect(route($actor === null ? 'login' : 'verification.notice'));
    }
})->with([
    ['visitante', 302],
    ['sin verificar', 302],
    ['usuario común', 403],
    ['permisos directos', 403],
    ['admin.access', 403],
    ['experiences.moderate', 403],
]);

it('deniega la actualización real tras revocar el acceso de una sesión existente', function (string $loss) {
    $actor = moderationQueuePageAdministrator();
    $revision = moderationQueuePageRevision('Visible antes de revocar');
    moderationQueuePagePhoto($revision);
    $sessionKey = auth()->guard('web')->getName();
    $initial = $this->withSession([$sessionKey => $actor->id])
        ->get(route('administration.experiences.pending'))
        ->assertOk()
        ->assertSeeText($revision->title);
    preg_match('/\bwire:snapshot="([^"]+)"/', $initial->getContent(), $matches);
    expect($matches)->toHaveKey(1);
    $snapshot = html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');
    $sessionCookie = $initial->getCookie(config('session.cookie'));
    expect($sessionCookie)->not->toBeNull();

    match ($loss) {
        'rol' => $actor->removeRole('administrador'),
        'verificación' => $actor->forceFill(['email_verified_at' => null])->save(),
        default => Role::findByName('administrador')->revokePermissionTo($loss),
    };

    $this->app['auth']->forgetGuards();
    $this->mock(ListPendingModerationRevisions::class)->shouldNotReceive('execute', 'countEligible');

    $this->withCredentials()
        ->withCookie($sessionCookie->getName(), $sessionCookie->getValue())
        ->postJson(Livewire::getUpdateUri(), [
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => [],
                'calls' => [['path' => '', 'method' => 'nextPage', 'params' => []]],
            ]],
        ], ['X-Livewire' => 'true'])
        ->assertForbidden()
        ->assertSessionHas($sessionKey, $actor->id)
        ->assertJsonMissingPath('components')
        ->assertDontSee($revision->title);
})->with(['admin.access', 'experiences.moderate', 'rol', 'verificación']);

it('proyecta solo la revisión elegible y elige su portada por orden e identificador', function () {
    $actor = moderationQueuePageAdministrator();
    $historical = moderationQueuePageRevision('Histórica enviada');
    $historicalPhoto = moderationQueuePagePhoto($historical, 'histórica');
    $revision = moderationQueuePageRevision('Vigente <enviada>', [
        'version_number' => 2,
        'submitted_at' => '2026-11-23 12:34:00',
    ], $historical->experience);

    $orderedLater = moderationQueuePagePhoto($revision, 'otra', 5);
    $cover = moderationQueuePagePhoto($revision, 'portada');
    $tied = moderationQueuePagePhoto($revision, 'empate');

    $draft = moderationQueuePageRevision('Borrador pendiente', ['submitted_at' => null]);
    $deleted = moderationQueuePageRevision('Experiencia eliminada');
    $moderated = moderationQueuePageRevision('Revisión con decisión');
    foreach ([$draft, $deleted, $moderated] as $excluded) {
        moderationQueuePagePhoto($excluded);
    }
    $deleted->experience->delete();
    $moderated->moderations()->create([
        'moderator_id' => $actor->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Resultado incompleto',
        'reviewed_at' => now(),
    ]);

    $ineligible = moderationQueuePageRevision('Enviada sin foto admitida');
    moderationQueuePagePhoto($ineligible)->update(['file_size' => 0]);
    $approved = $actor->experiences()->create(['status' => Experience::STATUS_APPROVED]);
    $actor->experiences()->create(['status' => Experience::STATUS_REJECTED]);
    $actor->experiences()->create(['status' => Experience::STATUS_APPROVED])->delete();
    $actor->experiences()->create(['status' => Experience::STATUS_REJECTED])->delete();

    $eligible = app(ListPendingModerationRevisions::class)->execute($actor);
    expect($eligible->total())->toBe(1)
        ->and($eligible->items()[0]->id)->toBe($revision->id);

    foreach (['administration.experiences.pending', 'administration.experiences.index'] as $route) {
        $html = $this->actingAs($actor)->get(route($route))->assertOk()->getContent();
        assertModerationTotals($html, ['pending' => '1', 'approved' => '1', 'rejected' => '1']);

        $dom = new DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new DOMXPath($dom);
        $tabs = '//nav[@aria-label="'.__('administration.experiences.navigation').'"]';
        expect($xpath->query($tabs.'//a[@aria-current="page"]')->length)->toBe(1)
            ->and($xpath->query($tabs.'//a[@href="'.route($route).'" and @aria-current="page"]')->length)->toBe(1);
    }

    $filtered = $this->get(route('administration.experiences.index', [
        'status' => 'approved', 'search' => 'Sin coincidencias', 'submitted' => '1', 'sort_by' => 'id', 'page' => 2,
    ]))->assertOk()->getContent();
    assertModerationTotals($filtered, ['pending' => '1', 'approved' => '1', 'rejected' => '1']);
    expect($filtered)->not->toContain('wire:key="experience-row-'.$approved->id.'"');

    $this->actingAs($actor)->get(route('administration.experiences.pending'))
        ->assertOk()
        ->assertSeeText($revision->title)
        ->assertSeeText('Ana')
        ->assertSeeText('MDF de prueba')
        ->assertSeeText('Grabado de prueba')
        ->assertSee('wire:key="pending-review-'.$revision->experience_id.'-'.$revision->id.'"', false)
        ->assertSee('href="'.route('administration.experiences.review', [
            'experience' => $revision->experience_id,
            'revision' => $revision->id,
        ]).'"', false)
        ->assertSee('datetime="'.$revision->submitted_at->toIso8601String().'"', false)
        ->assertSee('src="'.route('experience-photos.show', $cover).'"', false)
        ->assertSee('alt="Foto de portada"', false)
        ->assertSee('data-version="2"', false)
        ->assertSeeText('Versión 2 · nueva versión')
        ->assertSee('data-photo-count="3"', false)
        ->assertSeeText('3 fotografías')
        ->assertDontSeeText([$historical->title, $draft->title, $deleted->title, $moderated->title, $ineligible->title])
        ->assertDontSee([
            route('experience-photos.show', $historicalPhoto),
            route('experience-photos.show', $orderedLater),
            route('experience-photos.show', $tied),
            $cover->path,
            $revision->description,
        ])
        ->assertDontSeeHtml('<enviada>');
});

/**
 * @param  array{pending: string, approved: string, rejected: string}  $expected
 */
function assertModerationTotals(string $html, array $expected): void
{
    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);

    foreach ($expected as $key => $total) {
        expect($xpath->evaluate('normalize-space(//dd[@data-experience-total="'.$key.'"])'))->toBe($total);
    }
}

it('pagina quince revisiones por fecha e identificador y recupera la primera página si se achica la bandeja', function () {
    $date = now()->subDay();

    foreach (range(1, 15) as $number) {
        $revision = moderationQueuePageRevision("Envío igual {$number}.", ['submitted_at' => $date]);
        moderationQueuePagePhoto($revision);
    }

    $oldest = moderationQueuePageRevision('Envío más antiguo', ['submitted_at' => $date->copy()->subDay()]);
    moderationQueuePagePhoto($oldest);

    $page = Livewire::actingAs(moderationQueuePageAdministrator())
        ->test('pages::administration.experiences.pending')
        ->assertSeeHtmlInOrder(['Envío más antiguo', 'Envío igual 1.', 'Envío igual 2.', 'Envío igual 14.'])
        ->assertDontSeeText('Envío igual 15.')
        ->assertSeeText('Página 1 de 2');

    assertModerationTotals($page->html(), ['pending' => '16', 'approved' => '0', 'rejected' => '0']);

    $page->call('nextPage')
        ->assertSeeText('Envío igual 15.')
        ->assertDontSeeText('Envío más antiguo')
        ->assertSeeText('Página 2 de 2');

    assertModerationTotals($page->html(), ['pending' => '16', 'approved' => '0', 'rejected' => '0']);

    $oldest->experience->delete();

    $page->call('$refresh')
        ->assertSet('paginators.page', 1)
        ->assertSeeHtmlInOrder(['Envío igual 1.', 'Envío igual 15.'])
        ->assertDontSeeText(__('administration.experiences.review_queue.empty'));
});

it('reporta un error de consulta y permite recuperar la bandeja al reintentar', function () {
    Exceptions::fake();
    $actor = moderationQueuePageAdministrator();
    $failure = new QueryException('testing', 'select detalle_interno from experience_revisions', [], new RuntimeException('fallo simulado'));
    $action = $this->mock(ListPendingModerationRevisions::class);
    $action->shouldReceive('execute')->once()->with($actor, 15)->ordered()->andThrow($failure);
    $action->shouldReceive('execute')->once()->with($actor, 15)->ordered()
        ->andReturn(new LengthAwarePaginator([], 0, 15, 1));

    Livewire::actingAs($actor)->test('pages::administration.experiences.pending')
        ->assertSeeText(__('administration.experiences.review_queue.read_error'))
        ->assertSeeText(__('administration.retry'))
        ->assertDontSee('detalle_interno')
        ->assertDontSeeText(__('administration.experiences.review_queue.empty'))
        ->call('$refresh')
        ->assertSeeText(__('administration.experiences.review_queue.empty'))
        ->assertDontSeeText(__('administration.experiences.review_queue.read_error'));

    Exceptions::assertReported(fn (QueryException $exception): bool => $exception === $failure);
});

it('incorpora solo la corrección reenviada y la retira después de su moderación', function () {
    Storage::fake('experience_photos');
    $actor = moderationQueuePageAdministrator();
    $original = moderationQueuePageRevision('Versión rechazada original');
    $owner = $original->experience->user->assignRole('usuario');
    app(RejectExperienceRevision::class)->execute($actor, $original, 'Requiere correcciones');
    $correction = app(CreateRejectedExperienceCorrection::class)->execute($owner, $original);
    $correction->update(['title' => 'Corrección reenviada']);
    app(StorePhoto::class)->execute($owner, $correction, UploadedFile::fake()->image('correccion.jpg'));

    $page = Livewire::actingAs($actor)->test('pages::administration.experiences.pending')
        ->assertDontSeeText('Corrección reenviada')
        ->assertSeeText(__('administration.experiences.review_queue.empty'));

    $sent = app(SubmitOwnExperienceRevision::class)->execute($owner, $correction);

    $page->call('$refresh')
        ->assertSeeText('Corrección reenviada')
        ->assertDontSeeText($original->title)
        ->assertSeeHtml('wire:key="pending-review-'.$sent->experience_id.'-'.$sent->id.'"');

    app(RejectExperienceRevision::class)->execute($actor, $sent, 'Aún requiere revisión');

    $page->call('$refresh')
        ->assertDontSeeText('Corrección reenviada')
        ->assertSeeText(__('administration.experiences.review_queue.empty'));
});

it('deniega el conteo de elegibles a un actor sin autorización para moderar', function () {
    $actor = User::factory()->create()->assignRole('usuario');

    expect(fn () => app(ListPendingModerationRevisions::class)->countEligible($actor))
        ->toThrow(AuthorizationException::class);
});
