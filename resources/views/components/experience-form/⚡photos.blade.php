<?php

use App\Actions\Experiences\DeleteExperiencePhoto;
use App\Actions\Experiences\GetOwnExperienceDetail;
use App\Actions\Experiences\PhotoChange;
use App\Actions\Experiences\ListRevisionPhotos;
use App\Actions\Experiences\ReorderExperiencePhotos;
use App\Actions\Experiences\ReplacePhoto;
use App\Actions\Experiences\ResolveEditableExperienceRevision;
use App\Actions\Experiences\StorePhoto;
use App\Actions\Experiences\UpdateExperiencePhotoMetadata;
use App\Actions\Experiences\VersionApprovedExperiencePhotos;
use App\Concerns\RedirectsToExperienceVersion;
use App\Models\ExperienceRevision;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/*
 * SCRUM-90 / SCRUM-93 — Carga y gestión de fotografías de la revisión editable (componente anidado en
 * "Editar experiencia"). Para subir, junta los archivos y llama a StorePhoto, uno por uno: el formato, el
 * tamaño, la autorización y el almacenamiento privado los decide el backend. Antes de cada escritura la
 * revisión cargada se vuelve a resolver con ResolveEditableExperienceRevision (404 si no existe o es ajena,
 * 403 si ya no es editable). Las fotos guardadas se ven con miniatura y se reemplazan, se borran o se les
 * edita el texto alternativo y el orden (SCRUM-93).
 * Uso: <livewire:experience-form.photos :experience-id :revision-id :can-edit />
 */
new class extends Component
{
    use RedirectsToExperienceVersion;
    use WithFileUploads;

    #[Locked]
    public int $experienceId;

    #[Locked]
    public int $revisionId;

    #[Locked]
    public bool $canEdit = false;

    #[Locked]
    public bool $versioning = false;

    /** @var list<int> */
    #[Locked]
    public array $preparedOrder = [];

    #[Locked]
    public ?string $pendingPhotoOperation = null;

    #[Locked]
    public ?int $pendingPhotoId = null;

    /** @var array{path?: string, draft?: string|list<int>} */
    #[Locked]
    public array $photoVersionEquivalent = [];


    /**
     * Fotos ya guardadas en la revisión, con la miniatura (v), el nombre, el tamaño y el texto alternativo,
     * en el orden del backend.
     *
     * @var list<array{id: int, file_name: string, file_size: int, alt_text: ?string, v: string}>
     */
    #[Locked]
    public array $stored = [];

    /**
     * SCRUM-93 — Borradores del texto alternativo, por id de foto (nunca por índice). Separados de $stored para
     * que una recarga no pise lo que el usuario escribió en otras fotos y todavía no guardó.
     *
     * @var array<int, mixed>
     */
    public array $altTexts = [];

    /** Id de la foto cuyo texto alternativo se guardó en el último intento (para su aviso role="status"). */
    public ?int $altTextSavedId = null;

    /**
     * SCRUM-93 — Foto que se está por borrar (modal de confirmación). Locked: solo la cambia confirmDelete(),
     * que la valida contra $stored; el cliente no puede apuntarla a otra foto.
     */
    #[Locked]
    public ?int $confirmingDeletePhotoId = null;

    /**
     * Aviso de la lista para la región role="status" #photos-list-status: 'deleted' (foto borrada),
     * 'missing' (la foto ya no estaba en la revisión, al borrar o reemplazar) o null.
     */
    #[Locked]
    public ?string $listNotice = null;

    /**
     * SCRUM-93 — Archivo de reemplazo elegido para cada foto, por id (nunca por índice). Mismo nombre que la
     * clave de sus errores (replacement.{id}), así también se ven ahí los errores de la subida temporal.
     *
     * @var array<int, mixed>
     */
    public array $replacement = [];

    /** Id de la foto reemplazada en el último intento (para su aviso role="status"). */
    #[Locked]
    public ?int $replacedPhotoId = null;

    /** Id de la foto movida en el último intento (para el aviso de su posición nueva en #photos-list-status). */
    #[Locked]
    public ?int $movedPhotoId = null;

    /**
     * Selección del usuario (archivos temporales de Livewire, todavía no guardados en la revisión).
     *
     * @var list<TemporaryUploadedFile>
     */
    public array $photos = [];

    /** Cantidad guardada en el último intento; null si todavía no se intentó. */
    public ?int $uploadedCount = null;

    /**
     * La revisión se busca por su id y el de la experiencia (no la última) y las fotos se listan con
     * ListRevisionPhotos, que autoriza con `view`: así el montaje funciona también en solo lectura. No se usa
     * ResolveEditableExperienceRevision porque con can_edit=false daría 403.
     */
    public function mount(int $experienceId, int $revisionId, bool $canEdit, ListRevisionPhotos $listRevisionPhotos, bool $versioning = false): void
    {
        $this->experienceId = $experienceId;
        $this->revisionId = $revisionId;
        $this->versioning = $versioning;
        if ($versioning) {
            $detail = app(GetOwnExperienceDetail::class)->execute($this->user(), $experienceId, $revisionId);
            abort_unless($detail['can_start_new_revision'], 403);
        }
        $this->canEdit = $versioning || $canEdit;

        $revision = ExperienceRevision::query()
            ->whereKey($revisionId)
            ->where('experience_id', $experienceId)
            ->firstOrFail();

        $this->stored = $this->storedFrom($listRevisionPhotos->execute($this->user(), $revision));
        $this->syncAltTexts();
        if ($versioning) {
            $this->preparedOrder = array_column($this->stored, 'id');
        }
    }

    /**
     * Con `multiple`, Livewire suma las fotos nuevas a la selección (no la reemplaza). Los errores y el
     * resultado de la carga anterior ya no corresponden: se limpian.
     */
    public function updatedPhotos(): void
    {
        $this->resetErrorBag(['photos', 'photos.*']);
        $this->uploadedCount = null;
    }

    public function removeSelected(int $index): void
    {
        unset($this->photos[$index]);
        $this->photos = array_values($this->photos);
        // Los errores apuntaban a los índices anteriores: se limpian para no mostrarlos en otra foto.
        $this->resetErrorBag(['photos', 'photos.*']);
        $this->uploadedCount = null;
    }

    /**
     * Guarda cada foto seleccionada con StorePhoto (sin texto alternativo; el backend le asigna la posición
     * siguiente, así queda al final del listado).
     * Cada foto es una operación aparte: las válidas se guardan y salen de la selección; las rechazadas
     * quedan seleccionadas con su error en photos.N (N = su posición en la selección que queda).
     */
    public function uploadPhotos(
        ResolveEditableExperienceRevision $resolveRevision,
        StorePhoto $storePhoto,
        ListRevisionPhotos $listRevisionPhotos,
    ): void {
        $this->clearNotices();
        $this->resetErrorBag(['photos', 'photos.*']);
        $this->uploadedCount = null;

        if ($this->photos === []) {
            // Mismo mensaje que usa el backend para el archivo faltante.
            $this->addError('photos', __('experiences.photo_required'));

            return;
        }

        if ($this->versioning) {
            $this->requestPhotoVersion('add');

            return;
        }

        $user = $this->user();
        $revision = null;
        $rejected = [];
        $messages = [];
        $uploaded = 0;

        foreach (array_values($this->photos) as $file) {
            // Un valor que no es un archivo temporal de Livewire no se envía al backend.
            if (! $file instanceof TemporaryUploadedFile) {
                $messages[count($rejected)] = __('experiences.photo_invalid_file');
                $rejected[] = $file;

                continue;
            }

            $revision = $resolveRevision->execute($user, $this->experienceId, $this->revisionId);

            try {
                $storePhoto->execute($user, $revision, $file);
                $uploaded++;
            } catch (ValidationException $exception) {
                // StorePhoto valida un archivo por vez con la clave `photo`: se muestra bajo esa foto.
                $messages[count($rejected)] = (string) Arr::first(Arr::flatten($exception->errors()));
                $rejected[] = $file;
            }
        }

        $this->photos = $rejected;

        foreach ($messages as $index => $message) {
            $this->addError("photos.{$index}", $message);
        }

        if ($uploaded > 0 && $revision !== null) {
            $this->stored = $this->storedFrom($listRevisionPhotos->execute($user, $revision));
            $this->syncAltTexts();
            // La página de edición actualiza su resumen de "lo que falta" con este aviso.
            $this->dispatch('photos-changed');
        }

        $this->uploadedCount = $uploaded;
    }

    /**
     * SCRUM-93 — Guarda el texto alternativo de una foto. La revisión se resuelve de nuevo (404 si no existe o es
     * ajena, 403 si ya no es editable) y la foto se busca dentro de esa revisión: una foto de otra revisión da 404.
     * Vacío, solo espacios o un valor que no es texto se guarda como null; el máximo (255) lo valida el backend.
     */
    public function saveAltText(
        int $photoId,
        ResolveEditableExperienceRevision $resolveRevision,
        UpdateExperiencePhotoMetadata $updateMetadata,
        ListRevisionPhotos $listRevisionPhotos,
    ): void {
        $this->clearNotices();
        $this->resetErrorBag("altTexts.{$photoId}");
        $this->altTextSavedId = null;

        if ($this->versioning) {
            $this->requestPhotoVersion('alt', $photoId);

            return;
        }

        $user = $this->user();
        $revision = $resolveRevision->execute($user, $this->experienceId, $this->revisionId);
        $photo = $revision->photos()->findOrFail($photoId);

        try {
            $updateMetadata->execute($user, $revision, $photo, ['alt_text' => $this->altTextDraft($photoId)]);
        } catch (ValidationException $exception) {
            // El backend usa la clave alt_text: se muestra bajo el campo de esa foto.
            $this->addError("altTexts.{$photoId}", (string) Arr::first(Arr::flatten($exception->errors())));

            return;
        }

        $this->stored = $this->storedFrom($listRevisionPhotos->execute($user, $revision));
        $this->syncAltTexts(savedId: $photoId);
        $this->altTextSavedId = $photoId;
    }

    /** Abre la confirmación solo para una foto que esté en la lista cargada. */
    public function confirmDelete(int $photoId): void
    {
        $this->clearNotices();

        if (! in_array($photoId, array_column($this->stored, 'id'), true)) {
            return;
        }

        if ($this->versioning) {
            $this->requestPhotoVersion('delete', $photoId);

            return;
        }

        $this->confirmingDeletePhotoId = $photoId;
        $this->modal('confirm-photo-delete')->show();
    }

    /** Cancelar, Esc o clic afuera: el modal se cierra en el navegador y acá solo se olvida la foto. */
    public function cancelDelete(): void
    {
        $this->confirmingDeletePhotoId = null;
    }

    /**
     * Borra la foto confirmada. La revisión se resuelve de nuevo (404/403) y la foto se busca dentro de ella.
     * Si ya no está (por ejemplo, se borró en otra pestaña) no hay error: se avisa y se recarga el listado.
     */
    public function deletePhoto(
        ResolveEditableExperienceRevision $resolveRevision,
        DeleteExperiencePhoto $deletePhoto,
        ListRevisionPhotos $listRevisionPhotos,
    ): void {
        abort_if($this->versioning, 403);

        $photoId = $this->confirmingDeletePhotoId;
        $this->clearNotices();

        if ($photoId === null) {
            $this->modal('confirm-photo-delete')->close();

            return;
        }

        $user = $this->user();
        $revision = $resolveRevision->execute($user, $this->experienceId, $this->revisionId);
        $photo = $revision->photos()->find($photoId);

        if ($photo !== null) {
            $deletePhoto->execute($user, $revision, $photo);
        }

        $this->confirmingDeletePhotoId = null;
        $this->listNotice = $photo === null ? 'missing' : 'deleted';
        $this->stored = $this->storedFrom($listRevisionPhotos->execute($user, $revision));
        $this->syncAltTexts();
        $this->modal('confirm-photo-delete')->close();
        $this->dispatch('photo-deleted');
    }

    /** Al elegir otro archivo para una foto, su error y su aviso anteriores ya no corresponden. */
    public function updatedReplacement(mixed $value, string $key): void
    {
        $this->resetErrorBag("replacement.{$key}");
        $this->replacedPhotoId = null;
    }

    /**
     * Reemplaza el archivo de una foto. ReplacePhoto toma la revisión de la foto, así que acá primero se
     * resuelve la revisión cargada (404/403) y la foto se busca dentro de ella. Si no está (se borró en otra
     * pestaña o es de otra revisión) no se llama a ReplacePhoto: se avisa y se recarga el listado.
     * Sin texto alternativo ni orden: ReplacePhoto conserva los que tenía. Si el archivo es inválido, la foto
     * anterior no cambia y el error queda bajo esa foto.
     */
    public function replacePhoto(
        int $photoId,
        ResolveEditableExperienceRevision $resolveRevision,
        ReplacePhoto $replacePhoto,
        ListRevisionPhotos $listRevisionPhotos,
    ): void {
        $key = "replacement.{$photoId}";
        $this->clearNotices();
        $this->resetErrorBag($key);

        $file = $this->replacement[$photoId] ?? null;

        if (! $file instanceof TemporaryUploadedFile) {
            $this->addError($key, __('experiences.photo_required'));

            return;
        }

        if ($this->versioning) {
            $this->requestPhotoVersion('replace', $photoId);

            return;
        }

        $user = $this->user();
        $revision = $resolveRevision->execute($user, $this->experienceId, $this->revisionId);
        $photo = $revision->photos()->find($photoId);

        if ($photo === null) {
            unset($this->replacement[$photoId]);
            $this->listNotice = 'missing';
            $this->stored = $this->storedFrom($listRevisionPhotos->execute($user, $revision));
            $this->syncAltTexts();

            return;
        }

        try {
            $replacePhoto->execute($user, $photo, $file);
        } catch (ValidationException $exception) {
            // ValidatePhotoUpload usa la clave `photo`: se muestra bajo esta foto. El archivo queda elegido.
            $this->addError($key, (string) Arr::first(Arr::flatten($exception->errors())));

            return;
        }

        unset($this->replacement[$photoId]);
        $this->stored = $this->storedFrom($listRevisionPhotos->execute($user, $revision));
        $this->syncAltTexts();
        $this->replacedPhotoId = $photoId;
    }

    /** Sube una posición (la lista completa se arma en el servidor a partir de $stored). */
    public function moveUp(
        int $photoId,
        ResolveEditableExperienceRevision $resolveRevision,
        ReorderExperiencePhotos $reorderPhotos,
        ListRevisionPhotos $listRevisionPhotos,
    ): void {
        $this->move($photoId, -1, 'up', $resolveRevision, $reorderPhotos, $listRevisionPhotos);
    }

    /** Baja una posición. */
    public function moveDown(
        int $photoId,
        ResolveEditableExperienceRevision $resolveRevision,
        ReorderExperiencePhotos $reorderPhotos,
        ListRevisionPhotos $listRevisionPhotos,
    ): void {
        $this->move($photoId, 1, 'down', $resolveRevision, $reorderPhotos, $listRevisionPhotos);
    }

    /**
     * SCRUM-93 — Intercambia la foto con su vecina y guarda la lista COMPLETA con ReorderExperiencePhotos, que
     * asigna las posiciones 1..n en una sola transacción. La lista sale de $stored (Locked), nunca del navegador.
     * Si la foto no está o está en el borde, no hace nada (ni siquiera borra los avisos vigentes). Si el conjunto
     * cambió desde la carga, el backend rechaza todo (sin orden parcial): se muestra su mensaje en `order` y se
     * recarga el listado.
     */
    private function move(
        int $photoId,
        int $offset,
        string $direction,
        ResolveEditableExperienceRevision $resolveRevision,
        ReorderExperiencePhotos $reorderPhotos,
        ListRevisionPhotos $listRevisionPhotos,
    ): void {
        $ids = $this->versioning ? $this->preparedOrder : array_column($this->stored, 'id');
        $index = array_search($photoId, $ids, true);

        if ($index === false || ! isset($ids[$index + $offset])) {
            return;
        }

        $this->clearNotices();

        [$ids[$index], $ids[$index + $offset]] = [$ids[$index + $offset], $ids[$index]];

        if ($this->versioning) {
            $this->preparedOrder = $ids;
            $this->movedPhotoId = $photoId;
            $this->dispatch('photo-moved', id: $photoId, direction: $direction);

            return;
        }

        $user = $this->user();
        $revision = $resolveRevision->execute($user, $this->experienceId, $this->revisionId);

        try {
            $reorderPhotos->execute($user, $revision, $ids);
        } catch (ValidationException $exception) {
            $this->addError('order', (string) Arr::first(Arr::flatten($exception->errors())));
            $this->stored = $this->storedFrom($listRevisionPhotos->execute($user, $revision));
            $this->syncAltTexts();

            return;
        }

        $this->stored = $this->storedFrom($listRevisionPhotos->execute($user, $revision));
        $this->syncAltTexts();
        $this->movedPhotoId = $photoId;
        $this->dispatch('photo-moved', id: $photoId, direction: $direction);
    }

    private function altTextDraft(int $photoId): ?string
    {
        $value = $this->altTexts[$photoId] ?? null;

        if ($this->versioning) {
            $original = collect($this->stored)->firstWhere('id', $photoId)['alt_text'] ?? null;
            if ($value === (string) $original) {
                return $original;
            }
        }

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    public function requestPhotoOrder(): void
    {
        abort_unless($this->versioning, 403);
        $this->requestPhotoVersion('reorder');
    }

    public function removeVersionReplacement(int $photoId): void
    {
        abort_unless($this->versioning, 403);
        unset($this->replacement[$photoId]);
        $this->resetErrorBag("replacement.{$photoId}");
    }

    private function requestPhotoVersion(string $operation, ?int $id = null): void
    {
        abort_if($id !== null && ! in_array($id, array_column($this->stored, 'id'), true), 404);

        $this->pendingPhotoOperation = $operation;
        $this->pendingPhotoId = $id;
        $this->modal('confirm-photo-version')->show();
    }

    public function cancelPhotoVersion(): void
    {
        $this->pendingPhotoOperation = null;
        $this->pendingPhotoId = null;
    }

    public function confirmPhotoVersion(VersionApprovedExperiencePhotos $version): void
    {
        $operation = $this->pendingPhotoOperation;
        $id = $this->pendingPhotoId;
        abort_unless($this->versioning && $operation !== null, 403);

        $this->cancelPhotoVersion();
        $this->modal('confirm-photo-version')->close();
        $this->photoVersionEquivalent = [];
        $bag = match ($operation) {
            'add' => ['photos', 'photos.*'],
            'alt' => ["altTexts.{$id}"],
            'replace' => ["replacement.{$id}"],
            'reorder' => ['order'],
            default => [],
        };
        $this->resetErrorBag(['photoVersion', 'photoVersion.*', ...$bag]);

        try {
            $change = match ($operation) {
                'add' => PhotoChange::add(array_map(function (mixed $file): array {
                    if (! $file instanceof TemporaryUploadedFile) {
                        throw ValidationException::withMessages(['photos' => __('experiences.photo_invalid_file')]);
                    }

                    return ['file' => $file];
                }, $this->photos)),
                'replace' => PhotoChange::replace($id, $this->versionReplacement($id)),
                'delete' => PhotoChange::delete($id),
                'alt' => PhotoChange::altText($id, $this->altTextDraft($id)),
                'reorder' => PhotoChange::reorder($this->preparedOrder),
            };
            $result = $version->execute($this->user(), $this->experienceId, $this->revisionId, $change);
        } catch (ValidationException $error) {
            $this->showPhotoVersionErrors($error, $operation, $id);

            return;
        } catch (ModelNotFoundException $error) {
            throw $error;
        } catch (RuntimeException $error) {
            report($error);
            $this->addError('photoVersion.persistence', __('No pudimos guardar la nueva versión. Tus cambios siguen preparados.'));
            $this->dispatch('photo-version-invalid');

            return;
        }

        if ($result->created) {
            $this->redirectToCreatedVersion($result->revision, hasPhotos: $result->revision->photos()->exists());
        } else {
            $this->photoVersionEquivalent = match ($operation) {
                'alt' => ['path' => "altTexts.{$id}", 'draft' => (string) ($this->altTexts[$id] ?? '')],
                'replace' => ['path' => "replacement.{$id}", 'draft' => $this->versionReplacement($id)->serializeForLivewireResponse()],
                'reorder' => ['path' => 'preparedOrder', 'draft' => $this->preparedOrder],
                default => [],
            };
        }
    }

    private function versionReplacement(int $id): TemporaryUploadedFile
    {
        $file = $this->replacement[$id] ?? null;
        if (! $file instanceof TemporaryUploadedFile) {
            throw ValidationException::withMessages(['photo' => __('experiences.photo_required')]);
        }

        return $file;
    }

    private function showPhotoVersionErrors(ValidationException $error, string $operation, ?int $id): void
    {
        foreach ($error->errors() as $field => $messages) {
            if (in_array($field, ['experience', 'revision'], true)) {
                $this->addError('photoVersion.conflict', __('La revisión de origen cambió o ya no está aprobada. Consultá la versión vigente.'));

                continue;
            }

            $key = match (true) {
                $operation === 'add' && preg_match('/^photos\.(\d+)\./', $field, $matches) === 1 => 'photos.'.$matches[1],
                $operation === 'add' && $field === 'photos' => 'photos',
                $operation === 'replace' && $field === 'photo' => "replacement.{$id}",
                $operation === 'alt' && $field === 'alt_text' => "altTexts.{$id}",
                $field === 'photo_ids' => 'order',
                default => 'photoVersion',
            };

            foreach ($messages as $message) {
                $this->addError($key, $message);
            }
        }

        $this->dispatch('photo-version-invalid');
    }

    /** SCRUM-93 — Los avisos de la lista, del reemplazo y del orden corresponden solo a la última acción. */
    private function clearNotices(): void
    {
        $this->listNotice = null;
        $this->replacedPhotoId = null;
        $this->movedPhotoId = null;
        $this->resetErrorBag('order');
    }

    /**
     * Mismo armado al montar y al recargar. `v` es la versión del archivo para la URL de la miniatura:
     * cambia solo cuando cambia el archivo (ReplacePhoto lo guarda con otro nombre) y no expone la ruta
     * física. No se usa updated_at porque ReorderExperiencePhotos y el texto alternativo también lo cambian.
     *
     * @param  Collection<int, Photo>  $photos
     * @return list<array{id: int, file_name: string, file_size: int, alt_text: ?string, v: string}>
     */
    private function storedFrom(Collection $photos): array
    {
        return $photos
            ->map(fn (Photo $photo): array => [
                'id' => $photo->id,
                'file_name' => $photo->file_name,
                'file_size' => $photo->file_size,
                'alt_text' => $photo->alt_text,
                'v' => substr(sha1($photo->path), 0, 12),
            ])
            ->values()
            ->all();
    }

    /**
     * Un borrador por foto de $stored. Conserva lo escrito en las demás (si es texto) y toma el valor guardado
     * solo para las fotos nuevas y para $savedId. Descarta los borradores de fotos que ya no están.
     */
    private function syncAltTexts(?int $savedId = null): void
    {
        $drafts = [];

        foreach ($this->stored as $photo) {
            $id = $photo['id'];
            $current = $this->altTexts[$id] ?? null;

            $drafts[$id] = $id !== $savedId && is_string($current)
                ? $current
                : (string) ($photo['alt_text'] ?? '');
        }

        $this->altTexts = $drafts;
    }

    private function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}; ?>

@php
    // Formatos y tamaño tomados de config/photos.php (los mismos que valida el backend): solo para informar.
    $extensions = strtoupper(implode(', ', (array) config('photos.allowed_extensions')));
    // Tamaño legible con coma decimal ("716,8 KB", "5 MB"). Sin Number::fileSize: requiere la extensión intl.
    $formatSize = function (int $bytes): string {
        [$value, $unit] = $bytes >= 1048576 ? [$bytes / 1048576, 'MB'] : [$bytes / 1024, 'KB'];

        return rtrim(rtrim(number_format($value, 1, ',', '.'), '0'), ',').' '.$unit;
    };
    $maxSize = $formatSize((int) config('photos.max_size_kb') * 1024);
    $storedById = array_column($stored, null, 'id');
    $displayed = $versioning ? array_map(fn (int $id): array => $storedById[$id], $preparedOrder) : $stored;
    $accept = implode(',', (array) config('photos.allowed_mime_types'));
    // Errores de la subida temporal de Livewire (por ejemplo, un archivo de más de 12 MB): llegan como
    // photos.N de un archivo que no entró a la selección, así que se muestran bajo el selector.
    $orphanErrors = collect($errors->getMessages())
        ->filter(fn (array $messages, string $key): bool => preg_match('/^photos\.(\d+)$/', $key, $match) === 1
            && (int) $match[1] >= count($photos))
        ->flatten()
        ->all();
@endphp

<div
    class="grid min-w-0 gap-5"
    @if ($versioning)
        data-version-photos
        x-data="{
            uploads: {},
            photoDrafts(wire) {
                const entries = {
                    'photo:add': wire.photos.length > 0,
                    'photo:reorder': JSON.stringify(wire.preparedOrder) !== JSON.stringify(wire.stored.map(photo => photo.id)),
                };
                for (const photo of wire.stored) {
                    const alt = String(wire.altTexts[photo.id] ?? '');
                    const effectiveAlt = alt === String(photo.alt_text ?? '') ? photo.alt_text : (alt.trim() === '' ? null : alt);
                    entries['photo:alt:' + photo.id] = effectiveAlt !== photo.alt_text;
                    entries['photo:replace:' + photo.id] = Boolean(wire.replacement[photo.id]);
                }
                return entries;
            },
            trackUpload(event, pending) {
                const input = event.target.getAttribute('wire:model');
                if (input) this.uploads[input] = pending;
            }
        }"
        x-effect="$dispatch('experience-version-drafts', { group: 'photos', entries: photoDrafts($wire) })"
        x-effect="$dispatch('experience-version-drafts', { group: 'uploads', entries: { uploading: Object.values(uploads).some(Boolean) } })"
        x-on:livewire-upload-start="trackUpload($event, true)"
        x-on:livewire-upload-finish="trackUpload($event, false)"
        x-on:livewire-upload-error="trackUpload($event, false)"
        x-on:livewire-upload-cancel="trackUpload($event, false)"
        x-on:photo-version-invalid="$nextTick(() => $el.querySelector('[data-version-alert], [aria-invalid=true]')?.focus())"
    @endif
>
    @if ($versioning)
        <x-experience-form.version-feedback
            section="photoVersion"
            :experience-id="$experienceId"
            :equivalent="$photoVersionEquivalent !== []"
            x-show="$wire.photoVersionEquivalent.path && JSON.stringify($wire.$get($wire.photoVersionEquivalent.path)) === JSON.stringify($wire.photoVersionEquivalent.draft)"
        />
        @if (! $errors->hasAny(['photoVersion', 'photoVersion.*']) && $errors->hasAny(['photos', 'photos.*', 'altTexts.*', 'replacement.*', 'order']))
            <p data-version-alert role="alert" tabindex="-1" class="text-sm font-medium text-red-800 focus-visible:outline-2 dark:text-red-200">
                {{ __('No pudimos confirmar el cambio fotográfico. Revisá los mensajes junto a cada control.') }}
            </p>
        @endif
    @endif

    <p data-photo-requirement class="rounded-lg border border-[#3156A3]/30 bg-[#3156A3]/5 px-4 py-3 text-sm leading-relaxed text-[#172554] dark:border-[#93c5fd]/40 dark:bg-[#93c5fd]/10 dark:text-zinc-100">
        {{ __('Para enviar la experiencia a revisión vas a necesitar al menos una fotografía del resultado.') }}
    </p>

    {{-- SCRUM-93 — Fotos guardadas: miniatura (URL protegida con la versión del archivo), nombre y tamaño.
         El orden es el del backend; la primera es la portada de la experiencia. --}}
    <div class="grid gap-3">
        {{-- tabindex="-1": después de borrar, el foco vuelve acá (el botón que abrió el modal ya no existe). --}}
        <div x-ref="storedHeading" tabindex="-1" x-data x-on:photo-deleted.window="$nextTick(() => $el.focus())" class="flex flex-wrap items-center gap-2 rounded focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]">
            <p class="text-sm font-semibold text-[#334155] dark:text-zinc-200">
                {{ __('Fotografías cargadas') }}
            </p>

            @unless ($canEdit)
                <span data-read-only class="inline-flex items-center rounded-full border border-slate-300 bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-[#334155] dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-200">
                    {{ __('Solo lectura') }}
                </span>
            @endunless
        </div>

        {{-- SCRUM-93 — Región en vivo persistente de los avisos de la lista (borrado, reemplazo y orden). --}}
        <div role="status" id="photos-list-status">
            @if ($listNotice === 'deleted')
                <p data-delete-done class="text-sm font-medium text-emerald-700 dark:text-emerald-300">{{ __('Fotografía borrada.') }}</p>
            @elseif ($listNotice === 'missing')
                <p data-delete-missing class="text-sm font-medium text-[#334155] dark:text-zinc-200">{{ __('Esa fotografía ya no estaba en la revisión (quizá se borró en otra pestaña). Actualizamos el listado.') }}</p>
            @elseif ($movedPhotoId !== null && ($movedIndex = array_search($movedPhotoId, array_column($displayed, 'id'), true)) !== false)
                <p data-move-done data-position="{{ $movedIndex + 1 }}" class="text-sm font-medium text-[#334155] dark:text-zinc-200">
                    {{ __(':name: posición :position de :total.', ['name' => $displayed[$movedIndex]['file_name'], 'position' => $movedIndex + 1, 'total' => count($stored)]) }}
                </p>
            @endif
        </div>

        @error('order')
            <p role="alert" data-order-error class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800 dark:border-red-700/60 dark:bg-red-950/40 dark:text-red-200">{{ $message }}</p>
        @enderror

        @if ($stored === [])
            <p data-stored-empty class="text-sm text-[#64748b] dark:text-zinc-400">
                {{ __('Todavía no hay fotografías cargadas.') }}
            </p>
        @else
            <p class="text-sm text-[#64748b] dark:text-zinc-400">
                {{ __('La primera fotografía es la portada de la experiencia.') }}
            </p>

            {{-- Después de reordenar, el foco vuelve al botón usado (Livewire movió el <li> y el navegador lo pierde). --}}
            <ul
                data-stored-photos
                x-data
                x-on:photo-moved.window="$nextTick(() => {
                    const { id, direction } = $event.detail;
                    const button = document.getElementById(`photo-move-${direction}-${id}`);
                    if (button?.disabled && @js($versioning)) {
                        document.getElementById(`photo-move-${direction === 'up' ? 'down' : 'up'}-${id}`)?.focus();
                    } else {
                        button?.focus();
                    }
                })"
                class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
            >
                @foreach ($displayed as $photo)
                    <li wire:key="stored-photo-{{ $photo['id'] }}" data-photo-id="{{ $photo['id'] }}" class="grid min-w-0 gap-2 rounded-lg border border-slate-200 p-3 dark:border-zinc-700">
                        {{-- SCRUM-93 — Tarjeta solo de presentación; el estado y los métodos siguen acá. --}}
                        <x-experience-form.stored-photo-card
                            :photo="$photo"
                            :is-cover="$loop->first"
                            :is-last="$loop->last"
                            :can-edit="$canEdit"
                            :alt-saved="$altTextSavedId === $photo['id']"
                            :replaced="$replacedPhotoId === $photo['id']"
                            :size-label="$formatSize($photo['file_size'])"
                            :accept="$accept"
                            :versioning="$versioning"
                            :prepared-replacement="$versioning ? ($replacement[$photo['id']] ?? null) : null"
                        />
                    </li>
                @endforeach
            </ul>
            @if ($versioning && $preparedOrder !== array_column($stored, 'id'))
                <flux:button type="button" wire:click="requestPhotoOrder" wire:loading.attr="disabled" class="min-h-11 sm:justify-self-end">
                    {{ __('Revisar nuevo orden') }}
                </flux:button>
            @endif
        @endif
    </div>

    @if ($canEdit)
        <form
            wire:submit="uploadPhotos"
            novalidate
            class="grid gap-4"
            x-data="{ uploading: false, progress: 0 }"
            x-on:livewire-upload-start="uploading = true; progress = 0"
            x-on:livewire-upload-progress="progress = $event.detail.progress"
            x-on:livewire-upload-finish="uploading = false"
            x-on:livewire-upload-cancel="uploading = false"
            x-on:livewire-upload-error="uploading = false"
        >
            @if ($uploadedCount !== null && $uploadedCount > 0)
                <div role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900 dark:border-emerald-700/60 dark:bg-emerald-950/40 dark:text-emerald-100">
                    {{ trans_choice(':count fotografía cargada.|:count fotografías cargadas.', $uploadedCount) }}
                </div>
            @endif

            {{-- Solo para errores de fotos puntuales; la selección vacía se marca bajo el selector. --}}
            @if ($errors->has('photos.*'))
                <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800 dark:border-red-700/60 dark:bg-red-950/40 dark:text-red-200">
                    {{ __('Algunas fotografías no se pudieron cargar. Revisá los mensajes de cada una.') }}
                </div>
            @endif

            <div class="grid gap-2">
                <label for="experience-photos-input" class="text-sm font-semibold text-[#334155] dark:text-zinc-200">
                    {{ __('Elegí una o varias fotografías') }}
                </label>

                <p id="experience-photos-help" class="text-sm text-[#64748b] dark:text-zinc-400">
                    {{ __('Formatos :formats, hasta :size cada una.', ['formats' => $extensions, 'size' => $maxSize]) }}
                </p>

                <input
                    id="experience-photos-input"
                    type="file"
                    wire:model="photos"
                    multiple
                    accept="{{ $accept }}"
                    aria-describedby="experience-photos-help"
                    @error('photos') aria-invalid="true" @enderror
                    class="block min-h-11 w-full text-sm text-[#334155] file:mr-3 file:min-h-11 file:cursor-pointer file:rounded-lg file:border-0 file:bg-[#3156A3] file:px-4 file:text-sm file:font-semibold file:text-white hover:file:bg-[#8050C7] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-zinc-300"
                />

                <flux:error name="photos" :deep="false" />

                @foreach ($orphanErrors as $message)
                    <p data-upload-error class="text-sm font-medium text-red-600 dark:text-red-400">{{ $message }}</p>
                @endforeach

                {{-- Avance de la subida al servidor (archivos temporales). Oculto de entrada con style: el
                     proyecto no define [x-cloak]. --}}
                <div x-show="uploading" style="display: none" class="grid gap-1">
                    <div
                        role="progressbar"
                        aria-label="{{ __('Avance de la carga') }}"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        x-bind:aria-valuenow="progress"
                        class="h-2 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-zinc-700"
                    >
                        <div class="h-full bg-[#3156A3] transition-[width] motion-reduce:transition-none" x-bind:style="`width: ${progress}%`"></div>
                    </div>
                    <p class="text-xs text-[#64748b] dark:text-zinc-400" x-text="`${progress}%`"></p>
                </div>
            </div>

            @if ($photos !== [])
                <ul data-selected-photos class="grid gap-3 sm:grid-cols-2">
                    @foreach ($photos as $index => $file)
                        @php
                            $name = $file instanceof TemporaryUploadedFile ? $file->getClientOriginalName() : '';
                        @endphp

                        <li wire:key="selected-photo-{{ $index }}-{{ md5($name) }}" class="flex min-w-0 gap-3 rounded-lg border border-slate-200 p-3 dark:border-zinc-700">
                            @if ($file instanceof TemporaryUploadedFile && $file->isPreviewable())
                                <img src="{{ $file->temporaryUrl() }}" alt="" class="size-16 shrink-0 rounded object-cover" />
                            @endif

                            <div class="grid min-w-0 flex-1 gap-1">
                                <p class="break-all text-sm text-[#334155] dark:text-zinc-200">{{ $name }}</p>

                                <flux:error name="photos.{{ $index }}" />

                                <div>
                                    <flux:button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        icon="x-mark"
                                        wire:click="removeSelected({{ $index }})"
                                        aria-label="{{ __('Quitar de la selección') }} {{ $name }}"
                                        class="min-h-11"
                                    >
                                        {{ __('Quitar') }}
                                    </flux:button>
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif

            <div class="flex justify-end">
                <flux:button
                    type="submit"
                    variant="primary"
                    class="min-h-11 w-full sm:w-auto"
                    wire:loading.attr="disabled"
                    wire:target="photos,uploadPhotos"
                    x-bind:disabled="uploading"
                >
                    <span wire:loading.remove wire:target="uploadPhotos">{{ $versioning ? __('Revisar fotografías seleccionadas') : __('Subir fotografías') }}</span>
                    <span wire:loading wire:target="uploadPhotos">{{ __('Subiendo…') }}</span>
                </flux:button>
            </div>
        </form>
    @endif

    {{-- SCRUM-93 — Un solo modal de confirmación para todas las fotos (scope: este componente). --}}
    @if ($versioning)
        @php
            $operation = 'photo:'.$pendingPhotoOperation.($pendingPhotoId !== null ? ':'.$pendingPhotoId : '');
            $selectedPhoto = $storedById[$pendingPhotoId] ?? null;
        @endphp
        <flux:modal name="confirm-photo-version" wire:close="cancelPhotoVersion" class="w-full max-w-md">
            <div wire:key="photo-version-review-{{ $operation }}" class="grid gap-4">
                <flux:heading size="lg">
                    {{ match ($pendingPhotoOperation) {
                        'add' => __('¿Agregar las fotografías seleccionadas?'),
                        'replace' => __('¿Reemplazar la fotografía?'),
                        'delete' => __('¿Excluir la fotografía de la nueva versión?'),
                        'reorder' => __('¿Confirmar el nuevo orden?'),
                        'alt' => __('¿Confirmar el cambio de texto alternativo?'),
                        default => __('Confirmar cambios de fotografías'),
                    } }}
                </flux:heading>
                @if ($selectedPhoto !== null)
                    <flux:text class="break-all">{{ $selectedPhoto['file_name'] }}</flux:text>
                @endif
                <flux:text>{{ __('Un cambio efectivo creará una versión con sus propios archivos de fotografía y retirará temporalmente la publicación en la comunidad y el asistente. Podrás enviarla a moderación después.') }}</flux:text>
                @if ($pendingPhotoOperation === 'delete')
                    <flux:text>{{ __('Se conservará el archivo de la revisión histórica.') }}</flux:text>
                    @if (count($stored) === 1)
                        <flux:text>{{ __('Es la única fotografía. Vas a necesitar incorporar una válida antes de enviar la nueva versión.') }}</flux:text>
                    @endif
                @endif
                <x-experience-form.version-confirmation-actions :operation="$operation" method="confirmPhotoVersion" />
            </div>
        </flux:modal>
    @elseif ($canEdit)
        @php
            $pendingDelete = collect($stored)->firstWhere('id', $confirmingDeletePhotoId);
        @endphp

        <flux:modal name="confirm-photo-delete" wire:close="cancelDelete" class="w-full max-w-md">
            <div class="grid gap-4">
                <flux:heading size="lg">{{ __('¿Borrar esta fotografía?') }}</flux:heading>

                @if ($pendingDelete !== null)
                    <p class="break-all text-sm text-[#334155] dark:text-zinc-300">
                        {{ __('Se va a borrar') }} <strong data-delete-target>{{ $pendingDelete['file_name'] }}</strong>
                        {{ __('de esta revisión. No se puede deshacer.') }}
                    </p>

                    @if (count($stored) === 1)
                        <p data-last-photo-warning class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-700/60 dark:bg-amber-950/40 dark:text-amber-100">
                            {{ __('Es la única fotografía cargada. Para enviar la experiencia a revisión vas a necesitar al menos una.') }}
                        </p>
                    @endif
                @endif

                {{-- "Cancelar" va primero en el DOM: es el que recibe el foco al abrir. --}}
                <div class="flex flex-col gap-2 sm:flex-row sm:justify-end">
                    <flux:modal.close>
                        <flux:button type="button" variant="ghost" class="min-h-11 w-full sm:w-auto">{{ __('Cancelar') }}</flux:button>
                    </flux:modal.close>

                    <flux:button
                        type="button"
                        variant="danger"
                        class="min-h-11 w-full bg-red-700! hover:bg-red-800! sm:w-auto"
                        wire:click="deletePhoto"
                        wire:loading.attr="disabled"
                        wire:target="deletePhoto"
                    >
                        {{ __('Borrar fotografía') }}
                    </flux:button>
                </div>
            </div>
        </flux:modal>
    @endif
</div>
