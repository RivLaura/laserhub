{{-- Lista dinámica de configuraciones Hatch (SCRUM-87, tercer commit). Solo presentación: no consulta ni autoriza.
     Cada configuración tiene nombre y observación opcionales y sus propios parámetros, que se muestran con
     <x-experience-form.parameter-rows> (sin observación por parámetro: el backend no la admite en Hatch).
     Props:
       - configurations: configuraciones actuales del componente Livewire. Cada una trae `uid` (clave estable
                         para wire:key; la página la quita antes de enviar), name, observation y parameters
                         (filas con su propio `uid`).
       - maxConfigurations / maxParameters: topes del backend (50 configuraciones, 100 parámetros por
                         configuración). Solo deshabilitan "Agregar": el tope lo validan la página y el backend.
     Métodos Livewire que espera la página: addConfiguration(), removeConfiguration(ci),
     addHatchParameter(ci) y removeHatchParameter(ci, pi). --}}
@props([
    'configurations' => [],
    'maxConfigurations' => 50,
    'maxParameters' => 100,
    'reorderable' => false,
])

<div {{ $attributes->merge(['class' => 'grid gap-6']) }}>
    {{-- Error general de la lista (por ejemplo, más de 50 configuraciones). Sin "deep": los errores de cada
         campo ya se muestran bajo su campo y no se repiten acá. --}}
    <flux:error name="configurations" :deep="false" />

    @forelse ($configurations as $ci => $configuration)
        {{-- uid + índice: si la configuración cambia de posición, Livewire la reemplaza en vez de moverla.
             Además, el `model` de sus parámetros incluye el índice (configurations.N.parameters), así que sus
             filas también cambian de clave y no queda ningún wire:model apuntando a la posición anterior. --}}
        <fieldset
            wire:key="configuration-{{ $configuration['uid'] }}-{{ $ci }}"
            @if ($reorderable) id="version-collection-row-{{ $configuration['uid'] }}" @endif
            class="min-w-0 rounded-xl border border-slate-300 p-4 sm:p-5 dark:border-zinc-600"
        >
            <legend class="px-1 text-base font-semibold text-[#172554] dark:text-zinc-100">
                {{ __('Configuración') }} {{ $loop->iteration }}
            </legend>

            <div class="grid gap-4">
                <flux:input
                    wire:model="configurations.{{ $ci }}.name"
                    :label="__('Nombre de la configuración')"
                    :description="__('Opcional. Por ejemplo: «Relleno interior».')"
                    autocomplete="off"
                />

                <flux:textarea
                    wire:model="configurations.{{ $ci }}.observation"
                    :label="__('Observación')"
                    rows="2"
                />

                <div class="grid gap-2">
                    <p class="text-sm font-semibold text-[#334155] dark:text-zinc-200">
                        {{ __('Parámetros de esta configuración') }}
                    </p>

                    {{-- Error general de los parámetros de esta configuración (por ejemplo, más de 100). --}}
                    <flux:error name="configurations.{{ $ci }}.parameters" :deep="false" />

                    <x-experience-form.parameter-rows
                        model="configurations.{{ $ci }}.parameters"
                        :rows="$configuration['parameters'] ?? []"
                        :with-observation="false"
                        add="addHatchParameter"
                        remove="removeHatchParameter"
                        :context="$ci"
                        :max="$maxParameters"
                        :move="$reorderable ? 'moveHatchParameter' : null"
                        :preserve-string-type="$reorderable"
                    />
                </div>
            </div>

            <div class="mt-4 flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-3 dark:border-zinc-700">
                @if ($reorderable)
                    <x-experience-form.collection-order-buttons
                        :up="'moveConfiguration('.$ci.', -1)'"
                        :down="'moveConfiguration('.$ci.', 1)'"
                        :first="$loop->first"
                        :last="$loop->last"
                        :label="__('Configuración').' '.$loop->iteration"
                    />
                @endif
                <flux:button
                    type="button"
                    variant="ghost"
                    icon="trash"
                    wire:click="removeConfiguration({{ $ci }})"
                    aria-label="{{ __('Quitar configuración') }} {{ $loop->iteration }}"
                    class="min-h-11"
                >
                    {{ __('Quitar configuración') }}
                </flux:button>
            </div>
        </fieldset>
    @empty
        <p class="text-sm text-[#64748b] dark:text-zinc-400">
            {{ __('Todavía no agregaste configuraciones Hatch.') }}
        </p>
    @endforelse

    <div>
        <flux:button
            type="button"
            variant="outline"
            icon="plus"
            wire:click="addConfiguration"
            :disabled="count($configurations) >= $maxConfigurations"
            class="min-h-11"
        >
            {{ __('Agregar configuración') }}
        </flux:button>
    </div>
</div>
