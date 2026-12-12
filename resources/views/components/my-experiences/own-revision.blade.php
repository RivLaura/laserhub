{{--
    Detalle de solo lectura de una revisión propia con el mismo orden que el detalle comunitario
    (pages/experiences/⚡show): foto con flechas y "Ver completa" junto a la ficha técnica compacta,
    parámetros y Hatch a la mitad, y Descripción, Resultado y Observaciones en tarjetas.
    `revision` es el arreglo `revision` de GetOwnExperienceDetail (solo presentación, sin consultas ni autorización).
    El slot `gallery` reemplaza la foto (lo usa el versionado de una experiencia aprobada) y `showParameters`
    oculta parámetros y Hatch cuando la página los muestra como formulario.
--}}
@props([
    'revision',
    'showParameters' => true,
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

    $thickness = $revision['material_thickness'] ?? null;
    if (is_string($thickness) && str_contains($thickness, '.')) {
        // 3.000 → 3: el espesor se muestra sin ceros de relleno y con su unidad.
        $thickness = rtrim(rtrim($thickness, '0'), '.');
        $thickness = $thickness === '' ? '0' : $thickness;
    }
    $thicknessLabel = filled($thickness) ? trim($thickness.' '.($revision['material_thickness_unit'] ?? '')) : null;
    $machineLabel = trim(($revision['machine']['brand'] ?? '').' '.($revision['machine']['name'] ?? ''));
    $softwareLabel = trim(($revision['software']['name'] ?? '').' '.($revision['software']['version'] ?? ''));

    $technicalAll = [
        __('Material base') => $revision['material']['name'] ?? null,
        __('Variante') => $revision['material_variant'] ?? null,
        __('Color') => $revision['material_color'] ?? null,
        __('Espesor') => $thicknessLabel,
        __('Tipo de trabajo') => $revision['work_type']['name'] ?? null,
        __('Tecnología láser') => $revision['laser_technology']['name'] ?? null,
        __('Máquina') => $machineLabel !== '' ? $machineLabel : null,
        __('Potencia nominal') => $revision['machine']['nominal_power'] ?? null,
        __('Software') => $softwareLabel !== '' ? $softwareLabel : null,
    ];
    $technicalFields = array_filter($technicalAll, static fn (mixed $value): bool => filled($value));
    // A quien publicó le sirve saber qué datos faltan completar.
    $missing = array_map('mb_strtolower', array_keys(array_diff_key($technicalAll, $technicalFields)));

    $photos = $revision['photos'] ?? [];
    $photoCount = count($photos);
    $card = 'min-w-0 rounded-xl border border-slate-200 bg-white p-5 shadow-sm [overflow-wrap:anywhere] dark:border-zinc-700 dark:bg-zinc-800';
@endphp

<div {{ $attributes->class('space-y-4') }} data-revision-detail="{{ $revision['id'] }}">
    <div class="grid gap-4 lg:grid-cols-2">
        @isset($gallery)
            <div class="min-w-0">{{ $gallery }}</div>
        @else
            <section
                class="flex min-w-0 flex-col"
                aria-labelledby="my-experience-photos"
                x-data="{ current: 0, open: false, total: {{ max($photoCount, 1) }}, prev() { this.current = (this.current - 1 + this.total) % this.total }, next() { this.current = (this.current + 1) % this.total } }"
                @if ($photoCount > 1)
                    tabindex="0"
                    x-on:keydown.left.prevent="prev()"
                    x-on:keydown.right.prevent="next()"
                    aria-roledescription="carrusel"
                @endif
            >
                <h2 id="my-experience-photos" class="sr-only">{{ __('Fotografías') }}</h2>

                @if ($photoCount === 0)
                    <div class="grid aspect-[4/3] flex-1 place-items-center rounded-xl border border-dashed border-slate-300 bg-slate-50 dark:border-zinc-600 dark:bg-zinc-900">
                        <p data-photos-empty class="px-4 text-center text-slate-600 dark:text-zinc-300">{{ __('Esta versión no tiene fotografías.') }}</p>
                    </div>
                @else
                    <div class="relative flex-1 overflow-hidden rounded-xl border border-slate-200 bg-slate-50 lg:min-h-64 dark:border-zinc-700 dark:bg-zinc-900">
                        @foreach ($photos as $photo)
                            <figure
                                wire:key="my-experience-photo-{{ $photo['id'] }}"
                                data-photo-id="{{ $photo['id'] }}"
                                x-data="{ unavailable: false }"
                                @if (! $loop->first) x-cloak @endif
                                x-show="current === {{ $loop->index }}"
                                class="grid aspect-[4/3] place-items-center lg:absolute lg:inset-0 lg:aspect-auto"
                            >
                                <img
                                    src="{{ $photo['url'] }}"
                                    alt="{{ filled($photo['alt_text'] ?? null) ? $photo['alt_text'] : __('Fotografía de').' '.$revision['title'] }}"
                                    loading="{{ $loop->first ? 'eager' : 'lazy' }}"
                                    decoding="async"
                                    x-show="! unavailable"
                                    x-on:error="unavailable = true"
                                    x-init="$nextTick(() => { if ($el.complete && ! $el.naturalWidth) unavailable = true })"
                                    class="h-full w-full object-contain"
                                />
                                <span x-cloak x-show="unavailable" class="px-3 text-center text-sm text-slate-600 dark:text-zinc-300">{{ __('Fotografía no disponible') }}</span>
                            </figure>
                        @endforeach

                        <button
                            type="button"
                            x-on:click="open = true"
                            aria-haspopup="dialog"
                            class="absolute bottom-3 left-3 inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white/90 px-2.5 py-1 text-xs font-semibold text-[#172554] shadow-sm transition hover:bg-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:border-zinc-600 dark:bg-zinc-800/90 dark:text-zinc-100 dark:hover:bg-zinc-800 dark:focus-visible:outline-[#C4B5FD]"
                        >
                            <flux:icon.arrows-pointing-out class="size-3.5" aria-hidden="true" />
                            {{ __('Ver completa') }}
                        </button>

                        @if ($photoCount > 1)
                            <button type="button" x-on:click="prev()" aria-label="{{ __('Fotografía anterior') }}" class="absolute top-1/2 left-3 grid size-8 -translate-y-1/2 place-items-center rounded-full border border-slate-200 bg-white/90 text-[#172554] shadow-sm transition hover:bg-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:border-zinc-600 dark:bg-zinc-800/90 dark:text-zinc-100 dark:hover:bg-zinc-800 dark:focus-visible:outline-[#C4B5FD]">
                                <flux:icon.chevron-left class="size-4" aria-hidden="true" />
                            </button>
                            <button type="button" x-on:click="next()" aria-label="{{ __('Fotografía siguiente') }}" class="absolute top-1/2 right-3 grid size-8 -translate-y-1/2 place-items-center rounded-full border border-slate-200 bg-white/90 text-[#172554] shadow-sm transition hover:bg-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:border-zinc-600 dark:bg-zinc-800/90 dark:text-zinc-100 dark:hover:bg-zinc-800 dark:focus-visible:outline-[#C4B5FD]">
                                <flux:icon.chevron-right class="size-4" aria-hidden="true" />
                            </button>
                            <p aria-live="polite" class="absolute right-3 bottom-3 rounded-full border border-slate-200 bg-white/90 px-2.5 py-0.5 text-xs font-semibold text-[#172554] dark:border-zinc-600 dark:bg-zinc-800/90 dark:text-zinc-100">
                                <span class="sr-only">{{ __('Fotografía') }} </span><span x-text="current + 1">1</span> / {{ $photoCount }}
                            </p>
                        @endif
                    </div>

                    <template x-teleport="body">
                        <div
                            x-cloak
                            x-show="open"
                            x-transition.opacity
                            x-trap.noscroll="open"
                            x-on:keydown.escape.prevent="open = false"
                            @if ($photoCount > 1)
                                x-on:keydown.left.prevent="prev()"
                                x-on:keydown.right.prevent="next()"
                            @endif
                            x-on:click.self="open = false"
                            role="dialog"
                            aria-modal="true"
                            aria-label="{{ __('Fotografía completa de') }} {{ $revision['title'] }}"
                            class="fixed inset-0 z-50 flex items-center justify-center bg-black/85 p-4 sm:p-10"
                        >
                            <button type="button" x-on:click="open = false" aria-label="{{ __('Cerrar') }}" class="absolute top-4 right-4 grid size-10 place-items-center rounded-full bg-white/15 text-white transition hover:bg-white/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                                <flux:icon.x-mark class="size-5" aria-hidden="true" />
                            </button>

                            @foreach ($photos as $photo)
                                <img
                                    wire:key="my-experience-photo-full-{{ $photo['id'] }}"
                                    x-show="current === {{ $loop->index }}"
                                    src="{{ $photo['url'] }}"
                                    alt="{{ filled($photo['alt_text'] ?? null) ? $photo['alt_text'] : __('Fotografía de').' '.$revision['title'] }}"
                                    loading="lazy"
                                    class="max-h-full max-w-full rounded-lg object-contain"
                                >
                            @endforeach

                            @if ($photoCount > 1)
                                <button type="button" x-on:click="prev()" aria-label="{{ __('Fotografía anterior') }}" class="absolute top-1/2 left-3 grid size-11 -translate-y-1/2 place-items-center rounded-full bg-white/15 text-white transition hover:bg-white/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white sm:left-6">
                                    <flux:icon.chevron-left class="size-6" aria-hidden="true" />
                                </button>
                                <button type="button" x-on:click="next()" aria-label="{{ __('Fotografía siguiente') }}" class="absolute top-1/2 right-3 grid size-11 -translate-y-1/2 place-items-center rounded-full bg-white/15 text-white transition hover:bg-white/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white sm:right-6">
                                    <flux:icon.chevron-right class="size-6" aria-hidden="true" />
                                </button>
                                <p aria-live="polite" class="absolute bottom-4 left-1/2 -translate-x-1/2 rounded-full bg-white/15 px-3 py-0.5 text-sm font-semibold text-white">
                                    <span class="sr-only">{{ __('Fotografía') }} </span><span x-text="current + 1">1</span> / {{ $photoCount }}
                                </p>
                            @endif
                        </div>
                    </template>
                @endif
            </section>
        @endisset

        <section class="min-w-0 self-start rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm [overflow-wrap:anywhere] dark:border-zinc-700 dark:bg-zinc-800" aria-labelledby="my-experience-technical">
            <h2 id="my-experience-technical" class="text-lg font-semibold text-[#172554] dark:text-zinc-100">{{ __('Información técnica') }}</h2>

            @if ($technicalFields === [])
                <p class="mt-2 text-sm text-slate-600 dark:text-zinc-300">{{ __('Sin especificar') }}</p>
            @else
                <dl class="mt-1 divide-y divide-slate-200 text-sm dark:divide-zinc-700">
                    @foreach ($technicalFields as $label => $value)
                        <div class="flex min-w-0 items-baseline justify-between gap-4 py-1.5">
                            <dt class="shrink-0 text-slate-600 dark:text-zinc-400">{{ $label }}</dt>
                            <dd class="text-right font-semibold text-[#172554] dark:text-zinc-100">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif

            @if ($missing !== [])
                <p class="mt-2 flex items-start gap-1.5 border-t border-slate-200 pt-2 text-xs text-slate-600 dark:border-zinc-700 dark:text-zinc-400" data-technical-missing>
                    <flux:icon.information-circle class="size-4 shrink-0" aria-hidden="true" />
                    <span>{{ __('Faltan:') }} {{ implode(', ', $missing) }}</span>
                </p>
            @endif
        </section>
    </div>

    @if ($showParameters)
        <div class="grid gap-4 lg:grid-cols-2" data-revision-parameters>
            <section class="{{ $card }} flex flex-col" aria-labelledby="my-experience-parameters" data-section="technical-parameters">
                <h2 id="my-experience-parameters" class="flex items-center gap-2 text-xl font-semibold text-[#172554] dark:text-zinc-100">
                    <flux:icon.adjustments-horizontal class="size-5 shrink-0 text-[#6838AA] dark:text-[#C4B5FD]" aria-hidden="true" />
                    {{ __('Parámetros técnicos') }}
                </h2>

                @if (count($revision['technical_parameters'] ?? []) === 0)
                    <p data-parameters-empty class="mt-4 grid flex-1 place-items-center rounded-lg border border-dashed border-slate-300 p-4 text-center text-slate-600 dark:border-zinc-600 dark:text-zinc-300">{{ __('No se registraron parámetros técnicos.') }}</p>
                @else
                    <dl class="mt-4 grid flex-1 content-start gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($revision['technical_parameters'] as $parameter)
                            <div wire:key="my-technical-parameter-{{ $parameter['id'] }}" data-technical-parameter-id="{{ $parameter['id'] }}" class="min-w-0 rounded-lg bg-slate-100 p-3 text-lg font-semibold text-[#172554] dark:bg-zinc-900 dark:text-zinc-100">
                                <dt class="text-sm font-normal text-slate-600 dark:text-zinc-400">{{ $parameter['name'] }}</dt>
                                <dd data-value>{{ $formatParameter($parameter) }}</dd>
                                @if (filled($parameter['observation'] ?? null))
                                    <dd class="mt-1 whitespace-pre-wrap text-sm font-normal text-slate-600 dark:text-zinc-400">{{ $parameter['observation'] }}</dd>
                                @endif
                            </div>
                        @endforeach
                    </dl>
                @endif
            </section>

            <section class="{{ $card }} flex flex-col" aria-labelledby="my-experience-hatch" data-section="hatch-configurations">
                <h2 id="my-experience-hatch" class="flex items-center gap-2 text-xl font-semibold text-[#172554] dark:text-zinc-100">
                    <flux:icon.squares-2x2 class="size-5 shrink-0 text-[#6838AA] dark:text-[#C4B5FD]" aria-hidden="true" />
                    {{ __('Configuraciones Hatch') }}
                </h2>

                @if (count($revision['hatch_configurations'] ?? []) === 0)
                    <p data-hatch-empty class="mt-4 grid flex-1 place-items-center rounded-lg border border-dashed border-slate-300 p-4 text-center text-slate-600 dark:border-zinc-600 dark:text-zinc-300">{{ __('No se registraron configuraciones Hatch.') }}</p>
                @else
                    <div class="mt-4 grid gap-3">
                        @foreach ($revision['hatch_configurations'] as $configuration)
                            <section wire:key="my-hatch-configuration-{{ $configuration['id'] }}" data-hatch-configuration-id="{{ $configuration['id'] }}" class="min-w-0 rounded-lg bg-slate-100 p-3 dark:bg-zinc-900">
                                <h3 class="font-semibold text-[#172554] dark:text-zinc-100">{{ $configuration['name'] }}</h3>
                                @if (filled($configuration['observation'] ?? null))
                                    <p class="whitespace-pre-wrap text-sm text-slate-600 dark:text-zinc-400">{{ $configuration['observation'] }}</p>
                                @endif

                                @if (count($configuration['parameters'] ?? []) === 0)
                                    <p data-hatch-parameters-empty class="mt-2 text-sm text-slate-600 dark:text-zinc-400">{{ __('No se registraron parámetros para esta configuración.') }}</p>
                                @else
                                    <dl class="mt-2 grid gap-2 sm:grid-cols-2">
                                        @foreach ($configuration['parameters'] as $parameter)
                                            <div wire:key="my-hatch-parameter-{{ $parameter['id'] }}" data-hatch-parameter-id="{{ $parameter['id'] }}" class="font-semibold text-[#172554] dark:text-zinc-100">
                                                <dt class="text-sm font-normal text-slate-600 dark:text-zinc-400">{{ $parameter['name'] }}</dt>
                                                <dd data-value>{{ $formatParameter($parameter) }}</dd>
                                            </div>
                                        @endforeach
                                    </dl>
                                @endif
                            </section>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>
    @endif

    <div @class(['grid gap-4', 'md:grid-cols-3' => ! filled($revision['design_characteristics'] ?? null), 'md:grid-cols-2 xl:grid-cols-4' => filled($revision['design_characteristics'] ?? null)])>
        @foreach ([
            'description' => [__('Descripción'), 'document-text'],
            'result' => [__('Resultado'), 'check-circle'],
            'observations' => [__('Observaciones'), 'chat-bubble-bottom-center-text'],
            ...(filled($revision['design_characteristics'] ?? null) ? ['design_characteristics' => [__('Características del diseño'), 'pencil-square']] : []),
        ] as $field => [$label, $icon])
            <section class="{{ $card }}" aria-labelledby="my-experience-{{ $field }}" data-field="{{ $field }}">
                <h2 id="my-experience-{{ $field }}" class="flex items-center gap-2 text-lg font-semibold text-[#172554] dark:text-zinc-100">
                    <flux:icon :name="$icon" class="size-5 shrink-0 text-[#6838AA] dark:text-[#C4B5FD]" aria-hidden="true" />
                    {{ $label }}
                </h2>
                <p class="mt-2 whitespace-pre-wrap text-slate-700 dark:text-zinc-300">{{ filled($revision[$field] ?? null) ? $revision[$field] : __('Sin especificar') }}</p>
            </section>
        @endforeach
    </div>
</div>
