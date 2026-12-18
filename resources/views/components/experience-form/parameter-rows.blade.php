{{-- Lista dinámica de parámetros técnicos (SCRUM-87). Solo presentación: no consulta ni autoriza.
     Reutilizable para los parámetros de cada configuración Hatch (tercer commit de SCRUM-87).
     Props:
       - model: prefijo de wire:model y de las claves de error del backend
                ("parameters" o "configurations.0.parameters").
       - rows: filas actuales del componente Livewire. Cada una trae `uid` (clave estable para wire:key;
               la página la quita antes de enviar), name, value_type, value, unit y, si corresponde, observation.
       - withObservation: muestra la observación por parámetro (los parámetros Hatch no la admiten).
       - add / remove: métodos Livewire para agregar y quitar filas.
       - context: índice opcional que se pasa primero a add/remove (por ejemplo, la configuración Hatch).
       - addPreset: método Livewire opcional que recibe el tipo reconocido (v1.2: potencia, velocidad…)
                    y agrega una fila con nombre y unidad sugeridos. Con null no se ofrecen atajos.
       - max: tope opcional de filas (por ejemplo, 100 parámetros por configuración Hatch). Al llegar,
              "Agregar" se deshabilita. Es solo ayuda visual: el tope lo validan la página y el backend.
              Con null (por defecto) no hay tope, como en los parámetros técnicos.
     Tipos visibles: número, sí/no y texto. "string" no se ofrece (decisión del 27/11).
     La normalización de la coma y todas las reglas viven en la página y en el backend. --}}
@props([
    'model',
    'rows' => [],
    'withObservation' => true,
    'add',
    'remove',
    'context' => null,
    'itemLabel' => __('Parámetro'),
    'max' => null,
    'move' => null,
    'preserveStringType' => false,
    'addPreset' => null,
])

@php
    $prefixArgs = $context !== null ? $context.', ' : '';
    $atMax = $max !== null && count($rows) >= $max;
@endphp

<div {{ $attributes->merge(['class' => 'grid gap-4']) }}>
    @forelse ($rows as $index => $row)
        {{-- uid + índice: si la fila cambia de posición, Livewire la reemplaza en vez de moverla.
             Mover el mismo elemento y cambiarle wire:model deja activo el enlace viejo (parameters.N anterior). --}}
        <fieldset
            wire:key="{{ $model }}-{{ $row['uid'] }}-{{ $index }}"
            @if ($move) id="version-collection-row-{{ $row['uid'] }}" @endif
            class="min-w-0 rounded-lg border border-slate-200 p-4 dark:border-zinc-700"
        >
            <legend class="px-1 text-sm font-semibold text-[#172554] dark:text-zinc-100">
                {{ $itemLabel }} {{ $loop->iteration }}
            </legend>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input
                    wire:model="{{ $model }}.{{ $index }}.name"
                    :label="__('Nombre')"
                    autocomplete="off"
                />

                <flux:select
                    wire:model.live="{{ $model }}.{{ $index }}.value_type"
                    :label="__('Tipo de valor')"
                >
                    <flux:select.option value="number">{{ __('Número') }}</flux:select.option>
                    <flux:select.option value="boolean">{{ __('Sí/No') }}</flux:select.option>
                    <flux:select.option value="text">{{ __('Texto') }}</flux:select.option>
                    @if ($preserveStringType)
                        <flux:select.option value="string">{{ __('Cadena de texto') }}</flux:select.option>
                    @endif
                </flux:select>

                @if (($row['value_type'] ?? 'number') === 'boolean')
                    <flux:select
                        wire:model="{{ $model }}.{{ $index }}.value"
                        :label="__('Valor')"
                    >
                        <flux:select.option value="">{{ __('Elegí una opción') }}</flux:select.option>
                        <flux:select.option value="1">{{ __('Sí') }}</flux:select.option>
                        <flux:select.option value="0">{{ __('No') }}</flux:select.option>
                    </flux:select>
                @elseif (($row['value_type'] ?? 'number') === 'number')
                    <flux:input
                        wire:model="{{ $model }}.{{ $index }}.value"
                        :label="__('Valor')"
                        inputmode="decimal"
                        autocomplete="off"
                    />
                @else
                    <flux:input
                        wire:model="{{ $model }}.{{ $index }}.value"
                        :label="__('Valor')"
                        autocomplete="off"
                    />
                @endif

                <flux:input
                    wire:model="{{ $model }}.{{ $index }}.unit"
                    :label="__('Unidad')"
                    autocomplete="off"
                />

                @if ($withObservation)
                    {{-- Flux pone `class` en el contenedor interno del input, no en el hijo de la grilla:
                         el ancho completo se logra con este envoltorio (verificado con un render). --}}
                    <div class="sm:col-span-2">
                        <flux:input
                            wire:model="{{ $model }}.{{ $index }}.observation"
                            :label="__('Observación')"
                            autocomplete="off"
                        />
                    </div>
                @endif
            </div>

            {{-- v1.2: indica si la plataforma reconoce el parámetro para filtrar y comparar. --}}
            @php
                $recognized = \App\Support\LaserParameters\ParameterClassifier::classify(
                    $row['name'] ?? null,
                    str_replace(',', '.', (string) ($row['value'] ?? '')),
                    $row['unit'] ?? null,
                    $row['value_type'] ?? null,
                );
                $guessedKind = $recognized === null && filled($row['value'] ?? '')
                    ? \App\Support\LaserParameters\ParameterClassifier::kindFromName((string) ($row['name'] ?? ''))
                    : null;
            @endphp
            @if ($recognized)
                <p class="mt-2 flex items-center gap-1.5 text-xs text-[#166534] dark:text-green-300">
                    <flux:icon.check-circle class="size-4 shrink-0" aria-hidden="true" />
                    Se reconoce como {{ mb_strtolower($recognized->kind->label()) }}: {{ $recognized->formatted() }}. Se usa en los filtros y en la comparación.
                </p>
            @elseif ($guessedKind)
                <p class="mt-2 text-xs text-[#92400e] dark:text-amber-300">
                    Parece {{ mb_strtolower($guessedKind->label()) }}, pero no se reconoce el valor o la unidad. {{ $guessedKind->hint() }} Se guarda igual, como texto.
                </p>
            @endif

            <div class="mt-3 flex flex-wrap justify-end gap-2">
                @if ($move)
                    <x-experience-form.collection-order-buttons
                        :up="$move.'('.$prefixArgs.$index.', -1)'"
                        :down="$move.'('.$prefixArgs.$index.', 1)'"
                        :first="$loop->first"
                        :last="$loop->last"
                        :label="$itemLabel.' '.$loop->iteration"
                    />
                @endif
                <flux:button
                    type="button"
                    variant="ghost"
                    icon="trash"
                    wire:click="{{ $remove }}({{ $prefixArgs }}{{ $index }})"
                    aria-label="{{ __('Quitar') }} {{ mb_strtolower($itemLabel) }} {{ $loop->iteration }}"
                    class="min-h-11"
                >
                    {{ __('Quitar') }}
                </flux:button>
            </div>
        </fieldset>
    @empty
        <p class="text-sm text-[#64748b] dark:text-zinc-400">
            {{ __('Todavía no agregaste parámetros.') }}
        </p>
    @endforelse

    <div>
        <flux:button
            type="button"
            variant="outline"
            icon="plus"
            wire:click="{{ $add }}({{ $context ?? '' }})"
            :disabled="$atMax"
            class="min-h-11"
        >
            {{ __('Agregar') }} {{ mb_strtolower($itemLabel) }}
        </flux:button>
    </div>

    @if ($addPreset)
        <div class="space-y-2">
            <p class="text-sm text-[#475569] dark:text-zinc-300">Atajos para los parámetros que se pueden filtrar y comparar:</p>
            <div class="flex flex-wrap gap-2">
                @foreach (\App\Support\LaserParameters\ParameterKind::cases() as $kind)
                    <flux:button
                        type="button"
                        size="sm"
                        variant="ghost"
                        icon="plus"
                        wire:click="{{ $addPreset }}('{{ $kind->value }}')"
                        :disabled="$atMax"
                        class="min-h-9"
                    >
                        {{ $kind->label() }}
                    </flux:button>
                @endforeach
            </div>
        </div>
    @endif
</div>
