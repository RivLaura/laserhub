<?php

/*
 * v1.2: parámetros láser estructurados. Potencia, velocidad, frecuencia, pasadas e intervalo de
 * línea se reconocen al guardar, se normalizan y se usan para filtrar el catálogo por rango y para
 * comparar experiencias. Lo que no se reconoce queda como texto libre, sin cambios.
 */

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\TechnicalParameter;
use App\Models\User;
use App\Models\WorkType;
use App\Support\LaserParameters\ReclassifyLaserParameters;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * @param  list<array{0: string, 1: string, 2?: string|null}>  $parameters  [nombre, valor, unidad]
 */
function structuredRevision(string $title, array $parameters = [], bool $approved = true): ExperienceRevision
{
    $owner = User::factory()->create(['name' => 'Autora '.$title]);
    $experience = $owner->experiences()->create([
        'status' => $approved ? Experience::STATUS_APPROVED : Experience::STATUS_PENDING,
    ]);
    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'title' => $title,
        'description' => 'Descripción de '.$title,
        'result' => 'Resultado de '.$title,
        'material_id' => Material::firstOrCreate(['name' => 'Madera'], ['active' => true])->id,
        'work_type_id' => WorkType::firstOrCreate(['name' => 'Grabado'], ['active' => true])->id,
        'submitted_at' => now(),
    ]);

    foreach ($parameters as $order => $parameter) {
        $revision->technicalParameters()->create([
            'name' => $parameter[0],
            'value' => $parameter[1],
            'unit' => $parameter[2] ?? null,
            'value_type' => is_numeric(str_replace(',', '.', $parameter[1])) ? 'number' : 'text',
            'display_order' => $order + 1,
        ]);
    }

    if ($approved) {
        $revision->moderations()->create([
            'moderator_id' => $owner->id,
            'decision' => Experience::STATUS_APPROVED,
            'reviewed_at' => now(),
        ]);
    }

    return $revision;
}

test('saving a parameter stores its recognized kind and normalized value without touching what was written', function () {
    $revision = structuredRevision('Grabado en mm/min', [
        ['Velocidad', '6000', 'mm/min'],
        ['Modo', 'Línea'],
    ]);

    $speed = $revision->technicalParameters()->where('name', 'Velocidad')->sole();
    expect($speed->kind)->toBe('speed')
        ->and($speed->normalized_value)->toEqual(100.0)
        ->and($speed->normalized_unit)->toBe('mm/s')
        ->and($speed->value)->toBe('6000')
        ->and($speed->unit)->toBe('mm/min');

    $mode = $revision->technicalParameters()->where('name', 'Modo')->sole();
    expect($mode->kind)->toBeNull()->and($mode->normalized_value)->toBeNull();

    // Si la persona cambia el nombre a algo que no se reconoce, el dato derivado se limpia.
    $speed->update(['name' => 'Avance']);
    expect($speed->fresh()->kind)->toBeNull();
});

test('hatch parameters are classified too', function () {
    $revision = structuredRevision('Marcado con relleno');
    $configuration = $revision->hatchConfigurations()->create(['name' => 'Relleno', 'display_order' => 1]);
    $interval = $configuration->hatchParameters()->create([
        'name' => 'Intervalo', 'value' => '0.03', 'unit' => 'mm', 'value_type' => 'number', 'display_order' => 1,
    ]);

    expect($interval->fresh()->kind)->toBe('line_interval')
        ->and($interval->fresh()->normalized_value)->toEqual(0.03);
});

test('existing records are reclassified and unrecognized ones are kept as they were', function () {
    $revision = structuredRevision('Datos anteriores a v1.2');
    $now = now()->subYear();

    // Como quedaron antes de la migración: sin columnas derivadas.
    DB::table('technical_parameters')->insert([
        ['experience_revision_id' => $revision->id, 'name' => 'Potencia', 'value' => '25', 'unit' => '%', 'value_type' => 'number', 'display_order' => 1, 'created_at' => $now, 'updated_at' => $now],
        ['experience_revision_id' => $revision->id, 'name' => 'Resolución', 'value' => '254', 'unit' => 'DPI', 'value_type' => 'number', 'display_order' => 2, 'created_at' => $now, 'updated_at' => $now],
        ['experience_revision_id' => $revision->id, 'name' => 'Potencia', 'value' => 'entre 20 y 30', 'unit' => '%', 'value_type' => 'text', 'display_order' => 3, 'created_at' => $now, 'updated_at' => $now],
    ]);

    $summary = app(ReclassifyLaserParameters::class)->execute();

    expect($summary['technical_parameters'])->toBe(['total' => 3, 'recognized' => 2]);

    $rows = TechnicalParameter::query()->orderBy('display_order')->get();
    expect($rows[0]->only(['kind', 'normalized_value', 'normalized_unit']))->toEqual(['kind' => 'power', 'normalized_value' => 25.0, 'normalized_unit' => '%'])
        ->and($rows[1]->only(['kind', 'normalized_value', 'normalized_unit']))->toEqual(['kind' => 'line_interval', 'normalized_value' => 0.1, 'normalized_unit' => 'mm'])
        ->and($rows[2]->kind)->toBeNull()
        ->and($rows[2]->value)->toBe('entre 20 y 30')
        ->and($rows[0]->updated_at->toDateString())->toBe($now->toDateString());
});

test('the parameters:reclassify command reports what it recognized', function () {
    structuredRevision('Con parámetros', [['Pasadas', '2'], ['Enfoque', 'Superficie']]);

    $this->artisan('parameters:reclassify')
        ->expectsOutput('technical_parameters: 1 de 2 parámetros reconocidos.')
        ->assertSuccessful();
});

test('the catalog filters by parameter ranges in canonical units', function () {
    structuredRevision('Grabado lento', [['Potencia', '30', '%'], ['Velocidad', '6000', 'mm/min']]);
    structuredRevision('Grabado rápido', [['Potencia', '60', '%'], ['Velocidad', '800', 'mm/s']]);
    structuredRevision('Diodo en watts', [['Potencia', '5', 'W'], ['Velocidad', '50', 'mm/s']]);
    structuredRevision('Sin parámetros');
    structuredRevision('Pendiente lenta', [['Velocidad', '100', 'mm/s']], approved: false);

    Livewire::test('pages::experiences.index')
        ->assertSee('Grabado lento')
        ->assertSee('Sin parámetros')
        // 6000 mm/min = 100 mm/s
        ->set('ranges.speed.min', '90')
        ->set('ranges.speed.max', '150')
        ->assertSee('Grabado lento')
        ->assertDontSee('Grabado rápido')
        ->assertDontSee('Diodo en watts')
        ->assertDontSee('Sin parámetros')
        ->assertDontSee('Pendiente lenta')
        ->set('ranges.speed.min', '')
        ->set('ranges.speed.max', '')
        ->set('ranges.power.min', '50')
        ->assertSee('Grabado rápido')
        ->assertDontSee('Grabado lento')
        ->assertDontSee('Diodo en watts')
        ->set('powerUnit', 'W')
        ->set('ranges.power.min', '1')
        ->set('ranges.power.max', '10')
        ->assertSee('Diodo en watts')
        ->assertDontSee('Grabado rápido')
        ->call('clearFilters')
        ->assertSee('Grabado lento')
        ->assertSee('Sin parámetros');
});

test('the catalog filter matches hatch parameters', function () {
    $revision = structuredRevision('Fibra con hatch');
    $revision->hatchConfigurations()->create(['name' => 'Relleno', 'display_order' => 1])
        ->hatchParameters()->create(['name' => 'Intervalo', 'value' => '0.02', 'unit' => 'mm', 'value_type' => 'number', 'display_order' => 1]);
    structuredRevision('CO2 a 254 DPI', [['Resolución', '254', 'DPI']]);

    Livewire::test('pages::experiences.index')
        ->set('ranges.line_interval.max', '0,05')
        ->assertSee('Fibra con hatch')
        ->assertDontSee('CO2 a 254 DPI');
});

test('invalid ranges show an error instead of results', function (string $min, string $max, string $message) {
    structuredRevision('Grabado lento', [['Velocidad', '100', 'mm/s']]);

    Livewire::test('pages::experiences.index')
        ->set('ranges.speed.min', $min)
        ->set('ranges.speed.max', $max)
        ->assertSee(__($message))
        ->assertDontSee('Grabado lento');
})->with([
    'texto' => ['rápido', '', 'experiences.community_range_invalid'],
    'negativo' => ['-5', '', 'experiences.community_range_invalid'],
    'mínimo mayor' => ['200', '100', 'experiences.community_range_order'],
]);

test('ranges can come from the url', function () {
    structuredRevision('Grabado lento', [['Velocidad', '100', 'mm/s']]);
    structuredRevision('Grabado rápido', [['Velocidad', '800', 'mm/s']]);

    $this->get(route('community.experiences.index', ['speed_min' => '500']))
        ->assertOk()
        ->assertSee('Grabado rápido')
        ->assertDontSee('Grabado lento');
});

test('catalog cards summarize the recognized parameters', function () {
    structuredRevision('Grabado lento', [['Potencia', '30', '%'], ['Velocidad', '6000', 'mm/min'], ['Modo', 'Línea']]);

    Livewire::test('pages::experiences.index')
        ->assertSeeInOrder(['Potencia:', '30 %', 'Velocidad:', '100 mm/s'])
        ->assertDontSee('Línea');
});

test('visitors can pick up to three experiences to compare', function () {
    $ids = collect(['Uno', 'Dos', 'Tres', 'Cuatro'])
        ->map(fn (string $title): int => structuredRevision($title)->experience_id);

    $page = Livewire::test('pages::experiences.index')
        ->call('toggleCompare', $ids[0])
        ->assertSee('Elegí al menos una más.')
        ->call('toggleCompare', $ids[1])
        ->call('toggleCompare', $ids[2])
        ->call('toggleCompare', $ids[3])
        ->assertSet('compare', [$ids[0], $ids[1], $ids[2]])
        ->assertSee(route('community.experiences.compare', ['ids' => "{$ids[0]},{$ids[1]},{$ids[2]}"]), false);

    $page->call('toggleCompare', $ids[1])->assertSet('compare', [$ids[0], $ids[2]])
        ->call('clearCompare')->assertSet('compare', []);
});

test('the comparison lines up experiences side by side', function () {
    $slow = structuredRevision('Grabado lento', [['Potencia', '30', '%'], ['Velocidad', '6000', 'mm/min'], ['Enfoque', 'Superficie']]);
    $fast = structuredRevision('Grabado rápido', [['Potencia', '60', '%'], ['Velocidad', '800', 'mm/s'], ['Enfoque', 'Superficie']]);

    $this->get(route('community.experiences.compare', ['ids' => "{$slow->experience_id},{$fast->experience_id}"]))
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex" />', false)
        ->assertSeeInOrder(['Grabado lento', 'Grabado rápido', 'Parámetros principales', 'Potencia', '30 %', '60 %', 'Velocidad', '100 mm/s (6000 mm/min)', '800 mm/s', 'Otros parámetros', 'Enfoque', 'Superficie', 'Superficie']);
});

test('the comparison only shows publishable experiences', function () {
    $published = structuredRevision('Publicada');
    $pending = structuredRevision('Pendiente secreta', approved: false);

    $this->get(route('community.experiences.compare', ['ids' => "{$published->experience_id},{$pending->experience_id}"]))
        ->assertOk()
        ->assertDontSee('Pendiente secreta')
        ->assertSee('ya no están publicadas');
});

test('the comparison asks for two or three valid experiences', function (string $ids) {
    $this->get(route('community.experiences.compare', ['ids' => $ids]))
        ->assertOk()
        ->assertSee('Elegí entre 2 y 3 experiencias');
})->with(['una sola' => ['1'], 'cuatro' => ['1,2,3,4'], 'no numérico' => ['1,abc'], 'vacío' => ['']]);

test('the edit form offers shortcuts for the recognized parameters', function () {
    $this->seed(RolePermissionSeeder::class);
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $experience = $owner->experiences()->create(['status' => Experience::STATUS_PENDING]);
    $experience->revisions()->create([
        'version_number' => 1,
        'title' => 'Borrador',
        'description' => 'Descripción',
        'result' => 'Resultado',
        'material_id' => Material::firstOrCreate(['name' => 'Madera'], ['active' => true])->id,
        'work_type_id' => WorkType::firstOrCreate(['name' => 'Grabado'], ['active' => true])->id,
    ]);

    Livewire::actingAs($owner)
        ->test('pages::experiences.edit', ['experience' => $experience->id])
        ->call('addPresetParameter', 'speed')
        ->assertSet('parameters.0.name', 'Velocidad')
        ->assertSet('parameters.0.unit', 'mm/s')
        ->assertSet('parameters.0.value_type', 'number')
        ->set('parameters.0.value', '250')
        ->assertSee('Se reconoce como velocidad: 250 mm/s')
        ->call('addPresetParameter', 'nada')
        ->assertNotFound();
});
