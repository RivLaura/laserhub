<?php

use App\Actions\Moderations\ApproveExperienceRevision;
use App\Actions\Moderations\RejectExperienceRevision;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\Software;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake((string) config('photos.disk'));
});

function moderationRevisionPageAdministrator(): User
{
    return User::factory()->create()->assignRole('administrador');
}

/** @param array<string, mixed> $attributes */
function moderationRevisionPageRevision(array $attributes = [], ?Experience $experience = null): ExperienceRevision
{
    $experience ??= User::factory()->create(['name' => 'Autora de prueba'])->experiences()->create([
        'status' => Experience::STATUS_PENDING,
    ]);

    $revision = $experience->revisions()->create($attributes + [
        'version_number' => 1,
        'material_id' => Material::firstOrCreate(['name' => 'MDF de prueba'])->id,
        'work_type_id' => WorkType::firstOrCreate(['name' => 'Grabado de prueba'])->id,
        'title' => 'Pieza de prueba',
        'description' => 'Descripción de la pieza',
        'result' => 'Resultado documentado',
        'submitted_at' => now(),
    ]);

    $photo = $revision->photos()->create([
        'path' => "experiences/{$experience->id}/revisions/{$revision->id}/pieza.jpg",
        'file_name' => 'pieza.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 100,
        'alt_text' => 'Fotografía de la pieza',
        'display_order' => 1,
    ]);

    Storage::disk((string) config('photos.disk'))->put($photo->path, 'contenido de prueba');

    return $revision;
}

/** @return array{experience: int, revision: int} */
function moderationRevisionPageParameters(ExperienceRevision $revision): array
{
    return ['experience' => $revision->experience_id, 'revision' => $revision->id];
}

it('muestra la información completa de la revisión exacta y sus fotografías protegidas', function () {
    $historical = moderationRevisionPageRevision(['title' => 'Versión anterior']);
    $technology = LaserTechnology::create(['name' => 'Tecnología de prueba']);
    $machine = Machine::create([
        'laser_technology_id' => $technology->id,
        'name' => 'Máquina de prueba',
        'brand' => 'Marca de prueba',
        'nominal_power' => '20 W',
    ]);
    $software = Software::create(['name' => 'Software de prueba', 'version' => '2.1']);
    $revision = moderationRevisionPageRevision([
        'version_number' => 2,
        'machine_id' => $machine->id,
        'software_id' => $software->id,
        'observations' => 'Observación de la autora',
        'design_characteristics' => 'Diseño de prueba',
        'material_color' => 'Azul',
        'material_variant' => 'Laminado',
        'material_thickness' => 3,
        'material_thickness_unit' => 'mm',
    ], $historical->experience);
    $revision->technicalParameters()->create([
        'name' => 'Velocidad de prueba',
        'value' => '85',
        'unit' => 'mm/s',
        'value_type' => 'number',
        'observation' => 'Observación del parámetro',
    ]);
    $revision->hatchConfigurations()->create([
        'name' => 'Hatch de prueba',
        'observation' => 'Observación de Hatch',
    ])->hatchParameters()->create([
        'name' => 'Ángulo de prueba',
        'value' => '45',
        'unit' => 'grados',
        'value_type' => 'number',
    ]);

    $photo = $revision->photos()->firstOrFail();

    $this->actingAs(moderationRevisionPageAdministrator())
        ->get(route('administration.experiences.review', moderationRevisionPageParameters($revision)))
        ->assertOk()
        ->assertSee('href="'.route('administration.experiences.pending').'"', false)
        ->assertSee('datetime="'.$revision->submitted_at->toIso8601String().'"', false)
        ->assertSee('src="'.route('experience-photos.show', $photo).'"', false)
        ->assertSee('alt="Fotografía de la pieza"', false)
        ->assertSee('data-status="in_review"', false)
        ->assertSeeText([
            'Pieza de prueba', 'Autora de prueba', 'Descripción de la pieza', 'Resultado documentado',
            'Observación de la autora', 'Diseño de prueba', 'MDF de prueba', 'Azul', 'Laminado', 'mm',
            'Grabado de prueba', 'Tecnología de prueba', 'Máquina de prueba', '20 W', 'Software de prueba', '2.1',
            'Velocidad de prueba', '85 mm/s', 'Observación del parámetro', 'Hatch de prueba',
            'Observación de Hatch', 'Ángulo de prueba', '45 grados', 'Fotografía no disponible',
        ])
        ->assertDontSee([
            'Versión anterior', $photo->path, $revision->experience->user->email,
            route('experience-photos.show', $historical->photos()->firstOrFail()), 'data-moderations-empty',
        ]);
});

it('deniega el acceso directo a perfiles sin autorización efectiva', function (string $profile, int $status) {
    $revision = moderationRevisionPageRevision();
    $user = match ($profile) {
        'invitado' => null,
        'sin verificar' => User::factory()->unverified()->create()->assignRole('administrador'),
        'usuario' => User::factory()->create()->assignRole('usuario'),
        'sin rol' => User::factory()->create()->givePermissionTo('admin.access', 'experiences.moderate'),
        default => moderationRevisionPageAdministrator(),
    };

    if (in_array($profile, ['admin.access', 'experiences.moderate'], true)) {
        Role::findByName('administrador')->revokePermissionTo($profile);
    }

    if ($user !== null) {
        $this->actingAs($user);
    }

    $response = $this->get(route('administration.experiences.review', moderationRevisionPageParameters($revision)))
        ->assertStatus($status)
        ->assertDontSee($revision->title);

    if ($status === 302) {
        $response->assertRedirect(route($profile === 'invitado' ? 'login' : 'verification.notice'));
    }
})->with([
    ['invitado', 302], ['sin verificar', 302], ['usuario', 403], ['sin rol', 403],
    ['admin.access', 403], ['experiences.moderate', 403],
]);

it('devuelve 403 en una actualización Livewire tras revocar el permiso', function () {
    $administrator = moderationRevisionPageAdministrator();
    $revision = moderationRevisionPageRevision();
    $sessionKey = auth()->guard('web')->getName();
    $initial = $this->withSession([$sessionKey => $administrator->id])
        ->get(route('administration.experiences.review', moderationRevisionPageParameters($revision)))
        ->assertOk();
    preg_match('/\bwire:snapshot="([^"]+)"/', $initial->getContent(), $matches);
    expect($matches)->toHaveKey(1);
    $sessionCookie = $initial->getCookie(config('session.cookie'));
    expect($sessionCookie)->not->toBeNull();

    Role::findByName('administrador')->revokePermissionTo('experiences.moderate');
    $this->app['auth']->forgetGuards();

    $this->withCredentials()
        ->withCookie($sessionCookie->getName(), $sessionCookie->getValue())
        ->postJson(Livewire::getUpdateUri(), [
            'components' => [[
                'snapshot' => html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'),
                'updates' => [],
                'calls' => [['path' => '', 'method' => 'approve', 'params' => []]],
            ]],
        ], ['X-Livewire' => 'true'])
        ->assertForbidden()
        ->assertDontSee($revision->title);

    expect($revision->moderations()->count())->toBe(0);
});

it('devuelve 404 para identificadores cruzados o revisiones fuera de la bandeja', function (string $scenario) {
    $administrator = moderationRevisionPageAdministrator();
    $revision = moderationRevisionPageRevision();
    $parameters = moderationRevisionPageParameters($revision);

    match ($scenario) {
        'cruzada' => $parameters['experience'] = moderationRevisionPageRevision()->experience_id,
        'histórica' => moderationRevisionPageRevision(['version_number' => 2], $revision->experience),
        'borrador' => $revision->update(['submitted_at' => null]),
        'eliminada' => $revision->experience->delete(),
        'moderada' => $revision->moderations()->create([
            'moderator_id' => $administrator->id,
            'decision' => Experience::STATUS_REJECTED,
            'reason' => 'Decisión previa',
            'reviewed_at' => now(),
        ]),
        'inexistente' => $parameters['revision'] = $revision->id + 1000,
        'no numérica' => $parameters['revision'] = 'abc',
        'fuera de rango' => $parameters['revision'] = (string) PHP_INT_MAX.'0',
    };

    $this->actingAs($administrator)
        ->get(route('administration.experiences.review', $parameters))
        ->assertNotFound()
        ->assertDontSee($revision->title);
})->with(['cruzada', 'histórica', 'borrador', 'eliminada', 'moderada', 'inexistente', 'no numérica', 'fuera de rango']);

it('impide sustituir cada identificador de la revisión abierta', function (string $property) {
    $revision = moderationRevisionPageRevision();
    $other = moderationRevisionPageRevision();
    $page = Livewire::actingAs(moderationRevisionPageAdministrator())
        ->test('pages::administration.experiences.review', moderationRevisionPageParameters($revision));

    $replacement = $property === 'experienceId' ? $other->experience_id : $other->id;

    expect(fn () => $page->set($property, $replacement))->toThrow(CannotUpdateLockedPropertyException::class);
    expect($revision->moderations()->count())->toBe(0)
        ->and($other->moderations()->count())->toBe(0);
})->with(['experienceId', 'revisionId']);

it('modera la revisión exacta y vuelve a la bandeja con el resultado', function (string $method, string $status, ?string $reason, ?string $observation) {
    $revision = moderationRevisionPageRevision(['title' => 'Revisión que se va a decidir']);
    $other = moderationRevisionPageRevision(['title' => 'Otra revisión que sigue pendiente']);
    $administrator = moderationRevisionPageAdministrator();
    $form = $method === 'approve' ? 'approval' : 'rejection';
    $page = Livewire::actingAs($administrator)
        ->test('pages::administration.experiences.review', moderationRevisionPageParameters($revision))
        ->set($form.'.observation', $observation);

    if ($reason !== null) {
        $page->set('rejection.reason', $reason);
    }

    $page->call($method)
        ->assertHasNoErrors()
        ->assertRedirectToRoute('administration.experiences.pending');

    $decision = $revision->moderations()->sole();
    expect($decision->decision)->toBe($status)
        ->and($decision->reason)->toBe($reason === null ? null : trim($reason))
        ->and($decision->observation)->toBe($observation === null ? null : trim($observation))
        ->and($revision->experience->fresh()->status)->toBe($status)
        ->and($other->moderations()->count())->toBe(0);

    $this->get(route('administration.experiences.pending'))
        ->assertOk()
        ->assertSeeText(__('administration.experiences.review.'.$status))
        ->assertSeeText($other->title)
        ->assertDontSeeText($revision->title);
})->with([
    ['approve', Experience::STATUS_APPROVED, null, null],
    ['approve', Experience::STATUS_APPROVED, null, '  Observación de aprobación  '],
    ['reject', Experience::STATUS_REJECTED, '  Motivo de rechazo  ', null],
    ['reject', Experience::STATUS_REJECTED, str_repeat('m', 2000), str_repeat('o', 2000)],
]);

it('valida campos por modal y descarta sus datos y errores al cancelar', function (string $method, string $field, string $value, string $rule) {
    $revision = moderationRevisionPageRevision();
    $reset = $method === 'approve' ? 'resetApproval' : 'resetRejection';

    Livewire::actingAs(moderationRevisionPageAdministrator())
        ->test('pages::administration.experiences.review', moderationRevisionPageParameters($revision))
        ->set('rejection.reason', 'Motivo ingresado')
        ->set($field, $value)
        ->call($method)
        ->assertHasErrors([$field => $rule])
        ->call($reset)
        ->assertSet($field, null)
        ->assertHasNoErrors();

    expect($revision->moderations()->count())->toBe(0)
        ->and($revision->experience->fresh()->status)->toBe(Experience::STATUS_PENDING);
})->with([
    ['reject', 'rejection.reason', '', 'required'],
    ['reject', 'rejection.reason', '   ', 'required'],
    ['reject', 'rejection.reason', str_repeat('a', 2001), 'max'],
    ['reject', 'rejection.observation', str_repeat('a', 2001), 'max'],
    ['approve', 'approval.observation', str_repeat('a', 2001), 'max'],
]);

it('conserva la observación si falta el archivo y todavía permite rechazar', function () {
    $revision = moderationRevisionPageRevision();
    Storage::disk((string) config('photos.disk'))->delete($revision->photos()->firstOrFail()->path);

    Livewire::actingAs(moderationRevisionPageAdministrator())
        ->test('pages::administration.experiences.review', moderationRevisionPageParameters($revision))
        ->set('approval.observation', 'Texto que se conserva')
        ->call('approve')
        ->assertNoRedirect()
        ->assertHasErrors('approval.photos')
        ->assertSeeText(__('moderation.approval_available_photo_required'))
        ->assertSet('approval.observation', 'Texto que se conserva')
        ->call('resetApproval')
        ->set('rejection.reason', 'Falta la fotografía')
        ->call('reject')
        ->assertRedirectToRoute('administration.experiences.pending');

    expect($revision->moderations()->sole()->reason)->toBe('Falta la fotografía');
});

it('vuelve a la bandeja si apareció otra versión después de abrir la revisión', function () {
    $revision = moderationRevisionPageRevision();
    $page = Livewire::actingAs(moderationRevisionPageAdministrator())
        ->test('pages::administration.experiences.review', moderationRevisionPageParameters($revision));
    $newRevision = moderationRevisionPageRevision(['version_number' => 2], $revision->experience);

    $page->call('approve')->assertRedirectToRoute('administration.experiences.pending');

    $this->get(route('administration.experiences.pending'))
        ->assertSeeText(__('administration.experiences.review.unavailable'));

    expect($revision->moderations()->count())->toBe(0)
        ->and($newRevision->moderations()->count())->toBe(0);
});

it('preserva la decisión registrada después del precontrol y antes de la aprobación', function () {
    $revision = moderationRevisionPageRevision();
    $administrator = moderationRevisionPageAdministrator();
    $otherModerator = moderationRevisionPageAdministrator();
    $approve = app(ApproveExperienceRevision::class);

    $this->mock(ApproveExperienceRevision::class)
        ->shouldReceive('execute')
        ->once()
        ->andReturnUsing(function (User $actor, ExperienceRevision $target, ?string $observation) use ($otherModerator, $approve): void {
            app(RejectExperienceRevision::class)->execute($otherModerator, $target, 'La otra decisión prevalece');
            $approve->execute($actor, $target, $observation);
        });

    Livewire::actingAs($administrator)
        ->test('pages::administration.experiences.review', moderationRevisionPageParameters($revision))
        ->call('approve')
        ->assertRedirectToRoute('administration.experiences.pending');

    $this->get(route('administration.experiences.pending'))
        ->assertSeeText(__('administration.experiences.review.unavailable'));

    $decision = $revision->moderations()->sole();
    expect($decision->decision)->toBe(Experience::STATUS_REJECTED)
        ->and($decision->reason)->toBe('La otra decisión prevalece')
        ->and($decision->moderator_id)->toBe($otherModerator->id)
        ->and($revision->experience->fresh()->status)->toBe(Experience::STATUS_REJECTED);
});
