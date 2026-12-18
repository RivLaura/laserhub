<?php

use App\Actions\Experiences\StorePhoto;
use App\Actions\Experiences\VersionApprovedExperienceParameters;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('experience_photos');
});

function approvedCollectionVersionFixture(): array
{
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $experience = $owner->experiences()->create(['status' => Experience::STATUS_PENDING]);
    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'title' => 'Grabado',
        'description' => 'Material de muestra',
        'result' => 'Resultado de muestra',
        'material_id' => Material::create(['name' => 'MDF', 'active' => true])->id,
        'work_type_id' => WorkType::create(['name' => 'Grabado', 'active' => true])->id,
    ]);
    $revision->technicalParameters()->create(['name' => 'Lente', 'value' => 'Original', 'value_type' => 'string']);
    $revision->hatchConfigurations()->create(['name' => 'Base'])->hatchParameters()->create([
        'name' => 'Potencia', 'value' => '10', 'value_type' => 'number',
    ]);
    $photos = [
        app(StorePhoto::class)->execute($owner, $revision, UploadedFile::fake()->image('uno.png', 9, 8), 'Original', 1),
        app(StorePhoto::class)->execute($owner, $revision, UploadedFile::fake()->image('dos.png', 10, 8), null, 2),
    ];
    $revision->update(['submitted_at' => now()]);
    $revision->moderations()->create([
        'moderator_id' => User::factory()->create()->id,
        'decision' => Experience::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);
    $experience->update(['status' => Experience::STATUS_APPROVED]);

    return [$owner, $experience, $revision, $photos];
}

function approvedCollectionEditor(string $component, User $owner, ExperienceRevision $source)
{
    $props = ['experienceId' => $source->experience_id, 'revisionId' => $source->id];
    if ($component === 'photos') {
        $props['canEdit'] = false;
        $props['versioning'] = true;
    }

    return Livewire::actingAs($owner)->test('experience-form.'.$component, $props);
}

test('shows the collection editors only on the approved source', function () {
    [$owner, $experience, $source] = approvedCollectionVersionFixture();
    $this->actingAs($owner)->get(route('my-experiences.show', $experience))
        ->assertOk()->assertSeeHtml('data-version-collections')->assertSeeHtml('data-version-photos');
    $experience->update(['status' => Experience::STATUS_PENDING]);
    $this->get(route('my-experiences.show', ['experience' => $experience, 'revision' => $source->id]))
        ->assertOk()->assertDontSeeHtml('data-version-collections')->assertDontSeeHtml('data-version-photos');
});

test('confirms only the chosen technical collection and navigates to the exact revision', function (string $section) {
    [$owner, $experience, $source] = approvedCollectionVersionFixture();
    $page = approvedCollectionEditor('version-collections', $owner, $source)
        ->set('parameters.0.value', 'Nuevo')
        ->set('configurations.0.parameters.0.value', '20')
        ->call('requestCollectionVersion', $section)
        ->assertSet('pendingCollection', $section);

    expect($experience->revisions()->count())->toBe(1);
    $page->call('cancelCollectionVersion')->assertSet('pendingCollection', null)
        ->assertSet('parameters.0.value', 'Nuevo')
        ->assertSet('configurations.0.parameters.0.value', '20')
        ->call('requestCollectionVersion', $section)
        ->call('confirmCollectionVersion')->assertHasNoErrors();

    $target = $experience->latestRevision()->firstOrFail();
    $page->assertRedirect(route('my-experiences.edit', ['experience' => $experience->id, 'revision' => $target->id]));
    expect($target->version_number)->toBe(2)
        ->and($target->technicalParameters()->sole()->value)->toBe($section === 'parameters' ? 'Nuevo' : 'Original')
        ->and($target->technicalParameters()->sole()->value_type)->toBe('string')
        ->and($target->hatchConfigurations()->sole()->hatchParameters()->sole()->value)->toBe($section === 'configurations' ? '20' : '10')
        ->and($target->photos()->count())->toBe(0)
        ->and($source->photos()->count())->toBe(2);
})->with(['parameters', 'configurations']);

test('prepares a photo order before one explicit confirmation', function () {
    [$owner, $experience, $source, [$first, $second]] = approvedCollectionVersionFixture();
    $page = approvedCollectionEditor('photos', $owner, $source)
        ->call('moveDown', $first->id)
        ->assertSet('preparedOrder', [$second->id, $first->id])
        ->call('requestPhotoOrder')->assertSet('pendingPhotoOperation', 'reorder');

    expect($experience->revisions()->count())->toBe(1);
    $page->call('cancelPhotoVersion')->assertSet('preparedOrder', [$second->id, $first->id])
        ->call('requestPhotoOrder')->call('confirmPhotoVersion')->assertHasNoErrors();
    $target = $experience->latestRevision()->firstOrFail();
    $page->assertRedirect(route('my-experiences.edit', ['experience' => $experience->id, 'revision' => $target->id]));
    expect($target->photos()->orderBy('display_order')->pluck('file_name')->all())->toBe(['dos.png', 'uno.png'])
        ->and($source->photos()->orderBy('display_order')->pluck('file_name')->all())->toBe(['uno.png', 'dos.png']);
});

test('shows the confirmation for each collection and preserves independent drafts on equivalence and validation', function () {
    [$owner, $experience, $source] = approvedCollectionVersionFixture();
    $page = approvedCollectionEditor('version-collections', $owner, $source)
        ->set('configurations.0.name', 'Hatch preparado')
        ->call('requestCollectionVersion', 'parameters')
        ->assertSeeHtml('data-version-draft-warning')
        ->call('confirmCollectionVersion')
        ->assertSeeHtml('data-version-equivalent')
        ->assertSet('configurations.0.name', 'Hatch preparado')
        ->assertNoRedirect()
        ->set('parameters.0.name', '')
        ->call('requestCollectionVersion', 'parameters')
        ->call('confirmCollectionVersion')
        ->assertHasErrors('parameters.0.name')
        ->assertHasNoErrors('configurations.0.name')
        ->assertSet('parameters.0.name', '')
        ->assertSet('configurations.0.name', 'Hatch preparado')
        ->assertNoRedirect();

    expect($experience->revisions()->count())->toBe(1)
        ->and($source->technicalParameters()->sole()->name)->toBe('Lente');
});

test('prepares visible order changes for both collections without touching the source', function (string $section) {
    [$owner, $experience, $source] = approvedCollectionVersionFixture();
    $page = approvedCollectionEditor('version-collections', $owner, $source);
    if ($section === 'parameters') {
        $page->call('addParameter')->set('parameters.1.name', 'Segunda')->set('parameters.1.value', '7,5')
            ->call('moveParameter', 1, -1)->assertSet('parameters.0.name', 'Segunda');
    } else {
        $page->call('addHatchParameter', 0)->set('configurations.0.parameters.1.name', 'Segunda')
            ->set('configurations.0.parameters.1.value', '7,5')
            ->call('moveHatchParameter', 0, 1, -1)->assertSet('configurations.0.parameters.0.name', 'Segunda')
            ->call('addConfiguration')->set('configurations.1.name', 'Adicional')->call('moveConfiguration', 1, -1);
    }

    expect($experience->revisions()->count())->toBe(1);
    $page->call('requestCollectionVersion', $section)->call('confirmCollectionVersion')->assertHasNoErrors();
    $target = $experience->latestRevision()->firstOrFail();
    if ($section === 'parameters') {
        expect($target->technicalParameters()->orderBy('display_order')->pluck('value')->all())->toBe(['7.5', 'Original']);
    } else {
        $configurations = $target->hatchConfigurations()->orderBy('display_order')->get();
        expect($configurations->pluck('name')->all())->toBe(['Adicional', 'Base'])
            ->and($configurations[1]->hatchParameters()->orderBy('display_order')->pluck('value')->all())->toBe(['7.5', '10']);
    }
})->with(['parameters', 'configurations']);

test('can clear an entire collection using the existing removal controls', function (string $section, string $remove, string $relation) {
    [$owner, $experience, $source] = approvedCollectionVersionFixture();
    approvedCollectionEditor('version-collections', $owner, $source)
        ->call($remove, 0)->call('requestCollectionVersion', $section)->call('confirmCollectionVersion')->assertHasNoErrors();

    expect($experience->latestRevision()->firstOrFail()->{$relation}()->count())->toBe(0)
        ->and($source->{$relation}()->count())->toBe(1);
})->with([
    ['parameters', 'removeParameter', 'technicalParameters'],
    ['configurations', 'removeConfiguration', 'hatchConfigurations'],
]);

test('confirms a prepared photo mutation once and keeps the historical files', function (string $operation) {
    [$owner, $experience, $source, [$first, $second]] = approvedCollectionVersionFixture();
    $page = approvedCollectionEditor('photos', $owner, $source);
    $disk = Storage::disk('experience_photos');
    $hash = hash('sha256', $disk->get($first->path));
    $id = $first->id;

    match ($operation) {
        'add' => $page->set('photos', [UploadedFile::fake()->image('nueva.png'), UploadedFile::fake()->image('segunda.png')])->call('uploadPhotos'),
        'replace' => $page->set("replacement.{$id}", UploadedFile::fake()->image('reemplazo.png', 12, 8))->call('replacePhoto', $id),
        'delete' => $page->call('confirmDelete', $id),
        'alt' => $page->set("altTexts.{$id}", '   ')->call('saveAltText', $id),
    };

    $page->assertSet('pendingPhotoOperation', $operation)->assertSeeHtml('data-version-draft-warning');
    expect($experience->revisions()->count())->toBe(1);
    $page->call('confirmPhotoVersion')->assertHasNoErrors();
    $target = $experience->latestRevision()->firstOrFail();
    $page->assertRedirect(route('my-experiences.edit', ['experience' => $experience->id, 'revision' => $target->id]));

    $photos = $target->photos()->orderBy('display_order')->get();
    expect($experience->revisions()->count())->toBe(2)
        ->and(hash('sha256', $disk->get($first->path)))->toBe($hash)
        ->and($source->photos()->orderBy('id')->pluck('id')->all())->toBe([$first->id, $second->id])
        ->and(session('my-experience-new-version.has_photos'))->toBeTrue();

    match ($operation) {
        'add' => expect($photos->pluck('file_name')->all())->toBe(['uno.png', 'dos.png', 'nueva.png', 'segunda.png']),
        'replace' => expect($photos->first()->file_name)->toBe('reemplazo.png'),
        'delete' => expect($photos->pluck('file_name')->all())->toBe(['dos.png']),
        'alt' => expect($photos->first()->alt_text)->toBeNull(),
    };
})->with(['add', 'replace', 'delete', 'alt']);

test('can exclude the last photo and preserve its historical file', function () {
    [$owner, $experience, $source, [$first, $second]] = approvedCollectionVersionFixture();
    $second->delete();
    $page = approvedCollectionEditor('photos', $owner, $source)->call('confirmDelete', $first->id)
        ->assertSee('Es la única fotografía')->call('confirmPhotoVersion')->assertHasNoErrors();

    expect($experience->latestRevision()->firstOrFail()->photos()->count())->toBe(0)
        ->and($source->photos()->count())->toBe(1)
        ->and(session('my-experience-new-version.has_photos'))->toBeNull();
    Storage::disk('experience_photos')->assertExists($first->path);
});

test('preserves other prepared photo changes and temporaries on error cancel and equivalence', function () {
    [$owner, $experience, $source, [$first, $second]] = approvedCollectionVersionFixture();
    $page = approvedCollectionEditor('photos', $owner, $source)
        ->set("altTexts.{$second->id}", 'Pendiente')
        ->set("replacement.{$first->id}", UploadedFile::fake()->image('renamed.png', 9, 8))
        ->set('photos', [UploadedFile::fake()->image('válida.png'), UploadedFile::fake()->create('inválida.pdf', 2, 'application/pdf')])
        ->call('uploadPhotos')->call('confirmPhotoVersion')->assertHasErrors('photos.1')
        ->assertSet("altTexts.{$second->id}", 'Pendiente')
        ->assertSet('photos', fn (array $files): bool => count($files) === 2)
        ->assertSeeHtml('alt="Vista previa del reemplazo"')
        ->call('replacePhoto', $first->id)->call('cancelPhotoVersion')
        ->assertSet('pendingPhotoOperation', null)
        ->call('replacePhoto', $first->id)->call('confirmPhotoVersion')
        ->assertSeeHtml('data-version-equivalent')
        ->assertSet("altTexts.{$second->id}", 'Pendiente')
        ->assertSet('photos', fn (array $files): bool => count($files) === 2)
        ->assertNoRedirect();

    expect($page->get("replacement.{$first->id}")->getClientOriginalName())->toBe('renamed.png')
        ->and($experience->revisions()->count())->toBe(1)
        ->and($experience->fresh()->status)->toBe(Experience::STATUS_APPROVED);
});

test('reports stale photo and technical confirmations without transferring the draft', function (string $component) {
    [$owner, $experience, $source, [$first]] = approvedCollectionVersionFixture();
    $page = approvedCollectionEditor($component, $owner, $source);
    if ($component === 'photos') {
        $page->set("altTexts.{$first->id}", 'Preparado')->call('saveAltText', $first->id);
    } else {
        $page->set('configurations.0.name', 'Preparado')->call('requestCollectionVersion', 'configurations');
    }

    $current = app(VersionApprovedExperienceParameters::class)->execute($owner, $experience->id, $source->id, [])->revision;
    if ($component === 'photos') {
        $page->call('confirmPhotoVersion')->assertHasErrors('photoVersion.conflict')
            ->assertSet("altTexts.{$first->id}", 'Preparado');
    } else {
        $page->call('confirmCollectionVersion')->assertHasErrors('configurations.conflict')
            ->assertSet('configurations.0.name', 'Preparado');
    }

    $page->assertSee('Consultar la revisión vigente')->assertNoRedirect();
    expect($experience->revisions()->count())->toBe(2)
        ->and($current->fresh()->hatchConfigurations()->sole()->name)->toBe('Base')
        ->and($source->photos()->findOrFail($first->id)->alt_text)->toBe('Original');
})->with(['photos', 'version-collections']);

test('declines direct confirms without a pending operation', function (string $component, string $method) {
    [$owner, $experience, $source] = approvedCollectionVersionFixture();
    approvedCollectionEditor($component, $owner, $source)->call($method)->assertForbidden();
    expect($experience->revisions()->count())->toBe(1);
})->with([['photos', 'confirmPhotoVersion'], ['version-collections', 'confirmCollectionVersion']]);

test('does not expose or mount a version editor for historical and foreign sources', function (string $component) {
    [$owner, $experience, $source] = approvedCollectionVersionFixture();
    $this->actingAs($owner)->get(route('my-experiences.show', $experience))->assertSeeHtml('data-version-draft-warning');
    $foreign = User::factory()->create();
    $foreign->assignRole('usuario');
    approvedCollectionEditor($component, $foreign, $source)->assertNotFound();

    $experience->revisions()->create([...$source->only(['title', 'description', 'result', 'material_id', 'work_type_id']), 'version_number' => 2]);
    approvedCollectionEditor($component, $owner, $source)->assertForbidden();
    $this->actingAs($owner)->get(route('my-experiences.show', ['experience' => $experience, 'revision' => $source->id]))
        ->assertOk()->assertSeeHtml('data-historical')->assertDontSeeHtml('data-version-collections')->assertDontSeeHtml('data-version-photos');
})->with(['photos', 'version-collections']);

test('locks version identities mode and staged confirmation state', function (string $component, string $property, mixed $value) {
    [$owner, , $source] = approvedCollectionVersionFixture();
    $page = approvedCollectionEditor($component, $owner, $source);
    expect(fn () => $page->set($property, $value))
        ->toThrow(CannotUpdateLockedPropertyException::class);
})->with([
    ['version-collections', 'experienceId', 9999],
    ['version-collections', 'revisionId', 9999],
    ['version-collections', 'pendingCollection', 'parameters'],
    ['photos', 'versioning', false],
    ['photos', 'revisionId', 9999],
    ['photos', 'pendingPhotoId', 9999],
    ['photos', 'preparedOrder', [9999]],
]);

test('reports a persistence failure without exposing details or clearing another draft', function () {
    [$owner, $experience, $source] = approvedCollectionVersionFixture();
    $this->mock(VersionApprovedExperienceParameters::class)
        ->shouldReceive('execute')->once()->andThrow(new RuntimeException('internal persistence detail'));

    approvedCollectionEditor('version-collections', $owner, $source)
        ->set('parameters.0.value', 'Preparado')
        ->set('configurations.0.name', 'Otro borrador')
        ->call('requestCollectionVersion', 'parameters')
        ->call('confirmCollectionVersion')
        ->assertHasErrors('parameters.persistence')
        ->assertDontSee('internal persistence detail')
        ->assertSet('parameters.0.value', 'Preparado')
        ->assertSet('configurations.0.name', 'Otro borrador')
        ->assertNoRedirect();

    expect($experience->revisions()->count())->toBe(1);
});

function emptyHistoricalOptionals(ExperienceRevision $source): void
{
    $source->technicalParameters()->sole()->update(['unit' => '', 'observation' => '']);
    $configuration = $source->hatchConfigurations()->sole();
    $configuration->update(['name' => '', 'observation' => '']);
    $configuration->hatchParameters()->sole()->update(['unit' => '']);
}

test('preserves historical empty optionals when confirming the same collection', function (string $section, bool $restore) {
    [$owner, $experience, $source] = approvedCollectionVersionFixture();
    emptyHistoricalOptionals($source);
    $editor = approvedCollectionEditor('version-collections', $owner, $source);
    if ($restore) {
        $field = $section === 'parameters' ? 'parameters.0.unit' : 'configurations.0.name';
        $editor->set($field, 'Temporal')->set($field, '');
    }

    $editor->call('requestCollectionVersion', $section)->call('confirmCollectionVersion')->assertHasNoErrors();

    expect($experience->revisions()->count())->toBe(1)
        ->and($experience->fresh()->status)->toBe(Experience::STATUS_APPROVED);
    $editor->assertSeeHtml('data-version-equivalent')->assertNoRedirect();
})->with(['parameters', 'configurations'])->with([false, true]);

test('preserves historical alt text when confirming it unchanged', function (string $historical) {
    [$owner, $experience, $source, [$photo]] = approvedCollectionVersionFixture();
    $photo->update(['alt_text' => $historical]);

    $editor = approvedCollectionEditor('photos', $owner, $source)
        ->call('saveAltText', $photo->id)->call('confirmPhotoVersion')->assertHasNoErrors();

    expect($experience->revisions()->count())->toBe(1)
        ->and($experience->fresh()->status)->toBe(Experience::STATUS_APPROVED)
        ->and($photo->fresh()->alt_text)->toBe($historical);
    $editor->assertSeeHtml('data-version-equivalent')->assertNoRedirect();
})->with(['', '   ']);

test('keeps empty historical optionals when changing another field', function (string $section) {
    [$owner, $experience, $source] = approvedCollectionVersionFixture();
    emptyHistoricalOptionals($source);
    $field = $section === 'parameters' ? 'parameters.0.value' : 'configurations.0.parameters.0.value';

    approvedCollectionEditor('version-collections', $owner, $source)
        ->set($field, '20')->call('requestCollectionVersion', $section)->call('confirmCollectionVersion')->assertHasNoErrors();

    $target = $experience->latestRevision()->firstOrFail();
    $expected = $section === 'parameters' ? '20' : 'Original';
    expect($experience->revisions()->count())->toBe(2)
        ->and($target->technicalParameters()->sole()->only(['unit', 'observation', 'value']))->toBe([
            'unit' => '', 'observation' => '', 'value' => $expected,
        ]);
    $hatch = $target->hatchConfigurations()->sole();
    expect($hatch->only(['name', 'observation']))->toBe(['name' => '', 'observation' => ''])
        ->and($hatch->hatchParameters()->sole()->only(['unit', 'value']))->toBe([
            'unit' => '', 'value' => $section === 'configurations' ? '20' : '10',
        ])
        ->and($source->technicalParameters()->sole()->value)->toBe('Original')
        ->and($source->hatchConfigurations()->sole()->hatchParameters()->sole()->value)->toBe('10');
})->with(['parameters', 'configurations']);

test('keeps parameter optionals with their row after reordering removing and clearing a field', function () {
    [$owner, $experience, $source] = approvedCollectionVersionFixture();
    emptyHistoricalOptionals($source);
    $source->technicalParameters()->create(['name' => 'Nulo', 'value' => '1', 'value_type' => 'number', 'observation' => 'Quitar']);
    $source->technicalParameters()->create(['name' => 'Eliminar', 'value' => '2', 'value_type' => 'number', 'unit' => '']);

    approvedCollectionEditor('version-collections', $owner, $source)
        ->call('moveParameter', 1, -1)->call('removeParameter', 2)
        ->set('parameters.0.observation', '')
        ->call('requestCollectionVersion', 'parameters')->call('confirmCollectionVersion')->assertHasNoErrors();

    $target = $experience->latestRevision()->firstOrFail();
    expect($target->technicalParameters()->orderBy('display_order')->get()->map->only(['name', 'unit', 'observation'])->all())->toBe([
        ['name' => 'Nulo', 'unit' => null, 'observation' => null],
        ['name' => 'Lente', 'unit' => '', 'observation' => ''],
    ])->and($source->technicalParameters()->count())->toBe(3);
});

test('keeps Hatch optionals with the right configurations and children after moving and removing rows', function () {
    [$owner, $experience, $source] = approvedCollectionVersionFixture();
    emptyHistoricalOptionals($source);
    $original = $source->hatchConfigurations()->sole();
    $original->hatchParameters()->create(['name' => 'Nulo', 'value' => '1', 'value_type' => 'number']);
    $original->hatchParameters()->create(['name' => 'Eliminar', 'value' => '2', 'value_type' => 'number', 'unit' => '']);
    $source->hatchConfigurations()->create([]);
    $source->hatchConfigurations()->create(['name' => 'Eliminar']);

    approvedCollectionEditor('version-collections', $owner, $source)
        ->call('moveConfiguration', 1, -1)->call('removeConfiguration', 2)
        ->call('moveHatchParameter', 1, 1, -1)->call('removeHatchParameter', 1, 2)
        ->call('requestCollectionVersion', 'configurations')->call('confirmCollectionVersion')->assertHasNoErrors();

    $target = $experience->latestRevision()->firstOrFail();
    [$nulls, $empties] = $target->hatchConfigurations()->orderBy('display_order')->get()->all();
    expect($nulls->only(['name', 'observation']))->toBe(['name' => null, 'observation' => null])
        ->and($empties->only(['name', 'observation']))->toBe(['name' => '', 'observation' => ''])
        ->and($empties->hatchParameters()->orderBy('display_order')->get()->map->only(['name', 'unit'])->all())->toBe([
            ['name' => 'Nulo', 'unit' => null],
            ['name' => 'Potencia', 'unit' => ''],
        ])
        ->and($source->hatchConfigurations()->count())->toBe(3)
        ->and($original->hatchParameters()->count())->toBe(3);
});

test('rejects a client replacing a row identity used to preserve historical optionals', function (string $property, mixed $value) {
    [$owner, $experience, $source] = approvedCollectionVersionFixture();
    emptyHistoricalOptionals($source);
    approvedCollectionEditor('version-collections', $owner, $source)->set($property, $value)->assertForbidden();

    expect($experience->revisions()->count())->toBe(1);
})->with([
    ['parameters.0.uid', 'replacement'],
    ['configurations.0.parameters.0', ['uid' => 'replacement']],
]);

test('normalizes historical empty optionals as before when saving an editable revision', function () {
    [$owner, $experience, $source] = approvedCollectionVersionFixture();
    emptyHistoricalOptionals($source);
    $source->moderations()->delete();
    $source->update(['submitted_at' => null]);
    $experience->update(['status' => Experience::STATUS_PENDING]);

    Livewire::actingAs($owner)->test('pages::experiences.edit', ['experience' => $experience->id])
        ->call('saveParameters')->call('saveConfigurations')->assertHasNoErrors();

    $configuration = $source->hatchConfigurations()->sole();
    expect($source->technicalParameters()->sole()->only(['unit', 'observation']))->toBe(['unit' => null, 'observation' => null])
        ->and($configuration->only(['name', 'observation']))->toBe(['name' => null, 'observation' => null])
        ->and($configuration->hatchParameters()->sole()->unit)->toBeNull()
        ->and($experience->revisions()->count())->toBe(1);
});
