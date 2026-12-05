<div
    data-version-collections
    class="grid min-w-0 gap-6"
    x-data="{ draftJson(value) { return JSON.stringify(value, (key, item) => key === 'uid' ? undefined : item) } }"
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
        <form wire:submit="requestCollectionVersion('parameters')" data-version-section="parameters" novalidate class="grid min-w-0 gap-5">
            <x-experience-form.version-feedback section="parameters" :experience-id="$experienceId" :equivalent="$equivalent['parameters'] ?? false" />
            <x-experience-form.parameter-rows
                model="parameters"
                :rows="$parameters"
                add="addParameter"
                remove="removeParameter"
                move="moveParameter"
                preserve-string-type
            />

            <div class="flex justify-end">
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" class="min-h-11 w-full sm:w-auto">
                    {{ __('Revisar cambios de parámetros') }}
                </flux:button>
            </div>
        </form>
    </x-experience-form.section>

    <x-experience-form.section :title="__('Configuraciones Hatch')">
        <form wire:submit="requestCollectionVersion('configurations')" data-version-section="configurations" novalidate class="grid min-w-0 gap-5">
            <x-experience-form.version-feedback section="configurations" :experience-id="$experienceId" :equivalent="$equivalent['configurations'] ?? false" />
            <x-experience-form.hatch-configurations
                :configurations="$configurations"
                :max-configurations="$this::MAX_CONFIGURATIONS"
                :max-parameters="$this::MAX_HATCH_PARAMETERS"
                reorderable
            />

            <div class="flex justify-end">
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" class="min-h-11 w-full sm:w-auto">
                    {{ __('Revisar cambios de Hatch') }}
                </flux:button>
            </div>
        </form>
    </x-experience-form.section>

    <flux:modal name="confirm-collection-version" wire:close="cancelCollectionVersion" class="w-full max-w-md">
        <div wire:key="collection-version-review-{{ $pendingCollection ?? 'none' }}" class="grid gap-4">
            <flux:heading size="lg">
                {{ $pendingCollection === 'parameters' ? __('¿Confirmar cambios de parámetros técnicos?') : __('¿Confirmar cambios de Hatch?') }}
            </flux:heading>
            <flux:text>{{ __('Un cambio efectivo creará una versión nueva sin fotografías heredadas y retirará temporalmente la publicación en la comunidad y el asistente. Podrás completar la versión y enviarla a moderación después.') }}</flux:text>
            <x-experience-form.version-confirmation-actions :operation="$pendingCollection" method="confirmCollectionVersion" />
        </div>
    </flux:modal>
</div>
