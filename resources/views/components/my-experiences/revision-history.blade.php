{{--
    SCRUM-216 — Historial de revisiones de una experiencia propia (solo presentación, sin consultas ni autorización).
    `revisions` es revision_history de GetOwnExperienceDetail: lista de {id, version_number, title, submitted_at}
    (submitted_at: Carbon, texto ISO o null). `currentRevisionId` es la revisión que se está viendo y
    `latestRevisionId` la vigente. Cada ítem enlaza a ?revision=ID (con `baseUrl` delante si se pasa).
    Se ordena por número de versión, de la más nueva a la más vieja (el mismo orden que devuelve el backend).
--}}
@props([
    'revisions' => [],
    'currentRevisionId' => null,
    'latestRevisionId' => null,
    'baseUrl' => '',
])

@php
    $formatDate = static fn (mixed $date): string => \Illuminate\Support\Carbon::parse($date)
        ->timezone(config('app.display_timezone'))->format('d/m/Y');
    $isoDate = static fn (mixed $date): string => \Illuminate\Support\Carbon::parse($date)->toIso8601String();

    $ordered = collect($revisions)
        ->sortByDesc(static fn (array $revision): int => (int) $revision['version_number'])
        ->values();
@endphp

<section {{ $attributes->class('space-y-3') }} aria-labelledby="my-experience-revision-history">
    <h2 id="my-experience-revision-history" class="text-xl font-semibold text-[#172554] dark:text-zinc-100">
        {{ __('Historial de versiones') }}
    </h2>

    <ol data-revision-history class="grid gap-2">
        @foreach ($ordered as $revision)
            @php
                $isCurrent = (int) $revision['id'] === (int) $currentRevisionId;
                $isLatest = (int) $revision['id'] === (int) $latestRevisionId;
            @endphp

            <li
                wire:key="revision-history-{{ $revision['id'] }}"
                data-revision-id="{{ $revision['id'] }}"
                data-version="{{ $revision['version_number'] }}"
                data-submitted="{{ $revision['submitted_at'] === null ? 'false' : 'true' }}"
                @if ($isLatest) data-latest @endif
            >
                <a
                    href="{{ $baseUrl }}?revision={{ $revision['id'] }}"
                    @if ($isCurrent) aria-current="page" @endif
                    class="grid min-h-11 min-w-0 gap-1 rounded-lg border px-3 py-2 text-sm [overflow-wrap:anywhere] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] {{ $isCurrent ? 'border-[#8050C7] bg-[#F0E9FA] text-[#172554] dark:border-[#c4b5fd] dark:bg-[#8050C7]/20 dark:text-zinc-100' : 'border-slate-200 bg-white text-[#334155] hover:border-[#8050C7] dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300' }}"
                >
                    <span class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span class="font-semibold">{{ __('Versión') }} {{ $revision['version_number'] }}</span>

                        @if ($isLatest)
                            <span data-latest-badge class="rounded-full bg-[#3156A3] px-2.5 py-0.5 text-xs font-semibold text-white">
                                {{ __('Vigente') }}
                            </span>
                        @endif
                    </span>

                    <span class="min-w-0">{{ $revision['title'] }}</span>

                    @if ($revision['submitted_at'] === null)
                        <span class="text-[#475569] dark:text-zinc-400">{{ __('Sin enviar') }}</span>
                    @else
                        <span class="text-[#475569] dark:text-zinc-400">
                            {{ __('Enviada el') }}
                            <time datetime="{{ $isoDate($revision['submitted_at']) }}">{{ $formatDate($revision['submitted_at']) }}</time>
                        </span>
                    @endif
                </a>
            </li>
        @endforeach
    </ol>
</section>
