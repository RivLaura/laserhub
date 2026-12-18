{{--
    Decisiones de moderación de una revisión propia (solo presentación, sin consultas ni autorización).
    `moderations` es la clave moderations del arreglo `revision` de GetOwnExperienceDetail:
    {id, decision, reason, observation, reviewed_at}. En los rechazos muestra el motivo y las observaciones.
--}}
@props([
    'moderations' => [],
])

@php
    $formatDate = static fn (mixed $date): string => \Illuminate\Support\Carbon::parse($date)
        ->timezone(config('app.display_timezone'))->format('d/m/Y H:i');
    $isoDate = static fn (mixed $date): string => \Illuminate\Support\Carbon::parse($date)->toIso8601String();

    $decisionLabels = [
        'approved' => __('Aprobada'),
        'rejected' => __('Rechazada'),
    ];
@endphp

<section {{ $attributes->class('min-w-0 space-y-3 rounded-xl border border-slate-200 bg-white p-5 shadow-sm [overflow-wrap:anywhere] dark:border-zinc-700 dark:bg-zinc-800') }} aria-labelledby="my-experience-moderations">
    <h2 id="my-experience-moderations" class="flex items-center gap-2 text-xl font-semibold text-[#172554] dark:text-zinc-100">
        <flux:icon.shield-check class="size-5 shrink-0 text-[#6838AA] dark:text-[#C4B5FD]" aria-hidden="true" />
        {{ __('Moderación de esta versión') }}
    </h2>

    @if (count($moderations) === 0)
        <p data-moderations-empty class="rounded-lg border border-dashed border-slate-300 p-4 text-center text-slate-600 dark:border-zinc-600 dark:text-zinc-300">{{ __('Esta versión todavía no tiene decisiones de moderación.') }}</p>
    @else
        <ol class="grid gap-2">
            @foreach ($moderations as $moderation)
                <li
                    wire:key="my-experience-moderation-{{ $moderation['id'] }}"
                    data-moderation-id="{{ $moderation['id'] }}"
                    data-decision="{{ $moderation['decision'] }}"
                    @class([
                        'flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border px-4 py-3 text-sm',
                        'border-red-200 bg-red-50 dark:border-red-800/60 dark:bg-red-950/30' => $moderation['decision'] === 'rejected',
                        'border-emerald-200 bg-emerald-50 dark:border-emerald-700/60 dark:bg-emerald-950/30' => $moderation['decision'] === 'approved',
                        'border-slate-200 bg-white dark:border-zinc-700 dark:bg-zinc-800' => ! in_array($moderation['decision'], ['approved', 'rejected'], true),
                    ])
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
                        <dl class="mt-2 w-full min-w-0 space-y-3">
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
