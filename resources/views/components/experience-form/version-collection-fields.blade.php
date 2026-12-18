<div
    data-version-collections
    data-version-focus-scope
    class="grid min-w-0 gap-6"
    x-data="{ ...versionConfirmationFocus(), draftJson(value) { return JSON.stringify(value, (key, item) => key === 'uid' ? undefined : item) } }"
    x-on:submit.capture="rememberVersionTrigger($event)"
    x-on:version-confirming="forgetVersionTrigger()"
    x-effect="$dispatch('experience-version-drafts', { group: 'collections', entries: {
        parameters: draftJson($wire.parameters) !== draftJson($wire.initialDrafts.parameters),
        configurations: draftJson($wire.configurations) !== draftJson($wire.initialDrafts.configurations),
    } })"
    x-on:collection-row-moved="$nextTick(() => {
        const row = document.getElementById('version-collection-row-' + $event.detail.uid);
        const direction = $event.detail.direction;
        (row?.querySelector('[data-collection-direction=&quot;' + direction + '&quot;]:not(:disabled)') ??
            row?.querySelector('[data-collection-direction]:not(:disabled)'))?.focus();
    })"
    x-on:collection-version-invalid="$nextTick(() => $el.querySelector('[data-version-section=' + $event.detail.collection + '] [data-version-alert]')?.focus())"
>
    <x-experience-form.section :title="__('Parámetros técnicos')">
        <form wire:submit="requestCollectionVersion('parameters')" data-version-section="parameters" novalidate class="grid min-w-0 grid-cols-1 gap-5">
            <x-experience-form.version-feedback
                section="parameters"
                :experience-id="$experienceId"
                :equivalent="isset($equivalent['parameters'])"
                x-show="draftJson($wire.parameters) === draftJson($wire.equivalent.parameters)"
            />
            <x-experience-form.parameter-rows
                model="parameters"
                :rows="$parameters"
                add="addParameter"
                add-preset="addPresetParameter"
                remove="removeParameter"
                move="moveParameter"
                preserve-string-type
            />

            <div class="flex justify-end">
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="requestCollectionVersion, confirmCollectionVersion" data-version-trigger="parameters" class="h-auto! min-h-11 w-full min-w-0 max-w-full py-2 whitespace-normal! sm:w-auto">
                    {{ __('Revisar cambios de parámetros') }}
                </flux:button>
            </div>
        </form>
    </x-experience-form.section>

    <x-experience-form.section :title="__('Configuraciones Hatch')">
        <form wire:submit="requestCollectionVersion('configurations')" data-version-section="configurations" novalidate class="grid min-w-0 gap-5">
            <x-experience-form.version-feedback
                section="configurations"
                :experience-id="$experienceId"
                :equivalent="isset($equivalent['configurations'])"
                x-show="draftJson($wire.configurations) === draftJson($wire.equivalent.configurations)"
            />
            <x-experience-form.hatch-configurations
                :configurations="$configurations"
                :max-configurations="$this::MAX_CONFIGURATIONS"
                :max-parameters="$this::MAX_HATCH_PARAMETERS"
                reorderable
            />

            <div class="flex justify-end">
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="requestCollectionVersion, confirmCollectionVersion" data-version-trigger="configurations" class="min-h-11 w-full sm:w-auto">
                    {{ __('Revisar cambios de Hatch') }}
                </flux:button>
            </div>
        </form>
    </x-experience-form.section>

    <flux:modal name="confirm-collection-version" wire:close="cancelCollectionVersion" x-on:close="restoreVersionTrigger($event)" class="w-full max-w-md">
        <div wire:key="collection-version-review-{{ $pendingCollection ?? 'none' }}" class="grid gap-4">
            <flux:heading size="lg">
                {{ $pendingCollection === 'parameters' ? __('¿Confirmar cambios de parámetros técnicos?') : __('¿Confirmar cambios de Hatch?') }}
            </flux:heading>
            <flux:text>{{ __('Un cambio efectivo creará una versión nueva sin fotografías heredadas y retirará temporalmente la publicación en la comunidad y el asistente. Podrás completar la versión y enviarla a moderación después.') }}</flux:text>
            <x-experience-form.version-confirmation-actions :operation="$pendingCollection" method="confirmCollectionVersion" />
        </div>
    </flux:modal>
</div>
