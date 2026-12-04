<?php

use App\Actions\Experiences\UpdateExperienceRevisionContent;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\Software;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function scrum245Revision(): ExperienceRevision
{
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    return $owner->experiences()->create(['status' => Experience::STATUS_PENDING])->revisions()->create([
        'version_number' => 1,
        'title' => 'Título original',
        'description' => 'Descripción original',
        'result' => 'Resultado original',
        'material_id' => Material::create(['name' => 'MDF', 'active' => true])->id,
        'work_type_id' => WorkType::create(['name' => 'Corte', 'active' => true])->id,
        'material_color' => 'Natural',
        'material_variant' => 'Mate',
        'material_thickness' => '3.5',
        'material_thickness_unit' => 'mm',
        'machine_id' => null,
        'laser_technology_id' => LaserTechnology::create(['name' => 'CO2', 'active' => true])->id,
        'software_id' => Software::create(['name' => 'Software registrado', 'active' => true])->id,
        'observations' => 'Observación original',
        'design_characteristics' => 'Diseño original',
    ]);
}

function scrum245Content(ExperienceRevision $revision, ?User $actor = null, ?int $experienceId = null): Testable
{
    return Livewire::actingAs($actor ?? $revision->experience->user)->test('experience-form.revision-content', [
        'experienceId' => $experienceId ?? $revision->experience_id,
        'revisionId' => $revision->id,
    ]);
}

it('carga los 14 campos y guarda ambos grupos con una operación por intento', function () {
    $revision = scrum245Revision();
    $page = scrum245Content($revision);
    $initial = $revision->only([
        'title', 'description', 'result', 'material_id', 'work_type_id', 'material_color',
        'material_variant', 'material_thickness', 'material_thickness_unit', 'machine_id',
        'laser_technology_id', 'software_id', 'observations', 'design_characteristics',
    ]);
    $page->assertSet('initial', $initial);
    foreach ($initial as $field => $value) {
        $page->assertSet($field, $value);
    }

    $realAction = app(UpdateExperienceRevisionContent::class);
    $action = Mockery::mock(UpdateExperienceRevisionContent::class);
    app()->instance(UpdateExperienceRevisionContent::class, $action);
    $required = $revision->only(['title', 'description', 'result', 'material_id', 'work_type_id']);
    $required['title'] = 'Título actualizado';

    $action->shouldReceive('execute')->once()->ordered()
        ->with(Mockery::type(User::class), $revision->experience_id, $revision->id, [
            ...$required, 'material_color' => 'Negro', 'observations' => null,
        ])->andReturnUsing($realAction->execute(...));
    $action->shouldReceive('execute')->once()->ordered()
        ->with(Mockery::type(User::class), $revision->experience_id, $revision->id, $required)
        ->andReturnUsing($realAction->execute(...));

    $page->set('title', 'Título actualizado')
        ->set('material_color', 'Negro')
        ->set('observations', '')
        ->set('material_thickness', ' 03,50 ')
        ->set('laser_technology_id', (string) $revision->laser_technology_id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Cambios guardados.')
        ->assertDispatched('revision-content-saved')
        ->assertSet('initial.material_color', 'Negro')
        ->assertSet('initial.observations', null)
        ->assertSet('material_thickness', '3.500')
        ->call('save')
        ->assertHasNoErrors();

    expect($revision->fresh()->only(['title', 'material_color', 'observations']))->toBe([
        'title' => 'Título actualizado', 'material_color' => 'Negro', 'observations' => null,
    ]);
});

it('muestra errores conjuntos conserva el formulario y no persiste parcialmente', function (string $thickness) {
    $revision = scrum245Revision();
    $initial = $revision->fresh()->getAttributes();
    $page = scrum245Content($revision)
        ->set('title', ' ')
        ->set('description', 'Texto que debe conservarse')
        ->set('material_thickness', $thickness)
        ->call('save')
        ->assertHasErrors(['title', 'material_thickness'])
        ->assertSet('description', 'Texto que debe conservarse')
        ->assertSet('material_thickness', $thickness)
        ->assertSet('saved', false)
        ->assertDispatched('revision-content-invalid')
        ->assertSeeHtml('tabindex="-1"');

    expect($page->html())->toContain('revision-content-errors-')
        ->and($revision->fresh()->getAttributes())->toBe($initial);
})->with(['1,2,3', '3.5000', '3.5e0']);

it('registra y muestra un fallo de persistencia sin revelar sus detalles ni dejar cambios parciales', function () {
    Exceptions::fake();
    $revision = scrum245Revision();
    $initial = $revision->fresh()->getAttributes();
    $events = ExperienceRevision::getEventDispatcher();
    ExperienceRevision::setEventDispatcher(clone $events);

    try {
        ExperienceRevision::updated(function (): never {
            throw new QueryException('sqlite', 'update private details', [], new RuntimeException('Fallo controlado'));
        });

        scrum245Content($revision)
            ->set('title', 'Título para conservar')
            ->set('material_color', 'Negro')
            ->call('save')
            ->assertHasErrors('persistence')
            ->assertDontSee('private details')
            ->assertSet('title', 'Título para conservar')
            ->assertSet('saved', false);
    } finally {
        ExperienceRevision::setEventDispatcher($events);
    }

    Exceptions::assertReported(QueryException::class);
    expect($revision->fresh()->getAttributes())->toBe($initial);
});

it('conserva catálogos opcionales históricos y espesor sin unidad por omisión', function (string $equipment) {
    $revision = scrum245Revision();
    $revision->software()->update(['active' => false]);
    if ($equipment !== 'directa') {
        $machine = Machine::create([
            'name' => 'Máquina histórica',
            'laser_technology_id' => $revision->laser_technology_id,
            'active' => $equipment === 'tecnología inactiva',
        ]);
        $revision->machine_id = $machine->id;
    }
    if ($equipment !== 'máquina inactiva') {
        $revision->laserTechnology()->update(['active' => false]);
    }
    $revision->update([
        'laser_technology_id' => $equipment === 'directa' ? $revision->laser_technology_id : null,
        'material_thickness_unit' => null,
    ]);

    $page = scrum245Content($revision)
        ->assertSee('Software registrado')
        ->assertSee('Valor histórico')
        ->assertSee('CO2')
        ->set('title', 'Título sin cambios técnicos')
        ->call('save')
        ->assertHasNoErrors()
        ->call('save')
        ->assertHasNoErrors();

    if ($equipment !== 'directa') {
        $page->assertSee('Máquina histórica')->assertDontSee('Elegí una tecnología');
    }

    expect($revision->fresh()->only(['machine_id', 'laser_technology_id', 'software_id', 'material_thickness_unit']))
        ->toBe($revision->only(['machine_id', 'laser_technology_id', 'software_id', 'material_thickness_unit']));

    $page->set('material_thickness', '4')->call('save')->assertHasErrors('material_thickness_unit');
    expect($revision->fresh()->material_thickness)->toBe('3.500');

    $page->set('material_thickness', '')->set('software_id', '')->call('save')->assertHasNoErrors();
    expect($revision->fresh()->material_thickness)->toBeNull()
        ->and($revision->fresh()->software_id)->toBeNull();
})->with(['directa', 'máquina inactiva', 'tecnología inactiva']);

it('exige material y tipo de trabajo activos sin sustituir los registrados', function () {
    $revision = scrum245Revision();
    $revision->material()->update(['active' => false]);
    $revision->workType()->update(['active' => false]);
    $material = Material::create(['name' => 'Acrílico', 'active' => true]);
    $workType = WorkType::create(['name' => 'Grabado', 'active' => true]);

    scrum245Content($revision)
        ->assertSee('MDF')
        ->assertSee('Corte')
        ->assertSee('Elegí una opción activa para guardar')
        ->call('save')
        ->assertHasErrors(['material_id', 'work_type_id'])
        ->assertSet('material_id', $revision->material_id)
        ->assertSet('work_type_id', $revision->work_type_id)
        ->set('material_id', (string) $material->id)
        ->set('work_type_id', (string) $workType->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($revision->fresh()->material_id)->toBe($material->id)
        ->and($revision->fresh()->work_type_id)->toBe($workType->id);
});

it('cambia entre tecnología directa y máquinas sin guardar el selector oculto', function () {
    $revision = scrum245Revision();
    $other = LaserTechnology::create(['name' => 'Fibra', 'active' => true]);
    $first = Machine::create(['name' => 'Máquina CO2', 'laser_technology_id' => $revision->laser_technology_id, 'active' => true]);
    $second = Machine::create(['name' => 'Máquina fibra', 'laser_technology_id' => $other->id, 'active' => true]);

    $page = scrum245Content($revision)
        ->set('machine_id', $first->id)
        ->set('laser_technology_id', $other->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($revision->fresh()->machine_id)->toBe($first->id)
        ->and($revision->fresh()->laser_technology_id)->toBeNull();

    $page->set('machine_id', $second->id)->call('save')->assertHasNoErrors();
    expect($revision->fresh()->machine_id)->toBe($second->id);

    $page->set('machine_id', '')->call('save')->assertHasErrors('laser_technology_id');
    expect($revision->fresh()->machine_id)->toBe($second->id);

    $page->set('laser_technology_id', $other->id)->call('save')->assertHasNoErrors();
    expect($revision->fresh()->machine_id)->toBeNull()
        ->and($revision->fresh()->laser_technology_id)->toBe($other->id);
});

it('muestra el error de tecnología aun si el selector está oculto', function () {
    $revision = scrum245Revision();
    $other = LaserTechnology::create(['name' => 'Diodo', 'active' => true]);
    $machine = Machine::create(['name' => 'Máquina con discrepancia', 'laser_technology_id' => $other->id, 'active' => true]);
    $revision->update(['machine_id' => $machine->id]);

    scrum245Content($revision)
        ->assertDontSee('Elegí una tecnología')
        ->call('save')
        ->assertHasErrors('laser_technology_id')
        ->assertSee(__('experiences.machine_technology_mismatch'));
});

it('rechaza montar un recurso que no corresponde o no es editable', function (string $scenario, int $status) {
    $revision = scrum245Revision();
    $actor = $revision->experience->user;
    $experienceId = $revision->experience_id;

    match ($scenario) {
        'ajena' => $actor = User::factory()->create(),
        'eliminada' => $revision->experience->delete(),
        'otro par' => $experienceId = $actor->experiences()->create(['status' => 'pending'])->id,
        'histórica' => $revision->experience->revisions()->create([...$revision->getAttributes(), 'id' => null, 'version_number' => 2]),
        'enviada' => $revision->update(['submitted_at' => now()]),
        'moderada' => $revision->moderations()->create(['moderator_id' => $actor->id, 'decision' => 'rejected', 'reviewed_at' => now()]),
        'sin permiso' => $actor->removeRole('usuario'),
        'sin verificar' => $actor->forceFill(['email_verified_at' => null])->save(),
    };

    scrum245Content($revision, $actor, $experienceId)->assertStatus($status);
})->with([
    ['ajena', 404], ['eliminada', 404], ['otro par', 404], ['histórica', 403],
    ['enviada', 403], ['moderada', 403], ['sin permiso', 403], ['sin verificar', 403],
]);

it('bloquea la manipulación de identidad e instantánea', function (string $property) {
    $page = scrum245Content(scrum245Revision());

    expect(fn () => $page->set($property, 12345))->toThrow(CannotUpdateLockedPropertyException::class);
})->with(['experienceId', 'revisionId', 'initial.material_color']);

it('reautoriza al llamar a guardar después del montaje', function (string $scenario, int $status) {
    $revision = scrum245Revision();
    $page = scrum245Content($revision)->set('title', 'No debe guardarse');

    match ($scenario) {
        'estado' => $revision->experience->update(['status' => 'approved']),
        'vigencia' => $revision->experience->revisions()->create([...$revision->getAttributes(), 'id' => null, 'version_number' => 2]),
        'envío' => $revision->update(['submitted_at' => now()]),
        'permiso' => $revision->experience->user->removeRole('usuario'),
        'eliminación' => $revision->experience->delete(),
    };

    $page->call('save')->assertStatus($status);
    expect($revision->fresh()->title)->toBe('Título original');
})->with([['estado', 403], ['vigencia', 403], ['envío', 403], ['permiso', 403], ['eliminación', 404]]);

it('integra el formulario y sincroniza solo el título en la página de edición', function () {
    $revision = scrum245Revision();
    $parameter = $revision->technicalParameters()->create([
        'name' => 'Potencia', 'value' => '50', 'value_type' => 'number', 'display_order' => 1,
    ]);
    $hatch = $revision->hatchConfigurations()->create(['name' => 'Relleno', 'display_order' => 1]);
    $hatchParameter = $hatch->hatchParameters()->create([
        'name' => 'Intervalo', 'value' => '0.25', 'value_type' => 'number', 'display_order' => 1,
    ]);

    $historical = $revision->replicate(['id']);
    $revision->update(['version_number' => 2]);
    $historical->forceFill(['version_number' => 1, 'submitted_at' => now()])->save();
    $moderation = $historical->moderations()->create([
        'moderator_id' => User::factory()->create()->id, 'decision' => 'rejected', 'reviewed_at' => now(),
    ]);

    $disk = Storage::fake((string) config('photos.disk'));
    $file = UploadedFile::fake()->image('resultado.jpg');
    $path = $disk->putFileAs(
        "experiences/{$revision->experience_id}/revisions/{$revision->id}",
        $file,
        $file->name,
    );
    $photo = $revision->photos()->create([
        'path' => $path, 'file_name' => $file->name, 'mime_type' => 'image/jpeg',
        'file_size' => $file->getSize(), 'display_order' => 1,
    ]);

    $records = [$parameter, $hatch, $hatchParameter, $photo, $moderation];
    $before = array_map(fn ($record): array => $record->fresh()->getAttributes(), $records);

    $page = Livewire::actingAs($revision->experience->user)
        ->test('pages::experiences.edit', ['experience' => $revision->experience_id])
        ->assertSeeHtml('data-revision-content')
        ->assertSeeHtml('wire:submit="saveParameters"')
        ->assertSeeHtml('wire:submit="saveConfigurations"')
        ->assertSeeHtml('id="fotografias"')
        ->assertSeeHtml('data-submission-open')
        ->call('addParameter')
        ->set('parameters.0.name', 'Parámetro pendiente')
        ->call('addConfiguration')
        ->set('configurations.0.name', 'Hatch pendiente');

    scrum245Content($revision)->set('title', 'Título sincronizado')->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('revision-content-saved');

    $page->dispatch('revision-content-saved')
        ->assertSee('Título sincronizado')
        ->assertSet('parameters.0.name', 'Parámetro pendiente')
        ->assertSet('configurations.0.name', 'Hatch pendiente');

    expect(array_map(fn ($record): array => $record->fresh()->getAttributes(), $records))->toBe($before);
    $disk->assertExists($path);

    Livewire::test('experience-form.submission', [
        'experienceId' => $revision->experience_id,
        'revisionId' => $revision->id,
    ])->call('submit')->assertHasNoErrors()->assertRedirect();

    expect($revision->fresh()->submitted_at)->not->toBeNull();
    Livewire::test('pages::experiences.edit', ['experience' => $revision->experience_id])
        ->assertDontSeeHtml('data-revision-content');
});

it('abre la revisión exacta del selector visual y conserva solo lectura para una histórica', function () {
    $first = scrum245Revision();
    $experience = $first->experience;
    $second = $first->replicate();
    $second->forceFill(['version_number' => 2, 'title' => 'Segunda revisión exacta'])->save();

    $this->actingAs($experience->user)
        ->get(route('my-experiences.edit', $experience))
        ->assertOk()->assertSee('Segunda revisión exacta')->assertSee('data-revision-content', false);

    $this->get(route('my-experiences.edit', ['experience' => $experience->id, 'revision' => $first->id]))
        ->assertOk()->assertSee('Título original')->assertDontSee('data-revision-content', false)
        ->assertSee(route('my-experiences.show', ['experience' => $experience->id, 'revision' => $first->id]), false);

    $page = Livewire::withQueryParams(['revision' => (string) $first->id])
        ->test('pages::experiences.edit', ['experience' => $experience->id])
        ->assertSet('revisionId', $first->id);

    expect(fn () => $page->set('revisionId', $second->id))
        ->toThrow(CannotUpdateLockedPropertyException::class);

    $second->update(['submitted_at' => now()]);
    $this->get(route('my-experiences.edit', ['experience' => $experience->id, 'revision' => $second->id]))
        ->assertOk()->assertSee('Segunda revisión exacta')->assertDontSee('data-revision-content', false);
});

it('responde 404 ante un selector inválido o un par inexistente', function () {
    $revision = scrum245Revision();
    $sameOwnerOtherExperience = $revision->experience->user->experiences()->create(['status' => 'pending']);
    $foreign = $revision->replicate()->forceFill(['experience_id' => $sameOwnerOtherExperience->id]);
    $foreign->save();

    $this->actingAs($revision->experience->user);
    foreach (['', 'no-numérico', '0', '-1', '9999999999999999999999', [$revision->id], $foreign->id, $foreign->id + 100] as $selector) {
        $this->get(route('my-experiences.edit', ['experience' => $revision->experience_id, 'revision' => $selector]))
            ->assertNotFound();
    }
});

it('rechaza confirmar una nueva versión en modo edición', function () {
    $revision = scrum245Revision();
    scrum245Content($revision)->set('title', 'No se guarda')->call('confirmVersion')->assertForbidden();
    expect($revision->fresh()->title)->toBe('Título original');
});
