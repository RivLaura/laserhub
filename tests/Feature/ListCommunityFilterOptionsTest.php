<?php

use App\Actions\Experiences\ListCommunityFilterOptions;
use App\Models\Category;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Support\Facades\DB;

test('allows verified and unverified users without write permissions', function (bool $verified) {
    $factory = User::factory();
    $user = ($verified ? $factory : $factory->unverified())->create();

    expect($user->hasVerifiedEmail())->toBe($verified)
        ->and($user->can('experiences.create'))->toBeFalse()
        ->and($user->can('experiences.update-own'))->toBeFalse();

    $options = app(ListCommunityFilterOptions::class)->execute($user);

    expect(array_keys($options))->toBe(['materials', 'work_types'])
        ->and($options['materials'])->toBeEmpty()
        ->and($options['work_types'])->toBeEmpty()
        ->and($options['materials'])->not->toBe($options['work_types']);
})->with([true, false]);

test('returns active options to guests for the public catalog', function () {
    Material::create(['name' => 'Vidrio', 'active' => true]);
    Material::create(['name' => 'Oculto', 'active' => false]);

    $options = app(ListCommunityFilterOptions::class)->execute(null);

    expect($options['materials']->pluck('name')->all())->toBe(['Vidrio']);
});

test('returns only active options in stable order through read-only queries', function () {
    $user = User::factory()->create();
    $glass = Material::create(['name' => 'Vidrio', 'active' => true]);
    $acrylic = Material::create(['name' => 'Acrílico', 'description' => 'Transparente', 'active' => true]);
    Material::create(['name' => 'MDF', 'active' => false]);

    $engraving = WorkType::create(['name' => 'Grabado', 'active' => true]);
    $cutting = WorkType::create(['name' => 'Corte', 'active' => true]);
    WorkType::create(['name' => 'Marcado', 'active' => false]);

    $category = Category::create(['name' => 'Archivada', 'type' => 'material', 'active' => false]);
    $category->materials()->attach($glass);
    $category->workTypes()->attach($engraving);

    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $options = app(ListCommunityFilterOptions::class)->execute($user);
        $queries = array_column(DB::getQueryLog(), 'query');
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    expect($options['materials']->all())->toBe([
        ['id' => $acrylic->id, 'name' => 'Acrílico'],
        ['id' => $glass->id, 'name' => 'Vidrio'],
    ])->and($options['work_types']->all())->toBe([
        ['id' => $cutting->id, 'name' => 'Corte'],
        ['id' => $engraving->id, 'name' => 'Grabado'],
    ]);

    $this->assertDatabaseCount('experiences', 0);
    foreach ($queries as $query) {
        expect($query)->toStartWith('select ');
    }

    $catalogQueries = array_filter(
        $queries,
        static fn (string $query): bool => preg_match('/ from ["`](materials|work_types)["`] /', $query) === 1,
    );

    expect($catalogQueries)->toHaveCount(2);

    foreach ($catalogQueries as $query) {
        expect($query)->toMatch('/order by ["`]name["`] asc, ["`]id["`] asc$/');
    }
});

test('returns the available catalog when the other is empty', function (string $model, string $populated, string $empty) {
    $user = User::factory()->create();
    $option = $model::create(['name' => 'Opción activa', 'active' => true]);

    $options = app(ListCommunityFilterOptions::class)->execute($user);

    expect($options[$populated]->all())->toBe([
        ['id' => $option->id, 'name' => 'Opción activa'],
    ])->and($options[$empty])->toBeEmpty();
})->with([
    [Material::class, 'materials', 'work_types'],
    [WorkType::class, 'work_types', 'materials'],
]);
