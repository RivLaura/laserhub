<?php

/*
 * SCRUM-93 — Pruebas de interfaz de las fotografías guardadas (<livewire:experience-form.photos>).
 * Se arma por etapas: 3a miniaturas, portada y solo lectura; después texto alternativo, borrado, reemplazo
 * y orden. Las reglas de las Actions ya están cubiertas en los tests de backend: acá se prueba la pantalla,
 * sin textos dependientes del idioma (atributos data-*, URLs y estado).
 * Helpers con prefijo propio (scrum93*): Pest los declara globales.
 */

use App\Actions\Experiences\ReorderExperiencePhotos;
use App\Actions\Experiences\ReplacePhoto;
use App\Actions\Experiences\ResolveEditableExperienceRevision;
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
        ->assertSet('deleteResult', 'deleted');

    expect(Photo::query()->whereKey($a->id)->exists())->toBeFalse()
        ->and(scrum93FileExists($a))->toBeFalse()
        ->and(scrum93FileExists($b))->toBeTrue()
        ->and(array_column($page->get('stored'), 'id'))->toBe([$b->id])
        ->and($page->html())->toContain('data-delete-done')
        ->and($page->html())->toMatch('/<div role="status" id="photos-delete-status">/');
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
        ->assertSet('deleteResult', null);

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
        ->assertSet('deleteResult', 'missing')
        ->assertSet('confirmingDeletePhotoId', null)
        ->assertDispatched('modal-close', name: 'confirm-photo-delete', scope: $page->id());

    expect(array_column($page->get('stored'), 'id'))->toBe([$b->id])
        ->and($page->html())->toContain('data-delete-missing')
        ->and(Photo::query()->whereKey($b->id)->exists())->toBeTrue();
});
