<?php

use App\Actions\Experiences\DeleteExperiencePhoto;
use App\Actions\Experiences\ListRevisionPhotos;
use App\Actions\Experiences\ResolveEditableExperienceRevision;
use App\Actions\Experiences\StorePhoto;
use App\Actions\Experiences\UpdateExperiencePhotoMetadata;
use App\Models\ExperienceRevision;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/*
 * SCRUM-90 — Carga de fotografías de la revisión editable (componente anidado en "Editar experiencia").
 * Solo junta los archivos y llama a StorePhoto, uno por uno: el formato, el tamaño, la autorización y el
 * almacenamiento privado los decide el backend. Antes de cada StorePhoto la revisión cargada se vuelve a
 * resolver con ResolveEditableExperienceRevision (404 si no existe o es ajena, 403 si ya no es editable).
 * Ver, reemplazar, borrar y editar el texto alternativo u orden de las fotos guardadas es de SCRUM-93.
 * Uso: <livewire:experience-form.photos :experience-id :revision-id :can-edit />
 */
new class extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $experienceId;

    #[Locked]
    public int $revisionId;

    #[Locked]
    public bool $canEdit = false;

    /**
     * Fotos ya guardadas en la revisión, solo para listarlas por nombre y tamaño (sin miniaturas: SCRUM-93).
     * alt_text y v (versión del archivo) se cargan ya para las miniaturas y el texto alternativo de SCRUM-93.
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

    /** Resultado del último borrado para el aviso role="status": 'deleted', 'missing' o null. */
    #[Locked]
    public ?string $deleteResult = null;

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
    public function mount(int $experienceId, int $revisionId, bool $canEdit, ListRevisionPhotos $listRevisionPhotos): void
    {
        $this->experienceId = $experienceId;
        $this->revisionId = $revisionId;
        $this->canEdit = $canEdit;

        $revision = ExperienceRevision::query()
            ->whereKey($revisionId)
            ->where('experience_id', $experienceId)
            ->firstOrFail();

        $this->stored = $this->storedFrom($listRevisionPhotos->execute($this->user(), $revision));
        $this->syncAltTexts();
    }

    /**
     * Con `multiple`, Livewire suma las fotos nuevas a la selección (no la reemplaza). Los errores y el
     * resultado del intento anterior ya no corresponden: se limpian.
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
     * Guarda cada foto seleccionada con StorePhoto (texto alternativo y orden en null: orden de subida).
     * Cada foto es una operación aparte: las válidas se guardan y salen de la selección; las rechazadas
     * quedan seleccionadas con su error en photos.N (N = su posición en la selección que queda).
     */
    public function uploadPhotos(
        ResolveEditableExperienceRevision $resolveRevision,
        StorePhoto $storePhoto,
        ListRevisionPhotos $listRevisionPhotos,
    ): void {
        $this->resetErrorBag(['photos', 'photos.*']);
        $this->uploadedCount = null;

        if ($this->photos === []) {
            // Mismo mensaje que usa el backend para el archivo faltante.
            $this->addError('photos', __('experiences.photo_required'));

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
        $this->resetErrorBag("altTexts.{$photoId}");
        $this->altTextSavedId = null;

        $user = $this->user();
        $revision = $resolveRevision->execute($user, $this->experienceId, $this->revisionId);
        $photo = $revision->photos()->findOrFail($photoId);

        $draft = $this->altTexts[$photoId] ?? null;
        $value = is_string($draft) ? $draft : '';

        try {
            $updateMetadata->execute($user, $revision, $photo, ['alt_text' => trim($value) === '' ? null : $value]);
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
        $this->deleteResult = null;

        if (! in_array($photoId, array_column($this->stored, 'id'), true)) {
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
        $photoId = $this->confirmingDeletePhotoId;
        $this->deleteResult = null;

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
        $this->deleteResult = $photo === null ? 'missing' : 'deleted';
        $this->stored = $this->storedFrom($listRevisionPhotos->execute($user, $revision));
        $this->syncAltTexts();
        $this->modal('confirm-photo-delete')->close();
        $this->dispatch('photo-deleted');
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
    $accept = implode(',', (array) config('photos.allowed_mime_types'));
    // Errores de la subida temporal de Livewire (por ejemplo, un archivo de más de 12 MB): llegan como
    // photos.N de un archivo que no entró a la selección, así que se muestran bajo el selector.
    $orphanErrors = collect($errors->getMessages())
        ->filter(fn (array $messages, string $key): bool => preg_match('/^photos\.(\d+)$/', $key, $match) === 1
            && (int) $match[1] >= count($photos))
        ->flatten()
        ->all();
@endphp

<div class="grid gap-5">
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

        {{-- SCRUM-93 — Región en vivo persistente del borrado. --}}
        <div role="status" id="photos-delete-status">
            @if ($deleteResult === 'deleted')
                <p data-delete-done class="text-sm font-medium text-emerald-700 dark:text-emerald-300">{{ __('Fotografía borrada.') }}</p>
            @elseif ($deleteResult === 'missing')
                <p data-delete-missing class="text-sm font-medium text-[#334155] dark:text-zinc-200">{{ __('Esa fotografía ya no estaba en la revisión (quizá se borró en otra pestaña). Actualizamos el listado.') }}</p>
            @endif
        </div>

        @if ($stored === [])
            <p data-stored-empty class="text-sm text-[#64748b] dark:text-zinc-400">
                {{ __('Todavía no hay fotografías cargadas.') }}
            </p>
        @else
            <p class="text-sm text-[#64748b] dark:text-zinc-400">
                {{ __('La primera fotografía es la portada de la experiencia.') }}
            </p>

            <ul data-stored-photos class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($stored as $photo)
                    <li wire:key="stored-photo-{{ $photo['id'] }}" data-photo-id="{{ $photo['id'] }}" class="grid min-w-0 gap-2 rounded-lg border border-slate-200 p-3 dark:border-zinc-700">
                        <div x-data="{ unavailable: false }" class="relative grid aspect-[4/3] place-items-center overflow-hidden rounded bg-slate-50 dark:bg-zinc-900">
                            <img
                                src="{{ route('experience-photos.show', ['photo' => $photo['id'], 'v' => $photo['v']]) }}"
                                alt="{{ filled($photo['alt_text']) ? $photo['alt_text'] : '' }}"
                                loading="lazy"
                                decoding="async"
                                x-show="! unavailable"
                                x-on:error="unavailable = true"
                                x-init="$nextTick(() => { if ($el.complete && ! $el.naturalWidth) unavailable = true })"
                                class="h-full w-full object-cover"
                            />
                            <span x-show="unavailable" style="display: none" class="px-3 text-center text-sm text-[#334155] dark:text-zinc-300">
                                {{ __('Fotografía no disponible') }}
                            </span>

                            @if ($loop->first)
                                <span data-cover class="absolute left-2 top-2 rounded-full bg-[#3156A3] px-2.5 py-0.5 text-xs font-semibold text-white">
                                    {{ __('Portada') }}
                                </span>
                            @endif
                        </div>

                        <p class="break-all text-sm text-[#334155] dark:text-zinc-300">
                            {{ $photo['file_name'] }}
                            <span class="text-[#64748b] dark:text-zinc-400">({{ $formatSize($photo['file_size']) }})</span>
                        </p>

                        {{-- SCRUM-93 — Texto alternativo: enlazado por id de foto, guardado explícito por foto. --}}
                        @if ($canEdit)
                            @php
                                $altId = 'photo-alt-'.$photo['id'];
                                $altKey = 'altTexts.'.$photo['id'];
                            @endphp

                            <form wire:key="alt-form-{{ $photo['id'] }}" wire:submit="saveAltText({{ $photo['id'] }})" novalidate class="grid gap-2">
                                <label for="{{ $altId }}" class="text-sm font-semibold text-[#334155] dark:text-zinc-200">
                                    {{ __('Texto alternativo') }}
                                </label>

                                <p id="{{ $altId }}-help" class="text-xs text-[#64748b] dark:text-zinc-400">
                                    {{ __('Describí en pocas palabras lo que se ve en la foto, para quien usa lector de pantalla.') }}
                                </p>

                                <input
                                    id="{{ $altId }}"
                                    type="text"
                                    wire:model="{{ $altKey }}"
                                    aria-describedby="{{ $altId }}-help @error($altKey) {{ $altId }}-error @enderror"
                                    @error($altKey) aria-invalid="true" @enderror
                                    class="block min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-[#172554] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] aria-[invalid=true]:border-red-500 dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-100"
                                />

                                @error($altKey)
                                    <p id="{{ $altId }}-error" data-alt-error class="text-sm font-medium text-red-600 dark:text-red-400">{{ $message }}</p>
                                @enderror

                                {{-- Región en vivo persistente: existe siempre; solo el mensaje aparece al guardar. --}}
                                <div id="{{ $altId }}-status" role="status">
                                    @if ($altTextSavedId === $photo['id'])
                                        <p data-alt-saved class="text-sm font-medium text-emerald-700 dark:text-emerald-300">
                                            {{ __('Texto alternativo guardado.') }}
                                        </p>
                                    @endif
                                </div>

                                <div>
                                    <flux:button
                                        type="submit"
                                        size="sm"
                                        class="min-h-11 w-full sm:w-auto"
                                        wire:loading.attr="disabled"
                                        wire:target="saveAltText({{ $photo['id'] }})"
                                        aria-label="{{ __('Guardar texto alternativo de') }} {{ $photo['file_name'] }}"
                                    >
                                        {{ __('Guardar texto alternativo') }}
                                    </flux:button>
                                </div>
                            </form>

                            <div>
                                <flux:button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    icon="trash"
                                    class="min-h-11"
                                    wire:click="confirmDelete({{ $photo['id'] }})"
                                    aria-label="{{ __('Borrar la fotografía') }} {{ $photo['file_name'] }}"
                                >
                                    {{ __('Borrar') }}
                                </flux:button>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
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
                    <span wire:loading.remove wire:target="uploadPhotos">{{ __('Subir fotografías') }}</span>
                    <span wire:loading wire:target="uploadPhotos">{{ __('Subiendo…') }}</span>
                </flux:button>
            </div>
        </form>
    @endif

    {{-- SCRUM-93 — Un solo modal de confirmación para todas las fotos (scope: este componente). --}}
    @if ($canEdit)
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
