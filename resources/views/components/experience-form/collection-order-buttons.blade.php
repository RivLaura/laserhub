@props(['up', 'down', 'first', 'last', 'label'])

<flux:button
    type="button" variant="ghost" icon="arrow-up" class="min-h-11"
    data-collection-direction="-1"
    wire:click="{{ $up }}" wire:loading.attr="disabled" :disabled="$first"
    :aria-label="__('Subir :item', ['item' => $label])"
/>
<flux:button
    type="button" variant="ghost" icon="arrow-down" class="min-h-11"
    data-collection-direction="1"
    wire:click="{{ $down }}" wire:loading.attr="disabled" :disabled="$last"
    :aria-label="__('Bajar :item', ['item' => $label])"
/>
