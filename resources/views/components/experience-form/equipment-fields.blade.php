{{-- Máquina o tecnología láser (SCRUM-78) y software (SCRUM-83). Los wire:model apuntan al componente
     Livewire que incluye este bloque (propiedades machine_id, laser_technology_id y software_id).
     Reutilizable en SCRUM-216. Si no se pasa `software`, el selector de software no se muestra.
     Las reglas (obligatoriedad, catálogos activos, compatibilidad) las valida el backend. --}}
@props([
    'machines',
    'laserTechnologies',
    'machineId' => null,
    'software' => null,
])

@php
    $selectedMachine = filled($machineId)
        ? $machines->firstWhere('id', (int) $machineId)
        : null;
@endphp

<flux:select
    wire:model.live="machine_id"
    :label="__('Máquina')"
    :description="__('Si no tenés tu máquina en la lista, dejala sin elegir e indicá la tecnología láser.')"
>
    <flux:select.option value="">{{ __('Sin máquina registrada') }}</flux:select.option>

    @foreach ($machines as $machine)
        <flux:select.option value="{{ $machine->id }}">
            {{ $machine->brand ? $machine->name.' ('.$machine->brand.')' : $machine->name }}
        </flux:select.option>
    @endforeach
</flux:select>

<div aria-live="polite">
    @if ($selectedMachine)
        <div class="rounded-lg bg-[#E8F2FC] px-4 py-3 text-sm text-[#172554] dark:bg-[#3156A3]/20 dark:text-zinc-100">
            {{ __('Tecnología láser de la máquina:') }}
            <strong>{{ $selectedMachine->laserTechnology?->name }}</strong>
        </div>
    @else
        <flux:select
            wire:model="laser_technology_id"
            :label="__('Tecnología láser')"
            :badge="__('Obligatorio')"
        >
            <flux:select.option value="">{{ __('Elegí una tecnología') }}</flux:select.option>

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

        @foreach ($software as $program)
            <flux:select.option value="{{ $program->id }}">
                {{ filled($program->version) ? $program->name.' '.$program->version : $program->name }}
            </flux:select.option>
        @endforeach
    </flux:select>
@endif
