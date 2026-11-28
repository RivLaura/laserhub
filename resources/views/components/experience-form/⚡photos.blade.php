<?php

use App\Actions\Experiences\ListRevisionPhotos;
use App\Actions\Experiences\ResolveEditableExperienceRevision;
use App\Actions\Experiences\StorePhoto;
use App\Models\Photo;
use App\Models\User;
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
 * Uso: <livewire:experience-form.photos :experience-id :revision-id :can-edit :initial-photos />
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
     *
     * @var list<array{id: int, file_name: string, file_size: int}>
     */
    #[Locked]
    public array $stored = [];

    /**
     * Selección del usuario (archivos temporales de Livewire, todavía no guardados en la revisión).
     *
     * @var list<TemporaryUploadedFile>
     */
    public array $photos = [];

    /** Cantidad guardada en el último intento; null si todavía no se intentó. */
    public ?int $uploadedCount = null;

    /**
     * @param  list<array<string, mixed>>  $initialPhotos  revision.photos de GetOwnExperienceDetail (ya autorizado por la página).
     */
    public function mount(int $experienceId, int $revisionId, bool $canEdit, array $initialPhotos = []): void
    {
        $this->experienceId = $experienceId;
        $this->revisionId = $revisionId;
        $this->canEdit = $canEdit;
        $this->stored = array_values(array_map(
            fn (array $photo): array => [
                'id' => (int) $photo['id'],
                'file_name' => (string) $photo['file_name'],
                'file_size' => (int) $photo['file_size'],
            ],
            $initialPhotos,
        ));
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
            $this->stored = $listRevisionPhotos->execute($user, $revision)
                ->map(fn (Photo $photo): array => [
                    'id' => $photo->id,
                    'file_name' => $photo->file_name,
                    'file_size' => $photo->file_size,
                ])
                ->values()
                ->all();
        }

        $this->uploadedCount = $uploaded;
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

    {{-- Fotos ya guardadas: solo nombre y tamaño. Verlas y reemplazarlas es de SCRUM-93. --}}
    <div class="grid gap-2">
        <p class="text-sm font-semibold text-[#334155] dark:text-zinc-200">
            {{ __('Fotografías cargadas') }}
        </p>

        @if ($stored === [])
            <p data-stored-empty class="text-sm text-[#64748b] dark:text-zinc-400">
                {{ __('Todavía no hay fotografías cargadas.') }}
            </p>
        @else
            <ul data-stored-photos class="grid gap-1 text-sm text-[#334155] dark:text-zinc-300">
                @foreach ($stored as $photo)
                    <li wire:key="stored-photo-{{ $photo['id'] }}" data-photo-id="{{ $photo['id'] }}" class="break-all">
                        {{ $photo['file_name'] }}
                        <span class="text-[#64748b] dark:text-zinc-400">({{ $formatSize($photo['file_size']) }})</span>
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
</div>
