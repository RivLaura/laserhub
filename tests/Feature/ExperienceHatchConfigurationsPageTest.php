<?php

/*
 * SCRUM-87 (commit 3) — Pruebas de interfaz de las configuraciones Hatch en "Editar experiencia".
 * Las reglas de StoreHatchConfigurations (topes, tipos, autorización, reemplazo) ya están cubiertas en
 * los tests de backend; acá solo se prueba la pantalla. Sin textos dependientes del idioma.
 * Helpers con prefijo propio (scrum87Hatch*): Pest los declara globales y no pueden repetir nombre
 * con los de ExperienceTechnicalParametersPageTest.
 */

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\HatchConfiguration;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function scrum87HatchOwner(): User
{
    $user = User::factory()->create();
    $user->assignRole('usuario');

    return $user;
}

/**
 * Experiencia en borrador con sus configuraciones Hatch. Cada configuración puede traer `parameters`.
 *
 * @param  list<array<string, mixed>>  $configurations
 * @return array{0: Experience, 1: ExperienceRevision}
 */
function scrum87HatchExperience(User $owner, array $configurations = [], bool $submitted = false): array
{
    $material = Material::firstOrCreate(['name' => 'MDF Hatch SCRUM-87'], ['active' => true]);
    $workType = WorkType::firstOrCreate(['name' => 'Grabado Hatch SCRUM-87'], ['active' => true]);

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Experiencia Hatch SCRUM-87',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
        'submitted_at' => $submitted ? now() : null,
    ]);

    foreach ($configurations as $data) {
        $configuration = $revision->hatchConfigurations()->create([
            'name' => $data['name'] ?? null,
            'observation' => $data['observation'] ?? null,
            'display_order' => $data['display_order'] ?? null,
        ]);

        foreach ($data['parameters'] ?? [] as $parameter) {
            $configuration->hatchParameters()->create($parameter);
        }
    }

    return [$experience, $revision];
}

function scrum87HatchPage(User $user, Experience $experience): Testable
{
    return Livewire::actingAs($user)
        ->test('pages::experiences.edit', ['experience' => $experience->id]);
}

/**
 * Completa un parámetro Hatch como lo hace el navegador: primero el tipo (que limpia el valor) y después el resto.
 *
 * @param  array<string, string>  $row
 */
function scrum87HatchFillRow(Testable $page, int $ci, int $pi, array $row): Testable
{
    foreach (['value_type', 'name', 'value', 'unit'] as $field) {
        if (array_key_exists($field, $row)) {
            $page->set("configurations.{$ci}.parameters.{$pi}.{$field}", $row[$field]);
        }
    }

    return $page;
}

/**
 * `uid` de las configuraciones y, por configuración, de sus parámetros.
 *
 * @return array{configurations: list<string>, parameters: list<list<string>>}
 */
function scrum87HatchUids(Testable $page): array
{
    $configurations = $page->get('configurations');

    return [
        'configurations' => array_column($configurations, 'uid'),
        'parameters' => array_map(fn (array $c): array => array_column($c['parameters'], 'uid'), $configurations),
    ];
}

/**
 * Lo guardado en la base, en orden, para comparar sin depender de ids.
 *
 * @return list<array<string, mixed>>
 */
function scrum87HatchSaved(ExperienceRevision $revision): array
{
    return $revision->hatchConfigurations()
        ->with(['hatchParameters' => fn ($query) => $query->orderBy('display_order')])
        ->orderBy('display_order')
        ->get()
        ->map(fn (HatchConfiguration $configuration): array => [
            ...$configuration->only(['name', 'observation', 'display_order']),
            'parameters' => $configuration->hatchParameters
                ->map(fn ($parameter): array => $parameter->only(['name', 'value', 'unit', 'value_type', 'display_order']))
                ->all(),
        ])
        ->all();
}

// 1. La precarga respeta el orden del backend, mapea "string" a "text", null a '' y asigna uid en los dos niveles.
it('precarga las configuraciones Hatch y sus parámetros en orden', function () {
    $owner = scrum87HatchOwner();
    [$experience] = scrum87HatchExperience($owner, [
        ['name' => 'Segunda', 'display_order' => 2, 'parameters' => [
            ['name' => 'Ángulo', 'value' => '90', 'value_type' => 'number', 'unit' => '°', 'display_order' => 1],
        ]],
        ['name' => 'Primera', 'observation' => 'Interior', 'display_order' => 1, 'parameters' => [
            ['name' => 'Lente', 'value' => 'F-Theta', 'value_type' => 'string', 'display_order' => 2],
            ['name' => 'Bidireccional', 'value' => '1', 'value_type' => 'boolean', 'display_order' => 1],
        ]],
    ]);

    $page = scrum87HatchPage($owner, $experience);
    $configurations = $page->get('configurations');
    $uids = scrum87HatchUids($page);

    expect(array_column($configurations, 'name'))->toBe(['Primera', 'Segunda'])
        ->and(array_column($configurations, 'observation'))->toBe(['Interior', ''])
        ->and(array_column($configurations[0]['parameters'], 'name'))->toBe(['Bidireccional', 'Lente'])
        ->and(array_column($configurations[0]['parameters'], 'value_type'))->toBe(['boolean', 'text'])
        ->and($configurations[1]['parameters'][0]['unit'])->toBe('°')
        ->and($configurations[0]['parameters'][1]['unit'])->toBe('')
        // Los parámetros Hatch no tienen observación.
        ->and(array_key_exists('observation', $configurations[0]['parameters'][0]))->toBeFalse()
        ->and(array_filter([...$uids['configurations'], ...array_merge(...$uids['parameters'])]))->toHaveCount(5)
        ->and(array_unique([...$uids['configurations'], ...array_merge(...$uids['parameters'])]))->toHaveCount(5);
});

// 2. "Agregar configuración" suma una configuración vacía, sin parámetros, con su uid.
it('agrega una configuración vacía sin parámetros', function () {
    $owner = scrum87HatchOwner();
    [$experience] = scrum87HatchExperience($owner);

    $page = scrum87HatchPage($owner, $experience)
        ->assertSet('configurations', [])
        ->call('addConfiguration')
        ->assertSet('configurations.0.name', '')
        ->assertSet('configurations.0.observation', '')
        ->assertSet('configurations.0.parameters', [])
        ->assertSet('configurationsSaved', false);

    expect(scrum87HatchUids($page)['configurations'][0])->not->toBe('')
        ->and($page->html())->toContain('wire:model="configurations.0.name"');
});

// 3. Agregar un parámetro a una configuración no toca las demás. La fila nueva es de tipo número y no trae observación.
it('agrega un parámetro solo a la configuración indicada', function () {
    $owner = scrum87HatchOwner();
    [$experience] = scrum87HatchExperience($owner, [
        ['name' => 'A', 'display_order' => 1, 'parameters' => [
            ['name' => 'Potencia', 'value' => '40', 'value_type' => 'number', 'display_order' => 1],
        ]],
        ['name' => 'B', 'display_order' => 2],
    ]);

    $page = scrum87HatchPage($owner, $experience);
    $before = scrum87HatchUids($page);

    $page->call('addHatchParameter', 1);
    $after = scrum87HatchUids($page);
    $row = $page->get('configurations.1.parameters.0');

    expect($after['parameters'][0])->toBe($before['parameters'][0])
        ->and($after['parameters'][1])->toHaveCount(1)
        ->and($row['value_type'])->toBe('number')
        ->and($row['value'])->toBe('')
        ->and(array_key_exists('observation', $row))->toBeFalse();
});

// 4. Quitar un parámetro reindexa solo su configuración (claves 0..n-1) y conserva la otra intacta.
it('quita un parámetro y reindexa solo esa configuración', function () {
    $owner = scrum87HatchOwner();
    [$experience] = scrum87HatchExperience($owner, [
        ['name' => 'A', 'display_order' => 1, 'parameters' => [
            ['name' => 'Uno', 'value' => '1', 'value_type' => 'number', 'display_order' => 1],
            ['name' => 'Dos', 'value' => '2', 'value_type' => 'number', 'display_order' => 2],
            ['name' => 'Tres', 'value' => '3', 'value_type' => 'number', 'display_order' => 3],
        ]],
        ['name' => 'B', 'display_order' => 2, 'parameters' => [
            ['name' => 'Otro', 'value' => '9', 'value_type' => 'number', 'display_order' => 1],
        ]],
    ]);

    $page = scrum87HatchPage($owner, $experience);
    $before = scrum87HatchUids($page);

    $page->call('removeHatchParameter', 0, 1);
    $parameters = $page->get('configurations.0.parameters');

    expect(array_keys($parameters))->toBe([0, 1])
        ->and(array_column($parameters, 'name'))->toBe(['Uno', 'Tres'])
        ->and(scrum87HatchUids($page)['parameters'][0])->toBe([$before['parameters'][0][0], $before['parameters'][0][2]])
        ->and(scrum87HatchUids($page)['parameters'][1])->toBe($before['parameters'][1]);
});

// 5. Quitar la configuración del medio reindexa la lista. La que pasa al lugar 1 conserva sus parámetros.
it('quita la configuración del medio y conserva los parámetros de las demás', function () {
    $owner = scrum87HatchOwner();
    [$experience] = scrum87HatchExperience($owner, [
        ['name' => 'A', 'display_order' => 1, 'parameters' => [
            ['name' => 'De A', 'value' => '1', 'value_type' => 'number', 'display_order' => 1],
        ]],
        ['name' => 'B', 'display_order' => 2],
        ['name' => 'C', 'display_order' => 3, 'parameters' => [
            ['name' => 'De C', 'value' => 'sí', 'value_type' => 'text', 'display_order' => 1],
        ]],
    ]);

    $page = scrum87HatchPage($owner, $experience);
    [$uidA, , $uidC] = scrum87HatchUids($page)['configurations'];

    $page->call('removeConfiguration', 1);
    $configurations = $page->get('configurations');

    expect(array_keys($configurations))->toBe([0, 1])
        ->and(scrum87HatchUids($page)['configurations'])->toBe([$uidA, $uidC])
        ->and($configurations[1]['parameters'][0]['name'])->toBe('De C')
        ->and($configurations[1]['parameters'][0]['value_type'])->toBe('text')
        ->and($configurations[1]['parameters'][0]['value'])->toBe('sí');
});

// 6. Guardar respeta el orden de la pantalla (display_order 1..n en los dos niveles). Nombre y observación vacíos se guardan como null.
it('guarda las configuraciones y sus parámetros en el orden de la pantalla', function () {
    $owner = scrum87HatchOwner();
    [$experience, $revision] = scrum87HatchExperience($owner);

    $page = scrum87HatchPage($owner, $experience)
        ->call('addConfiguration')
        ->call('addConfiguration')
        ->set('configurations.0.name', 'Contorno')
        ->set('configurations.1.observation', 'Pasada final')
        ->call('addHatchParameter', 0)
        ->call('addHatchParameter', 0)
        ->call('addHatchParameter', 1);

    scrum87HatchFillRow($page, 0, 0, ['value_type' => 'number', 'name' => 'Potencia', 'value' => '40', 'unit' => '%']);
    scrum87HatchFillRow($page, 0, 1, ['value_type' => 'boolean', 'name' => 'Bidireccional', 'value' => '0']);
    scrum87HatchFillRow($page, 1, 0, ['value_type' => 'text', 'name' => 'Patrón', 'value' => 'Zigzag']);

    $page->call('saveConfigurations')
        ->assertHasNoErrors()
        ->assertSet('configurationsSaved', true);

    expect(scrum87HatchSaved($revision))->toBe([
        ['name' => 'Contorno', 'observation' => null, 'display_order' => 1, 'parameters' => [
            ['name' => 'Potencia', 'value' => '40', 'unit' => '%', 'value_type' => 'number', 'display_order' => 1],
            ['name' => 'Bidireccional', 'value' => '0', 'unit' => null, 'value_type' => 'boolean', 'display_order' => 2],
        ]],
        ['name' => null, 'observation' => 'Pasada final', 'display_order' => 2, 'parameters' => [
            ['name' => 'Patrón', 'value' => 'Zigzag', 'unit' => null, 'value_type' => 'text', 'display_order' => 1],
        ]],
    ]);
});

// 7. Los parámetros Hatch se envían sin la clave `observation`: el validador de Hatch la rechaza aunque sea null.
it('envía los parámetros Hatch sin la clave observation', function () {
    $owner = scrum87HatchOwner();
    [$experience, $revision] = scrum87HatchExperience($owner);

    $page = scrum87HatchPage($owner, $experience)
        ->call('addConfiguration')
        ->call('addHatchParameter', 0);

    scrum87HatchFillRow($page, 0, 0, ['value_type' => 'number', 'name' => 'Interlineado', 'value' => '0.1', 'unit' => 'mm']);

    $payload = (fn () => $this->configurationsPayload())->call($page->instance());

    expect(array_keys($payload[0]['parameters'][0]))->toBe(['name', 'value', 'unit', 'value_type', 'display_order']);

    $page->call('saveConfigurations')->assertHasNoErrors();

    expect(scrum87HatchSaved($revision)[0]['parameters'])->toHaveCount(1);
});

// 8. La coma decimal se normaliza solo en los valores numéricos Hatch (mismo criterio que los parámetros técnicos).
it('normaliza la coma solo en valores numéricos Hatch', function (string $type, string $input, string $expected) {
    $owner = scrum87HatchOwner();
    [$experience, $revision] = scrum87HatchExperience($owner);

    $page = scrum87HatchPage($owner, $experience)
        ->call('addConfiguration')
        ->call('addHatchParameter', 0);

    scrum87HatchFillRow($page, 0, 0, ['value_type' => $type, 'name' => 'Parámetro', 'value' => $input]);

    $page->call('saveConfigurations')
        ->assertHasNoErrors()
        ->assertSet('configurations.0.parameters.0.value', $input);

    expect(scrum87HatchSaved($revision)[0]['parameters'][0]['value'])->toBe($expected);
})->with([
    'número con coma' => ['number', '3,5', '3.5'],
    'coma con espacio inicial' => ['number', ' 3,5', '3.5'],
    'punto con espacio final' => ['number', '3.5 ', '3.5'],
    'punto con tabulación inicial' => ['number', "\t3.5", '3.5'],
    'coma con tabulación inicial' => ['number', "\t3,5", '3.5'],
    'número negativo con más de 3 decimales' => ['number', '-0,12345', '-0.12345'],
    'texto con coma' => ['text', '3,5', '3,5'],
]);

// 9. Cambiar el tipo limpia solo el valor de ese parámetro de esa configuración.
it('limpia el valor al cambiar el tipo de un parámetro Hatch', function () {
    $owner = scrum87HatchOwner();
    [$experience] = scrum87HatchExperience($owner, [
        ['name' => 'A', 'display_order' => 1, 'parameters' => [
            ['name' => 'Ángulo', 'value' => '45', 'value_type' => 'number', 'display_order' => 1],
            ['name' => 'Velocidad', 'value' => '300', 'value_type' => 'number', 'display_order' => 2],
        ]],
        ['name' => 'B', 'display_order' => 2, 'parameters' => [
            ['name' => 'Ángulo', 'value' => '90', 'value_type' => 'number', 'display_order' => 1],
        ]],
    ]);

    scrum87HatchPage($owner, $experience)
        ->set('configurations.0.parameters.0.value_type', 'text')
        ->assertSet('configurations.0.parameters.0.value', '')
        ->assertSet('configurations.0.parameters.1.value', '300')
        ->assertSet('configurations.1.parameters.0.value', '90');
});

// 10. Un error en un parámetro Hatch se muestra bajo su campo (aria-invalid), conserva lo escrito
//     y no reemplaza lo que ya estaba guardado.
it('muestra el error Hatch bajo su campo, conserva lo escrito y no reemplaza nada', function (string $input) {
    $owner = scrum87HatchOwner();
    [$experience, $revision] = scrum87HatchExperience($owner, [
        ['name' => 'Existente', 'display_order' => 1, 'parameters' => [
            ['name' => 'Potencia', 'value' => '40', 'value_type' => 'number', 'display_order' => 1],
        ]],
    ]);

    $saved = scrum87HatchSaved($revision);

    $page = scrum87HatchPage($owner, $experience)
        ->call('addConfiguration')
        ->call('addHatchParameter', 1);

    scrum87HatchFillRow($page, 1, 0, ['value_type' => 'number', 'name' => 'Velocidad', 'value' => $input]);

    $page->call('saveConfigurations')
        ->assertHasErrors(['configurations.1.parameters.0.value'])
        ->assertSet('configurationsSaved', false)
        ->assertSet('configurations.1.parameters.0.value', $input);

    preg_match('/<input\b[^>]*\bwire:model="configurations\.1\.parameters\.0\.value"[^>]*>/i', $page->html(), $matches);

    expect($matches)->toHaveCount(1)
        ->and($matches[0])->toContain('aria-invalid="true"')
        ->and(scrum87HatchSaved($revision))->toBe($saved);
})->with([
    'letras' => ['abc'],
    'separadores mezclados' => ['1.234,5'],
    'varias comas' => ['1,2,3'],
    'espacio interior' => ['3, 5'],
    'texto con coma' => ['potencia, alta'],
]);

// 11. Guardar la lista vacía borra todas las configuraciones y sus parámetros.
it('guardar la lista vacía borra todas las configuraciones Hatch', function () {
    $owner = scrum87HatchOwner();
    [$experience, $revision] = scrum87HatchExperience($owner, [
        ['name' => 'A', 'display_order' => 1, 'parameters' => [
            ['name' => 'Potencia', 'value' => '40', 'value_type' => 'number', 'display_order' => 1],
        ]],
        ['name' => 'B', 'display_order' => 2],
    ]);

    scrum87HatchPage($owner, $experience)
        ->call('removeConfiguration', 0)
        ->call('removeConfiguration', 0)
        ->assertSet('configurations', [])
        ->call('saveConfigurations')
        ->assertHasNoErrors()
        ->assertSet('configurationsSaved', true);

    expect(scrum87HatchSaved($revision))->toBe([]);
});

// 12. Tope de 50 configuraciones: con 49 se puede agregar; con 50 el botón queda deshabilitado y el método
//     no agrega la 51. El estado se carga directo, sin pasar por la base.
it('no agrega más de 50 configuraciones y deshabilita el botón al llegar', function () {
    $owner = scrum87HatchOwner();
    [$experience] = scrum87HatchExperience($owner);

    $configurations = array_map(
        fn (int $i): array => ['uid' => "c{$i}", 'name' => '', 'observation' => '', 'parameters' => []],
        range(1, 49),
    );

    $addButton = function (Testable $page): string {
        preg_match('/<button\b[^>]*\bwire:click="addConfiguration"[^>]*>/i', $page->html(), $matches);

        return $matches[0] ?? '';
    };

    $page = scrum87HatchPage($owner, $experience)->set('configurations', $configurations);

    expect($addButton($page))->not->toBe('')->not->toContain('disabled="disabled"');

    $page->call('addConfiguration');
    expect($page->get('configurations'))->toHaveCount(50)
        ->and($addButton($page))->toContain('disabled="disabled"');

    $page->call('addConfiguration');
    expect($page->get('configurations'))->toHaveCount(50);
});

// 13. Tope de 100 parámetros por configuración: con 99 se puede agregar; con 100 el botón de esa
//     configuración queda deshabilitado y el método no agrega el 101.
it('no agrega más de 100 parámetros por configuración y deshabilita el botón al llegar', function () {
    $owner = scrum87HatchOwner();
    [$experience] = scrum87HatchExperience($owner);

    $rows = array_map(
        fn (int $i): array => ['uid' => "p{$i}", 'name' => "P{$i}", 'value_type' => 'number', 'value' => (string) $i, 'unit' => ''],
        range(1, 99),
    );

    $addButton = function (Testable $page): string {
        preg_match('/<button\b[^>]*\bwire:click="addHatchParameter\(0\)"[^>]*>/i', $page->html(), $matches);

        return $matches[0] ?? '';
    };

    $page = scrum87HatchPage($owner, $experience)
        ->call('addConfiguration')
        ->set('configurations.0.parameters', $rows);

    expect($addButton($page))->not->toBe('')->not->toContain('disabled="disabled"');

    $page->call('addHatchParameter', 0);
    expect($page->get('configurations.0.parameters'))->toHaveCount(100)
        ->and($addButton($page))->toContain('disabled="disabled"');

    $page->call('addHatchParameter', 0);
    expect($page->get('configurations.0.parameters'))->toHaveCount(100);
});

// 14. Sin can_edit: solo lectura (h2 por configuración, sin formulario ni wire:model) y guardar devuelve 403.
it('sin can_edit muestra Hatch en solo lectura y no permite guardar', function () {
    $owner = scrum87HatchOwner();
    [$experience, $revision] = scrum87HatchExperience($owner, [
        ['name' => 'Relleno registrado', 'display_order' => 1, 'parameters' => [
            ['name' => 'Ángulo registrado', 'value' => '45', 'value_type' => 'number', 'display_order' => 1],
        ]],
    ], submitted: true);

    $page = scrum87HatchPage($owner, $experience)->assertSet('canEdit', false);
    $html = $page->html();

    expect($html)->not->toContain('wire:submit="saveConfigurations"')
        ->and($html)->not->toContain('wire:model="configurations.')
        ->and($html)->toMatch('/<h2\b[^>]*>\s*Relleno registrado\s*<\/h2>/')
        ->and($html)->toContain('Ángulo registrado');

    $page->call('saveConfigurations')->assertForbidden();

    expect(array_column(scrum87HatchSaved($revision), 'name'))->toBe(['Relleno registrado']);
});

// 15. Asignar la lista completa ($key = null en el hook) no falla ni limpia valores.
it('asignar la lista completa de configuraciones no rompe el hook', function () {
    $owner = scrum87HatchOwner();
    [$experience] = scrum87HatchExperience($owner);

    scrum87HatchPage($owner, $experience)
        ->set('configurations', [
            ['uid' => 'c1', 'name' => 'A', 'observation' => '', 'parameters' => [
                ['uid' => 'p1', 'name' => 'Ángulo', 'value_type' => 'number', 'value' => '45', 'unit' => '°'],
            ]],
        ])
        ->assertHasNoErrors()
        ->assertSet('configurations.0.parameters.0.value', '45');
});

// 16. Regresión del bug de wire:key: al quitar la configuración del medio cambia la clave de la que se mueve
//     y la de sus parámetros, así Livewire reemplaza el bloque en vez de moverlo con wire:model viejos.
//     Livewire::test no corre JS: el comportamiento en el navegador sigue siendo una prueba manual.
it('cambia las claves de la configuración movida y de sus parámetros al quitar la del medio', function () {
    $owner = scrum87HatchOwner();
    [$experience] = scrum87HatchExperience($owner, [
        ['name' => 'A', 'display_order' => 1, 'parameters' => [['name' => 'De A', 'value' => '1', 'value_type' => 'number', 'display_order' => 1]]],
        ['name' => 'B', 'display_order' => 2, 'parameters' => [['name' => 'De B', 'value' => '2', 'value_type' => 'number', 'display_order' => 1]]],
        ['name' => 'C', 'display_order' => 3, 'parameters' => [['name' => 'De C', 'value' => '3', 'value_type' => 'number', 'display_order' => 1]]],
    ]);

    $keys = function (Testable $page): array {
        preg_match_all('/wire:key="(configuration[^"]*)"/', $page->html(), $matches);

        return $matches[1];
    };

    $page = scrum87HatchPage($owner, $experience);
    ['configurations' => [$uidA, $uidB, $uidC], 'parameters' => [[$pA], [$pB], [$pC]]] = scrum87HatchUids($page);

    expect($keys($page))->toBe([
        "configuration-{$uidA}-0", "configurations.0.parameters-{$pA}-0",
        "configuration-{$uidB}-1", "configurations.1.parameters-{$pB}-0",
        "configuration-{$uidC}-2", "configurations.2.parameters-{$pC}-0",
    ]);

    $page->call('removeConfiguration', 1);

    expect($keys($page))->toBe([
        "configuration-{$uidA}-0", "configurations.0.parameters-{$pA}-0",
        "configuration-{$uidC}-1", "configurations.1.parameters-{$pC}-0",
    ])
        ->and($page->html())->not->toContain('wire:model="configurations.2.');
});

// 17. Los dos guardados son independientes: guardar Hatch no toca los parámetros técnicos, y al revés.
it('guardar Hatch no toca los parámetros técnicos y guardar parámetros no toca Hatch', function () {
    $owner = scrum87HatchOwner();
    [$experience, $revision] = scrum87HatchExperience($owner, [
        ['name' => 'Relleno', 'display_order' => 1],
    ]);
    $revision->technicalParameters()->create(['name' => 'Potencia', 'value' => '75', 'value_type' => 'number', 'display_order' => 1]);

    $page = scrum87HatchPage($owner, $experience)
        ->set('configurations.0.name', 'Relleno nuevo')
        ->set('parameters.0.name', 'Potencia sin guardar')
        ->call('saveConfigurations')
        ->assertHasNoErrors();

    expect(array_column(scrum87HatchSaved($revision), 'name'))->toBe(['Relleno nuevo'])
        ->and($revision->technicalParameters()->pluck('name')->all())->toBe(['Potencia']);

    $page->set('configurations.0.name', 'Relleno sin guardar')
        ->call('saveParameters')
        ->assertHasNoErrors();

    expect($revision->technicalParameters()->pluck('name')->all())->toBe(['Potencia sin guardar'])
        ->and(array_column(scrum87HatchSaved($revision), 'name'))->toBe(['Relleno nuevo']);
});

// 18. Cada aviso de error aparece solo en su sección: el HTML se corta en el formulario de Hatch
//     (wire:submit="saveConfigurations"); antes queda el formulario de parámetros y después el de Hatch.
//     Sin texto dependiente del idioma: se cuentan los role="alert" de los avisos de sección.
it('muestra el aviso de error solo en la sección que falló', function () {
    $owner = scrum87HatchOwner();
    [$experience] = scrum87HatchExperience($owner);

    $split = fn (Testable $page): array => explode('wire:submit="saveConfigurations"', $page->html(), 2);

    // Cuenta los avisos de sección: Flux pone role="alert" en el contenedor de error de cada campo
    // (vacío y oculto si no hay error), marcado con data-flux-error. Esos no cuentan.
    $sectionAlerts = fn (string $html): int => preg_match_all('/<div\b(?![^>]*\bdata-flux-error\b)[^>]*\brole="alert"[^>]*>/', $html);

    // Error de Hatch: el aviso está después del corte y no antes.
    $hatchPage = scrum87HatchPage($owner, $experience)
        ->call('addConfiguration')
        ->call('addHatchParameter', 0);

    scrum87HatchFillRow($hatchPage, 0, 0, ['value_type' => 'number', 'name' => 'Velocidad', 'value' => 'abc']);

    $hatchPage->call('saveConfigurations')->assertHasErrors(['configurations.0.parameters.0.value']);
    [$parametersPart, $hatchPart] = $split($hatchPage);

    expect($sectionAlerts($parametersPart))->toBe(0)
        ->and($sectionAlerts($hatchPart))->toBe(1);

    // Error de parámetros: el aviso está antes del corte y no después.
    $parametersPage = scrum87HatchPage($owner, $experience)->call('addParameter');

    $parametersPage->set('parameters.0.value_type', 'number')
        ->set('parameters.0.name', 'Velocidad')
        ->set('parameters.0.value', 'abc')
        ->call('saveParameters')
        ->assertHasErrors(['parameters.0.value']);
    [$parametersPart, $hatchPart] = $split($parametersPage);

    expect($sectionAlerts($parametersPart))->toBe(1)
        ->and($sectionAlerts($hatchPart))->toBe(0);
});

// 19. Antes de cada guardado la revisión cargada se vuelve a resolver (ResolveEditableExperienceRevision
//     con el revisionId de la pantalla): si mientras tanto apareció la versión 2, la cargada ya no es la
//     vigente y los dos guardados dan 403 sin tocar ninguna de las dos revisiones.
it('si después de cargar aparece una versión nueva, los dos guardados dan 403 y no cambian nada', function () {
    $owner = scrum87HatchOwner();
    [$experience, $revision] = scrum87HatchExperience($owner, [
        ['name' => 'Relleno registrado', 'display_order' => 1, 'parameters' => [
            ['name' => 'Ángulo registrado', 'value' => '45', 'value_type' => 'number', 'display_order' => 1],
        ]],
    ]);
    $revision->technicalParameters()->create(['name' => 'Potencia registrada', 'value' => '75', 'value_type' => 'number', 'display_order' => 1]);

    // Una pantalla por guardado: después de un 403 la respuesta no trae el estado del componente y
    // no se puede volver a llamar sobre la misma instancia. Las dos se cargan antes del cambio.
    $parametersPage = scrum87HatchPage($owner, $experience)
        ->assertSet('canEdit', true)
        ->set('parameters.0.name', 'Potencia sin guardar');
    $hatchPage = scrum87HatchPage($owner, $experience)
        ->assertSet('canEdit', true)
        ->set('configurations.0.name', 'Relleno sin guardar');

    $newVersion = $experience->revisions()->create([
        'version_number' => 2,
        'material_id' => $revision->material_id,
        'work_type_id' => $revision->work_type_id,
        'title' => 'Versión 2',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);

    $before = scrum87HatchSaved($revision);

    $parametersPage->call('saveParameters')->assertForbidden();
    $hatchPage->call('saveConfigurations')->assertForbidden();

    expect($revision->technicalParameters()->pluck('name')->all())->toBe(['Potencia registrada'])
        ->and(scrum87HatchSaved($revision))->toBe($before)
        ->and(array_column($before, 'name'))->toBe(['Relleno registrado'])
        ->and($newVersion->technicalParameters()->count())->toBe(0)
        ->and($newVersion->hatchConfigurations()->count())->toBe(0);
});

// 20. Si la experiencia se borra después de cargar la pantalla, el resolver ya no la encuentra entre las
//     del usuario: los dos guardados dan 404 y la revisión conserva lo que tenía.
it('si después de cargar se borra la experiencia, los dos guardados dan 404', function () {
    $owner = scrum87HatchOwner();
    [$experience, $revision] = scrum87HatchExperience($owner, [
        ['name' => 'Relleno registrado', 'display_order' => 1],
    ]);
    $revision->technicalParameters()->create(['name' => 'Potencia registrada', 'value' => '75', 'value_type' => 'number', 'display_order' => 1]);

    // Una pantalla por guardado (ver test 19); las dos se cargan antes de borrar la experiencia.
    $parametersPage = scrum87HatchPage($owner, $experience)->set('parameters.0.name', 'Potencia sin guardar');
    $hatchPage = scrum87HatchPage($owner, $experience)->set('configurations.0.name', 'Relleno sin guardar');

    $experience->delete();

    $parametersPage->call('saveParameters')->assertNotFound();
    $hatchPage->call('saveConfigurations')->assertNotFound();

    expect($revision->technicalParameters()->pluck('name')->all())->toBe(['Potencia registrada'])
        ->and(array_column(scrum87HatchSaved($revision), 'name'))->toBe(['Relleno registrado']);
});
