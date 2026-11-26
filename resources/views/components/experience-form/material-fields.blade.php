{{-- Características del material (SCRUM-83). Los wire:model apuntan al componente Livewire que incluye
     este bloque (propiedades material_color, material_variant, material_thickness y material_thickness_unit,
     con los mismos nombres que las claves del backend). Reutilizable en la edición de SCRUM-216.
     Las reglas (formato, rangos, unidad obligatoria con espesor) las valida el backend. --}}
<div class="grid gap-5 sm:grid-cols-2">
    <flux:input
        wire:model="material_color"
        :label="__('Color')"
        autocomplete="off"
    />

    <flux:input
        wire:model="material_variant"
        :label="__('Variante')"
        autocomplete="off"
    />
</div>

<div class="grid gap-5 sm:grid-cols-2">
    <flux:input
        wire:model="material_thickness"
        :label="__('Espesor')"
        inputmode="decimal"
        autocomplete="off"
    />

    <flux:input
        wire:model="material_thickness_unit"
        :label="__('Unidad del espesor')"
        placeholder="mm"
        autocomplete="off"
    />
</div>
