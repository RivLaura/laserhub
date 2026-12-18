{{--
    SCRUM-93 — Tarjeta de una foto guardada (solo presentación, sin consultas ni autorización).
    El estado y los métodos (saveAltText, confirmDelete, …) son de <livewire:experience-form.photos>: los
    wire:model y wire:click de acá se enlazan a ese componente porque esta tarjeta se dibuja dentro de él.
    El <li> con wire:key por id lo pone el bucle de ⚡photos.
--}}
@props([
    'photo',              // array{id: int, file_name: string, file_size: int, alt_text: ?string, v: string}
    'isCover' => false,
    'isLast' => false,
    'canEdit' => false,
    'altSaved' => false,
    'replaced' => false,
    'sizeLabel' => '',
    'accept' => '',
    'versioning' => false,
    'preparedReplacement' => null,
])

{{-- wire:key con la versión v: si cambia el archivo, el estado "no disponible" de Alpine vuelve a empezar. --}}
<div wire:key="thumb-{{ $photo['id'] }}-{{ $photo['v'] }}" x-data="{ unavailable: false }" class="relative grid aspect-[4/3] place-items-center overflow-hidden rounded bg-slate-50 dark:bg-zinc-900">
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

    @if ($isCover)
        <span data-cover class="absolute left-2 top-2 rounded-full bg-[#3156A3] px-2.5 py-0.5 text-xs font-semibold text-white">
            {{ __('Portada') }}
        </span>
    @endif
</div>

<p class="break-all text-sm text-[#334155] dark:text-zinc-300">
    {{ $photo['file_name'] }}
    <span class="text-[#64748b] dark:text-zinc-400">({{ $sizeLabel }})</span>
</p>

{{-- SCRUM-93 — Texto alternativo: enlazado por id de foto, guardado explícito por foto. --}}
@if ($canEdit)
    {{-- SCRUM-93 — Orden: cada clic guarda enseguida. En el borde el botón no lleva wire:click y queda con
         aria-disabled (no disabled), así no pierde el foco; el servidor igual ignora ese movimiento.
         Flux agrega solo wire:target y wire:loading.attr según el wire:click. --}}
    <div class="flex gap-2" data-move-controls>
        <flux:button
            id="photo-move-up-{{ $photo['id'] }}"
            type="button"
            variant="ghost"
            size="sm"
            icon="chevron-up"
            class="min-h-11 min-w-11 aria-disabled:cursor-not-allowed aria-disabled:opacity-50"
            :wire:click="$isCover ? null : 'moveUp('.$photo['id'].')'"
            :aria-disabled="$isCover ? 'true' : null"
            aria-label="{{ __('Subir una posición') }} {{ $photo['file_name'] }}"
        >
            {{ __('Subir') }}
        </flux:button>

        <flux:button
            id="photo-move-down-{{ $photo['id'] }}"
            type="button"
            variant="ghost"
            size="sm"
            icon="chevron-down"
            class="min-h-11 min-w-11 aria-disabled:cursor-not-allowed aria-disabled:opacity-50"
            :wire:click="$isLast ? null : 'moveDown('.$photo['id'].')'"
            :aria-disabled="$isLast ? 'true' : null"
            aria-label="{{ __('Bajar una posición') }} {{ $photo['file_name'] }}"
        >
            {{ __('Bajar') }}
        </flux:button>
    </div>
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
            @if ($altSaved)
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
                aria-label="{{ $versioning ? __('Revisar texto alternativo de') : __('Guardar texto alternativo de') }} {{ $photo['file_name'] }}"
            >
                {{ $versioning ? __('Revisar texto alternativo') : __('Guardar texto alternativo') }}
            </flux:button>
        </div>
    </form>

    @php
        $replaceId = 'photo-replace-'.$photo['id'];
        $replaceKey = 'replacement.'.$photo['id'];
    @endphp

    {{-- SCRUM-93 — Reemplazo: un archivo por foto, enlazado por id. La ayuda de formatos es la de la carga. --}}
    <form wire:key="replace-form-{{ $photo['id'] }}" wire:submit="replacePhoto({{ $photo['id'] }})" novalidate class="grid gap-2">
        <label for="{{ $replaceId }}" class="text-sm font-semibold text-[#334155] dark:text-zinc-200">
            {{ __('Reemplazar por otra fotografía') }}
            <span class="sr-only" data-replace-label-file>{{ $photo['file_name'] }}</span>
        </label>

        {{-- wire:key con la versión v: después de un reemplazo exitoso el campo se vuelve a crear vacío;
             si el reemplazo falla, v no cambia y el archivo elegido queda a la vista junto a su error. --}}
        <input
            wire:key="replace-input-{{ $photo['id'] }}-{{ $photo['v'] }}"
            id="{{ $replaceId }}"
            type="file"
            wire:model="{{ $replaceKey }}"
            accept="{{ $accept }}"
            aria-describedby="experience-photos-help @error($replaceKey) {{ $replaceId }}-error @enderror"
            @error($replaceKey) aria-invalid="true" @enderror
            class="block min-h-11 w-full text-sm text-[#334155] file:mr-3 file:min-h-11 file:cursor-pointer file:rounded-lg file:border-0 file:bg-slate-200 file:px-4 file:text-sm file:font-semibold file:text-[#172554] hover:file:bg-slate-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-zinc-300"
        />

        @if ($versioning && $preparedReplacement instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile)
            <div class="grid min-w-0 gap-2">
                @if ($preparedReplacement->isPreviewable())
                    <img src="{{ $preparedReplacement->temporaryUrl() }}" alt="{{ __('Vista previa del reemplazo') }}" class="size-16 rounded object-cover" />
                @endif
                <p class="break-all text-sm">{{ $preparedReplacement->getClientOriginalName() }}</p>
                <flux:button type="button" variant="ghost" wire:click="removeVersionReplacement({{ $photo['id'] }})" class="min-h-11 justify-self-start">
                    {{ __('Quitar reemplazo') }}
                </flux:button>
            </div>
        @endif

        @error($replaceKey)
            <p id="{{ $replaceId }}-error" data-replace-error class="text-sm font-medium text-red-600 dark:text-red-400">{{ $message }}</p>
        @enderror

        {{-- Región en vivo persistente: existe siempre; solo el mensaje aparece al reemplazar. --}}
        <div id="{{ $replaceId }}-status" role="status">
            @if ($replaced)
                <p data-replace-done class="text-sm font-medium text-emerald-700 dark:text-emerald-300">{{ __('Fotografía reemplazada.') }}</p>
            @endif
        </div>

        <div>
            <flux:button
                type="submit"
                size="sm"
                class="min-h-11 w-full sm:w-auto"
                wire:loading.attr="disabled"
                wire:target="replacePhoto({{ $photo['id'] }}),{{ $replaceKey }}"
                aria-label="{{ __('Reemplazar la fotografía') }} {{ $photo['file_name'] }}"
            >
                <span wire:loading.remove wire:target="replacePhoto({{ $photo['id'] }})">{{ $versioning ? __('Revisar reemplazo') : __('Reemplazar') }}</span>
                <span wire:loading wire:target="replacePhoto({{ $photo['id'] }})">{{ __('Reemplazando…') }}</span>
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
