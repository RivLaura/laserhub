{{--
    SCRUM-216 — Parámetros técnicos y configuraciones Hatch de una revisión propia, de solo lectura (solo presentación,
    sin consultas ni autorización). Recibe las claves technical_parameters y hatch_configurations del arreglo
    `revision` de GetOwnExperienceDetail, ya ordenadas por el backend (display_order, id).
    Copia los bloques <details> del detalle comunitario (pages/experiences/⚡show, de Laura) sin modificar ese archivo.
--}}
@props([
    'technicalParameters' => [],
    'hatchConfigurations' => [],
])

@php
    $formatParameter = static function (array $parameter): string {
        $value = match (true) {
            $parameter['value_type'] === 'boolean' && (string) $parameter['value'] === '1' => __('Sí'),
            $parameter['value_type'] === 'boolean' && (string) $parameter['value'] === '0' => __('No'),
            default => (string) $parameter['value'],
        };

        return filled($parameter['unit'] ?? null) ? $value.' '.$parameter['unit'] : $value;
    };
@endphp

<div {{ $attributes->class('space-y-4 [overflow-wrap:anywhere]') }} data-revision-parameters>
    <details class="rounded-xl border border-slate-200 p-4 dark:border-zinc-700" data-section="technical-parameters">
        <summary class="flex min-h-11 cursor-pointer items-center rounded-sm font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]">
            <h2 class="inline text-xl text-[#172554] dark:text-zinc-100">{{ __('Parámetros técnicos') }}</h2>
        </summary>

        @if (count($technicalParameters) === 0)
            <p data-parameters-empty class="mt-4 text-[#334155] dark:text-zinc-300">{{ __('No se registraron parámetros técnicos.') }}</p>
        @else
            <dl class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($technicalParameters as $parameter)
                    <div wire:key="my-technical-parameter-{{ $parameter['id'] }}" data-technical-parameter-id="{{ $parameter['id'] }}" class="min-w-0 rounded-lg bg-slate-50 p-3 dark:bg-zinc-900">
                        <dt class="font-semibold">{{ $parameter['name'] }}</dt>
                        <dd data-value>{{ $formatParameter($parameter) }}</dd>
                        @if (filled($parameter['observation'] ?? null))
                            <dd class="whitespace-pre-wrap text-sm text-slate-600 dark:text-zinc-300">{{ $parameter['observation'] }}</dd>
                        @endif
                    </div>
                @endforeach
            </dl>
        @endif
    </details>

    <details class="rounded-xl border border-slate-200 p-4 dark:border-zinc-700" data-section="hatch-configurations">
        <summary class="flex min-h-11 cursor-pointer items-center rounded-sm font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]">
            <h2 class="inline text-xl text-[#172554] dark:text-zinc-100">{{ __('Configuraciones Hatch') }}</h2>
        </summary>

        @if (count($hatchConfigurations) === 0)
            <p data-hatch-empty class="mt-4 text-[#334155] dark:text-zinc-300">{{ __('No se registraron configuraciones Hatch.') }}</p>
        @else
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                @foreach ($hatchConfigurations as $configuration)
                    <section wire:key="my-hatch-configuration-{{ $configuration['id'] }}" data-hatch-configuration-id="{{ $configuration['id'] }}" class="min-w-0 space-y-2 rounded-lg bg-slate-50 p-3 dark:bg-zinc-900">
                        <h3 class="font-semibold">{{ $configuration['name'] }}</h3>

                        @if (filled($configuration['observation'] ?? null))
                            <p class="whitespace-pre-wrap text-sm text-slate-600 dark:text-zinc-300">{{ $configuration['observation'] }}</p>
                        @endif

                        @if (count($configuration['parameters'] ?? []) === 0)
                            <p data-hatch-parameters-empty class="text-sm text-[#334155] dark:text-zinc-300">{{ __('No se registraron parámetros para esta configuración.') }}</p>
                        @else
                            <dl class="space-y-2">
                                @foreach ($configuration['parameters'] as $parameter)
                                    <div wire:key="my-hatch-parameter-{{ $parameter['id'] }}" data-hatch-parameter-id="{{ $parameter['id'] }}">
                                        <dt class="text-sm text-slate-600 dark:text-zinc-300">{{ $parameter['name'] }}</dt>
                                        <dd data-value>{{ $formatParameter($parameter) }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        @endif
                    </section>
                @endforeach
            </div>
        @endif
    </details>
</div>
