<?php

/*
 * SCRUM-87 — Pruebas de interfaz de la página "Editar experiencia" (parámetros técnicos).
 * Las reglas de StoreTechnicalParameters (tipos, autorización, reemplazo) ya están cubiertas en
 * StoreTechnicalParametersTest; acá solo se prueba la pantalla. Sin textos dependientes del idioma.
 * Al final, los casos que pasan por la ruta my-experiences.edit (auth + verified).
 */

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function scrum87Owner(bool $verified = true): User
{
    $factory = User::factory();

    $user = ($verified ? $factory : $factory->unverified())->create();
    $user->assignRole('usuario');

    return $user;
}

/**
 * @param  list<array<string, mixed>>  $parameters
 * @return array{0: Experience, 1: ExperienceRevision}
 */
function scrum87Experience(User $owner, array $parameters = [], bool $submitted = false): array
{
    $material = Material::firstOrCreate(['name' => 'MDF edición SCRUM-87'], ['active' => true]);
    $workType = WorkType::firstOrCreate(['name' => 'Grabado edición SCRUM-87'], ['active' => true]);

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Experiencia de edición SCRUM-87',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
        'submitted_at' => $submitted ? now() : null,
    ]);

    foreach ($parameters as $parameter) {
        $revision->technicalParameters()->create($parameter);
    }

    return [$experience, $revision];
}

function scrum87Page(User $user, Experience $experience): Testable
{
    return Livewire::actingAs($user)
        ->test('pages::experiences.edit', ['experience' => $experience->id]);
}

/**
 * Completa una fila como lo hace el navegador: primero el tipo (que limpia el valor) y después el resto.
 *
 * @param  array<string, string>  $row
 */
function scrum87FillRow(Testable $page, int $index, array $row): Testable
{
    foreach (['value_type', 'name', 'value', 'unit', 'observation'] as $field) {
        if (array_key_exists($field, $row)) {
            $page->set("parameters.{$index}.{$field}", $row[$field]);
        }
    }

    return $page;
}

/**
 * @return array<int, string>
 */
function scrum87Uids(Testable $page): array
{
    return array_column($page->get('parameters'), 'uid');
}

it('precarga los parámetros de la revisión vigente en orden', function () {
    $owner = scrum87Owner();
    [$experience] = scrum87Experience($owner, [
        ['name' => 'Velocidad', 'value' => '300', 'unit' => 'mm/s', 'value_type' => 'number', 'display_order' => 2],
        ['name' => 'Potencia', 'value' => '75', 'unit' => '%', 'value_type' => 'number', 'display_order' => 1],
        ['name' => 'Lente', 'value' => 'F-Theta', 'value_type' => 'string', 'display_order' => 3],
    ]);

    $page = scrum87Page($owner, $experience)
        ->assertSet('canEdit', true)
        ->assertSet('parameters.0.name', 'Potencia')
        ->assertSet('parameters.0.value', '75')
        ->assertSet('parameters.0.unit', '%')
        ->assertSet('parameters.1.name', 'Velocidad')
        ->assertSet('parameters.2.value_type', 'text');

    $uids = scrum87Uids($page);

    expect($uids)->toHaveCount(3)
        ->and(array_filter($uids))->toHaveCount(3)
        ->and(array_unique($uids))->toHaveCount(3);
});

it('agrega una fila vacía de tipo número', function () {
    $owner = scrum87Owner();
    [$experience] = scrum87Experience($owner, [
        ['name' => 'Potencia', 'value' => '75', 'value_type' => 'number', 'display_order' => 1],
    ]);

    $page = scrum87Page($owner, $experience)
        ->call('addParameter')
        ->assertCount('parameters', 2)
        ->assertSet('parameters.1.value_type', 'number')
        ->assertSet('parameters.1.name', '')
        ->assertSet('parameters.1.value', '')
        ->assertSet('parameters.1.unit', '')
        ->assertSet('parameters.1.observation', '');

    $uids = scrum87Uids($page);

    expect($uids[1])->not->toBe('')
        ->and($uids[1])->not->toBe($uids[0]);
});

it('quita una fila y reindexa las demás', function () {
    $owner = scrum87Owner();
    [$experience] = scrum87Experience($owner, [
        ['name' => 'A', 'value' => '1', 'value_type' => 'number', 'display_order' => 1],
        ['name' => 'B', 'value' => '2', 'value_type' => 'number', 'display_order' => 2],
        ['name' => 'C', 'value' => '3', 'value_type' => 'number', 'display_order' => 3],
    ]);

    $page = scrum87Page($owner, $experience);
    [$uidA, , $uidC] = scrum87Uids($page);

    $page->call('removeParameter', 1)
        ->assertSet('parameters.0.name', 'A')
        ->assertSet('parameters.1.name', 'C');

    expect(array_keys($page->get('parameters')))->toBe([0, 1])
        ->and(scrum87Uids($page))->toBe([$uidA, $uidC]);
});

it('guarda los parámetros en el orden de la pantalla', function () {
    $owner = scrum87Owner();
    [$experience, $revision] = scrum87Experience($owner);

    $page = scrum87Page($owner, $experience)
        ->call('addParameter')
        ->call('addParameter');

    scrum87FillRow($page, 0, ['value_type' => 'number', 'name' => 'Potencia', 'value' => '75', 'unit' => '%']);
    scrum87FillRow($page, 1, ['value_type' => 'text', 'name' => 'Lente', 'value' => 'F-Theta', 'observation' => 'Limpia']);

    $page->call('saveParameters')
        ->assertHasNoErrors()
        ->assertSet('parametersSaved', true);

    $saved = $revision->technicalParameters()->orderBy('display_order')->get();

    expect($saved)->toHaveCount(2)
        ->and($saved[0]->only(['name', 'value', 'unit', 'value_type', 'observation', 'display_order']))
        ->toBe(['name' => 'Potencia', 'value' => '75', 'unit' => '%', 'value_type' => 'number', 'observation' => null, 'display_order' => 1])
        ->and($saved[1]->only(['name', 'value', 'unit', 'value_type', 'observation', 'display_order']))
        ->toBe(['name' => 'Lente', 'value' => 'F-Theta', 'unit' => null, 'value_type' => 'text', 'observation' => 'Limpia', 'display_order' => 2]);
});

it('guardar la lista vacía borra todos los parámetros', function () {
    $owner = scrum87Owner();
    [$experience, $revision] = scrum87Experience($owner, [
        ['name' => 'Potencia', 'value' => '75', 'value_type' => 'number', 'display_order' => 1],
        ['name' => 'Velocidad', 'value' => '300', 'value_type' => 'number', 'display_order' => 2],
    ]);

    scrum87Page($owner, $experience)
        ->call('removeParameter', 1)
        ->call('removeParameter', 0)
        ->assertCount('parameters', 0)
        ->call('saveParameters')
        ->assertHasNoErrors()
        ->assertSet('parametersSaved', true);

    expect($revision->technicalParameters()->count())->toBe(0);
});

it('guarda sí y no como 1 y 0', function () {
    $owner = scrum87Owner();
    [$experience, $revision] = scrum87Experience($owner);

    $page = scrum87Page($owner, $experience)
        ->call('addParameter')
        ->call('addParameter');

    scrum87FillRow($page, 0, ['value_type' => 'boolean', 'name' => 'Aire asistido', 'value' => '1']);
    scrum87FillRow($page, 1, ['value_type' => 'boolean', 'name' => 'Doble pasada', 'value' => '0']);

    $page->call('saveParameters')->assertHasNoErrors();

    $saved = $revision->technicalParameters()->orderBy('display_order')->get();

    expect($saved->pluck('value')->all())->toBe(['1', '0'])
        ->and($saved->pluck('value_type')->all())->toBe(['boolean', 'boolean']);
});

it('normaliza la coma solo en valores numéricos', function (string $type, string $input, string $expected) {
    $owner = scrum87Owner();
    [$experience, $revision] = scrum87Experience($owner);

    $page = scrum87Page($owner, $experience)->call('addParameter');

    scrum87FillRow($page, 0, ['value_type' => $type, 'name' => 'Parámetro', 'value' => $input]);

    $page->call('saveParameters')
        ->assertHasNoErrors()
        ->assertSet('parameters.0.value', $input);

    expect($revision->technicalParameters()->sole()->value)->toBe($expected);
})->with([
    'número con coma' => ['number', '3,5', '3.5'],
    'coma con espacio inicial' => ['number', ' 3,5', '3.5'],
    'punto con espacio final' => ['number', '3.5 ', '3.5'],
    'punto con tabulación inicial' => ['number', "\t3.5", '3.5'],
    'coma con tabulación inicial' => ['number', "\t3,5", '3.5'],
    'número con coma y cero' => ['number', '0,05', '0.05'],
    'texto con coma' => ['text', '3,5', '3,5'],
]);

// Pedido de Laura (27/11): los parámetros numéricos no tienen las restricciones del espesor
// (ni máximo de 3 decimales ni bloqueo de negativos). La pantalla tampoco las agrega.
it('guarda números negativos y con más de 3 decimales tal como se escribieron', function () {
    $owner = scrum87Owner();
    [$experience, $revision] = scrum87Experience($owner);

    $page = scrum87Page($owner, $experience)
        ->call('addParameter')
        ->call('addParameter');

    scrum87FillRow($page, 0, ['value_type' => 'number', 'name' => 'Desfase', 'value' => '-3,5']);
    scrum87FillRow($page, 1, ['value_type' => 'number', 'name' => 'Intervalo', 'value' => '0,12345']);

    $page->call('saveParameters')->assertHasNoErrors();

    expect($revision->technicalParameters()->orderBy('display_order')->pluck('value')->all())
        ->toBe(['-3.5', '0.12345']);
});

it('limpia el valor al cambiar el tipo', function () {
    $owner = scrum87Owner();
    [$experience] = scrum87Experience($owner, [
        ['name' => 'Potencia', 'value' => '75', 'value_type' => 'number', 'display_order' => 1],
    ]);

    scrum87Page($owner, $experience)
        // Control: cambiar el nombre no toca el valor.
        ->set('parameters.0.name', 'Potencia máxima')
        ->assertSet('parameters.0.value', '75')
        ->set('parameters.0.value_type', 'boolean')
        ->assertSet('parameters.0.value', '')
        ->assertSet('parameters.0.name', 'Potencia máxima');
});

it('muestra el error bajo su campo, conserva lo escrito y no reemplaza nada', function (string $input) {
    $owner = scrum87Owner();
    [$experience, $revision] = scrum87Experience($owner, [
        ['name' => 'Potencia', 'value' => '75', 'value_type' => 'number', 'display_order' => 1],
    ]);

    $saved = $revision->technicalParameters()->get()->toArray();

    $page = scrum87Page($owner, $experience)->call('addParameter');

    scrum87FillRow($page, 1, ['value_type' => 'number', 'name' => 'Velocidad', 'value' => $input]);

    $page->call('saveParameters')
        ->assertHasErrors(['parameters.1.value'])
        ->assertHasNoErrors(['parameters.0.value'])
        ->assertSet('parameters.1.value', $input)
        ->assertSet('parametersSaved', false);

    preg_match('/<input\b[^>]*\bwire:model="parameters\.1\.value"[^>]*>/i', $page->html(), $matches);

    expect($matches)->toHaveCount(1)
        ->and($matches[0])->toContain('aria-invalid="true"')
        ->and($revision->technicalParameters()->get()->toArray())->toBe($saved);
})->with([
    'letras' => ['abc'],
    'separadores mezclados' => ['1.234,5'],
    'varias comas' => ['1,2,3'],
    'espacio interior' => ['3, 5'],
    'texto con coma' => ['potencia, alta'],
]);

it('marca el error de un sí/no sin elegir y no guarda nada', function () {
    $owner = scrum87Owner();
    [$experience, $revision] = scrum87Experience($owner);

    $page = scrum87Page($owner, $experience)->call('addParameter');

    scrum87FillRow($page, 0, ['value_type' => 'boolean', 'name' => 'Aire asistido']);

    $page->call('saveParameters')
        ->assertHasErrors(['parameters.0.value'])
        ->assertSet('parametersSaved', false);

    preg_match('/<select\b[^>]*\bwire:model="parameters\.0\.value"[^>]*>/i', $page->html(), $matches);

    expect($matches)->toHaveCount(1)
        ->and($matches[0])->toContain('aria-invalid="true"')
        ->and($revision->technicalParameters()->count())->toBe(0);
});

it('sin can_edit no muestra el formulario y no permite guardar', function () {
    $owner = scrum87Owner();
    [$experience, $revision] = scrum87Experience($owner, [
        ['name' => 'Potencia registrada', 'value' => '75', 'value_type' => 'number', 'display_order' => 1],
    ], submitted: true);

    $page = scrum87Page($owner, $experience)->assertSet('canEdit', false);

    $html = $page->html();

    expect($html)->not->toContain('wire:submit="saveParameters"')
        ->and($html)->not->toContain('wire:model="parameters.')
        ->and($html)->toContain('Potencia registrada');

    $page->call('saveParameters')->assertForbidden();

    expect($revision->technicalParameters()->pluck('name')->all())->toBe(['Potencia registrada']);
});

it('la experiencia ajena no existe para otro usuario', function () {
    [$experience] = scrum87Experience(scrum87Owner());

    scrum87Page(scrum87Owner(), $experience)->assertNotFound();
});

it('acepta asignar la lista completa sin fallar ni limpiar valores', function () {
    $owner = scrum87Owner();
    [$experience] = scrum87Experience($owner);

    $rows = [
        ['uid' => 'fila-a', 'name' => 'Potencia', 'value_type' => 'number', 'value' => '75', 'unit' => '%', 'observation' => ''],
        ['uid' => 'fila-b', 'name' => 'Aire asistido', 'value_type' => 'boolean', 'value' => '1', 'unit' => '', 'observation' => ''],
    ];

    scrum87Page($owner, $experience)
        ->set('parameters', $rows)
        ->assertHasNoErrors()
        ->assertSet('parameters.0.value', '75')
        ->assertSet('parameters.1.value', '1');
});

it('reproduce la prueba manual: quitar la fila del medio de tres filas cargadas en pantalla', function () {
    $owner = scrum87Owner();
    [$experience] = scrum87Experience($owner);

    $page = scrum87Page($owner, $experience)
        ->call('addParameter')
        ->call('addParameter')
        ->call('addParameter');

    scrum87FillRow($page, 0, ['value_type' => 'number', 'name' => 'Potencia', 'value' => '75', 'unit' => '%']);
    scrum87FillRow($page, 1, ['value_type' => 'boolean', 'name' => 'Aire asistido', 'value' => '1']);
    scrum87FillRow($page, 2, ['value_type' => 'text', 'name' => 'Gas', 'value' => 'Nitrógeno']);

    [$uidPotencia, $uidAire, $uidGas] = scrum87Uids($page);

    preg_match_all('/<fieldset\b[^>]*\bwire:key="([^"]+)"/i', $page->html(), $keysBefore);

    expect($keysBefore[1])->toBe(["parameters-{$uidPotencia}-0", "parameters-{$uidAire}-1", "parameters-{$uidGas}-2"]);

    $page->call('removeParameter', 1);

    // Datos del componente después de quitar.
    expect(array_keys($page->get('parameters')))->toBe([0, 1])
        ->and($page->get('parameters.0.name'))->toBe('Potencia')
        ->and($page->get('parameters.1.name'))->toBe('Gas')
        ->and($page->get('parameters.1.value_type'))->toBe('text')
        ->and($page->get('parameters.1.value'))->toBe('Nitrógeno')
        ->and(scrum87Uids($page))->toBe([$uidPotencia, $uidGas]);

    // HTML que recibe el navegador: Gas cambia de clave (-2 → -1), así Livewire reemplaza su fieldset
    // en vez de moverlo con el enlace viejo a parameters.2.* (bug de la prueba manual del 27/11).
    preg_match_all('/<fieldset\b[^>]*\bwire:key="([^"]+)"/i', $page->html(), $keys);

    expect($keys[1])->toBe(["parameters-{$uidPotencia}-0", "parameters-{$uidGas}-1"])
        ->and($page->html())->toContain('wire:model="parameters.1.name"')
        ->and($page->html())->not->toContain('wire:model="parameters.2.name"');
});

/*
 * Ruta my-experiences.edit (mis-experiencias/{experience}/editar), autorizada el 27/11.
 */

it('redirige al visitante al login', function () {
    [$experience] = scrum87Experience(scrum87Owner());

    $this->get(route('my-experiences.edit', $experience->id))
        ->assertRedirect(route('login'));
});

it('redirige al no verificado a la verificación', function () {
    $owner = scrum87Owner(verified: false);
    [$experience] = scrum87Experience($owner);

    $this->actingAs($owner)
        ->get(route('my-experiences.edit', $experience->id))
        ->assertRedirect(route('verification.notice'));
});

it('responde 404 por HTTP a la experiencia ajena', function () {
    [$experience] = scrum87Experience(scrum87Owner());

    $this->actingAs(scrum87Owner())
        ->get(route('my-experiences.edit', $experience->id))
        ->assertNotFound();
});

it('responde 404 a un identificador no numérico', function () {
    $this->actingAs(scrum87Owner())
        ->get('/mis-experiencias/abc/editar')
        ->assertNotFound();
});

it('muestra la página al dueño de la experiencia', function () {
    $owner = scrum87Owner();
    [$experience] = scrum87Experience($owner, [
        ['name' => 'Potencia por HTTP', 'value' => '75', 'value_type' => 'number', 'display_order' => 1],
    ]);

    $this->actingAs($owner)
        ->get(route('my-experiences.edit', $experience->id))
        ->assertOk()
        ->assertSee('Experiencia de edición SCRUM-87')
        ->assertSee('wire:submit="saveParameters"', false)
        ->assertSee('wire:model="parameters.0.value"', false);
});
