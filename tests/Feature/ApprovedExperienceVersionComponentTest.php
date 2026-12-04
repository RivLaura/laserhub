<?php

use App\Actions\Experiences\ListApprovedExperiences;
use App\Actions\Experiences\ResubmitApprovedExperience;
use App\Models\ExperienceRevision;
use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\Software;
use App\Models\User;
use App\Models\WorkType;
use App\Services\Ai\Knowledge\PublishableExperiences;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake((string) config('photos.disk'));
});

function scrum245Approved(): ExperienceRevision
{
    $user = User::factory()->create();
    $user->assignRole('usuario');
    $revision = $user->experiences()->create(['status' => 'approved'])->revisions()->create([
        'version_number' => 1,
        'submitted_at' => now(),
        'title' => 'Publicada',
        'description' => 'Descripción',
        'result' => 'Resultado',
        'material_id' => Material::create(['name' => 'MDF', 'active' => true])->id,
        'work_type_id' => WorkType::create(['name' => 'Corte', 'active' => true])->id,
        'laser_technology_id' => LaserTechnology::create(['name' => 'CO2', 'active' => true])->id,
        'material_thickness' => '3.500',
        'material_thickness_unit' => 'mm',
        'observations' => 'Observaciones',
    ]);
    $revision->moderations()->create([
        'moderator_id' => User::factory()->create()->id, 'decision' => 'approved', 'reviewed_at' => now(),
    ]);

    return $revision;
}

function scrum245Version(ExperienceRevision $revision, ?User $actor = null, ?int $experienceId = null): Testable
{
    return Livewire::actingAs($actor ?? $revision->experience->user)->test('experience-form.revision-content', [
        'experienceId' => $experienceId ?? $revision->experience_id, 'revisionId' => $revision->id, 'versioning' => true,
    ]);
}

function scrum245VersionPhoto(ExperienceRevision $revision): string
{
    $file = UploadedFile::fake()->image('resultado.jpg');
    $path = Storage::disk((string) config('photos.disk'))->putFileAs(
        "experiences/{$revision->experience_id}/revisions/{$revision->id}", $file, $file->name,
    );
    $revision->photos()->create([
        'path' => $path, 'file_name' => $file->name, 'mime_type' => 'image/jpeg',
        'file_size' => $file->getSize(), 'display_order' => 1,
    ]);

    return $path;
}

it('abre la confirmación sin escribir y conserva los cambios en el formulario', function () {
    $revision = scrum245Approved();
    $page = scrum245Version($revision)
        ->assertSee('fuente publicable del asistente')
        ->assertSee('Una nueva versión necesitará una fotografía propia')
        ->assertSeeHtmlInOrder(['data-version-cancel', 'data-version-confirm'])
        ->set('title', 'Cambio preparado')
        ->call('requestVersionConfirmation')
        ->assertSet('title', 'Cambio preparado');

    expect($page->html())->toMatch('/<button\b(?=[^>]*data-version-cancel)(?![^>]*wire:click)[^>]*>/')
        ->and($revision->experience->revisions()->count())->toBe(1)
        ->and($revision->fresh()->title)->toBe('Publicada')
        ->and($revision->experience->fresh()->status)->toBe('approved');
});

it('confirma una sola vez con payload vacío si los valores históricos y equivalentes siguen intactos', function () {
    $revision = scrum245Approved();
    $revision->material()->update(['active' => false]);
    $revision->workType()->update(['active' => false]);
    $machine = Machine::create(['name' => 'Registrada', 'laser_technology_id' => $revision->laser_technology_id, 'active' => true]);
    $revision->update(['machine_id' => $machine->id, 'laser_technology_id' => null]);

    $action = app(ResubmitApprovedExperience::class);
    $mock = Mockery::mock(ResubmitApprovedExperience::class);
    app()->instance(ResubmitApprovedExperience::class, $mock);
    $mock->shouldReceive('execute')->once()->with(
        Mockery::type(User::class), Mockery::on(fn (ExperienceRevision $found): bool => $found->is($revision)), [],
    )->andReturnUsing($action->execute(...));

    scrum245Version($revision)
        ->assertSee('Valor histórico que podés conservar')
        ->assertDontSee('Elegí una opción activa para guardar')
        ->set('work_type_id', (string) $revision->work_type_id)
        ->set('material_thickness', ' 03,50 ')
        ->set('laser_technology_id', $machine->laser_technology_id)
        ->call('confirmVersion')
        ->assertHasNoErrors()
        ->assertNoRedirect()
        ->assertSee('No se detectaron cambios relevantes. La experiencia continúa aprobada.')
        ->assertSet('material_thickness', '3.500');

    expect($revision->experience->fresh()->status)->toBe('approved')
        ->and($revision->experience->revisions()->sole()->id)->toBe($revision->id)
        ->and(app(ListApprovedExperiences::class)->execute()->whereKey($revision->experience_id)->exists())->toBeTrue();
});

it('muestra errores descriptivos y técnicos y mantiene intacta la experiencia', function (string $thickness) {
    $revision = scrum245Approved();

    scrum245Version($revision)->set('title', '')->set('material_thickness', $thickness)
        ->call('requestVersionConfirmation')
        ->call('confirmVersion')
        ->assertHasErrors(['title', 'material_thickness'])
        ->assertSet('title', '')
        ->assertSet('material_thickness', $thickness)
        ->assertSet('saved', false)
        ->assertNoRedirect();

    expect($revision->experience->revisions()->count())->toBe(1)
        ->and($revision->experience->fresh()->status)->toBe('approved');
})->with(['3.5000', '3, 5', '3.5e0']);

it('versiona cambios técnicos reales y omite la tecnología oculta', function () {
    $revision = scrum245Approved();
    $revision->material()->update(['active' => false]);
    $software = Software::create(['name' => 'Histórico', 'active' => false]);
    $revision->update(['software_id' => $software->id]);
    $material = Material::create(['name' => 'Acrílico', 'active' => true]);
    $technology = LaserTechnology::create(['name' => 'Fibra', 'active' => true]);
    $machine = Machine::create(['name' => 'Fibra registrada', 'laser_technology_id' => $technology->id, 'active' => true]);

    $page = scrum245Version($revision)->set('material_id', (string) ($material->id + 100))
        ->call('confirmVersion')->assertHasErrors('material_id');

    $page->set('material_id', (string) $material->id)
        ->set('machine_id', $machine->id)
        ->set('laser_technology_id', $revision->laser_technology_id)
        ->set('observations', '')
        ->set('material_thickness', ' 4,25 ')
        ->call('confirmVersion')
        ->assertHasNoErrors();

    $new = $revision->experience->latestRevision()->sole();
    expect($new->material_id)->toBe($material->id)
        ->and($new->machine_id)->toBe($machine->id)
        ->and($new->laser_technology_id)->toBeNull()
        ->and($new->observations)->toBeNull()
        ->and($new->software_id)->toBe($software->id)
        ->and($new->material_thickness)->toBe('4.250');
});

it('permite reemplazar una máquina por tecnología directa', function () {
    $revision = scrum245Approved();
    $machine = Machine::create(['name' => 'Original', 'laser_technology_id' => $revision->laser_technology_id, 'active' => true]);
    $revision->update(['machine_id' => $machine->id, 'laser_technology_id' => null]);

    scrum245Version($revision)->set('machine_id', '')->call('confirmVersion')->assertHasErrors('laser_technology_id')
        ->set('laser_technology_id', $machine->laser_technology_id)->call('confirmVersion')->assertHasNoErrors();

    $new = $revision->experience->latestRevision()->sole();
    expect($new->machine_id)->toBeNull()->and($new->laser_technology_id)->toBe($machine->laser_technology_id);
});

it('abre la versión exacta, conserva historial y exige una fotografía propia para el envío', function () {
    $revision = scrum245Approved();
    $experience = $revision->experience;
    $path = scrum245VersionPhoto($revision);
    $parameter = $revision->technicalParameters()->create(['name' => 'Potencia', 'value' => '30', 'value_type' => 'number', 'display_order' => 1]);
    $hatch = $revision->hatchConfigurations()->create(['name' => 'Relleno', 'display_order' => 1]);
    $row = $hatch->hatchParameters()->create(['name' => 'Paso', 'value' => '2', 'value_type' => 'number', 'display_order' => 1]);
    $original = [$revision, $parameter, $hatch, $row, $revision->moderations()->sole(), $revision->photos()->sole()];
    $snapshot = array_map(fn ($record): array => $record->fresh()->getAttributes(), $original);
    $publishable = app(PublishableExperiences::class);
    expect($publishable->query()->whereKey($experience->id)->exists())->toBeTrue();

    $page = scrum245Version($revision)->set('title', 'Segunda versión')->call('requestVersionConfirmation')
        ->set('title', 'Cambio más reciente')->call('confirmVersion')->assertHasNoErrors();

    $new = $experience->latestRevision()->sole();
    $edit = route('my-experiences.edit', ['experience' => $experience->id, 'revision' => $new->id]);
    $page->assertRedirect($edit);
    $notice = session('my-experience-new-version');
    expect($notice)->toBe(['revision_id' => $new->id, 'version_number' => 2])
        ->and($new->id)->not->toBe($revision->id)
        ->and($new->title)->toBe('Cambio más reciente')
        ->and($new->submitted_at)->toBeNull()
        ->and($new->moderations()->count())->toBe(0)
        ->and($new->photos()->count())->toBe(0)
        ->and($experience->fresh()->status)->toBe('pending')
        ->and($new->technicalParameters()->sole()->id)->not->toBe($parameter->id)
        ->and($new->technicalParameters()->sole()->value)->toBe('30')
        ->and($new->hatchConfigurations()->sole()->id)->not->toBe($hatch->id)
        ->and($new->hatchConfigurations()->sole()->hatchParameters()->sole()->value)->toBe('2');
    expect(array_map(fn ($record): array => $record->fresh()->getAttributes(), $original))->toBe($snapshot);
    Storage::disk((string) config('photos.disk'))->assertExists($path);
    expect(app(ListApprovedExperiences::class)->execute()->whereKey($experience->id)->exists())->toBeFalse()
        ->and($publishable->query()->whereKey($experience->id)->exists())->toBeFalse();

    $this->withSession(['my-experience-new-version' => $notice, '_flash.old' => ['my-experience-new-version']])
        ->get($edit)->assertOk()->assertSee('Versión 2 creada como borrador')
        ->assertSee('Cargá una fotografía propia')
        ->assertSee('Cambio más reciente');

    $page->call('confirmVersion')->assertHasErrors('experience')->assertNoRedirect();
    expect($experience->revisions()->count())->toBe(2);

    $submission = Livewire::test('experience-form.submission', [
        'experienceId' => $experience->id, 'revisionId' => $new->id,
    ]);
    $submission->call('submit')->assertHasErrors('photos');
    scrum245VersionPhoto($new);
    $submission->call('submit')->assertHasNoErrors()->assertRedirect(
        route('my-experiences.show', ['experience' => $experience->id, 'revision' => $new->id]),
    );
    expect($new->fresh()->submitted_at)->not->toBeNull();
});

it('revierte la nueva versión si se cancela la copia de un parámetro', function () {
    Exceptions::fake();
    $revision = scrum245Approved();
    $parameter = $revision->technicalParameters()->create(['name' => 'Potencia', 'value' => '30', 'value_type' => 'number', 'display_order' => 1]);
    $class = $parameter::class;
    $events = $class::getEventDispatcher();
    $class::setEventDispatcher(clone $events);

    try {
        $class::creating(fn (): bool => false);

        scrum245Version($revision)->set('title', 'Cambios conservados')->call('confirmVersion')
            ->assertHasErrors('persistence')->assertSet('title', 'Cambios conservados')
            ->assertSet('saved', false)->assertNoRedirect();
    } finally {
        $class::setEventDispatcher($events);
    }

    Exceptions::assertReported(RuntimeException::class);
    expect($revision->experience->revisions()->count())->toBe(1)
        ->and($revision->experience->fresh()->status)->toBe('approved');
});

it('rechaza el montaje cuando el par o la autorización no corresponden', function (string $scenario, int $status) {
    $revision = scrum245Approved();
    $actor = $revision->experience->user;
    $id = $revision->experience_id;

    match ($scenario) {
        'ajena' => $actor = User::factory()->create(),
        'eliminada' => $revision->experience->delete(),
        'inexistente' => $id += 100,
        'otro par' => $id = $actor->experiences()->create(['status' => 'approved'])->id,
        'histórica' => $revision->replicate()->forceFill(['version_number' => 2])->save(),
        'pendiente' => $revision->experience->update(['status' => 'pending']),
        'sin permiso' => $actor->removeRole('usuario'),
        'sin verificar' => $actor->forceFill(['email_verified_at' => null])->save(),
    };

    scrum245Version($revision, $actor, $id)->assertStatus($status);
})->with([
    ['ajena', 404], ['eliminada', 404], ['inexistente', 404], ['otro par', 404], ['histórica', 403],
    ['pendiente', 403], ['sin permiso', 403], ['sin verificar', 403],
]);

it('bloquea cambios de identidad, modo e instantánea', function (string $property) {
    $page = scrum245Version(scrum245Approved());
    expect(fn () => $page->set($property, 98765))->toThrow(CannotUpdateLockedPropertyException::class);
})->with(['experienceId', 'revisionId', 'versioning', 'initial.title']);

it('rechaza guardar como editable desde el modo de versionado', function () {
    $revision = scrum245Approved();
    scrum245Version($revision)->set('title', 'No guardar')->call('save')->assertForbidden();
    expect($revision->fresh()->title)->toBe('Publicada');
});

it('revalida estado, vigencia y permiso al confirmar directamente', function (string $scenario) {
    $revision = scrum245Approved();
    $page = scrum245Version($revision)->set('title', 'No guardar');

    match ($scenario) {
        'experience' => $revision->experience->update(['status' => 'pending']),
        'revision' => $revision->replicate()->forceFill(['version_number' => 2])->save(),
        'permiso' => $revision->experience->user->removeRole('usuario'),
    };

    $page->call('confirmVersion');
    if ($scenario === 'permiso') {
        $page->assertForbidden();
    } else {
        $page->assertHasErrors($scenario)->assertSet('title', 'No guardar')->assertNoRedirect();
    }

    expect($revision->fresh()->title)->toBe('Publicada');
})->with(['experience', 'revision', 'permiso']);
