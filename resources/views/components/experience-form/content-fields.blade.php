{{-- Los wire:model se vinculan al formulario Livewire que incluye estos campos. --}}
@props([
    'catalogs',
    'machineId' => null,
    'historicalOptions' => [],
    'retainHistoricalRequired' => false,
    'thicknessUnitOptionsId' => 'experience-thickness-unit-options',
])

<x-experience-form.section :title="__('Información general')">
    <flux:input
        wire:model="title"
        :label="__('Título')"
        :badge="__('Obligatorio')"
    />

    <flux:textarea
        wire:model="description"
        :label="__('Descripción')"
        :description="__('Contá cómo preparaste el diseño y el procedimiento que seguiste.')"
        :badge="__('Obligatorio')"
        rows="5"
    />
</x-experience-form.section>

<x-experience-form.section :title="__('Material')">
    <flux:select
        wire:model="material_id"
        :label="__('Material base')"
        :badge="__('Obligatorio')"
    >
        <flux:select.option value="">{{ __('Elegí un material') }}</flux:select.option>

        @isset($historicalOptions['material_id'])
            <flux:select.option :value="$historicalOptions['material_id']['id']" disabled>
                {{ $historicalOptions['material_id']['name'] }} — {{ $retainHistoricalRequired ? __('Valor histórico que podés conservar') : __('Elegí una opción activa para guardar') }}
            </flux:select.option>
        @endisset

        @foreach ($catalogs['materials'] as $material)
            <flux:select.option value="{{ $material->id }}">{{ $material->name }}</flux:select.option>
        @endforeach
    </flux:select>

    <x-experience-form.material-fields :thickness-unit-options-id="$thicknessUnitOptionsId" />
</x-experience-form.section>

<x-experience-form.section :title="__('Trabajo y equipo')">
    <flux:select
        wire:model="work_type_id"
        :label="__('Tipo de trabajo')"
        :badge="__('Obligatorio')"
    >
        <flux:select.option value="">{{ __('Elegí un tipo de trabajo') }}</flux:select.option>

        @isset($historicalOptions['work_type_id'])
            <flux:select.option :value="$historicalOptions['work_type_id']['id']" disabled>
                {{ $historicalOptions['work_type_id']['name'] }} — {{ $retainHistoricalRequired ? __('Valor histórico que podés conservar') : __('Elegí una opción activa para guardar') }}
            </flux:select.option>
        @endisset

        @foreach ($catalogs['work_types'] as $workType)
            <flux:select.option value="{{ $workType->id }}">{{ $workType->name }}</flux:select.option>
        @endforeach
    </flux:select>

    <x-experience-form.equipment-fields
        :machines="$catalogs['machines']"
        :laser-technologies="$catalogs['laser_technologies']"
        :machine-id="$machineId"
        :historical-options="$historicalOptions"
        :software="$catalogs['software']"
    />
</x-experience-form.section>

{{ $afterEquipment ?? '' }}

<x-experience-form.section :title="__('Resultado y observaciones')">
    <flux:textarea
        wire:model="result"
        :label="__('Resultado')"
        :description="__('Describí el resultado final obtenido.')"
        :badge="__('Obligatorio')"
        rows="4"
    />

    <flux:textarea
        wire:model="observations"
        :label="__('Observaciones')"
        rows="4"
    />

    <flux:textarea
        wire:model="design_characteristics"
        :label="__('Características del diseño')"
        rows="4"
    />
</x-experience-form.section>
