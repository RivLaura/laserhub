{{-- Máquina o tecnología láser (SCRUM-78) y software (SCRUM-83). Los wire:model apuntan al componente
     Livewire que incluye este bloque (propiedades machine_id, laser_technology_id y software_id).
     Reutilizable en SCRUM-216. Si no se pasa `software`, el selector de software no se muestra.
     Las reglas (obligatoriedad, catálogos activos, compatibilidad) las valida el backend. --}}
@props([
    'machines',
    'laserTechnologies',
    'machineId' => null,
    'software' => null,
    'historicalOptions' => [],
])

@php
    $selectedMachine = filled($machineId)
        ? $machines->firstWhere('id', (int) $machineId)
        : null;
    $historicalMachine = $historicalOptions['machine_id'] ?? null;
@endphp

<flux:select
    wire:model.live="machine_id"
    :label="__('Máquina')"
    :description="__('Si no tenés tu máquina en la lista, dejala sin elegir e indicá la tecnología láser.')"
>
    <flux:select.option value="">{{ __('Sin máquina registrada') }}</flux:select.option>

    @isset($historicalOptions['machine_id'])
        <flux:select.option :value="$historicalOptions['machine_id']['id']" disabled>
            {{ $historicalOptions['machine_id']['name'] }} — {{ __('Valor histórico') }}
        </flux:select.option>
    @endisset

    @foreach ($machines as $machine)
        <flux:select.option value="{{ $machine->id }}">
            {{ $machine->brand ? $machine->name.' ('.$machine->brand.')' : $machine->name }}
        </flux:select.option>
    @endforeach
</flux:select>

<div aria-live="polite">
    @if ($selectedMachine || $historicalMachine)
        <div class="rounded-lg bg-[#E8F2FC] px-4 py-3 text-sm text-[#172554] dark:bg-[#3156A3]/20 dark:text-zinc-100">
            {{ __('Tecnología láser de la máquina:') }}
            <strong>{{ $historicalMachine['technology'] ?? $selectedMachine?->laserTechnology?->name }}</strong>
        </div>
        @error('laser_technology_id')
            <flux:error name="laser_technology_id" />
        @enderror
    @else
        <flux:select
            wire:model="laser_technology_id"
            :label="__('Tecnología láser')"
            :badge="__('Obligatorio')"
        >
            <flux:select.option value="">{{ __('Elegí una tecnología') }}</flux:select.option>

            @isset($historicalOptions['laser_technology_id'])
                <flux:select.option :value="$historicalOptions['laser_technology_id']['id']" disabled>
                    {{ $historicalOptions['laser_technology_id']['name'] }} — {{ __('Valor histórico') }}
                </flux:select.option>
            @endisset

            @foreach ($laserTechnologies as $technology)
                <flux:select.option value="{{ $technology->id }}">{{ $technology->name }}</flux:select.option>
            @endforeach
        </flux:select>
    @endif
</div>

@if ($software !== null)
    <flux:select
        wire:model="software_id"
        :label="__('Software')"
    >
        <flux:select.option value="">{{ __('Sin software') }}</flux:select.option>

        @isset($historicalOptions['software_id'])
            <flux:select.option :value="$historicalOptions['software_id']['id']" disabled>
                {{ $historicalOptions['software_id']['name'] }} — {{ __('Valor histórico') }}
            </flux:select.option>
        @endisset

        @foreach ($software as $program)
            <flux:select.option value="{{ $program->id }}">
                {{ filled($program->version) ? $program->name.' '.$program->version : $program->name }}
            </flux:select.option>
        @endforeach
    </flux:select>
@endif
