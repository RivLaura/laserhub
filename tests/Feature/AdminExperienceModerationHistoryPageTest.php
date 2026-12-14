<?php

use App\Actions\Experiences\GetAdminExperienceModerationHistory;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    config(['ai.embeddings.auto_generate' => false]);
    $this->seed(RolePermissionSeeder::class);
});

function adminModerationHistoryPageActor(): User
{
    return User::factory()->create()->assignRole('administrador');
}

function adminModerationHistoryPageRevision(Experience $experience, int $version): ExperienceRevision
{
    return $experience->revisions()->create([
        'version_number' => $version,
        'title' => 'Experiencia de prueba',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
        'material_id' => Material::firstOrCreate(['name' => 'MDF'])->id,
        'work_type_id' => WorkType::firstOrCreate(['name' => 'Grabado'])->id,
    ]);
}

/** @return array{raw: string, data: array<string, mixed>} */
function adminModerationHistoryPageSnapshot(string $html): array
{
    preg_match_all('/\bwire:snapshot="([^"]+)"/', $html, $matches);

    foreach ($matches[1] as $attribute) {
        $raw = html_entity_decode($attribute, ENT_QUOTES, 'UTF-8');
        $snapshot = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);

        if (($snapshot['memo']['name'] ?? null) === 'pages::administration.experiences.history') {
            return ['raw' => $raw, 'data' => $snapshot['data']];
        }
    }

    throw new RuntimeException('No se encontró el snapshot de trazabilidad.');
}

it('protege el historial antes de consultar datos de moderación', function (string $profile, int $status) {
    $this->mock(GetAdminExperienceModerationHistory::class)->shouldNotReceive('execute');

    $actor = match ($profile) {
        'visitante' => null,
        'sin verificar' => User::factory()->unverified()->create()->assignRole('administrador'),
        'autor' => User::factory()->create()->assignRole('usuario'),
        'sin rol' => User::factory()->create()->givePermissionTo('admin.access', 'experiences.moderate'),
        default => adminModerationHistoryPageActor(),
    };
    $owner = $profile === 'autor' ? $actor : User::factory()->create();
    $experience = $owner->experiences()->create(['status' => Experience::STATUS_PENDING]);

    if (in_array($profile, ['admin.access', 'experiences.moderate'], true)) {
        Role::findByName('administrador')->revokePermissionTo($profile);
    }

    if ($actor !== null) {
        $this->actingAs($actor);
    }

    $response = $this->get(route('administration.experiences.history', $experience->id))->assertStatus($status);

    if ($status === 302) {
        $response->assertRedirect(route($actor === null ? 'login' : 'verification.notice'));
    }
})->with([
    ['visitante', 302],
    ['sin verificar', 302],
    ['autor', 403],
    ['sin rol', 403],
    ['admin.access', 403],
    ['experiences.moderate', 403],
]);

it('deniega una actualización Livewire después de revocar el permiso', function () {
    $actor = adminModerationHistoryPageActor();
    $experience = User::factory()->create()->experiences()->create(['status' => Experience::STATUS_PENDING]);
    $sessionKey = auth()->guard('web')->getName();
    $initial = $this->withSession([$sessionKey => $actor->id])
        ->get(route('administration.experiences.history', $experience->id))
        ->assertOk();
    $snapshot = adminModerationHistoryPageSnapshot($initial->getContent());
    $sessionCookie = $initial->getCookie(config('session.cookie'));
    expect($sessionCookie)->not->toBeNull();

    Role::findByName('administrador')->revokePermissionTo('experiences.moderate');
    $this->app['auth']->forgetGuards();
    $this->mock(GetAdminExperienceModerationHistory::class)->shouldNotReceive('execute');

    $this->withCredentials()
        ->withCookie($sessionCookie->getName(), $sessionCookie->getValue())
        ->postJson(Livewire::getUpdateUri(), [
            'components' => [[
                'snapshot' => $snapshot['raw'],
                'updates' => [],
                'calls' => [['path' => '', 'method' => '$refresh', 'params' => []]],
            ]],
        ], ['X-Livewire' => 'true'])
        ->assertForbidden()
        ->assertSessionHas($sessionKey, $actor->id)
        ->assertJsonMissingPath('components');
});

it('protege el identificador de experiencia contra modificaciones Livewire', function () {
    $experience = User::factory()->create()->experiences()->create(['status' => Experience::STATUS_PENDING]);
    $other = User::factory()->create()->experiences()->create(['status' => Experience::STATUS_PENDING]);
    $page = Livewire::actingAs(adminModerationHistoryPageActor())
        ->test('pages::administration.experiences.history', ['experience' => (string) $experience->id]);

    expect(fn () => $page->set('experienceId', $other->id))->toThrow(CannotUpdateLockedPropertyException::class);
});

it('muestra las decisiones exactas durante la corrección y conserva la atribución histórica', function () {
    config(['app.display_timezone' => 'America/Argentina/Buenos_Aires']);

    $administrator = adminModerationHistoryPageActor();
    $moderator = User::factory()->create(['name' => 'Julia', 'last_name' => 'Moderadora'])->assignRole('administrador');
    $owner = User::factory()->create()->assignRole('usuario');
    $experience = $owner->experiences()->create(['status' => Experience::STATUS_REJECTED]);
    $first = adminModerationHistoryPageRevision($experience, 1);
    $second = adminModerationHistoryPageRevision($experience, 2);
    $other = $owner->experiences()->create(['status' => Experience::STATUS_REJECTED]);
    $unrelated = adminModerationHistoryPageRevision($other, 1);
    $reviewedAt = Carbon::parse('2026-11-23T02:40:00Z')->timezone(date_default_timezone_get());
    $reason = '<script>motivo</script>';
    $observation = '<img src=x onerror=observacion>';
    $first->update(['submitted_at' => $reviewedAt->copy()->subDay()]);
    $first->moderations()->create([
        'moderator_id' => $moderator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => $reason,
        'observation' => $observation,
        'reviewed_at' => $reviewedAt,
    ]);
    $unrelated->moderations()->create([
        'moderator_id' => $administrator->id,
        'decision' => Experience::STATUS_REJECTED,
        'reason' => 'Motivo de otra experiencia',
        'reviewed_at' => $reviewedAt,
    ]);
    $moderator->removeRole('administrador');

    $url = route('administration.experiences.history', $experience->id);
    $firstMarker = 'data-revision-id="'.$first->id.'" data-revision-position="historical"';
    $secondMarker = 'data-revision-id="'.$second->id.'" data-revision-position="current"';
    $this->actingAs($administrator);

    foreach ([Experience::STATUS_REJECTED, Experience::STATUS_PENDING] as $status) {
        $experience->update(['status' => $status]);

        if ($status === Experience::STATUS_PENDING) {
            $second->update(['submitted_at' => $reviewedAt->copy()->addHour()]);
        }

        $response = $this->get($url)->assertOk()
            ->assertSeeText('Experiencia #'.$experience->id)
            ->assertSeeText('Revisión '.$first->id.' · Versión 1')
            ->assertSeeText('Rechazo')
            ->assertSeeText('Julia Moderadora')
            ->assertSeeText('22/11/2026 23:40')
            ->assertSee('datetime="2026-11-22T23:40:00-03:00"', false)
            ->assertSee('data-experience-status="'.$status.'"', false)
            ->assertSee($firstMarker, false)
            ->assertSee($reason)
            ->assertSee($observation)
            ->assertDontSee($reason, false)
            ->assertDontSee($observation, false)
            ->assertDontSee($secondMarker, false)
            ->assertDontSee('Motivo de otra experiencia');

        expect(adminModerationHistoryPageSnapshot($response->getContent())['data'])->toBe(['experienceId' => $experience->id]);
    }

    $second->moderations()->create([
        'moderator_id' => $administrator->id,
        'decision' => Experience::STATUS_APPROVED,
        'observation' => 'Observación de aprobación existente',
        'reviewed_at' => $reviewedAt->copy()->addDay(),
    ]);
    $experience->update(['status' => Experience::STATUS_APPROVED]);

    $this->get($url)->assertOk()
        ->assertSee('href="'.route('administration.experiences.index').'"', false)
        ->assertSee('data-experience-status="approved"', false)
        ->assertSeeInOrder([$secondMarker, $firstMarker], false)
        ->assertSeeText('Revisión '.$second->id.' · Versión 2')
        ->assertSeeText('Aprobación')
        ->assertSeeText('Observación de aprobación existente')
        ->assertSee($reason)
        ->assertDontSee('wire:submit="approve"', false)
        ->assertDontSee('wire:submit="reject"', false)
        ->assertDontSee('approve-revision')
        ->assertDontSee('reject-revision');

    $this->actingAs($owner)
        ->get(route('my-experiences.show', ['experience' => $experience->id, 'revision' => $first->id]))
        ->assertOk()->assertSee($reason)->assertSee($observation)->assertDontSeeText('Julia Moderadora');

    $this->get(route('my-experiences.show', $experience->id))
        ->assertOk()->assertDontSeeText('Observación de aprobación existente');

    $this->getJson(route('experiences.own.show', $experience->id))->assertOk()
        ->assertJsonPath('revision.moderations.0.observation', 'Observación de aprobación existente')
        ->assertJsonMissingPath('revision.moderations.0.moderator_id');

    $this->getJson(route('experiences.show', $experience->id))->assertOk()
        ->assertJsonPath('revision.id', $second->id)
        ->assertJsonMissingPath('revision.moderations');
});

it('muestra un estado vacío para una experiencia sin decisiones ni revisión vigente', function () {
    $experience = User::factory()->create()->experiences()->create(['status' => Experience::STATUS_PENDING]);

    $this->actingAs(adminModerationHistoryPageActor())
        ->get(route('administration.experiences.history', $experience->id))
        ->assertOk()
        ->assertSeeText(__('administration.experiences.no_revision'))
        ->assertSeeText(__('administration.experiences.history.empty'));
});

it('responde 404 para una experiencia ausente o eliminada', function (bool $deleted) {
    $experience = User::factory()->create()->experiences()->create(['status' => Experience::STATUS_PENDING]);

    if ($deleted) {
        $experience->delete();
    }

    $this->actingAs(adminModerationHistoryPageActor())
        ->get(route('administration.experiences.history', $deleted ? $experience->id : $experience->id + 1))
        ->assertNotFound()
        ->assertDontSeeText(__('administration.experiences.history.read_error'));
})->with([false, true]);

it('rechaza identificadores inválidos o fuera del rango entero antes de consultar', function (string $id) {
    $this->mock(GetAdminExperienceModerationHistory::class)->shouldNotReceive('execute');

    $this->actingAs(adminModerationHistoryPageActor())
        ->get(route('administration.experiences.history', $id))
        ->assertNotFound();
})->with(['0', '-1', 'abc', (string) PHP_INT_MAX.'0']);

it('muestra un error recuperable sin detalles internos y permite reintentar', function () {
    Exceptions::fake();
    $actor = adminModerationHistoryPageActor();
    $experience = User::factory()->create()->experiences()->create(['status' => Experience::STATUS_PENDING]);
    $failure = new QueryException('testing', 'select detalle_interno from moderations', [], new RuntimeException('fallo interno simulado'));
    $action = $this->mock(GetAdminExperienceModerationHistory::class);
    $action->shouldReceive('execute')->once()->with($actor, $experience->id)->ordered()->andThrow($failure);
    $action->shouldReceive('execute')->once()->with($actor, $experience->id)->ordered()->andReturn([
        'experience' => ['id' => $experience->id, 'status' => Experience::STATUS_PENDING],
        'latest_revision' => null,
        'decisions' => [],
    ]);

    Livewire::actingAs($actor)->test('pages::administration.experiences.history', ['experience' => (string) $experience->id])
        ->assertSeeText(__('administration.experiences.history.read_error'))
        ->assertSeeText(__('administration.retry'))
        ->assertDontSee('detalle_interno')
        ->assertDontSee('fallo interno simulado')
        ->assertDontSeeText(__('administration.experiences.history.empty'))
        ->call('$refresh')
        ->assertSeeText(__('administration.experiences.history.empty'))
        ->assertDontSeeText(__('administration.experiences.history.read_error'));

    Exceptions::assertReported(fn (QueryException $exception): bool => $exception === $failure);
});
