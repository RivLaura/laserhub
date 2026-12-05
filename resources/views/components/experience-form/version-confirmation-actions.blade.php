@props(['operation', 'method', 'label' => __('Confirmar cambios')])

<p
    data-version-draft-warning
    x-show="$data.hasOtherVersionDrafts?.(@js($operation))"
    style="display: none"
    role="status"
    class="min-w-0 wrap-anywhere rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-700/60 dark:bg-amber-950/40 dark:text-amber-100"
>
    {{ __('Hay cambios preparados en otras secciones u operaciones. Si se crea la versión, esos cambios se descartarán. Podés volver a editar para conservarlos.') }}
</p>

<div class="flex min-w-0 flex-wrap justify-end gap-2">
    <flux:modal.close class="w-full max-w-full sm:w-auto">
        <flux:button type="button" variant="ghost" data-version-cancel class="min-h-11 w-full">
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
        x-on:click.capture="$dispatch('version-confirming')"
        data-version-confirm
        class="h-auto! min-h-11 w-full min-w-0 max-w-full py-2 text-center whitespace-normal! sm:w-auto"
    >
        <span class="min-w-0 wrap-anywhere" wire:loading.remove wire:target="{{ $method }}">
            <span x-show="!$data.hasOtherVersionDrafts?.(@js($operation))">{{ $label }}</span>
            <span x-show="$data.hasOtherVersionDrafts?.(@js($operation))" style="display: none">
                {{ __('Confirmar y descartar otros cambios si se crea la versión') }}
            </span>
        </span>
        <span wire:loading wire:target="{{ $method }}">{{ __('Guardando cambios…') }}</span>
    </flux:button>
</div>
