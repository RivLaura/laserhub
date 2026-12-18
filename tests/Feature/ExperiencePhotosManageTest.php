<?php

/*
 * SCRUM-93 — Pruebas de interfaz de las fotografías guardadas (<livewire:experience-form.photos>).
 * Se arma por etapas: 3a miniaturas, portada y solo lectura; después texto alternativo, borrado, reemplazo
 * y orden. Las reglas de las Actions ya están cubiertas en los tests de backend: acá se prueba la pantalla,
 * sin textos dependientes del idioma (atributos data-*, URLs y estado).
 * Helpers con prefijo propio (scrum93*): Pest los declara globales.
 */

use App\Actions\Experiences\ListRevisionPhotos;
use App\Actions\Experiences\ReorderExperiencePhotos;
use App\Actions\Experiences\ReplacePhoto;
use App\Actions\Experiences\ResolveEditableExperienceRevision;
use App\Actions\Experiences\ValidatePhotoUpload;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\Photo;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake((string) config('photos.disk'));
});

function scrum93Owner(): User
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
function scrum93Experience(User $owner, bool $submitted = false): array
{
    $material = Material::firstOrCreate(['name' => 'MDF fotos SCRUM-93'], ['active' => true]);
    $workType = WorkType::firstOrCreate(['name' => 'Grabado fotos SCRUM-93'], ['active' => true]);

    $experience = Experience::create(['user_id' => $owner->id, 'status' => Experience::STATUS_PENDING]);

    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Experiencia fotos SCRUM-93',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
        'submitted_at' => $submitted ? now() : null,
    ]);

    return [$experience, $revision];
}

/** Foto guardada en la revisión, con su archivo en el disco privado falso. */
function scrum93Photo(ExperienceRevision $revision, string $name, ?int $order = null, ?string $alt = null): Photo
{
    $directory = "experiences/{$revision->experience_id}/revisions/{$revision->id}";
    $path = (string) Storage::disk((string) config('photos.disk'))
        ->putFileAs($directory, UploadedFile::fake()->image($name), $name);

    return $revision->photos()->create([
        'path' => $path,
        'file_name' => $name,
        'mime_type' => 'image/jpeg',
        'file_size' => 2048,
        'alt_text' => $alt,
        'display_order' => $order,
    ]);
}

function scrum93Photos(User $user, ExperienceRevision $revision, bool $canEdit = true): Testable
{
    return Livewire::actingAs($user)->test('experience-form.photos', [
        'experienceId' => $revision->experience_id,
        'revisionId' => $revision->id,
        'canEdit' => $canEdit,
    ]);
}

/** URL esperada de la miniatura: ruta protegida más la versión del archivo. */
function scrum93Url(Photo $photo): string
{
    return route('experience-photos.show', ['photo' => $photo->id, 'v' => substr(sha1($photo->path), 0, 12)]);
}

/** Etiqueta <input> del texto alternativo de una foto (para revisar sus atributos aria). */
function scrum93AltInput(string $html, Photo $photo): string
{
    preg_match('/<input[^>]*id="photo-alt-'.$photo->id.'"[^>]*>/', $html, $matches);

    return $matches[0] ?? '';
}

/** Archivo de la foto en el disco privado falso. */
function scrum93FileExists(Photo $photo): bool
{
    return Storage::disk((string) config('photos.disk'))->exists($photo->path);
}

/** @return list<int> ids en el orden que devuelve ListRevisionPhotos (el mismo criterio que usa el backend) */
function scrum93ListedIds(User $owner, ExperienceRevision $revision): array
{
    return app(ListRevisionPhotos::class)->execute($owner, $revision)->pluck('id')->all();
}

/** @return list<?int> display_order de cada foto de la revisión, por id ascendente */
function scrum93Orders(ExperienceRevision $revision): array
{
    return $revision->photos()->orderBy('id')->pluck('display_order')->all();
}

/** Etiqueta <button> con ese id (para revisar aria-disabled y wire:click). */
function scrum93ButtonTag(string $html, string $id): string
{
    preg_match('/<button[^>]*\bid="'.preg_quote($id, '/').'"[^>]*>/', $html, $matches);

    return $matches[0] ?? '';
}

/** @return list<int> ids de data-photo-id en el orden en que aparecen en el HTML */
function scrum93RenderedIds(string $html): array
{
    preg_match_all('/data-photo-id="(\d+)"/', $html, $matches);

    return array_map('intval', $matches[1]);
}

// 1. Cada foto guardada se ve con la URL protegida y su versión; la ruta física no aparece en el HTML ni en el estado.
it('muestra una miniatura por foto con la URL protegida y sin la ruta física', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $first = scrum93Photo($revision, 'primera.jpg');
    $second = scrum93Photo($revision, 'segunda.jpg');

    $html = scrum93Photos($owner, $revision)->html();

    expect($html)->toContain('src="'.scrum93Url($first).'"')
        ->and($html)->toContain('src="'.scrum93Url($second).'"')
        ->and($html)->not->toContain($first->path)
        ->and($html)->not->toContain($second->path);
});

// 2. Orden efectivo del backend (display_order, id) con nulas, numéricas y empates; portada solo en la primera.
it('respeta el orden efectivo con nulas, numéricas y empates y marca como portada solo la primera', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg', order: 2);
    $b = scrum93Photo($revision, 'b.jpg');
    $c = scrum93Photo($revision, 'c.jpg', order: 1);
    $d = scrum93Photo($revision, 'd.jpg');
    $e = scrum93Photo($revision, 'e.jpg', order: 1);
    $expected = [$b->id, $d->id, $c->id, $e->id, $a->id];

    $page = scrum93Photos($owner, $revision);
    $html = $page->html();
    $cover = strpos($html, 'data-cover');

    expect(array_column($page->get('stored'), 'id'))->toBe($expected)
        ->and(scrum93RenderedIds($html))->toBe($expected)
        ->and(substr_count($html, 'data-cover'))->toBe(1)
        ->and($cover)->toBeGreaterThan(strpos($html, 'data-photo-id="'.$b->id.'"'))
        ->and($cover)->toBeLessThan(strpos($html, 'data-photo-id="'.$d->id.'"'));
});

// 3. El texto alternativo guardado va en alt; sin texto, alt vacío (el nombre del archivo ya está visible).
it('usa el texto alternativo guardado y deja alt vacío cuando no hay', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $with = scrum93Photo($revision, 'con-alt.jpg', alt: 'Grabado en MDF de 3 mm');
    $without = scrum93Photo($revision, 'sin-alt.jpg');

    $html = scrum93Photos($owner, $revision)->html();

    expect($html)->toMatch('/<img[^>]*src="'.preg_quote(scrum93Url($with), '/').'"[^>]*alt="Grabado en MDF de 3 mm"/')
        ->and($html)->toMatch('/<img[^>]*src="'.preg_quote(scrum93Url($without), '/').'"[^>]*alt=""/');
});

// 4. Las miniaturas se ven en los dos modos; la marca de solo lectura, solo sin can_edit (revisión enviada).
it('muestra las miniaturas en los dos modos y la marca de solo lectura solo sin can_edit', function (bool $canEdit) {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner, submitted: ! $canEdit);
    $photo = scrum93Photo($revision, 'foto.jpg');

    $html = scrum93Photos($owner, $revision, canEdit: $canEdit)->html();

    expect($html)->toContain('src="'.scrum93Url($photo).'"')
        ->and(str_contains($html, 'data-read-only'))->toBe(! $canEdit);
})->with(['editable' => [true], 'solo lectura' => [false]]);

// 5. La versión de la miniatura cambia solo con el archivo: reordenar no la cambia; reemplazar, solo la de esa foto.
it('cambia la versión de la miniatura solo cuando cambia el archivo', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');
    $versions = fn (): array => collect(scrum93Photos($owner, $revision)->get('stored'))->pluck('v', 'id')->sortKeys()->all();

    $before = $versions();
    app(ReorderExperiencePhotos::class)->execute($owner, $revision, [$b->id, $a->id]);
    $afterReorder = $versions();
    app(ReplacePhoto::class)->execute($owner, $a->fresh(), UploadedFile::fake()->image('a-nueva.jpg'));
    $afterReplace = $versions();

    expect($afterReorder)->toBe($before)
        ->and($afterReplace[$a->id])->not->toBe($before[$a->id])
        ->and($afterReplace[$b->id])->toBe($before[$b->id]);
});

// 6. El montaje busca la revisión por su id y el de la experiencia: una revisión de otra experiencia da 404.
it('no monta con una revisión de otra experiencia', function () {
    $owner = scrum93Owner();
    [$experience] = scrum93Experience($owner);
    [, $otherRevision] = scrum93Experience($owner);

    Livewire::actingAs($owner)->test('experience-form.photos', [
        'experienceId' => $experience->id,
        'revisionId' => $otherRevision->id,
        'canEdit' => true,
    ])->assertNotFound();
});

// 7. Otro usuario no puede listar las fotos de una revisión en borrador (ListRevisionPhotos autoriza con view).
it('no monta para otro usuario', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    scrum93Photo($revision, 'foto.jpg');

    scrum93Photos(scrum93Owner(), $revision)->assertForbidden();
});

// 8. Guardar el texto alternativo de una foto: queda en la base y en el alt de la miniatura. La región role="status"
//    existe desde el principio (vacía) y el mensaje aparece solo después de guardar.
it('guarda el texto alternativo de una foto', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $photo = scrum93Photo($revision, 'foto.jpg');

    $page = scrum93Photos($owner, $revision);
    $statusRegion = '/<div id="photo-alt-'.$photo->id.'-status" role="status">/';

    expect($page->html())->toMatch($statusRegion)
        ->and($page->html())->not->toContain('data-alt-saved');

    $page->set("altTexts.{$photo->id}", 'Grabado en MDF de 3 mm')
        ->call('saveAltText', $photo->id)
        ->assertHasNoErrors();

    expect($photo->fresh()->alt_text)->toBe('Grabado en MDF de 3 mm')
        ->and($page->get('stored')[0]['alt_text'])->toBe('Grabado en MDF de 3 mm')
        ->and($page->get('altTextSavedId'))->toBe($photo->id)
        ->and($page->html())->toMatch('/<img[^>]*alt="Grabado en MDF de 3 mm"/')
        ->and($page->html())->toMatch($statusRegion)
        ->and($page->html())->toContain('data-alt-saved');
});

// 9. Vacío o solo espacios se guarda como null.
it('guarda como null un texto alternativo vacío', function (string $value) {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $photo = scrum93Photo($revision, 'foto.jpg', alt: 'Texto anterior');

    scrum93Photos($owner, $revision)
        ->set("altTexts.{$photo->id}", $value)
        ->call('saveAltText', $photo->id)
        ->assertHasNoErrors();

    expect($photo->fresh()->alt_text)->toBeNull();
})->with(['vacío' => [''], 'solo espacios' => ['   ']]);

// 10. Más de 255: error del backend bajo ese campo (aria-invalid y aria-describedby), sin tocar esa foto ni las demás.
it('muestra el error de más de 255 caracteres sin tocar ninguna foto', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $photo = scrum93Photo($revision, 'foto.jpg', alt: 'Texto anterior');
    $other = scrum93Photo($revision, 'otra.jpg', alt: 'Otra anterior');

    $page = scrum93Photos($owner, $revision)
        ->set("altTexts.{$photo->id}", str_repeat('a', 256))
        ->call('saveAltText', $photo->id)
        ->assertHasErrors(["altTexts.{$photo->id}"])
        ->assertHasNoErrors(["altTexts.{$other->id}"]);

    $input = scrum93AltInput($page->html(), $photo);

    expect($photo->fresh()->alt_text)->toBe('Texto anterior')
        ->and($other->fresh()->alt_text)->toBe('Otra anterior')
        ->and($page->get('altTexts')[$photo->id])->toBe(str_repeat('a', 256))
        ->and($input)->toContain('aria-invalid="true"')
        ->and($input)->toContain('photo-alt-'.$photo->id.'-error')
        ->and(scrum93AltInput($page->html(), $other))->not->toContain('aria-invalid')
        ->and($page->html())->not->toContain('data-alt-saved');
});

// 11. Guardar una foto no pisa los borradores sin guardar de las otras.
it('conserva los borradores de las otras fotos al guardar una', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');

    $page = scrum93Photos($owner, $revision)
        ->set("altTexts.{$a->id}", 'Texto de A')
        ->set("altTexts.{$b->id}", 'Borrador de B sin guardar')
        ->call('saveAltText', $a->id)
        ->assertHasNoErrors();

    expect($a->fresh()->alt_text)->toBe('Texto de A')
        ->and($b->fresh()->alt_text)->toBeNull()
        ->and($page->get('altTexts'))->toBe([$a->id => 'Texto de A', $b->id => 'Borrador de B sin guardar']);
});

// 12. Sin can_edit no hay campo y, aunque se llame igual a saveAltText, el resolver responde 403.
it('sin can_edit no muestra el campo y guardar da 403', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner, submitted: true);
    $photo = scrum93Photo($revision, 'foto.jpg');

    $page = scrum93Photos($owner, $revision, canEdit: false);

    expect($page->html())->not->toContain('id="photo-alt-'.$photo->id.'"')
        ->and($page->html())->not->toContain('saveAltText');

    $page->set("altTexts.{$photo->id}", 'Intento')->call('saveAltText', $photo->id)->assertForbidden();

    expect($photo->fresh()->alt_text)->toBeNull();
});

// 13. Si después de cargar aparece la versión 2, guardar da 403 y no cambia nada.
it('si después de cargar aparece una versión nueva, guardar el texto alternativo da 403', function () {
    $owner = scrum93Owner();
    [$experience, $revision] = scrum93Experience($owner);
    $photo = scrum93Photo($revision, 'foto.jpg');

    $page = scrum93Photos($owner, $revision)->set("altTexts.{$photo->id}", 'Intento');

    $experience->revisions()->create([
        'version_number' => 2,
        'material_id' => $revision->material_id,
        'work_type_id' => $revision->work_type_id,
        'title' => 'Versión 2',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);

    $page->call('saveAltText', $photo->id)->assertForbidden();

    expect($photo->fresh()->alt_text)->toBeNull();
});

// 14. Si después de cargar se borra la experiencia, guardar da 404.
it('si después de cargar se borra la experiencia, guardar el texto alternativo da 404', function () {
    $owner = scrum93Owner();
    [$experience, $revision] = scrum93Experience($owner);
    $photo = scrum93Photo($revision, 'foto.jpg');

    $page = scrum93Photos($owner, $revision)->set("altTexts.{$photo->id}", 'Intento');

    $experience->delete();

    $page->call('saveAltText', $photo->id)->assertNotFound();

    expect($photo->fresh()->alt_text)->toBeNull();
});

// 15. Una foto de otra revisión (aunque sea del mismo dueño y editable) no se puede tocar desde esta pantalla: 404.
it('no permite editar el texto alternativo de una foto de otra revisión', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    [, $otherRevision] = scrum93Experience($owner);
    $foreign = scrum93Photo($otherRevision, 'ajena.jpg', alt: 'Original');

    scrum93Photos($owner, $revision)
        ->set("altTexts.{$foreign->id}", 'Intento')
        ->call('saveAltText', $foreign->id)
        ->assertNotFound();

    expect($foreign->fresh()->alt_text)->toBe('Original');
});

// 16. El resolver se llama una vez por guardado y antes de escribir (cuando se llama, la foto todavía no cambió).
it('resuelve la revisión antes de guardar el texto alternativo', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $photo = scrum93Photo($revision, 'foto.jpg');

    $spy = new class extends ResolveEditableExperienceRevision
    {
        /** @var list<mixed> */
        public array $altAtCall = [];

        public int $photoId = 0;

        public function execute(User $user, int $experienceId, ?int $revisionId = null): ExperienceRevision
        {
            $this->altAtCall[] = Photo::query()->whereKey($this->photoId)->value('alt_text');

            return parent::execute($user, $experienceId, $revisionId);
        }
    };
    $spy->photoId = $photo->id;
    app()->instance(ResolveEditableExperienceRevision::class, $spy);

    scrum93Photos($owner, $revision)
        ->set("altTexts.{$photo->id}", 'Nuevo texto')
        ->call('saveAltText', $photo->id)
        ->assertHasNoErrors();

    expect($spy->altAtCall)->toBe([null])
        ->and($photo->fresh()->alt_text)->toBe('Nuevo texto');
});

// 17. Editar el texto alternativo no cambia la versión v de la miniatura (no cambió el archivo).
it('no cambia la versión de la miniatura al editar el texto alternativo', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $photo = scrum93Photo($revision, 'foto.jpg');

    $page = scrum93Photos($owner, $revision);
    $before = $page->get('stored')[0]['v'];

    $page->set("altTexts.{$photo->id}", 'Nuevo texto')->call('saveAltText', $photo->id)->assertHasNoErrors();

    expect($page->get('stored')[0]['v'])->toBe($before)
        ->and($page->html())->toContain('src="'.scrum93Url($photo).'"');
});

// 18. Un borrador que no es texto (por ejemplo, un array enviado por un cliente) se trata como vacío: la foto
//     guardada queda en null, sin error 500. Si el borrador no texto es de otra foto, al guardar una se descarta
//     y esa otra vuelve a su valor guardado, sin tocarla en la base.
it('trata como vacío un borrador que no es texto, sin error', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg', alt: 'A original');
    $b = scrum93Photo($revision, 'b.jpg', alt: 'B original');

    $page = scrum93Photos($owner, $revision)
        ->set("altTexts.{$a->id}", ['no', 'es', 'texto'])
        ->call('saveAltText', $a->id)
        ->assertHasNoErrors();

    expect($a->fresh()->alt_text)->toBeNull();

    $page->set("altTexts.{$b->id}", ['tampoco'])
        ->set("altTexts.{$a->id}", 'A nuevo')
        ->call('saveAltText', $a->id)
        ->assertHasNoErrors();

    expect($a->fresh()->alt_text)->toBe('A nuevo')
        ->and($b->fresh()->alt_text)->toBe('B original')
        ->and($page->get('altTexts'))->toBe([$a->id => 'A nuevo', $b->id => 'B original']);
});

// 19. Borrar con confirmación: abre el modal de este componente con el nombre del archivo, borra la foto y su archivo,
//     recarga la lista, cierra el modal y deja el aviso de borrado.
it('borra una fotografía después de confirmar', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');

    $page = scrum93Photos($owner, $revision);
    $scope = $page->id();

    $page->call('confirmDelete', $a->id)
        ->assertSet('confirmingDeletePhotoId', $a->id)
        ->assertDispatched('modal-show', name: 'confirm-photo-delete', scope: $scope);

    expect($page->html())->toContain('<strong data-delete-target>a.jpg</strong>')
        ->and($page->html())->not->toContain('data-last-photo-warning');

    $page->call('deletePhoto')
        ->assertHasNoErrors()
        ->assertDispatched('modal-close', name: 'confirm-photo-delete', scope: $scope)
        ->assertDispatched('photo-deleted')
        ->assertSet('confirmingDeletePhotoId', null)
        ->assertSet('listNotice', 'deleted');

    expect(Photo::query()->whereKey($a->id)->exists())->toBeFalse()
        ->and(scrum93FileExists($a))->toBeFalse()
        ->and(scrum93FileExists($b))->toBeTrue()
        ->and(array_column($page->get('stored'), 'id'))->toBe([$b->id])
        ->and($page->html())->toContain('data-delete-done')
        ->and($page->html())->toMatch('/<div role="status" id="photos-list-status">/');
});

// 20. Cancelar no borra nada y deja el estado limpio; un deletePhoto posterior no hace nada.
it('cancelar la confirmación no borra la fotografía', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $photo = scrum93Photo($revision, 'foto.jpg');

    scrum93Photos($owner, $revision)
        ->call('confirmDelete', $photo->id)
        ->call('cancelDelete')
        ->assertSet('confirmingDeletePhotoId', null)
        ->call('deletePhoto')
        ->assertSet('listNotice', null);

    expect(Photo::query()->whereKey($photo->id)->exists())->toBeTrue()
        ->and(scrum93FileExists($photo))->toBeTrue();
});

// 21. Borrar la última foto: el modal lo advierte y después queda el estado vacío, sin portada.
it('permite borrar la última fotografía y muestra el estado vacío', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $photo = scrum93Photo($revision, 'unica.jpg');

    $page = scrum93Photos($owner, $revision)->call('confirmDelete', $photo->id);

    expect($page->html())->toContain('data-last-photo-warning');

    $page->call('deletePhoto')->assertHasNoErrors();

    expect($revision->photos()->count())->toBe(0)
        ->and($page->get('stored'))->toBe([])
        ->and($page->html())->toContain('data-stored-empty')
        ->and($page->html())->not->toContain('data-cover');
});

// 22. Borrar una foto descarta su borrador de texto alternativo y conserva los de las otras.
it('conserva los borradores de las otras fotos al borrar una', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');

    $page = scrum93Photos($owner, $revision)
        ->set("altTexts.{$a->id}", 'Borrador de A')
        ->set("altTexts.{$b->id}", 'Borrador de B sin guardar')
        ->call('confirmDelete', $a->id)
        ->call('deletePhoto')
        ->assertHasNoErrors();

    expect($page->get('altTexts'))->toBe([$b->id => 'Borrador de B sin guardar'])
        ->and($b->fresh()->alt_text)->toBeNull();
});

// 23. Sin can_edit no hay botón ni modal, y aunque se llame igual a deletePhoto el resolver responde 403.
it('sin can_edit no ofrece borrar y borrar da 403', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner, submitted: true);
    $photo = scrum93Photo($revision, 'foto.jpg');

    $page = scrum93Photos($owner, $revision, canEdit: false);

    expect($page->html())->not->toContain('confirmDelete')
        ->and($page->html())->not->toContain('data-modal="confirm-photo-delete"');

    $page->call('confirmDelete', $photo->id)->call('deletePhoto')->assertForbidden();

    expect(Photo::query()->whereKey($photo->id)->exists())->toBeTrue()
        ->and(scrum93FileExists($photo))->toBeTrue();
});

// 24. Si después de confirmar aparece la versión 2, borrar da 403 y no borra nada.
it('si después de confirmar aparece una versión nueva, borrar da 403', function () {
    $owner = scrum93Owner();
    [$experience, $revision] = scrum93Experience($owner);
    $photo = scrum93Photo($revision, 'foto.jpg');

    $page = scrum93Photos($owner, $revision)->call('confirmDelete', $photo->id);

    $experience->revisions()->create([
        'version_number' => 2,
        'material_id' => $revision->material_id,
        'work_type_id' => $revision->work_type_id,
        'title' => 'Versión 2',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);

    $page->call('deletePhoto')->assertForbidden();

    expect(Photo::query()->whereKey($photo->id)->exists())->toBeTrue()
        ->and(scrum93FileExists($photo))->toBeTrue();
});

// 25. Si después de confirmar se borra la experiencia, borrar da 404.
it('si después de confirmar se borra la experiencia, borrar da 404', function () {
    $owner = scrum93Owner();
    [$experience, $revision] = scrum93Experience($owner);
    $photo = scrum93Photo($revision, 'foto.jpg');

    $page = scrum93Photos($owner, $revision)->call('confirmDelete', $photo->id);

    $experience->delete();

    $page->call('deletePhoto')->assertNotFound();

    expect(Photo::query()->whereKey($photo->id)->exists())->toBeTrue()
        ->and(scrum93FileExists($photo))->toBeTrue();
});

// 26. Una foto de otra revisión no se puede borrar: no abre el modal y el id confirmado no se puede forzar (Locked).
it('no permite borrar una fotografía de otra revisión', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    [, $otherRevision] = scrum93Experience($owner);
    $foreign = scrum93Photo($otherRevision, 'ajena.jpg');

    $page = scrum93Photos($owner, $revision)
        ->call('confirmDelete', $foreign->id)
        ->assertSet('confirmingDeletePhotoId', null)
        ->assertNotDispatched('modal-show')
        ->call('deletePhoto');

    expect(fn () => $page->set('confirmingDeletePhotoId', $foreign->id))
        ->toThrow(CannotUpdateLockedPropertyException::class);

    expect(Photo::query()->whereKey($foreign->id)->exists())->toBeTrue()
        ->and(scrum93FileExists($foreign))->toBeTrue();
});

// 27. El resolver se llama una vez por borrado y antes de escribir (cuando se llama, la foto todavía existe).
it('resuelve la revisión antes de borrar', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $photo = scrum93Photo($revision, 'foto.jpg');

    $spy = new class extends ResolveEditableExperienceRevision
    {
        /** @var list<bool> */
        public array $existsAtCall = [];

        public int $photoId = 0;

        public function execute(User $user, int $experienceId, ?int $revisionId = null): ExperienceRevision
        {
            $this->existsAtCall[] = Photo::query()->whereKey($this->photoId)->exists();

            return parent::execute($user, $experienceId, $revisionId);
        }
    };
    $spy->photoId = $photo->id;
    app()->instance(ResolveEditableExperienceRevision::class, $spy);

    scrum93Photos($owner, $revision)
        ->call('confirmDelete', $photo->id)
        ->call('deletePhoto')
        ->assertHasNoErrors();

    expect($spy->existsAtCall)->toBe([true])
        ->and(Photo::query()->whereKey($photo->id)->exists())->toBeFalse();
});

// 28. Foto ya borrada (por ejemplo, en otra pestaña) después de cargar: sin error, aviso claro y listado recargado.
it('avisa y recarga si la fotografía ya se había borrado', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');

    $page = scrum93Photos($owner, $revision)->call('confirmDelete', $a->id);

    $a->delete();

    $page->call('deletePhoto')
        ->assertHasNoErrors()
        ->assertSet('listNotice', 'missing')
        ->assertSet('confirmingDeletePhotoId', null)
        ->assertDispatched('modal-close', name: 'confirm-photo-delete', scope: $page->id());

    expect(array_column($page->get('stored'), 'id'))->toBe([$b->id])
        ->and($page->html())->toContain('data-delete-missing')
        ->and(Photo::query()->whereKey($b->id)->exists())->toBeTrue();
});

// 29. Reemplazar: la foto conserva id, posición y texto alternativo; cambia el archivo y su v (la de las otras no);
//     el archivo anterior se borra, el nuevo existe, la miniatura usa la URL nueva y queda el aviso.
it('reemplaza el archivo conservando la foto, su posición y su texto alternativo', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg', order: 1, alt: 'Texto de A');
    $b = scrum93Photo($revision, 'b.jpg', order: 2);

    $page = scrum93Photos($owner, $revision);
    $before = collect($page->get('stored'))->pluck('v', 'id')->all();

    $page->set("replacement.{$a->id}", UploadedFile::fake()->image('a-nueva.jpg'))
        ->call('replacePhoto', $a->id)
        ->assertHasNoErrors()
        ->assertSet('replacedPhotoId', $a->id);

    $fresh = $a->fresh();
    $after = collect($page->get('stored'))->pluck('v', 'id')->all();

    expect($fresh->file_name)->toBe('a-nueva.jpg')
        ->and($fresh->display_order)->toBe(1)
        ->and($fresh->alt_text)->toBe('Texto de A')
        ->and($fresh->path)->not->toBe($a->path)
        ->and(scrum93FileExists($fresh))->toBeTrue()
        ->and(scrum93FileExists($a))->toBeFalse()
        ->and(array_column($page->get('stored'), 'id'))->toBe([$a->id, $b->id])
        ->and($after[$a->id])->not->toBe($before[$a->id])
        ->and($after[$b->id])->toBe($before[$b->id])
        ->and($page->get('replacement'))->toBe([])
        ->and($page->html())->toContain('src="'.scrum93Url($fresh).'"')
        ->and($page->html())->toContain('data-replace-done');
});

// 30. Archivo inválido (pdf, más de 5 MB, gif o .jpg con tipo PDF): error del backend bajo esa foto, con
//     aria-invalid; la foto y su archivo no cambian y no queda ningún archivo nuevo.
it('no reemplaza con un archivo inválido y muestra el error bajo esa foto', function (Closure $makeFile) {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');

    $page = scrum93Photos($owner, $revision)
        ->set("replacement.{$a->id}", $makeFile())
        ->call('replacePhoto', $a->id)
        ->assertHasErrors(["replacement.{$a->id}"])
        ->assertHasNoErrors(["replacement.{$b->id}"]);

    preg_match('/<input[^>]*id="photo-replace-'.$a->id.'"[^>]*>/', $page->html(), $input);

    expect($a->fresh()->path)->toBe($a->path)
        ->and($a->fresh()->file_name)->toBe('a.jpg')
        ->and(scrum93FileExists($a))->toBeTrue()
        ->and(Storage::disk((string) config('photos.disk'))->allFiles())->toHaveCount(2)
        ->and($page->get('replacedPhotoId'))->toBeNull()
        ->and($input[0] ?? '')->toContain('aria-invalid="true"')
        ->and($page->html())->not->toContain('data-replace-done');
})->with([
    'pdf' => [fn () => UploadedFile::fake()->create('documento.pdf', 10, 'application/pdf')],
    'más de 5 MB' => [fn () => UploadedFile::fake()->image('grande.jpg')->size(6000)],
    // SCRUM-186: imagen de un formato que no está en config('photos.allowed_extensions').
    'gif' => [fn () => UploadedFile::fake()->image('animada.gif')],
    // SCRUM-186: extensión .jpg con tipo PDF. Fuera de los tests Livewire detecta el tipo por el contenido;
    // en los tests usa el tipo que declara el archivo falso, por eso se declara application/pdf.
    'jpg que es pdf' => [fn () => UploadedFile::fake()->create('foto.jpg', 10, 'application/pdf')],
]);

// 31. Sin archivo elegido: error bajo esa foto y nada cambia.
it('pide elegir un archivo antes de reemplazar', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');

    scrum93Photos($owner, $revision)
        ->call('replacePhoto', $a->id)
        ->assertHasErrors(["replacement.{$a->id}"]);

    expect($a->fresh()->path)->toBe($a->path);
});

// 32. Al elegir otro archivo, el error anterior de esa foto desaparece.
it('borra el error de reemplazo al elegir otro archivo', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');

    scrum93Photos($owner, $revision)
        ->set("replacement.{$a->id}", UploadedFile::fake()->create('documento.pdf', 10, 'application/pdf'))
        ->call('replacePhoto', $a->id)
        ->assertHasErrors(["replacement.{$a->id}"])
        ->set("replacement.{$a->id}", UploadedFile::fake()->image('valida.jpg'))
        ->assertHasNoErrors(["replacement.{$a->id}"]);
});

// 33. Sin can_edit no hay selector de reemplazo y, aunque se llame igual, el resolver responde 403.
it('sin can_edit no ofrece reemplazar y reemplazar da 403', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner, submitted: true);
    $a = scrum93Photo($revision, 'a.jpg');

    $page = scrum93Photos($owner, $revision, canEdit: false);

    expect($page->html())->not->toContain('photo-replace-')
        ->and($page->html())->not->toContain('replacePhoto');

    $page->set("replacement.{$a->id}", UploadedFile::fake()->image('nueva.jpg'))
        ->call('replacePhoto', $a->id)
        ->assertForbidden();

    expect($a->fresh()->path)->toBe($a->path)
        ->and(scrum93FileExists($a))->toBeTrue();
});

// 34. Si después de cargar aparece la versión 2, reemplazar da 403 y nada cambia.
it('si después de cargar aparece una versión nueva, reemplazar da 403', function () {
    $owner = scrum93Owner();
    [$experience, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');

    $page = scrum93Photos($owner, $revision)
        ->set("replacement.{$a->id}", UploadedFile::fake()->image('nueva.jpg'));

    $experience->revisions()->create([
        'version_number' => 2,
        'material_id' => $revision->material_id,
        'work_type_id' => $revision->work_type_id,
        'title' => 'Versión 2',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);

    $page->call('replacePhoto', $a->id)->assertForbidden();

    expect($a->fresh()->path)->toBe($a->path)
        ->and(scrum93FileExists($a))->toBeTrue();
});

// 35. Si después de cargar se borra la experiencia, reemplazar da 404.
it('si después de cargar se borra la experiencia, reemplazar da 404', function () {
    $owner = scrum93Owner();
    [$experience, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');

    $page = scrum93Photos($owner, $revision)
        ->set("replacement.{$a->id}", UploadedFile::fake()->image('nueva.jpg'));

    $experience->delete();

    $page->call('replacePhoto', $a->id)->assertNotFound();

    expect($a->fresh()->path)->toBe($a->path);
});

// 36. Una foto de otra revisión (mismo dueño, editable) no se reemplaza: aviso de la lista, sin error, nada cambia.
it('no reemplaza una fotografía de otra revisión y avisa', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    [, $otherRevision] = scrum93Experience($owner);
    $mine = scrum93Photo($revision, 'propia.jpg');
    $foreign = scrum93Photo($otherRevision, 'ajena.jpg');

    $page = scrum93Photos($owner, $revision)
        ->set("replacement.{$foreign->id}", UploadedFile::fake()->image('nueva.jpg'))
        ->call('replacePhoto', $foreign->id)
        ->assertHasNoErrors()
        ->assertSet('listNotice', 'missing')
        ->assertSet('replacedPhotoId', null);

    expect($foreign->fresh()->path)->toBe($foreign->path)
        ->and(scrum93FileExists($foreign))->toBeTrue()
        ->and($mine->fresh()->path)->toBe($mine->path)
        ->and(array_column($page->get('stored'), 'id'))->toBe([$mine->id])
        ->and($page->get('replacement'))->toBe([])
        ->and($page->html())->toContain('data-delete-missing');
});

// 37. El resolver se llama una vez por reemplazo y antes de escribir (cuando se llama, la foto conserva su archivo).
it('resuelve la revisión antes de reemplazar', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');

    $spy = new class extends ResolveEditableExperienceRevision
    {
        /** @var list<mixed> */
        public array $pathAtCall = [];

        public int $photoId = 0;

        public function execute(User $user, int $experienceId, ?int $revisionId = null): ExperienceRevision
        {
            $this->pathAtCall[] = Photo::query()->whereKey($this->photoId)->value('path');

            return parent::execute($user, $experienceId, $revisionId);
        }
    };
    $spy->photoId = $a->id;
    app()->instance(ResolveEditableExperienceRevision::class, $spy);

    scrum93Photos($owner, $revision)
        ->set("replacement.{$a->id}", UploadedFile::fake()->image('nueva.jpg'))
        ->call('replacePhoto', $a->id)
        ->assertHasNoErrors();

    expect($spy->pathAtCall)->toBe([$a->path])
        ->and($a->fresh()->path)->not->toBe($a->path);
});

// 38. Reemplazar una foto conserva los borradores de texto alternativo (de esa y de las otras).
it('conserva los borradores de texto alternativo al reemplazar', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');

    $page = scrum93Photos($owner, $revision)
        ->set("altTexts.{$a->id}", 'Borrador de A')
        ->set("altTexts.{$b->id}", 'Borrador de B')
        ->set("replacement.{$a->id}", UploadedFile::fake()->image('nueva.jpg'))
        ->call('replacePhoto', $a->id)
        ->assertHasNoErrors();

    expect($page->get('altTexts'))->toBe([$a->id => 'Borrador de A', $b->id => 'Borrador de B'])
        ->and($a->fresh()->alt_text)->toBeNull();
});

// 39. Foto borrada (por ejemplo, en otra pestaña) después de cargar: no se llama a ReplacePhoto, aviso y recarga.
it('avisa y recarga si la fotografía a reemplazar ya se había borrado', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');

    $spy = new class(app(ValidatePhotoUpload::class)) extends ReplacePhoto
    {
        public int $calls = 0;

        public function execute(User $user, Photo $photo, UploadedFile $file, ?string $altText = null, ?int $displayOrder = null): Photo
        {
            $this->calls++;

            return parent::execute($user, $photo, $file, $altText, $displayOrder);
        }
    };
    app()->instance(ReplacePhoto::class, $spy);

    $page = scrum93Photos($owner, $revision)
        ->set("replacement.{$a->id}", UploadedFile::fake()->image('nueva.jpg'));

    $a->delete();

    $page->call('replacePhoto', $a->id)
        ->assertHasNoErrors()
        ->assertSet('listNotice', 'missing')
        ->assertSet('replacedPhotoId', null);

    expect($spy->calls)->toBe(0)
        ->and(array_column($page->get('stored'), 'id'))->toBe([$b->id])
        ->and($page->get('replacement'))->toBe([])
        ->and($page->html())->toContain('data-delete-missing')
        ->and(scrum93FileExists($b))->toBeTrue();
});

// 40. Los avisos son solo de la última acción: reemplazar y después guardar un texto alternativo quita el aviso de reemplazo.
it('quita el aviso de reemplazo al guardar después un texto alternativo', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');

    $page = scrum93Photos($owner, $revision)
        ->set("replacement.{$a->id}", UploadedFile::fake()->image('nueva.jpg'))
        ->call('replacePhoto', $a->id)
        ->assertSet('replacedPhotoId', $a->id);

    expect($page->html())->toContain('data-replace-done');

    $page->set("altTexts.{$a->id}", 'Texto nuevo')
        ->call('saveAltText', $a->id)
        ->assertHasNoErrors()
        ->assertSet('replacedPhotoId', null)
        ->assertSet('listNotice', null);

    expect($page->html())->not->toContain('data-replace-done')
        ->and($page->html())->toContain('data-alt-saved');
});

// 41. El campo de reemplazo se vuelve a crear (clave con la v nueva) solo después de un reemplazo exitoso.
it('renueva el campo de reemplazo solo después de un reemplazo exitoso', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');
    $inputKey = fn (string $v): string => 'wire:key="replace-input-'.$a->id.'-'.$v.'"';

    $page = scrum93Photos($owner, $revision);
    $before = $page->get('stored')[0]['v'];

    $page->set("replacement.{$a->id}", UploadedFile::fake()->create('documento.pdf', 10, 'application/pdf'))
        ->call('replacePhoto', $a->id)
        ->assertHasErrors(["replacement.{$a->id}"]);

    expect($page->html())->toContain($inputKey($before));

    $page->set("replacement.{$a->id}", UploadedFile::fake()->image('nueva.jpg'))
        ->call('replacePhoto', $a->id)
        ->assertHasNoErrors();

    $after = $page->get('stored')[0]['v'];

    expect($after)->not->toBe($before)
        ->and($page->html())->toContain($inputKey($after))
        ->and($page->html())->not->toContain($inputKey($before));
});

// 42. La etiqueta del campo de reemplazo incluye el nombre del archivo en un span sr-only.
it('nombra el archivo en la etiqueta del campo de reemplazo para lectores de pantalla', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');

    $html = scrum93Photos($owner, $revision)->html();

    expect($html)->toMatch('/<label for="photo-replace-'.$a->id.'"[^>]*>(?:(?!<\/label>).)*<span class="sr-only" data-replace-label-file>a\.jpg<\/span>\s*<\/label>/s');
});

// 43. La miniatura se vuelve a crear (clave thumb-{id}-{v} nueva) después de un reemplazo exitoso: el estado
//     "no disponible" de una foto rota vuelve a empezar. Las otras miniaturas conservan su clave.
it('renueva la miniatura después de un reemplazo exitoso', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');
    $thumbKey = fn (int $id, string $v): string => 'wire:key="thumb-'.$id.'-'.$v.'"';

    $page = scrum93Photos($owner, $revision);
    $before = collect($page->get('stored'))->pluck('v', 'id')->all();

    expect($page->html())->toContain($thumbKey($a->id, $before[$a->id]))
        ->and($page->html())->toContain($thumbKey($b->id, $before[$b->id]));

    $page->set("replacement.{$a->id}", UploadedFile::fake()->image('nueva.jpg'))
        ->call('replacePhoto', $a->id)
        ->assertHasNoErrors();

    $after = collect($page->get('stored'))->pluck('v', 'id')->all();

    expect($after[$a->id])->not->toBe($before[$a->id])
        ->and($page->html())->toContain($thumbKey($a->id, $after[$a->id]))
        ->and($page->html())->not->toContain($thumbKey($a->id, $before[$a->id]))
        ->and($page->html())->toContain($thumbKey($b->id, $before[$b->id]));
});

/** Espía de ReorderExperiencePhotos que cuenta las llamadas y delega en la Action real. */
function scrum93ReorderSpy(): ReorderExperiencePhotos
{
    $spy = new class extends ReorderExperiencePhotos
    {
        public int $calls = 0;

        public function execute(User $user, ExperienceRevision $revision, array $photoIds): void
        {
            $this->calls++;

            parent::execute($user, $revision, $photoIds);
        }
    };
    app()->instance(ReorderExperiencePhotos::class, $spy);

    return $spy;
}

// 44. Subir una foto guarda la lista completa (1..n) y el orden del backend, del estado y del HTML coinciden; queda el
//     aviso con la posición nueva y se pide devolver el foco al botón usado.
it('sube una foto y guarda el orden completo', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');
    $c = scrum93Photo($revision, 'c.jpg');
    $expected = [$a->id, $c->id, $b->id];

    $page = scrum93Photos($owner, $revision)
        ->call('moveUp', $c->id)
        ->assertHasNoErrors()
        ->assertSet('movedPhotoId', $c->id)
        ->assertDispatched('photo-moved', id: $c->id, direction: 'up');

    expect(scrum93ListedIds($owner, $revision))->toBe($expected)
        ->and(app(ListRevisionPhotos::class)->execute($owner, $revision)->pluck('display_order')->all())->toBe([1, 2, 3])
        ->and(array_column($page->get('stored'), 'id'))->toBe($expected)
        ->and(scrum93RenderedIds($page->html()))->toBe($expected)
        ->and($page->html())->toContain('data-move-done data-position="2"');
});

// 45. Bajar la primera foto cambia la portada a la que queda primera.
it('bajar la primera foto cambia la portada', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');
    $c = scrum93Photo($revision, 'c.jpg');

    $page = scrum93Photos($owner, $revision)->call('moveDown', $a->id)->assertHasNoErrors();
    $html = $page->html();
    $cover = strpos($html, 'data-cover');

    expect(scrum93ListedIds($owner, $revision))->toBe([$b->id, $a->id, $c->id])
        ->and(substr_count($html, 'data-cover'))->toBe(1)
        ->and($cover)->toBeGreaterThan(strpos($html, 'data-photo-id="'.$b->id.'"'))
        ->and($cover)->toBeLessThan(strpos($html, 'data-photo-id="'.$a->id.'"'));
});

// 46. Subir la primera, bajar la última o mover una foto que no está: no llama a ReorderExperiencePhotos, no cambia
//     ningún display_order y no borra el aviso vigente (acá, el de un reemplazo anterior).
it('no hace nada en los bordes ni con una foto que no está', function (string $method, string $which) {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    [, $otherRevision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');
    $foreign = scrum93Photo($otherRevision, 'ajena.jpg');
    $target = ['first' => $a, 'last' => $b, 'foreign' => $foreign][$which];

    $page = scrum93Photos($owner, $revision)
        ->set("replacement.{$b->id}", UploadedFile::fake()->image('nueva.jpg'))
        ->call('replacePhoto', $b->id)
        ->assertSet('replacedPhotoId', $b->id);

    $spy = scrum93ReorderSpy();

    $page->call($method, $target->id)
        ->assertHasNoErrors()
        ->assertSet('movedPhotoId', null)
        ->assertSet('replacedPhotoId', $b->id)
        ->assertNotDispatched('photo-moved');

    expect($spy->calls)->toBe(0)
        ->and(scrum93Orders($revision))->toBe([null, null])
        ->and($foreign->fresh()->display_order)->toBeNull();
})->with([
    'subir la primera' => ['moveUp', 'first'],
    'bajar la última' => ['moveDown', 'last'],
    'foto que no está' => ['moveUp', 'foreign'],
]);

// 47. Los botones del borde llevan aria-disabled y no wire:click; ningún botón de orden lleva disabled.
it('marca con aria-disabled los botones del borde sin deshabilitarlos', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');
    $c = scrum93Photo($revision, 'c.jpg');

    $html = scrum93Photos($owner, $revision)->html();
    $firstUp = scrum93ButtonTag($html, "photo-move-up-{$a->id}");
    $lastDown = scrum93ButtonTag($html, "photo-move-down-{$c->id}");
    $middleUp = scrum93ButtonTag($html, "photo-move-up-{$b->id}");
    $middleDown = scrum93ButtonTag($html, "photo-move-down-{$b->id}");
    $moveButtons = [$firstUp, $lastDown, $middleUp, $middleDown,
        scrum93ButtonTag($html, "photo-move-down-{$a->id}"), scrum93ButtonTag($html, "photo-move-up-{$c->id}")];

    expect($firstUp)->toContain('aria-disabled="true"')
        ->and($firstUp)->not->toContain('wire:click')
        ->and($lastDown)->toContain('aria-disabled="true"')
        ->and($lastDown)->not->toContain('wire:click')
        // Atributo, no texto: la clase lleva las variantes de Tailwind aria-disabled:….
        ->and($middleUp)->not->toMatch('/\saria-disabled=/')
        ->and($middleUp)->toContain('wire:click="moveUp('.$b->id.')"')
        ->and($middleDown)->not->toMatch('/\saria-disabled=/')
        ->and($middleDown)->toContain('wire:click="moveDown('.$b->id.')"');

    foreach ($moveButtons as $tag) {
        expect($tag)->not->toBe('')
            ->and($tag)->not->toMatch('/\sdisabled(=|\s|>)/');
    }
});

// 48. Después de reordenar, cada texto alternativo (guardado o borrador) sigue con su foto.
it('cada texto alternativo sigue con su foto después de reordenar', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg', alt: 'Texto de A');
    $b = scrum93Photo($revision, 'b.jpg', alt: 'Texto de B');
    $c = scrum93Photo($revision, 'c.jpg');

    $page = scrum93Photos($owner, $revision)
        ->set("altTexts.{$c->id}", 'Borrador de C')
        ->call('moveUp', $b->id)
        ->assertHasNoErrors();
    $html = $page->html();

    expect($html)->toMatch('/<img[^>]*src="'.preg_quote(scrum93Url($a), '/').'"[^>]*alt="Texto de A"/')
        ->and($html)->toMatch('/<img[^>]*src="'.preg_quote(scrum93Url($b), '/').'"[^>]*alt="Texto de B"/')
        ->and($html)->toMatch('/<img[^>]*src="'.preg_quote(scrum93Url($c), '/').'"[^>]*alt=""/')
        ->and($page->get('altTexts'))->toBe([$b->id => 'Texto de B', $a->id => 'Texto de A', $c->id => 'Borrador de C']);
});

// 49. Reordenar no cambia la versión v de ninguna miniatura ni sus claves thumb-{id}-{v}.
it('reordenar no cambia la versión de ninguna miniatura', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');

    $page = scrum93Photos($owner, $revision);
    $before = collect($page->get('stored'))->pluck('v', 'id')->sortKeys()->all();

    $page->call('moveUp', $b->id)->assertHasNoErrors();

    $after = collect($page->get('stored'))->pluck('v', 'id')->sortKeys()->all();

    expect($after)->toBe($before);

    foreach ($before as $id => $v) {
        expect($page->html())->toContain('wire:key="thumb-'.$id.'-'.$v.'"');
    }
});

// 50. Una carga nueva después de reordenar se agrega al final (StorePhoto asigna la posición siguiente).
it('una carga nueva va al final después de reordenar', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');

    $page = scrum93Photos($owner, $revision)
        ->call('moveUp', $b->id)
        ->assertHasNoErrors()
        ->set('photos', [UploadedFile::fake()->image('nueva.jpg')])
        ->call('uploadPhotos')
        ->assertHasNoErrors();

    $new = $revision->photos()->where('file_name', 'nueva.jpg')->sole();

    expect(scrum93ListedIds($owner, $revision))->toBe([$b->id, $a->id, $new->id])
        ->and(array_column($page->get('stored'), 'id'))->toBe([$b->id, $a->id, $new->id]);
});

// 51. Sin can_edit no hay botones de orden y, aunque se llame igual, el resolver responde 403 sin cambiar el orden.
it('sin can_edit no muestra los botones de orden y mover da 403', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner, submitted: true);
    $a = scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');

    $page = scrum93Photos($owner, $revision, canEdit: false);

    expect($page->html())->not->toContain('data-move-controls')
        ->and($page->html())->not->toContain('moveUp');

    $page->call('moveUp', $b->id)->assertForbidden();

    expect(scrum93Orders($revision))->toBe([null, null]);
});

// 52. Si después de cargar aparece la versión 2, mover da 403 y el orden no cambia.
it('si después de cargar aparece una versión nueva, mover da 403', function () {
    $owner = scrum93Owner();
    [$experience, $revision] = scrum93Experience($owner);
    scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');

    $page = scrum93Photos($owner, $revision);

    $experience->revisions()->create([
        'version_number' => 2,
        'material_id' => $revision->material_id,
        'work_type_id' => $revision->work_type_id,
        'title' => 'Versión 2',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);

    $page->call('moveUp', $b->id)->assertForbidden();

    expect(scrum93Orders($revision))->toBe([null, null]);
});

// 53. Si después de cargar se borra la experiencia, mover da 404 y el orden no cambia.
it('si después de cargar se borra la experiencia, mover da 404', function () {
    $owner = scrum93Owner();
    [$experience, $revision] = scrum93Experience($owner);
    scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');

    $page = scrum93Photos($owner, $revision);

    $experience->delete();

    $page->call('moveUp', $b->id)->assertNotFound();

    expect(scrum93Orders($revision))->toBe([null, null]);
});

// 54. El resolver se llama una vez por movimiento y antes de escribir (cuando se llama, el orden sigue sin guardar).
it('resuelve la revisión antes de reordenar', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');

    $spy = new class extends ResolveEditableExperienceRevision
    {
        /** @var list<list<mixed>> */
        public array $ordersAtCall = [];

        public int $revisionIdToWatch = 0;

        public function execute(User $user, int $experienceId, ?int $revisionId = null): ExperienceRevision
        {
            $this->ordersAtCall[] = Photo::query()
                ->where('experience_revision_id', $this->revisionIdToWatch)
                ->orderBy('id')
                ->pluck('display_order')
                ->all();

            return parent::execute($user, $experienceId, $revisionId);
        }
    };
    $spy->revisionIdToWatch = $revision->id;
    app()->instance(ResolveEditableExperienceRevision::class, $spy);

    scrum93Photos($owner, $revision)->call('moveUp', $b->id)->assertHasNoErrors();

    expect($spy->ordersAtCall)->toBe([[null, null]])
        ->and(scrum93Orders($revision))->toBe([2, 1]);
});

// 55. Si el conjunto cambió desde la carga (foto agregada o borrada en otra pestaña), el backend rechaza todo: error en
//     `order`, listado recargado con el conjunto real, ningún display_order escrito y sin aviso de movimiento.
it('si el conjunto cambió desde la carga, avisa, recarga y no reordena', function (string $change) {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');
    $c = scrum93Photo($revision, 'c.jpg');

    $page = scrum93Photos($owner, $revision);

    if ($change === 'agregada') {
        scrum93Photo($revision, 'd.jpg');
    } else {
        $c->delete();
    }

    $page->call('moveUp', $b->id)
        ->assertHasErrors(['order'])
        ->assertSet('movedPhotoId', null)
        ->assertSet('listNotice', null)
        ->assertNotDispatched('photo-moved');

    expect(array_column($page->get('stored'), 'id'))->toBe(scrum93ListedIds($owner, $revision))
        ->and(array_unique(scrum93Orders($revision)))->toBe([null])
        ->and($page->html())->toContain('data-order-error');
})->with(['agregada' => ['agregada'], 'borrada' => ['borrada']]);

// 56. Los avisos y el error de orden son solo de la última acción: guardar después un texto alternativo los quita.
it('quita el aviso de movimiento y el error de orden con la acción siguiente', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');

    $page = scrum93Photos($owner, $revision)->call('moveUp', $b->id)->assertSet('movedPhotoId', $b->id);

    expect($page->html())->toContain('data-move-done');

    $page->set("altTexts.{$a->id}", 'Texto de A')->call('saveAltText', $a->id)->assertSet('movedPhotoId', null);

    expect($page->html())->not->toContain('data-move-done');

    scrum93Photo($revision, 'c.jpg');
    $page->call('moveUp', $a->id)->assertHasErrors(['order']);

    expect($page->html())->toContain('data-order-error');

    $page->set("altTexts.{$a->id}", 'Otro texto')->call('saveAltText', $a->id)->assertHasNoErrors(['order']);

    expect($page->html())->not->toContain('data-order-error');
});

// 57. movedPhotoId es Locked: no se puede cambiar desde el navegador.
it('no permite cambiar movedPhotoId desde afuera', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');

    $page = scrum93Photos($owner, $revision);

    expect(fn () => $page->set('movedPhotoId', $a->id))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

// 58. Dos movimientos seguidos usan el $stored que dejó el anterior: subir c dos veces sobre [a, b, c] da [c, a, b].
it('encadena dos movimientos sobre el orden que dejó el anterior', function () {
    $owner = scrum93Owner();
    [, $revision] = scrum93Experience($owner);
    $a = scrum93Photo($revision, 'a.jpg');
    $b = scrum93Photo($revision, 'b.jpg');
    $c = scrum93Photo($revision, 'c.jpg');

    $page = scrum93Photos($owner, $revision)
        ->call('moveUp', $c->id)
        ->assertHasNoErrors()
        ->call('moveUp', $c->id)
        ->assertHasNoErrors();

    expect(scrum93ListedIds($owner, $revision))->toBe([$c->id, $a->id, $b->id])
        ->and(array_column($page->get('stored'), 'id'))->toBe([$c->id, $a->id, $b->id])
        ->and($page->html())->toContain('data-move-done data-position="1"');
});
