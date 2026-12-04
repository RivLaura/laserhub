<?php

use App\Actions\Experiences\GetAdminExperienceModerationHistory;
use App\Actions\Experiences\GetApprovedExperienceDetail;
use App\Actions\Experiences\GetOwnExperienceDetail;
use App\Actions\Experiences\ListAdminExperiences;
use App\Actions\Experiences\ListApprovedExperiences;
use App\Actions\Moderations\GetModerationRevisionDetail;
use App\Actions\Moderations\ListPendingModerationRevisions;
use App\Models\Experience;
use App\Models\ExperienceEmbedding;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use App\Services\Ai\Knowledge\PublishableExperiences;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function scrum245DeleteFixture(string $status = 'pending', bool $submitted = false, bool $verified = true): Experience
{
    $factory = User::factory();
    $owner = ($verified ? $factory : $factory->unverified())->create();
    $owner->assignRole('usuario');
    $experience = $owner->experiences()->create(['status' => $status]);
    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'title' => 'Experiencia para eliminar',
        'description' => 'Descripción',
        'result' => 'Resultado',
        'material_id' => Material::create(['name' => 'MDF', 'active' => true])->id,
        'work_type_id' => WorkType::create(['name' => 'Corte', 'active' => true])->id,
        'submitted_at' => $submitted ? now() : null,
    ]);

    if ($status !== 'pending') {
        $revision->moderations()->create([
            'moderator_id' => User::factory()->create()->id, 'decision' => $status, 'reviewed_at' => now(),
        ]);
    }

    return $experience;
}

function scrum245DeleteComponent(User $actor, int $experienceId): Testable
{
    return Livewire::actingAs($actor)->test('my-experiences.delete-experience', ['experienceId' => $experienceId]);
}

it('muestra el disparador y la cancelación antes de confirmar sin escribir al montar', function () {
    $experience = scrum245DeleteFixture();
    $page = scrum245DeleteComponent($experience->user, $experience->id)
        ->assertSeeHtml('data-action="delete"')
        ->assertSeeHtml('data-experience-delete-modal')
        ->assertSeeHtmlInOrder(['data-experience-delete-cancel', 'data-experience-delete-confirm']);

    expect($page->html())->toMatch('/<button\b(?=[^>]*data-experience-delete-cancel)(?![^>]*wire:click)[^>]*>/')
        ->and($experience->fresh()->deleted_at)->toBeNull();
    expect(session('my-experience-notice'))->toBeNull();
});

it('confirma desde el componente y devuelve al listado en cada estado autorizado', function (string $status, bool $submitted) {
    $experience = scrum245DeleteFixture($status, $submitted);

    scrum245DeleteComponent($experience->user, $experience->id)
        ->call('confirmDeletion')
        ->assertRedirect(route('my-experiences.index'));

    expect(session('my-experience-notice'))->toBe('deleted')
        ->and($experience->fresh()->status)->toBe($status);
    $this->assertSoftDeleted($experience);
})->with([
    'borrador' => ['pending', false],
    'enviada' => ['pending', true],
    'aprobada' => ['approved', true],
    'rechazada' => ['rejected', true],
]);

it('rechaza montar el componente sin acceso al borrado', function (string $scenario, int $status) {
    $experience = scrum245DeleteFixture(verified: $scenario !== 'no verificado');
    $actor = $experience->user;
    $id = $experience->id;

    match ($scenario) {
        'sin permiso' => Role::findByName('usuario')->revokePermissionTo('experiences.delete-own'),
        'ajena' => $actor = User::factory()->create(),
        'inexistente' => $id += 100,
        'eliminada' => $experience->delete(),
        default => null,
    };

    scrum245DeleteComponent($actor, $id)->assertStatus($status);
})->with([
    ['sin permiso', 403], ['no verificado', 403], ['ajena', 404], ['inexistente', 404], ['eliminada', 404],
]);

it('bloquea el identificador y vuelve a autorizar una llamada directa', function () {
    $experience = scrum245DeleteFixture();
    $owner = $experience->user;
    $page = scrum245DeleteComponent($owner, $experience->id);

    expect(fn () => $page->set('experienceId', $experience->id + 100))
        ->toThrow(CannotUpdateLockedPropertyException::class);

    $page = scrum245DeleteComponent($owner, $experience->id);
    Role::findByName('usuario')->revokePermissionTo('experiences.delete-own');
    expect($owner->fresh()->can('experiences.delete-own'))->toBeFalse();

    $page->call('confirmDeletion')->assertForbidden();
    expect($experience->fresh()->deleted_at)->toBeNull();
});

it('responde 404 al confirmar una experiencia eliminada después del montaje', function () {
    $experience = scrum245DeleteFixture();
    $page = scrum245DeleteComponent($experience->user, $experience->id);
    $experience->delete();

    $page->call('confirmDeletion')->assertNotFound();
    expect(session('my-experience-notice'))->toBeNull();
});

it('informa el fallo o la cancelación de persistencia sin redirigir ni revelar detalles', function (bool $throws) {
    Exceptions::fake();
    $experience = scrum245DeleteFixture();
    $dispatcher = Experience::getEventDispatcher();
    Experience::setEventDispatcher(clone $dispatcher);

    try {
        Experience::deleting(function () use ($throws): bool {
            if ($throws) {
                throw new QueryException('sqlite', 'detalle interno', [], new RuntimeException('Fallo controlado'));
            }

            return false;
        });

        scrum245DeleteComponent($experience->user, $experience->id)
            ->call('confirmDeletion')
            ->assertHasErrors('deletion')
            ->assertSee('No pudimos eliminar la experiencia.')
            ->assertDontSee('detalle interno')
            ->assertNoRedirect();
    } finally {
        Experience::setEventDispatcher($dispatcher);
    }

    Exceptions::assertReported($throws ? QueryException::class : RuntimeException::class);
    expect($experience->fresh()->deleted_at)->toBeNull()
        ->and(session('my-experience-notice'))->toBeNull();
})->with([true, false]);

it('conserva el historial y excluye la aprobada de comunidad administración y fuentes publicables', function () {
    config(['ai.embeddings.auto_generate' => false]);
    $experience = scrum245DeleteFixture('approved', submitted: true);
    $approved = $experience->latestRevision()->sole();
    $approved->update(['version_number' => 2]);
    $historical = $experience->revisions()->create([
        ...$approved->getAttributes(), 'version_number' => 1,
    ]);
    $parameter = $historical->technicalParameters()->create([
        'name' => 'Potencia', 'value' => '50', 'value_type' => 'number', 'display_order' => 1,
    ]);
    $hatch = $historical->hatchConfigurations()->create(['name' => 'Relleno', 'display_order' => 1]);
    $hatchParameter = $hatch->hatchParameters()->create([
        'name' => 'Intervalo', 'value' => '0.1', 'value_type' => 'number', 'display_order' => 1,
    ]);
    $disk = Storage::fake((string) config('photos.disk'));
    $file = UploadedFile::fake()->image('resultado.jpg');
    $path = $disk->putFileAs("experiences/{$experience->id}/revisions/{$approved->id}", $file, $file->name);
    $photo = $approved->photos()->create([
        'path' => $path, 'file_name' => $file->name, 'mime_type' => 'image/jpeg',
        'file_size' => $file->getSize(), 'display_order' => 1,
    ]);
    $embedding = ExperienceEmbedding::query()->create([
        'experience_revision_id' => $approved->id, 'provider' => 'simulado', 'model' => 'sintético',
        'dimensions' => 3, 'vector' => [1.0, 0.0, 0.0], 'content_hash' => str_repeat('a', 64),
    ]);
    $records = [$approved, $historical, $parameter, $hatch, $hatchParameter, $approved->moderations()->sole(), $photo, $embedding];
    $before = array_map(fn ($record): array => $record->fresh()->getAttributes(), $records);
    $admin = User::factory()->create();
    $admin->assignRole('administrador');
    $publishable = app(PublishableExperiences::class);

    expect($publishable->query()->whereKey($experience->id)->exists())->toBeTrue();
    expect(app(ListApprovedExperiences::class)->execute()->whereKey($experience->id)->exists())->toBeTrue();

    scrum245DeleteComponent($experience->user, $experience->id)->call('confirmDeletion')
        ->assertRedirect(route('my-experiences.index'));

    expect(array_map(fn ($record): array => $record->fresh()->getAttributes(), $records))->toBe($before);
    $disk->assertExists($path);
    expect($publishable->query()->whereKey($experience->id)->exists())->toBeFalse();
    expect(app(ListApprovedExperiences::class)->execute()->whereKey($experience->id)->exists())->toBeFalse();
    expect(collect(app(ListAdminExperiences::class)->execute($admin)->items())->pluck('id'))->not->toContain($experience->id);
    expect(fn () => app(GetApprovedExperienceDetail::class)->execute($experience->id))->toThrow(ModelNotFoundException::class);
    expect(fn () => app(GetOwnExperienceDetail::class)->execute($experience->user, $experience->id))->toThrow(ModelNotFoundException::class);
    expect(fn () => app(GetAdminExperienceModerationHistory::class)->execute($admin, $experience->id))->toThrow(ModelNotFoundException::class);
    $this->actingAs($experience->user)->get(route('experience-photos.show', $photo))->assertNotFound();
});

it('retira una revisión enviada de la bandeja y del detalle de moderación', function () {
    $experience = scrum245DeleteFixture(submitted: true);
    $revision = $experience->latestRevision()->sole();
    $revision->photos()->create([
        'path' => 'resultado.jpg', 'file_name' => 'resultado.jpg', 'mime_type' => 'image/jpeg',
        'file_size' => 100, 'display_order' => 1,
    ]);
    $admin = User::factory()->create();
    $admin->assignRole('administrador');

    expect(app(ListPendingModerationRevisions::class)->execute($admin)->pluck('id'))->toContain($revision->id);

    scrum245DeleteComponent($experience->user, $experience->id)->call('confirmDeletion')
        ->assertRedirect(route('my-experiences.index'));

    expect(app(ListPendingModerationRevisions::class)->execute($admin)->pluck('id'))->not->toContain($revision->id);
    expect(fn () => app(GetModerationRevisionDetail::class)->execute($admin, $experience->id, $revision->id))
        ->toThrow(ModelNotFoundException::class);
});
