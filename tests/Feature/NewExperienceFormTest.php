<?php

/*
 * SCRUM-78 — Pruebas de interfaz del formulario "Publicar experiencia".
 * Las reglas de creación (catálogos inactivos, compatibilidad máquina/tecnología,
 * datos falsificados, etc.) ya están cubiertas en CreateExperienceTest y
 * CreateExperienceHttpTest; acá solo se prueba la pantalla.
 */

use App\Models\Experience;
use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function scrum78Author(bool $verified = true): User
{
    $factory = User::factory();

    $user = ($verified ? $factory : $factory->unverified())->create();
    $user->assignRole('usuario');

    return $user;
}

/**
 * @return array{material: Material, work_type: WorkType, technology: LaserTechnology}
 */
function scrum78Catalogs(): array
{
    return [
        'material' => Material::create(['name' => 'MDF formulario SCRUM-78', 'active' => true]),
        'work_type' => WorkType::create(['name' => 'Grabado formulario SCRUM-78', 'active' => true]),
        'technology' => LaserTechnology::create(['name' => 'CO2 formulario SCRUM-78', 'active' => true]),
    ];
}

it('redirige al visitante al login', function () {
    $this->get(route('my-experiences.create'))
        ->assertRedirect(route('login'));
});

it('redirige al no verificado a la verificación', function () {
    $this->actingAs(scrum78Author(verified: false))
        ->get(route('my-experiences.create'))
        ->assertRedirect(route('verification.notice'));
});

it('niega el acceso al verificado sin permiso de creación', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('my-experiences.create'))
        ->assertForbidden();
});

it('muestra el formulario con catálogos activos y las secciones próximamente', function () {
    scrum78Catalogs();
    Material::create(['name' => 'Material inactivo SCRUM-78', 'active' => false]);

    $this->actingAs(scrum78Author())
        ->get(route('my-experiences.create'))
        ->assertOk()
        ->assertSee('Publicar experiencia')
        ->assertSee('MDF formulario SCRUM-78')
        ->assertSee('Grabado formulario SCRUM-78')
        ->assertSee('CO2 formulario SCRUM-78')
        ->assertDontSee('Material inactivo SCRUM-78')
        ->assertSee('Guardar borrador')
        ->assertSee('Enviar a revisión (próximamente)')
        ->assertSee('Carga de fotografías')
        ->assertSee('Próximamente');
});

it('guarda la experiencia como borrador sin enviarla a moderación', function () {
    $catalogs = scrum78Catalogs();
    $author = scrum78Author();

    Livewire::actingAs($author)
        ->test('pages::experiences.create')
        ->set('title', 'Grabado de prueba SCRUM-78')
        ->set('description', 'Procedimiento de prueba.')
        ->set('result', 'Resultado de prueba.')
        ->set('material_id', (string) $catalogs['material']->id)
        ->set('work_type_id', (string) $catalogs['work_type']->id)
        ->set('laser_technology_id', (string) $catalogs['technology']->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Experiencia guardada como borrador')
        ->assertSee('Borrador')
        ->assertDontSee('Pendiente de moderación');

    $experience = Experience::query()->sole();
    $revision = $experience->revisions()->sole();

    expect($experience->user_id)->toBe($author->id)
        ->and($experience->status)->toBe(Experience::STATUS_PENDING)
        ->and($revision->version_number)->toBe(1)
        ->and($revision->title)->toBe('Grabado de prueba SCRUM-78')
        ->and($revision->submitted_at)->toBeNull();
});

it('con máquina muestra su tecnología y no envía la tecnología elegida antes', function () {
    $catalogs = scrum78Catalogs();
    $otherTechnology = LaserTechnology::create(['name' => 'Fibra formulario SCRUM-78', 'active' => true]);
    $machine = Machine::create([
        'name' => 'Máquina formulario SCRUM-78',
        'laser_technology_id' => $catalogs['technology']->id,
        'active' => true,
    ]);

    Livewire::actingAs(scrum78Author())
        ->test('pages::experiences.create')
        ->set('title', 'Grabado con máquina')
        ->set('description', 'Procedimiento con máquina.')
        ->set('result', 'Resultado con máquina.')
        ->set('material_id', (string) $catalogs['material']->id)
        ->set('work_type_id', (string) $catalogs['work_type']->id)
        ->set('laser_technology_id', (string) $otherTechnology->id)
        ->set('machine_id', (string) $machine->id)
        ->assertSee('Tecnología láser de la máquina:')
        ->assertSee('CO2 formulario SCRUM-78')
        ->assertDontSee('Elegí una tecnología')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Experiencia guardada como borrador');

    $revision = Experience::query()->sole()->revisions()->sole();

    expect($revision->machine_id)->toBe($machine->id)
        ->and($revision->laser_technology_id)->toBeNull();
});

it('muestra cada error de validación bajo su campo y no guarda nada', function () {
    $catalogs = scrum78Catalogs();

    $component = Livewire::actingAs(scrum78Author())
        ->test('pages::experiences.create')
        ->set('material_id', (string) $catalogs['material']->id)
        ->set('work_type_id', (string) $catalogs['work_type']->id)
        ->set('laser_technology_id', (string) $catalogs['technology']->id)
        ->call('save')
        ->assertHasErrors(['title', 'description', 'result'])
        ->assertSee('No pudimos guardar el borrador. Revisá los campos marcados.')
        ->assertDontSee('Experiencia guardada como borrador');

    $html = $component->html();
    $titleError = (string) $component->errors()->first('title');

    $titleLabel = strpos($html, 'Título');
    $titleErrorPosition = strpos($html, e($titleError));
    $descriptionLabel = strpos($html, 'Descripción');

    expect($titleError)->not->toBe('')
        ->and($titleLabel)->toBeInt()
        ->and($titleErrorPosition)->toBeInt()
        ->and($descriptionLabel)->toBeInt()
        ->and($titleLabel < $titleErrorPosition && $titleErrorPosition < $descriptionLabel)->toBeTrue()
        ->and(Experience::query()->count())->toBe(0);
});

it('avisa a la vista cuando el guardado falla por validación', function () {
    $catalogs = scrum78Catalogs();

    $component = Livewire::actingAs(scrum78Author())
        ->test('pages::experiences.create')
        ->set('description', 'Descripción válida.')
        ->set('result', 'Resultado válido.')
        ->set('material_id', (string) $catalogs['material']->id)
        ->set('work_type_id', (string) $catalogs['work_type']->id)
        ->set('laser_technology_id', (string) $catalogs['technology']->id)
        ->call('save')
        ->assertHasErrors(['title'])
        ->assertDispatched('experience-form-invalid')
        ->assertSeeHtml('x-on:experience-form-invalid.window');

    // Etiqueta de apertura del aviso, sin depender del orden de los atributos.
    preg_match('/<[a-z]+\b[^>]*\bid="experience-form-errors"[^>]*>/i', $component->html(), $matches);

    expect($matches)->toHaveCount(1)
        ->and($matches[0])->toContain('tabindex="-1"')
        ->and($matches[0])->toContain('role="alert"');
});

it('no avisa error a la vista cuando el borrador se guarda bien', function () {
    $catalogs = scrum78Catalogs();

    Livewire::actingAs(scrum78Author())
        ->test('pages::experiences.create')
        ->set('title', 'Grabado sin errores')
        ->set('description', 'Descripción válida.')
        ->set('result', 'Resultado válido.')
        ->set('material_id', (string) $catalogs['material']->id)
        ->set('work_type_id', (string) $catalogs['work_type']->id)
        ->set('laser_technology_id', (string) $catalogs['technology']->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertNotDispatched('experience-form-invalid');
});

it('convierte los selectores vacíos en errores de sus campos', function () {
    Livewire::actingAs(scrum78Author())
        ->test('pages::experiences.create')
        ->set('title', 'Título válido')
        ->set('description', 'Descripción válida.')
        ->set('result', 'Resultado válido.')
        ->set('material_id', '')
        ->set('work_type_id', '')
        ->set('laser_technology_id', '')
        ->call('save')
        ->assertHasErrors(['material_id', 'work_type_id', 'laser_technology_id']);

    expect(Experience::query()->count())->toBe(0);
});
