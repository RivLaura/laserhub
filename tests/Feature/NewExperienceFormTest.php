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
use App\Models\Software;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Features\SupportTesting\Testable;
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

it('muestra el formulario con catálogos activos y sin el envío a revisión', function () {
    scrum78Catalogs();
    Material::create(['name' => 'Material inactivo SCRUM-78', 'active' => false]);

    $html = $this->actingAs(scrum78Author())
        ->get(route('my-experiences.create'))
        ->assertOk()
        ->assertSee('Publicar experiencia')
        ->assertSee('MDF formulario SCRUM-78')
        ->assertSee('Grabado formulario SCRUM-78')
        ->assertSee('CO2 formulario SCRUM-78')
        ->assertDontSee('Material inactivo SCRUM-78')
        ->assertSee('Guardar borrador')
        ->getContent();

    // SCRUM-216: el envío se hace desde la edición. Las acciones del alta son solo "Guardar borrador" (submit),
    // sin botones deshabilitados ni bloques "Próximamente" (data-task) en el formulario.
    preg_match('/<div[^>]*data-create-actions[^>]*>(.*?)<\/form>/s', $html, $actions);

    expect($actions)->toHaveCount(2)
        ->and(substr_count($actions[1], '<button'))->toBe(1)
        ->and($actions[1])->toContain('type="submit"')
        ->and($actions[1])->not->toMatch('/\s(aria-)?disabled(=|\s|>)/')
        ->and($html)->not->toContain('data-task=');
});

it('después de guardar muestra el aviso de borrador con el enlace a la edición', function () {
    $component = scrum87FilledForm(scrum78Catalogs())
        ->call('save')
        ->assertHasNoErrors();

    $experience = Experience::query()->sole();

    expect($component->html())->toMatch('/<div role="status" data-saved-notice/')
        ->and($component->html())->toMatch('/href="'.preg_quote(route('my-experiences.edit', $experience->id), '/').'"[^>]*data-saved-edit-link/')
        ->and($component->html())->not->toContain('data-create-actions');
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

/*
 * SCRUM-83 — Campos técnicos opcionales (material, software, observaciones y diseño).
 * Las reglas (formato numérico, unidad con espesor, software activo) son del backend;
 * acá solo se prueba que la pantalla las muestra y envía con los nombres correctos.
 */

it('muestra el selector de software con los activos y sin los inactivos', function () {
    scrum78Catalogs();
    Software::create(['name' => 'Programa SCRUM-83', 'version' => '2.1', 'active' => true]);
    Software::create(['name' => 'Programa sin versión SCRUM-83', 'version' => null, 'active' => true]);
    Software::create(['name' => 'Programa inactivo SCRUM-83', 'version' => '1.0', 'active' => false]);

    $html = $this->actingAs(scrum78Author())
        ->get(route('my-experiences.create'))
        ->assertOk()
        ->assertSee('wire:model="software_id"', false)
        ->assertSee('Programa SCRUM-83 2.1')
        ->assertDontSee('Programa inactivo SCRUM-83')
        ->getContent();

    expect(preg_match('/>\s*Programa sin versión SCRUM-83\s*</u', $html))->toBe(1);
});

it('guarda los campos técnicos opcionales en la revisión', function () {
    $catalogs = scrum78Catalogs();
    $software = Software::create(['name' => 'Programa guardado SCRUM-83', 'version' => '3.0', 'active' => true]);

    Livewire::actingAs(scrum78Author())
        ->test('pages::experiences.create')
        ->set('title', 'Grabado con datos opcionales')
        ->set('description', 'Procedimiento completo.')
        ->set('result', 'Resultado completo.')
        ->set('material_id', (string) $catalogs['material']->id)
        ->set('work_type_id', (string) $catalogs['work_type']->id)
        ->set('laser_technology_id', (string) $catalogs['technology']->id)
        ->set('material_color', 'Natural')
        ->set('material_variant', 'Laqueado')
        ->set('material_thickness', '3.5')
        ->set('material_thickness_unit', 'mm')
        ->set('software_id', (string) $software->id)
        ->set('observations', 'Observación de prueba')
        ->set('design_characteristics', 'Diseño de prueba')
        ->call('save')
        ->assertHasNoErrors()
        ->assertNotDispatched('experience-form-invalid');

    $revision = Experience::query()->sole()->revisions()->sole();

    expect($revision->material_color)->toBe('Natural')
        ->and($revision->material_variant)->toBe('Laqueado')
        ->and((float) $revision->material_thickness)->toBe(3.5)
        ->and($revision->material_thickness_unit)->toBe('mm')
        ->and((int) $revision->software_id)->toBe($software->id)
        ->and($revision->observations)->toBe('Observación de prueba')
        ->and($revision->design_characteristics)->toBe('Diseño de prueba');
});

it('marca la unidad del espesor con error si se indica espesor sin unidad y no guarda nada', function () {
    $catalogs = scrum78Catalogs();

    $component = Livewire::actingAs(scrum78Author())
        ->test('pages::experiences.create')
        ->set('title', 'Grabado con espesor')
        ->set('description', 'Procedimiento con espesor.')
        ->set('result', 'Resultado con espesor.')
        ->set('material_id', (string) $catalogs['material']->id)
        ->set('work_type_id', (string) $catalogs['work_type']->id)
        ->set('laser_technology_id', (string) $catalogs['technology']->id)
        ->set('material_thickness', '3')
        ->set('material_thickness_unit', '')
        ->call('save')
        ->assertHasErrors(['material_thickness_unit'])
        ->assertDispatched('experience-form-invalid');

    // Etiqueta del input de la unidad, sin depender del orden de los atributos.
    preg_match('/<input\b[^>]*\bwire:model="material_thickness_unit"[^>]*>/i', $component->html(), $matches);

    expect($matches)->toHaveCount(1)
        ->and($matches[0])->toContain('aria-invalid="true"')
        ->and(Experience::query()->count())->toBe(0);
});

it('guarda sin software y con los opcionales vacíos como null', function () {
    $catalogs = scrum78Catalogs();

    Livewire::actingAs(scrum78Author())
        ->test('pages::experiences.create')
        ->set('title', 'Grabado sin opcionales')
        ->set('description', 'Procedimiento sin opcionales.')
        ->set('result', 'Resultado sin opcionales.')
        ->set('material_id', (string) $catalogs['material']->id)
        ->set('work_type_id', (string) $catalogs['work_type']->id)
        ->set('laser_technology_id', (string) $catalogs['technology']->id)
        ->set('software_id', '')
        ->set('material_color', '')
        ->set('material_variant', '')
        ->set('material_thickness', '')
        ->set('material_thickness_unit', '')
        ->set('observations', '')
        ->set('design_characteristics', '')
        ->call('save')
        ->assertHasNoErrors();

    $revision = Experience::query()->sole()->revisions()->sole();

    expect($revision->software_id)->toBeNull()
        ->and($revision->material_color)->toBeNull()
        ->and($revision->material_variant)->toBeNull()
        ->and($revision->material_thickness)->toBeNull()
        ->and($revision->material_thickness_unit)->toBeNull()
        ->and($revision->observations)->toBeNull()
        ->and($revision->design_characteristics)->toBeNull();
});

it('ya no muestra los Próximamente de SCRUM-83', function () {
    scrum78Catalogs();

    $this->actingAs(scrum78Author())
        ->get(route('my-experiences.create'))
        ->assertOk()
        ->assertDontSee('data-task="SCRUM-83"', false);
});

it('muestra juntos los seis errores obligatorios al guardar el formulario vacío', function () {
    Livewire::actingAs(scrum78Author())
        ->test('pages::experiences.create')
        ->call('save')
        ->assertHasErrors(['title', 'description', 'result', 'material_id', 'work_type_id', 'laser_technology_id'])
        ->assertSee('El campo título es obligatorio.')
        ->assertSee('Debe seleccionar un material.')
        ->assertDispatched('experience-form-invalid')
        ->assertSee('No pudimos guardar el borrador. Revisá los campos marcados.');

    $this->assertDatabaseCount('experiences', 0);
    $this->assertDatabaseCount('experience_revisions', 0);
});

it('conserva los valores ingresados cuando hay errores descriptivos y técnicos', function () {
    $catalogs = scrum78Catalogs();
    $materialId = (string) $catalogs['material']->id;

    Livewire::actingAs(scrum78Author())
        ->test('pages::experiences.create')
        ->set('title', 'Grabado parcial')
        ->set('material_id', $materialId)
        ->call('save')
        ->assertHasErrors(['description', 'result', 'work_type_id', 'laser_technology_id'])
        ->assertHasNoErrors(['title', 'material_id'])
        ->assertSet('title', 'Grabado parcial')
        ->assertSet('material_id', $materialId);

    $this->assertDatabaseCount('experiences', 0);
    $this->assertDatabaseCount('experience_revisions', 0);
});

/*
 * SCRUM-87 (commit 1) — Coma decimal del espesor y sugerencias de unidad (acuerdo con Laura del 27/11).
 * Sin textos dependientes del idioma: claves de error, atributos HTML, eventos y valores guardados.
 */

/**
 * @param  array{material: Material, work_type: WorkType, technology: LaserTechnology}  $catalogs
 */
function scrum87FilledForm(array $catalogs): Testable
{
    return Livewire::actingAs(scrum78Author())
        ->test('pages::experiences.create')
        ->set('title', 'Grabado con espesor SCRUM-87')
        ->set('description', 'Procedimiento con espesor.')
        ->set('result', 'Resultado con espesor.')
        ->set('material_id', (string) $catalogs['material']->id)
        ->set('work_type_id', (string) $catalogs['work_type']->id)
        ->set('laser_technology_id', (string) $catalogs['technology']->id)
        ->set('material_thickness_unit', 'mm');
}

it('guarda el espesor con coma decimal como número con punto', function () {
    scrum87FilledForm(scrum78Catalogs())
        ->set('material_thickness', '3,5')
        ->call('save')
        ->assertHasNoErrors()
        ->assertNotDispatched('experience-form-invalid')
        ->assertSet('material_thickness', '3,5');

    $revision = Experience::query()->sole()->revisions()->sole();

    expect((float) $revision->material_thickness)->toBe(3.5);
});

it('no modifica el espesor que ya usa punto o es entero', function (string $input, float $expected) {
    scrum87FilledForm(scrum78Catalogs())
        ->set('material_thickness', $input)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('material_thickness', $input);

    $revision = Experience::query()->sole()->revisions()->sole();

    expect((float) $revision->material_thickness)->toBe($expected);
})->with([
    'con punto' => ['3.5', 3.5],
    'entero' => ['3', 3.0],
]);

// Livewire no recorta los espacios (no aplica TrimStrings): la pantalla los quita antes de enviar el espesor.
it('quita los espacios de los bordes del espesor antes de guardarlo', function (string $input) {
    scrum87FilledForm(scrum78Catalogs())
        ->set('material_thickness', $input)
        ->call('save')
        ->assertHasNoErrors(['material_thickness'])
        ->assertHasNoErrors()
        ->assertNotDispatched('experience-form-invalid');

    $revision = Experience::query()->sole()->revisions()->sole();

    expect((float) $revision->material_thickness)->toBe(3.5);
})->with([
    'espacio adelante' => [' 3.5'],
    'espacio atrás' => ['3.5 '],
    'coma con espacios' => [' 3,5 '],
    'tabulación adelante' => ["\t3.5"],
]);

it('envía tal cual el espesor con formato ambiguo y conserva lo escrito', function (string $input) {
    $component = scrum87FilledForm(scrum78Catalogs())
        ->set('material_thickness', $input)
        ->call('save')
        ->assertHasErrors(['material_thickness'])
        ->assertHasNoErrors(['material_thickness_unit', 'title'])
        ->assertDispatched('experience-form-invalid')
        ->assertSet('material_thickness', $input);

    // Etiqueta del input del espesor, sin depender del orden de los atributos.
    preg_match('/<input\b[^>]*\bwire:model="material_thickness"[^>]*>/i', $component->html(), $matches);

    expect($matches)->toHaveCount(1)
        ->and($matches[0])->toContain('aria-invalid="true"')
        ->and(Experience::query()->count())->toBe(0);
})->with([
    'miles con punto y coma' => ['1.234,5'],
    'varias comas' => ['1,2,3'],
]);

it('ofrece sugerencias de unidad con un datalist', function () {
    scrum78Catalogs();

    $html = Livewire::actingAs(scrum78Author())
        ->test('pages::experiences.create')
        ->html();

    preg_match('/<input\b[^>]*\bwire:model="material_thickness_unit"[^>]*>/i', $html, $input);
    preg_match('/<datalist\b[^>]*\bid="experience-thickness-unit-options"[^>]*>(.*?)<\/datalist>/is', $html, $datalist);

    expect($input)->toHaveCount(1)
        ->and($input[0])->toContain('list="experience-thickness-unit-options"')
        ->and($datalist)->toHaveCount(2);

    preg_match_all('/<option\b[^>]*\bvalue="([^"]*)"/i', $datalist[1], $options);

    expect($options[1])->toBe(['mm', 'cm', 'µm', 'in']);
});

it('acepta una unidad libre fuera de las sugerencias', function () {
    scrum87FilledForm(scrum78Catalogs())
        ->set('material_thickness', '2')
        ->set('material_thickness_unit', 'pulgadas')
        ->call('save')
        ->assertHasNoErrors();

    $revision = Experience::query()->sole()->revisions()->sole();

    expect($revision->material_thickness_unit)->toBe('pulgadas');
});

/*
 * SCRUM-87 (commit 2) — Enlace a la edición de parámetros desde el alta.
 */

it('después de guardar enlaza a la edición de parámetros de esa experiencia', function () {
    $component = scrum87FilledForm(scrum78Catalogs())
        ->call('save')
        ->assertHasNoErrors();

    $experience = Experience::query()->sole();

    expect($component->get('savedExperienceId'))->toBe($experience->id)
        ->and($component->html())->toContain('href="'.route('my-experiences.edit', $experience->id).'"');
});

it('en el alta ya no queda ningún Próximamente de SCRUM-87', function () {
    scrum78Catalogs();

    $html = $this->actingAs(scrum78Author())
        ->get(route('my-experiences.create'))
        ->assertOk()
        ->getContent();

    // Parámetros técnicos y Hatch se cargan en la página de edición (my-experiences.edit):
    // en el alta ya no queda ningún bloque "Próximamente" de SCRUM-87.
    expect(substr_count($html, 'data-task="SCRUM-87"'))->toBe(0);
});

/*
 * SCRUM-90 — La carga de fotografías se hace en la edición (my-experiences.edit), no en el alta.
 */

it('en el alta ya no queda ningún Próximamente de SCRUM-90', function () {
    scrum78Catalogs();

    $html = $this->actingAs(scrum78Author())
        ->get(route('my-experiences.create'))
        ->assertOk()
        ->getContent();

    // Las fotografías se cargan en la página de edición: en el alta ya no queda el bloque
    // "Próximamente" de SCRUM-90.
    expect(substr_count($html, 'data-task="SCRUM-90"'))->toBe(0);
});

it('agrupa en el panel lateral los pasos, lo que se habilita después de guardar y la acción Guardar borrador', function () {
    scrum78Catalogs();

    $html = $this->actingAs(scrum78Author())
        ->get(route('my-experiences.create'))
        ->assertOk()
        ->getContent();

    preg_match('/<aside[^>]*aria-labelledby="create-next-steps-heading"[^>]*>(.*?)<\/aside>/s', $html, $panel);

    expect($panel)->toHaveCount(2)
        ->and($panel[1])->toContain('Cómo se publica')
        ->and($panel[1])->toContain('Parámetros técnicos')
        ->and($panel[1])->toContain('Fotografías')
        ->and($panel[1])->toContain('data-create-actions')
        ->and($panel[1])->toContain('aria-current="step"');
});
