<?php

/*
 * SCRUM-216 (commit 2) — Pantalla "Mis experiencias" (pages::my-experiences.index, ruta my-experiences.index).
 * Las aserciones usan data-*, claves de error, href, base de datos y códigos de estado; no dependen del idioma.
 */

use App\Actions\Experiences\CreateRejectedExperienceCorrection;
use App\Actions\Experiences\ListOwnExperiences;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function scrum216ListAuthor(bool $verified = true): User
{
    $factory = User::factory();
    $user = ($verified ? $factory : $factory->unverified())->create();
    $user->assignRole('usuario');

    return $user;
}

/** @return array{Experience, ExperienceRevision} */
function scrum216ListExperience(User $owner, string $status, string $title, bool $submitted = false): array
{
    $material = Material::firstOrCreate(['name' => 'MDF SCRUM-216 listado'], ['active' => true]);
    $workType = WorkType::firstOrCreate(['name' => 'Grabado SCRUM-216 listado'], ['active' => true]);

    $experience = Experience::create(['user_id' => $owner->id, 'status' => $status]);

    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => $title,
        'description' => 'Descripción SCRUM-216',
        'result' => 'Resultado SCRUM-216',
        'submitted_at' => $submitted ? now() : null,
    ]);

    return [$experience, $revision];
}

/** @return list<int> */
function scrum216ListedIds(string $html): array
{
    preg_match_all('/data-experience-id="(\d+)"/', $html, $matches);

    return array_map('intval', $matches[1]);
}

it('muestra el rechazo de la revisión exacta y enlaza al control autorizado de corrección', function () {
    $owner = scrum216ListAuthor();
    [$experience, $revision] = scrum216ListExperience($owner, Experience::STATUS_REJECTED, 'Rechazo visible', submitted: true);
    $reviewedAt = now()->startOfSecond();
    $reason = "<script>motivo</script>\nSegunda línea";
    $observation = '<b>Observación</b>';
    $revision->moderations()->create([
        'moderator_id' => User::factory()->create()->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => $reason,
        'observation' => $observation,
        'reviewed_at' => $reviewedAt,
    ]);

    $detail = route('my-experiences.show', ['experience' => $experience->id, 'revision' => $revision->id]);
    $html = Livewire::actingAs($owner)->test('pages::my-experiences.index')->html();

    expect($html)->toContain(
        'data-rejected-revision="'.$revision->id.'"',
        'data-decision="rejected"',
        'Versión 1 rechazada',
        'datetime="'.$reviewedAt->toIso8601String().'"',
        e($reason),
        e($observation),
        'href="'.$detail.'#corregir"',
        'data-action="correct"',
        'data-action="view"',
    )->not->toContain($reason, $observation, 'data-action="edit"');
    expect($experience->revisions()->count())->toBe(1);
});

it('conserva el rechazo histórico en el listado sin ofrecer otra corrección', function (string $status, bool $submitted, ?string $observation) {
    $owner = scrum216ListAuthor();
    [$experience, $revision] = scrum216ListExperience($owner, Experience::STATUS_REJECTED, 'Rechazo histórico', submitted: true);
    $revision->moderations()->create([
        'moderator_id' => User::factory()->create()->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Ajustar grabado',
        'observation' => $observation,
        'reviewed_at' => now(),
    ]);
    $correction = app(CreateRejectedExperienceCorrection::class)->execute($owner, $revision);
    $experience->update(['status' => $status]);
    $correction->update(['submitted_at' => $submitted ? now() : null]);
    if ($status === Experience::STATUS_APPROVED) {
        $correction->moderations()->create([
            'moderator_id' => User::factory()->create()->id,
            'decision' => Experience::STATUS_APPROVED,
            'reviewed_at' => now(),
        ]);
    }

    $historyUrl = route('my-experiences.show', ['experience' => $experience->id, 'revision' => $revision->id]);
    $html = Livewire::actingAs($owner)->test('pages::my-experiences.index')->html();
    expect($html)->toContain('href="'.$historyUrl.'"', 'data-version="2"', 'data-rejected-revision="'.$revision->id.'"', 'Ajustar grabado', 'data-action="view"')
        ->not->toContain('data-action="correct"', 'data-rejection-observation');

    if ($submitted) {
        expect($html)->not->toContain('data-correction-in-progress', 'data-action="edit"');
    } else {
        expect($html)->toContain('data-correction-in-progress', 'data-action="edit"');
    }

    expect(str_contains($html, 'data-action="version"'))->toBe($status === Experience::STATUS_APPROVED);
})->with([
    'en preparación' => [Experience::STATUS_REJECTED, false, '   '],
    'reenviada' => [Experience::STATUS_PENDING, true, null],
    'aprobada' => [Experience::STATUS_APPROVED, true, ''],
]);

// --- Acceso ---

it('manda al visitante al login', function () {
    $this->get(route('my-experiences.index'))->assertRedirect(route('login'));
});

it('manda al no verificado a la verificación del correo', function () {
    $this->actingAs(scrum216ListAuthor(verified: false))
        ->get(route('my-experiences.index'))
        ->assertRedirect(route('verification.notice'));
});

it('responde 403 al verificado sin experiences.update-own', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('my-experiences.index'))
        ->assertForbidden();
});

it('responde 200 al autor verificado', function () {
    $this->actingAs(scrum216ListAuthor())
        ->get(route('my-experiences.index'))
        ->assertOk()
        ->assertSeeLivewire('pages::my-experiences.index');
});

// --- Contenido ---

it('lista solo las experiencias propias, sin las borradas ni las de otros', function () {
    $owner = scrum216ListAuthor();
    $other = scrum216ListAuthor();

    [$mine] = scrum216ListExperience($owner, Experience::STATUS_PENDING, 'Propia SCRUM-216');
    [$deleted] = scrum216ListExperience($owner, Experience::STATUS_PENDING, 'Borrada SCRUM-216');
    [$foreign] = scrum216ListExperience($other, Experience::STATUS_APPROVED, 'Ajena SCRUM-216', submitted: true);
    $deleted->delete();

    $html = Livewire::actingAs($owner)->test('pages::my-experiences.index')->html();

    expect(scrum216ListedIds($html))->toBe([$mine->id])
        ->and($html)->not->toContain('Ajena SCRUM-216')
        ->and($html)->not->toContain('Borrada SCRUM-216');
});

it('filtra por estado y vuelve a la página 1', function () {
    $owner = scrum216ListAuthor();
    [$pending] = scrum216ListExperience($owner, Experience::STATUS_PENDING, 'Pendiente SCRUM-216');
    [$approved] = scrum216ListExperience($owner, Experience::STATUS_APPROVED, 'Aprobada SCRUM-216', submitted: true);
    [$rejected] = scrum216ListExperience($owner, Experience::STATUS_REJECTED, 'Rechazada SCRUM-216', submitted: true);

    $page = Livewire::actingAs($owner)->test('pages::my-experiences.index')
        ->call('setPage', 2)
        ->set('status', 'approved');

    expect(scrum216ListedIds($page->html()))->toBe([$approved->id])
        ->and($page->instance()->getPage())->toBe(1);

    $page->set('status', 'rejected');
    expect(scrum216ListedIds($page->html()))->toBe([$rejected->id]);

    $page->set('status', '');
    expect(scrum216ListedIds($page->html()))->toEqualCanonicalizing([$pending->id, $approved->id, $rejected->id]);
});

it('busca por el título de la revisión vigente', function () {
    $owner = scrum216ListAuthor();
    [$match] = scrum216ListExperience($owner, Experience::STATUS_PENDING, 'Llavero de acrílico SCRUM-216');
    [$other] = scrum216ListExperience($owner, Experience::STATUS_PENDING, 'Taza de cerámica SCRUM-216');

    // La versión vigente cambió de título: se busca por el vigente, no por el anterior.
    $match->revisions()->create([
        'version_number' => 2,
        'material_id' => Material::first()->id,
        'work_type_id' => WorkType::first()->id,
        'title' => 'Cartel de MDF SCRUM-216',
        'description' => 'Descripción',
        'result' => 'Resultado',
    ]);

    $page = Livewire::actingAs($owner)->test('pages::my-experiences.index')->set('search', 'cartel');
    expect(scrum216ListedIds($page->html()))->toBe([$match->id]);

    $page->set('search', 'Llavero');
    expect(scrum216ListedIds($page->html()))->toBe([]);

    $page->set('search', 'taza');
    expect(scrum216ListedIds($page->html()))->toBe([$other->id]);
});

it('muestra el error de un estado inválido bajo el filtro y no lista nada', function () {
    $owner = scrum216ListAuthor();
    scrum216ListExperience($owner, Experience::STATUS_PENDING, 'Pendiente SCRUM-216');

    $page = Livewire::actingAs($owner)->test('pages::my-experiences.index')
        ->set('status', 'publicada')
        ->assertHasErrors(['status']);

    expect(scrum216ListedIds($page->html()))->toBe([])
        ->and($page->html())->toContain('data-flux-error');

    $page->set('status', '')->assertHasNoErrors(['status']);
    expect(scrum216ListedIds($page->html()))->toHaveCount(1);
});

it('acepta el estado inválido en la URL sin romper y lo muestra como error', function () {
    $owner = scrum216ListAuthor();

    Livewire::withQueryParams(['status' => 'publicada'])
        ->actingAs($owner)
        ->test('pages::my-experiences.index')
        ->assertOk()
        ->assertHasErrors(['status']);
});

it('pagina de a 15 y avanza a la página siguiente', function () {
    $owner = scrum216ListAuthor();

    foreach (range(1, 16) as $number) {
        scrum216ListExperience($owner, Experience::STATUS_PENDING, "Experiencia {$number} SCRUM-216");
    }

    $page = Livewire::actingAs($owner)->test('pages::my-experiences.index');
    $firstPage = scrum216ListedIds($page->html());

    expect($firstPage)->toHaveCount(15)
        ->and($page->html())->toContain('data-current-page="1"')
        ->and($page->html())->toContain('data-page-action="next"')
        ->and($page->html())->not->toContain('data-page-action="previous"');

    $page->call('nextPage');
    $secondPage = scrum216ListedIds($page->html());

    expect($secondPage)->toHaveCount(1)
        ->and(array_intersect($firstPage, $secondPage))->toBe([])
        ->and($page->html())->toContain('data-current-page="2"')
        ->and($page->html())->toContain('data-page-action="previous"')
        ->and($page->html())->not->toContain('data-page-action="next"');
});

it('no muestra la paginación con 15 o menos', function () {
    $owner = scrum216ListAuthor();
    scrum216ListExperience($owner, Experience::STATUS_PENDING, 'Única SCRUM-216');

    expect(Livewire::actingAs($owner)->test('pages::my-experiences.index')->html())
        ->not->toContain('data-pagination');
});

// --- Estados vacíos ---

it('muestra el estado vacío sin experiencias', function () {
    $html = Livewire::actingAs(scrum216ListAuthor())->test('pages::my-experiences.index')->html();

    expect($html)->toContain('data-empty')
        ->and($html)->not->toContain('data-empty-filtered')
        ->and($html)->toContain('href="'.route('my-experiences.create').'"');
});

it('muestra otro estado vacío cuando los filtros no encuentran nada y los limpia', function () {
    $owner = scrum216ListAuthor();
    [$pending] = scrum216ListExperience($owner, Experience::STATUS_PENDING, 'Pendiente SCRUM-216');

    $page = Livewire::actingAs($owner)->test('pages::my-experiences.index')->set('status', 'approved');

    expect($page->html())->toContain('data-empty-filtered')
        ->and($page->html())->not->toMatch('/data-empty(?!-filtered)/');

    $page->call('clearFilters')
        ->assertSet('status', '')
        ->assertSet('search', '');

    expect(scrum216ListedIds($page->html()))->toBe([$pending->id]);
});

// --- Acciones y marcas ---

it('ofrece Editar solo cuando can_edit es verdadero (borrador sí, enviada no)', function () {
    $owner = scrum216ListAuthor();
    [$draft] = scrum216ListExperience($owner, Experience::STATUS_PENDING, 'Borrador SCRUM-216');
    [$sent] = scrum216ListExperience($owner, Experience::STATUS_PENDING, 'Enviada SCRUM-216', submitted: true);

    $html = Livewire::actingAs($owner)->test('pages::my-experiences.index')->html();

    expect($html)->toContain('href="'.route('my-experiences.edit', ['experience' => $draft->id]).'"')
        ->and($html)->not->toContain('href="'.route('my-experiences.edit', ['experience' => $sent->id]).'"')
        ->and(substr_count($html, 'data-action="edit"'))->toBe(1);
});

it('ofrece Ver en cada tarjeta, apuntando al detalle propio de cada una', function () {
    $owner = scrum216ListAuthor();
    [$draft] = scrum216ListExperience($owner, Experience::STATUS_PENDING, 'Borrador SCRUM-216');
    [$sent] = scrum216ListExperience($owner, Experience::STATUS_PENDING, 'Enviada SCRUM-216', submitted: true);
    [$approved] = scrum216ListExperience($owner, Experience::STATUS_APPROVED, 'Aprobada SCRUM-216', submitted: true);

    $html = Livewire::actingAs($owner)->test('pages::my-experiences.index')->html();

    expect(substr_count($html, 'data-action="view"'))->toBe(3);

    foreach ([$draft, $sent, $approved] as $experience) {
        expect($html)->toMatch(
            '/data-experience-id="'.$experience->id.'".*?href="'.preg_quote(route('my-experiences.show', ['experience' => $experience->id]), '/').'"[^>]*data-action="view"/s'
        );
    }
});

it('marca el borrador como draft y la enviada como in_review', function () {
    $owner = scrum216ListAuthor();
    [$draft] = scrum216ListExperience($owner, Experience::STATUS_PENDING, 'Borrador SCRUM-216');
    [$sent] = scrum216ListExperience($owner, Experience::STATUS_PENDING, 'Enviada SCRUM-216', submitted: true);

    $html = Livewire::actingAs($owner)->test('pages::my-experiences.index')->html();

    expect($html)->toMatch('/data-experience-id="'.$draft->id.'".*?data-status="draft"/s')
        ->and($html)->toMatch('/data-experience-id="'.$sent->id.'".*?data-status="in_review"/s');
});

it('tiene un solo h1 y escapa el título', function () {
    $owner = scrum216ListAuthor();
    scrum216ListExperience($owner, Experience::STATUS_PENDING, '<script>alert(1)</script>');

    $html = Livewire::actingAs($owner)->test('pages::my-experiences.index')->html();

    expect(substr_count($html, '<h1'))->toBe(1)
        ->and($html)->not->toContain('<script>alert(1)</script>')
        ->and($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
});

it('muestra el aviso flash y vuelve a consultar el listado tras eliminar', function () {
    $owner = scrum216ListAuthor();
    [$deleted] = scrum216ListExperience($owner, Experience::STATUS_PENDING, 'Experiencia eliminada');
    [$remaining] = scrum216ListExperience($owner, Experience::STATUS_PENDING, 'Experiencia conservada');

    Livewire::actingAs($owner)
        ->test('my-experiences.delete-experience', ['experienceId' => $deleted->id])
        ->call('confirmDeletion')
        ->assertRedirect(route('my-experiences.index'));

    $notice = session('my-experience-notice');
    expect($notice)->toBe('deleted');

    // Reproduce el flash que llega al siguiente GET con la sesión del navegador.
    $result = $this->withSession([
        'my-experience-notice' => $notice,
        '_flash.old' => ['my-experience-notice'],
    ])->get(route('my-experiences.index'))
        ->assertOk()
        ->assertSee('La experiencia se eliminó correctamente.')
        ->assertSee('Experiencia conservada')
        ->assertDontSee('Experiencia eliminada');

    expect(scrum216ListedIds($result->getContent()))->toBe([$remaining->id]);

    $this->get(route('my-experiences.index'))->assertDontSee('La experiencia se eliminó correctamente.');
});

it('enlaza el flujo de la aprobada a su revisión exacta sin montar formularios en la tarjeta', function () {
    $owner = scrum216ListAuthor();
    [$approved, $revision] = scrum216ListExperience($owner, 'approved', 'Publicada', true);
    scrum216ListExperience($owner, 'pending', 'Borrador');

    $page = Livewire::actingAs($owner)->test('pages::my-experiences.index')
        ->assertSeeHtml('data-action="version"')
        ->assertSeeHtml(route('my-experiences.show', ['experience' => $approved->id, 'revision' => $revision->id]).'#nueva-version')
        ->assertSeeHtml('data-action="edit"')
        ->assertDontSeeHtml('data-approved-version');

    expect(substr_count($page->html(), 'data-action="version"'))->toBe(1);
});

it('separa borradores y experiencias en revisión en pestañas con su cantidad', function () {
    $owner = scrum216ListAuthor();
    [$draft] = scrum216ListExperience($owner, Experience::STATUS_PENDING, 'Borrador pestañas');
    [$sent] = scrum216ListExperience($owner, Experience::STATUS_PENDING, 'Enviada pestañas', submitted: true);
    [$approved] = scrum216ListExperience($owner, Experience::STATUS_APPROVED, 'Aprobada pestañas', submitted: true);

    expect(app(ListOwnExperiences::class)->statusCounts($owner))->toBe([
        'all' => 3, 'draft' => 1, 'in_review' => 1, 'approved' => 1, 'rejected' => 0,
    ]);

    $page = Livewire::actingAs($owner)->test('pages::my-experiences.index');
    expect($page->html())->toContain('data-status-tab="draft"', 'data-status-tab="in_review"', 'data-state-hint="draft"', 'data-state-hint="in_review"');

    $page->set('status', 'draft');
    expect(scrum216ListedIds($page->html()))->toBe([$draft->id]);

    $page->set('status', 'in_review');
    expect(scrum216ListedIds($page->html()))->toBe([$sent->id]);

    $page->set('status', 'pending');
    expect(scrum216ListedIds($page->html()))->toEqualCanonicalizing([$draft->id, $sent->id])
        ->and($approved->id)->not->toBeIn(scrum216ListedIds($page->html()));
});

it('muestra la primera foto de la versión vigente como portada de la tarjeta', function () {
    $owner = scrum216ListAuthor();
    [, $revision] = scrum216ListExperience($owner, Experience::STATUS_PENDING, 'Con portada');
    $photo = ['path' => 'foto.jpg', 'file_name' => 'foto.jpg', 'mime_type' => 'image/jpeg', 'file_size' => 128];
    $second = $revision->photos()->create($photo + ['display_order' => 2]);
    $first = $revision->photos()->create($photo + ['display_order' => 1]);

    $html = Livewire::actingAs($owner)->test('pages::my-experiences.index')->html();

    expect($html)->toContain('src="'.route('experience-photos.show', $first).'"')
        ->not->toContain('src="'.route('experience-photos.show', $second).'"');
});
