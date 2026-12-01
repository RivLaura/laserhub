<?php

/*
 * SCRUM-90 — Pruebas de interfaz de la carga de fotografías (<livewire:experience-form.photos>).
 * Las reglas de StorePhoto (formatos, tamaño, autorización, almacenamiento privado) ya están cubiertas en
 * los tests de backend; acá solo se prueba la pantalla. Sin textos dependientes del idioma: se verifican
 * claves de error, datos guardados y atributos data-*.
 * Helpers con prefijo propio (scrum90*): Pest los declara globales.
 */

use App\Actions\Experiences\ResolveEditableExperienceRevision;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake((string) config('photos.disk'));
});

function scrum90Owner(): User
{
    $user = User::factory()->create();
    $user->assignRole('usuario');

    return $user;
}

/**
 * Experiencia en borrador con una revisión (enviada si $submitted).
 *
 * @return array{0: Experience, 1: ExperienceRevision}
 */
function scrum90Experience(User $owner, bool $submitted = false): array
{
    $material = Material::firstOrCreate(['name' => 'MDF fotos SCRUM-90'], ['active' => true]);
    $workType = WorkType::firstOrCreate(['name' => 'Grabado fotos SCRUM-90'], ['active' => true]);

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Experiencia fotos SCRUM-90',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
        'submitted_at' => $submitted ? now() : null,
    ]);

    return [$experience, $revision];
}

/**
 * El componente tal como lo monta "Editar experiencia".
 */
function scrum90Photos(User $user, ExperienceRevision $revision, bool $canEdit = true): Testable
{
    return Livewire::actingAs($user)->test('experience-form.photos', [
        'experienceId' => $revision->experience_id,
        'revisionId' => $revision->id,
        'canEdit' => $canEdit,
    ]);
}

function scrum90Disk(): Filesystem
{
    return Storage::disk((string) config('photos.disk'));
}

// 1. Una foto válida se guarda en el disco privado y en la revisión, con texto alternativo nulo y posición automática.
it('sube una fotografía jpg y la guarda en la revisión', function () {
    $owner = scrum90Owner();
    [, $revision] = scrum90Experience($owner);

    $page = scrum90Photos($owner, $revision)
        ->set('photos', [UploadedFile::fake()->image('resultado.jpg', 120, 80)])
        ->call('uploadPhotos')
        ->assertHasNoErrors()
        ->assertSet('photos', [])
        ->assertSet('uploadedCount', 1);

    $photo = $revision->photos()->sole();

    expect($photo->file_name)->toBe('resultado.jpg')
        ->and($photo->alt_text)->toBeNull()
        ->and($photo->display_order)->toBe(1)
        ->and(scrum90Disk()->exists($photo->path))->toBeTrue()
        ->and(array_column($page->get('stored'), 'id'))->toBe([$photo->id]);
});

// 2. Varias fotos de los tres formatos se guardan en el orden de la selección.
it('sube varias fotografías jpg, png y webp en el orden elegido', function () {
    $owner = scrum90Owner();
    [, $revision] = scrum90Experience($owner);

    scrum90Photos($owner, $revision)
        ->set('photos', [
            UploadedFile::fake()->image('primera.jpg'),
            UploadedFile::fake()->image('segunda.png'),
            UploadedFile::fake()->image('tercera.webp'),
        ])
        ->call('uploadPhotos')
        ->assertHasNoErrors()
        ->assertSet('uploadedCount', 3);

    $photos = $revision->photos()->orderBy('id')->get();

    expect($photos->pluck('file_name')->all())->toBe(['primera.jpg', 'segunda.png', 'tercera.webp'])
        ->and($photos->pluck('mime_type')->all())->toBe(['image/jpeg', 'image/png', 'image/webp'])
        ->and($photos->pluck('display_order')->all())->toBe([1, 2, 3])
        ->and(count(scrum90Disk()->allFiles()))->toBe(3);
});

// 3 y 4. Un archivo que el backend rechaza (tipo o tamaño) queda seleccionado con su error en photos.0.
it('muestra el error del backend bajo la foto rechazada y no guarda nada', function (Closure $file) {
    $owner = scrum90Owner();
    [, $revision] = scrum90Experience($owner);

    $page = scrum90Photos($owner, $revision)
        ->set('photos', [$file()])
        ->call('uploadPhotos')
        ->assertHasErrors(['photos.0'])
        ->assertHasNoErrors(['photos'])
        ->assertSet('uploadedCount', 0);

    expect($page->get('photos'))->toHaveCount(1)
        ->and($revision->photos()->count())->toBe(0)
        ->and(scrum90Disk()->allFiles())->toBe([]);
})->with([
    'pdf' => [fn () => UploadedFile::fake()->create('documento.pdf', 10, 'application/pdf')],
    'más de 5 MB' => [fn () => UploadedFile::fake()->image('grande.jpg')->size(6000)],
    // SCRUM-186: imagen de un formato que no está en config('photos.allowed_extensions').
    'gif' => [fn () => UploadedFile::fake()->image('animada.gif')],
    // SCRUM-186: extensión .jpg con tipo PDF. Fuera de los tests Livewire detecta el tipo por el contenido;
    // en los tests usa el tipo que declara el archivo falso, por eso se declara application/pdf.
    'jpg que es pdf' => [fn () => UploadedFile::fake()->create('foto.jpg', 10, 'application/pdf')],
]);

// 5. Éxito parcial: la válida se guarda y sale de la selección; la rechazada queda sola, con el error en su nuevo índice.
it('guarda las válidas y deja seleccionada solo la rechazada con su error reindexado', function () {
    $owner = scrum90Owner();
    [, $revision] = scrum90Experience($owner);

    $page = scrum90Photos($owner, $revision)
        ->set('photos', [
            UploadedFile::fake()->image('valida.jpg'),
            UploadedFile::fake()->create('documento.pdf', 10, 'application/pdf'),
        ])
        ->call('uploadPhotos')
        ->assertHasErrors(['photos.0'])
        ->assertHasNoErrors(['photos.1'])
        ->assertSet('uploadedCount', 1);

    $remaining = $page->get('photos');

    expect($remaining)->toHaveCount(1)
        ->and($remaining[0]->getClientOriginalName())->toBe('documento.pdf')
        ->and($revision->photos()->pluck('file_name')->all())->toBe(['valida.jpg']);
});

// 6. Quitar una foto de la selección antes de subir reindexa las demás.
it('quita una foto de la selección y reindexa las demás', function () {
    $owner = scrum90Owner();
    [, $revision] = scrum90Experience($owner);

    $page = scrum90Photos($owner, $revision)
        ->set('photos', [
            UploadedFile::fake()->image('primera.jpg'),
            UploadedFile::fake()->image('segunda.jpg'),
        ])
        ->call('removeSelected', 0);

    $remaining = $page->get('photos');

    expect(array_keys($remaining))->toBe([0])
        ->and($remaining[0]->getClientOriginalName())->toBe('segunda.jpg')
        ->and($revision->photos()->count())->toBe(0);
});

// 7. Sin selección, el botón sigue habilitado: uploadPhotos agrega el error en la clave photos.
it('sin selección agrega el error en photos y no guarda nada', function () {
    $owner = scrum90Owner();
    [, $revision] = scrum90Experience($owner);

    scrum90Photos($owner, $revision)
        ->call('uploadPhotos')
        ->assertHasErrors(['photos'])
        ->assertSet('uploadedCount', null);

    expect($revision->photos()->count())->toBe(0);
});

// 8. Sin can_edit no hay selector, y aunque se llame igual a uploadPhotos el resolver responde 403.
it('sin can_edit no muestra el selector y la subida da 403', function () {
    $owner = scrum90Owner();
    [, $revision] = scrum90Experience($owner, submitted: true);

    $page = scrum90Photos($owner, $revision, canEdit: false);
    $html = $page->html();

    expect($html)->not->toContain('type="file"')
        ->and($html)->not->toContain('wire:submit="uploadPhotos"');

    $page->set('photos', [UploadedFile::fake()->image('resultado.jpg')])
        ->call('uploadPhotos')
        ->assertForbidden();

    expect($revision->photos()->count())->toBe(0)
        ->and(scrum90Disk()->allFiles())->toBe([]);
});

// 9. Si después de cargar aparece la versión 2, la revisión cargada ya no es la vigente: 403 y nada guardado.
it('si después de cargar aparece una versión nueva, la subida da 403 y no guarda nada', function () {
    $owner = scrum90Owner();
    [$experience, $revision] = scrum90Experience($owner);

    $page = scrum90Photos($owner, $revision)
        ->set('photos', [UploadedFile::fake()->image('resultado.jpg')]);

    $newVersion = $experience->revisions()->create([
        'version_number' => 2,
        'material_id' => $revision->material_id,
        'work_type_id' => $revision->work_type_id,
        'title' => 'Versión 2',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);

    $page->call('uploadPhotos')->assertForbidden();

    expect($revision->photos()->count())->toBe(0)
        ->and($newVersion->photos()->count())->toBe(0)
        ->and(scrum90Disk()->allFiles())->toBe([]);
});

// 10. Si después de cargar se borra la experiencia, el resolver ya no la encuentra: 404 y nada guardado.
it('si después de cargar se borra la experiencia, la subida da 404', function () {
    $owner = scrum90Owner();
    [$experience, $revision] = scrum90Experience($owner);

    $page = scrum90Photos($owner, $revision)
        ->set('photos', [UploadedFile::fake()->image('resultado.jpg')]);

    $experience->delete();

    $page->call('uploadPhotos')->assertNotFound();

    expect($revision->photos()->count())->toBe(0)
        ->and(scrum90Disk()->allFiles())->toBe([]);
});

// 11. Las fotos ya guardadas se listan al cargar y la lista se refresca después de subir.
it('lista las fotos guardadas al cargar y la refresca después de subir', function () {
    $owner = scrum90Owner();
    [, $revision] = scrum90Experience($owner);

    $existing = $revision->photos()->create([
        'path' => "experiences/{$revision->experience_id}/revisions/{$revision->id}/existente.jpg",
        'file_name' => 'existente.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 2048,
    ]);

    // La foto existente la lee el componente al montar (ListRevisionPhotos), no se la pasa la página.
    $page = scrum90Photos($owner, $revision);

    expect($page->html())->toContain('data-photo-id="'.$existing->id.'"')
        ->and($page->html())->not->toContain('data-stored-empty');

    $page->set('photos', [UploadedFile::fake()->image('nueva.jpg')])
        ->call('uploadPhotos')
        ->assertHasNoErrors();

    $new = $revision->photos()->where('file_name', 'nueva.jpg')->sole();

    expect(array_column($page->get('stored'), 'id'))->toBe([$existing->id, $new->id])
        ->and($page->html())->toContain('data-photo-id="'.$new->id.'"');
});

// 12. "Editar experiencia" incluye el componente, que monta con las fotos de la revisión.
it('la página de edición incluye el componente de fotos con las fotos de la revisión', function () {
    $owner = scrum90Owner();
    [$experience, $revision] = scrum90Experience($owner);

    $photo = $revision->photos()->create([
        'path' => "experiences/{$experience->id}/revisions/{$revision->id}/existente.jpg",
        'file_name' => 'existente.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 2048,
    ]);

    $this->actingAs($owner)
        ->get(route('my-experiences.edit', $experience->id))
        ->assertOk()
        ->assertSeeLivewire('experience-form.photos')
        ->assertSee('data-photo-id="'.$photo->id.'"', false);

    scrum90Photos($owner, $revision)->assertSet('stored', [[
        'id' => $photo->id,
        'file_name' => 'existente.jpg',
        'file_size' => 2048,
        'alt_text' => null,
        'v' => substr(sha1($photo->path), 0, 12),
    ]]);
});

// 13. El aviso de que la foto es obligatoria para enviar a revisión se ve con y sin can_edit.
it('muestra el aviso de foto obligatoria con y sin can_edit', function (bool $canEdit) {
    $owner = scrum90Owner();
    [, $revision] = scrum90Experience($owner, submitted: ! $canEdit);

    $html = scrum90Photos($owner, $revision, canEdit: $canEdit)->html();

    expect(substr_count($html, 'data-photo-requirement'))->toBe(1)
        ->and($html)->toContain('data-stored-empty');
})->with(['con can_edit' => [true], 'sin can_edit' => [false]]);

// 14. La revisión se vuelve a resolver antes de cada StorePhoto (una vez por foto).
it('resuelve la revisión editable antes de cada foto', function () {
    $owner = scrum90Owner();
    [, $revision] = scrum90Experience($owner);

    $spy = new class extends ResolveEditableExperienceRevision
    {
        public int $calls = 0;

        public function execute(User $user, int $experienceId, ?int $revisionId = null): ExperienceRevision
        {
            $this->calls++;

            return parent::execute($user, $experienceId, $revisionId);
        }
    };
    app()->instance(ResolveEditableExperienceRevision::class, $spy);

    scrum90Photos($owner, $revision)
        ->set('photos', [
            UploadedFile::fake()->image('primera.jpg'),
            UploadedFile::fake()->image('segunda.jpg'),
            UploadedFile::fake()->image('tercera.jpg'),
        ])
        ->call('uploadPhotos')
        ->assertHasNoErrors();

    expect($spy->calls)->toBe(3)
        ->and($revision->photos()->count())->toBe(3);
});
