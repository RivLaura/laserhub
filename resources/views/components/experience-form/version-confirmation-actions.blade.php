@props(['operation', 'method', 'label' => __('Confirmar cambios')])

<p
    data-version-draft-warning
    x-show="$data.hasOtherVersionDrafts?.(@js($operation))"
    style="display: none"
    role="status"
    class="break-words rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-700/60 dark:bg-amber-950/40 dark:text-amber-100"
>
    {{ __('Hay cambios preparados en otras secciones u operaciones. Si se crea la versión, esos cambios se descartarán. Podés volver a editar para conservarlos.') }}
</p>

<div class="flex flex-col gap-2 sm:flex-row sm:justify-end">
    <flux:modal.close>
        <flux:button type="button" variant="ghost" data-version-cancel class="min-h-11 w-full sm:w-auto">
            {{ __('Volver a editar') }}
        </flux:button>
    </flux:modal.close>

    <flux:button
        type="button"
        variant="primary"
        wire:click="{{ $method }}"
        wire:loading.attr="disabled"
        wire:target="{{ $method }}"
        x-bind:disabled="$data.versionUploadsRunning?.() ?? false"
        data-version-confirm
        class="min-h-11 w-full whitespace-normal sm:w-auto"
    >
        <span wire:loading.remove wire:target="{{ $method }}">
            <span x-show="!$data.hasOtherVersionDrafts?.(@js($operation))">{{ $label }}</span>
            <span x-show="$data.hasOtherVersionDrafts?.(@js($operation))" style="display: none">
                {{ __('Confirmar y descartar otros cambios si se crea la versión') }}
            </span>
        </span>
        <span wire:loading wire:target="{{ $method }}">{{ __('Guardando cambios…') }}</span>
    </flux:button>
</div>
