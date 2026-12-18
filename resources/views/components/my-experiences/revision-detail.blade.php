{{--
    SCRUM-216 — Datos de solo lectura de una revisión propia (solo presentación, sin consultas ni autorización).
    `revision` es el arreglo `revision` de GetOwnExperienceDetail: textos, material/work_type/laser_technology/
    machine/software (arreglos o null), photos (con `url` protegida, sin ruta física) y moderations
    ({id, decision, reason, observation, reviewed_at}). SCRUM-112 muestra el motivo y las observaciones
    de cada decisión de rechazo de esta revisión. Los parámetros técnicos y Hatch no se muestran acá.
    Los grupos Material, Proceso, Equipamiento y Software siguen el detalle comunitario (pages/experiences/⚡show).
--}}
@props([
    'revision',
    'showPhotos' => true,
    'sideBySidePhotos' => false,
    'showTitle' => true,
    'showModerations' => true,
])

@php
    $formatDate = static fn (mixed $date): string => \Illuminate\Support\Carbon::parse($date)
        ->timezone(config('app.display_timezone'))->format('d/m/Y H:i');
    $isoDate = static fn (mixed $date): string => \Illuminate\Support\Carbon::parse($date)->toIso8601String();

    $generalFields = [
        ...($showTitle ? ['title' => __('Título')] : []),
        'description' => __('Descripción'),
        'result' => __('Resultado'),
        'observations' => __('Observaciones'),
        'design_characteristics' => __('Características del diseño'),
    ];

    $technicalGroups = [
        'material' => [__('Material'), [
            __('Material base') => $revision['material']['name'] ?? null,
            __('Color') => $revision['material_color'] ?? null,
            __('Variante') => $revision['material_variant'] ?? null,
            __('Espesor') => $revision['material_thickness'] ?? null,
            __('Unidad del espesor') => $revision['material_thickness_unit'] ?? null,
        ]],
        'process' => [__('Proceso'), [
            __('Tipo de trabajo') => $revision['work_type']['name'] ?? null,
            __('Tecnología láser') => $revision['laser_technology']['name'] ?? null,
        ]],
        'equipment' => [__('Equipamiento'), [
            __('Máquina') => $revision['machine']['name'] ?? null,
            __('Marca') => $revision['machine']['brand'] ?? null,
            __('Potencia nominal') => $revision['machine']['nominal_power'] ?? null,
        ]],
        'software' => [__('Software'), [
            __('Nombre') => $revision['software']['name'] ?? null,
            __('Versión') => $revision['software']['version'] ?? null,
        ]],
    ];

    $decisionLabels = [
        'approved' => __('Aprobada'),
        'rejected' => __('Rechazada'),
    ];
@endphp

<div {{ $attributes->class([
    'grid min-w-0 gap-5 xl:grid-cols-[minmax(0,11fr)_minmax(0,9fr)] [overflow-wrap:anywhere]' => isset($gallery) && ! $sideBySidePhotos,
    'space-y-6 [overflow-wrap:anywhere]' => ! isset($gallery) && ! $sideBySidePhotos,
    'grid min-w-0 grid-cols-1 items-start gap-5 [overflow-wrap:anywhere] @min-[36rem]/own-revision:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]' => $sideBySidePhotos,
]) }} data-revision-detail="{{ $revision['id'] }}">
    <section @class([
        'space-y-4',
        'min-w-0 rounded-xl border border-slate-200 bg-white p-4 sm:p-6 dark:border-zinc-700 dark:bg-zinc-800' => isset($gallery) || $sideBySidePhotos,
    ]) aria-labelledby="my-experience-general">
        <h2 id="my-experience-general" class="text-xl font-semibold text-[#172554] dark:text-zinc-100">
            {{ __('Información general') }}
        </h2>

        <dl class="space-y-4">
            @foreach ($generalFields as $field => $label)
                <div data-field="{{ $field }}">
                    <dt class="font-semibold text-[#172554] dark:text-zinc-100">{{ $label }}</dt>
                    <dd class="whitespace-pre-wrap text-[#334155] dark:text-zinc-300">{{ filled($revision[$field] ?? null) ? $revision[$field] : __('Sin especificar') }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    @isset($gallery)
        {{ $gallery }}
    @endisset

    @if ($showPhotos && ! isset($gallery))
        <section @class([
            'min-w-0 space-y-4',
            '@container/own-photos rounded-xl border border-slate-200 bg-white p-4 sm:p-6 dark:border-zinc-700 dark:bg-zinc-800' => $sideBySidePhotos,
        ]) aria-labelledby="my-experience-photos">
            <h2 id="my-experience-photos" class="text-xl font-semibold text-[#172554] dark:text-zinc-100">
                {{ __('Fotografías') }}
            </h2>

            @if (count($revision['photos'] ?? []) === 0)
                <p data-photos-empty class="text-[#334155] dark:text-zinc-300">{{ __('Esta versión no tiene fotografías.') }}</p>
            @else
                <ul @class([
                    'grid gap-4',
                    'sm:grid-cols-2 lg:grid-cols-3' => ! $sideBySidePhotos,
                    '@min-[24rem]/own-photos:grid-cols-2' => $sideBySidePhotos,
                ])>
                    @foreach ($revision['photos'] as $photo)
                        <li wire:key="my-experience-photo-{{ $photo['id'] }}" data-photo-id="{{ $photo['id'] }}">
                            <figure x-data="{ unavailable: false }" class="grid aspect-[4/3] place-items-center overflow-hidden rounded-xl border border-slate-200 bg-slate-50 dark:border-zinc-700 dark:bg-zinc-900">
                                <img
                                    src="{{ $photo['url'] }}"
                                    alt="{{ filled($photo['alt_text'] ?? null) ? $photo['alt_text'] : __('Fotografía de').' '.$revision['title'] }}"
                                    loading="lazy"
                                    decoding="async"
                                    x-show="! unavailable"
                                    x-on:error="unavailable = true"
                                    x-init="$nextTick(() => { if ($el.complete && ! $el.naturalWidth) unavailable = true })"
                                    class="h-full w-full object-contain"
                                />
                                <span x-show="unavailable" style="display: none" class="px-3 text-center text-sm text-[#334155] dark:text-zinc-300">
                                    {{ __('Fotografía no disponible') }}
                                </span>
                            </figure>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    <section @class([
        'space-y-4 rounded-xl border border-slate-200',
        '@min-[36rem]/own-revision:col-span-full' => $sideBySidePhotos,
        'bg-white p-4 sm:p-6 dark:border-zinc-700 dark:bg-zinc-800' => isset($gallery),
        'xl:col-span-2' => isset($gallery) && ! $sideBySidePhotos,
        'bg-slate-50 p-4 sm:p-6 dark:border-zinc-700 dark:bg-zinc-900' => ! isset($gallery),
    ]) aria-labelledby="my-experience-technical">
        <h2 id="my-experience-technical" class="text-xl font-semibold text-[#172554] dark:text-zinc-100">
            {{ __('Información técnica') }}
        </h2>

        <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($technicalGroups as $groupKey => [$groupLabel, $fields])
                <div class="min-w-0 space-y-2" data-group="{{ $groupKey }}">
                    <h3 class="font-semibold">{{ $groupLabel }}</h3>

                    <dl class="space-y-2 text-sm">
                        @foreach ($fields as $label => $value)
                            <div>
                                <dt class="text-slate-600 dark:text-zinc-300">{{ $label }}</dt>
                                <dd>{{ filled($value) ? $value : __('Sin especificar') }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            @endforeach
        </div>
    </section>

    @if ($showModerations)
        <section @class([
            'space-y-3',
            '@min-[36rem]/own-revision:col-span-full' => $sideBySidePhotos,
        ]) aria-labelledby="my-experience-moderations">
            <h2 id="my-experience-moderations" class="text-xl font-semibold text-[#172554] dark:text-zinc-100">
                {{ __('Moderación') }}
            </h2>

            @if (count($revision['moderations'] ?? []) === 0)
                <p data-moderations-empty class="text-[#334155] dark:text-zinc-300">{{ __('Esta versión todavía no tiene decisiones de moderación.') }}</p>
            @else
                <ol class="grid gap-2">
                    @foreach ($revision['moderations'] as $moderation)
                        <li
                            wire:key="my-experience-moderation-{{ $moderation['id'] }}"
                            data-moderation-id="{{ $moderation['id'] }}"
                            data-decision="{{ $moderation['decision'] }}"
                            class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm dark:border-zinc-700 dark:bg-zinc-800"
                        >
                            <span class="font-semibold text-[#172554] dark:text-zinc-100">
                                {{ $decisionLabels[$moderation['decision']] ?? $moderation['decision'] }}
                            </span>

                            @if ($moderation['reviewed_at'] !== null)
                                <time datetime="{{ $isoDate($moderation['reviewed_at']) }}" class="text-[#475569] dark:text-zinc-400">
                                    {{ $formatDate($moderation['reviewed_at']) }}
                                </time>
                            @endif

                            @if ($moderation['decision'] === 'rejected' && (filled($moderation['reason'] ?? null) || filled($moderation['observation'] ?? null)))
                                <dl class="mt-2 w-full min-w-0 space-y-3 [overflow-wrap:anywhere]">
                                    @if (filled($moderation['reason'] ?? null))
                                        <div data-rejection-reason>
                                            <dt class="font-semibold text-[#172554] dark:text-zinc-100">{{ __('Motivo del rechazo') }}</dt>
                                            <dd class="whitespace-pre-wrap text-[#334155] dark:text-zinc-300">{{ $moderation['reason'] }}</dd>
                                        </div>
                                    @endif

                                    @if (filled($moderation['observation'] ?? null))
                                        <div data-rejection-observation>
                                            <dt class="font-semibold text-[#172554] dark:text-zinc-100">{{ __('Observaciones de moderación') }}</dt>
                                            <dd class="whitespace-pre-wrap text-[#334155] dark:text-zinc-300">{{ $moderation['observation'] }}</dd>
                                        </div>
                                    @endif
                                </dl>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    @endif
</div>
