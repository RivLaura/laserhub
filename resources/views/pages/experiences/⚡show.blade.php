<?php

use App\Actions\Experiences\GetApprovedExperienceDetail;
use App\Models\Experience;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public int $experienceId;

    #[Locked]
    public ?int $returnPage = null;

    #[Locked]
    public ?string $returnSearch = null;

    #[Locked]
    public ?int $returnMaterialId = null;

    #[Locked]
    public ?int $returnWorkTypeId = null;

    #[Locked]
    public bool $returnToDashboard = false;

    public function boot(): void
    {
        Gate::authorize('viewAny', Experience::class);
    }

    public function mount(string $experience, Request $request): void
    {
        $id = filter_var($experience, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);
        $this->experienceId = $id;

        $page = filter_var($request->query()['page'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 10_000],
        ]);
        $this->returnPage = $page === false ? null : $page;

        $search = $request->query()['search'] ?? null;
        $search = is_string($search) ? trim($search) : $search;
        $validation = Validator::make(['search' => $search], [
            'search' => ['bail', 'nullable', 'string', 'max:100'],
        ]);

        if (! $validation->fails() && $search !== '') {
            $this->returnSearch = $search;
        }

        $this->returnMaterialId = $this->returnFilterId($request->query()['material_id'] ?? null);
        $this->returnWorkTypeId = $this->returnFilterId($request->query()['work_type_id'] ?? null);
        // El panel exige sesión: un visitante siempre vuelve al catálogo público.
        $this->returnToDashboard = $request->query('from') === 'dashboard' && $request->user() !== null;
    }

    private function returnFilterId(mixed $value): ?int
    {
        $id = is_int($value) || is_string($value)
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;

        return $id === false ? null : $id;
    }

    public function render()
    {
        $revision = null;

        try {
            $revision = app(GetApprovedExperienceDetail::class)->execute($this->experienceId)['revision'];
        } catch (QueryException $exception) {
            report($exception);
        }

        $returnQuery = array_filter([
            'page' => $this->returnPage,
            'search' => $this->returnSearch,
            'material_id' => $this->returnMaterialId,
            'work_type_id' => $this->returnWorkTypeId,
        ], static fn (mixed $value): bool => $value !== null);

        // v1.1: la página es pública. A un visitante sin sesión no se le muestra la foto de perfil del
        // autor (la ruta de avatares sigue siendo solo para miembros); el nombre sí, como en la comunidad.
        if ($revision !== null && auth()->guest() && is_array($revision['author'] ?? null)) {
            $revision['author']['avatar_url'] = null;
        }

        return $this->view([
            'revision' => $revision,
            'returnUrl' => route($this->returnToDashboard ? 'dashboard' : 'community.experiences.index', $returnQuery),
        ])
            ->title($revision['title'] ?? 'Detalle de experiencia')
            ->layoutData(['seo' => $revision === null ? null : $this->seo($revision)]);
    }

    /**
     * Metadatos para buscadores y vista previa al compartir: descripción, foto de portada y URL canónica
     * (sin los parámetros de regreso al listado).
     *
     * @param  array<string, mixed>  $revision
     * @return array<string, mixed>
     */
    private function seo(array $revision): array
    {
        $cover = $revision['photos'][0] ?? null;
        $canonical = route('community.experiences.show', $this->experienceId);
        $summary = collect([
            $revision['work_type']['name'] ?? null,
            $revision['material']['name'] ?? null,
        ])->filter()->implode(' en ');
        $description = trim(($summary !== '' ? $summary.'. ' : '').$revision['description']);
        $imageAlt = $cover === null ? null : (filled($cover['alt_text']) ? $cover['alt_text'] : 'Fotografía de '.$revision['title']);

        return [
            'type' => 'article',
            'description' => $description,
            'canonical' => $canonical,
            'image' => $cover['url'] ?? null,
            'image_alt' => $imageAlt,
            'json_ld' => array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'Article',
                'headline' => $revision['title'],
                'description' => Str::limit($description, 300),
                'url' => $canonical,
                'image' => $cover['url'] ?? null,
                'datePublished' => $revision['published_at'] ?? null,
                'author' => isset($revision['author']['name'])
                    ? ['@type' => 'Person', 'name' => $revision['author']['name']]
                    : null,
                'inLanguage' => 'es',
            ], static fn (mixed $value): bool => $value !== null),
        ];
    }
};
?>

<section class="mx-auto w-full max-w-7xl space-y-4 px-4 pt-1 pb-8 sm:px-6 lg:px-8" aria-labelledby="community-experience-heading">
    <a href="{{ $returnUrl }}" wire:navigate class="inline-flex min-h-9 items-center gap-2 rounded-sm font-semibold text-brand hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 dark:text-brand-300">
        <flux:icon.arrow-left class="size-4" aria-hidden="true" />
        Volver a experiencias
    </a>

    <p wire:loading.delay role="status" class="text-sm text-slate-600 dark:text-zinc-300">
        Cargando experiencia…
    </p>

    @if ($revision === null)
        <h1 id="community-experience-heading" class="text-3xl font-bold">Detalle de experiencia</h1>
        <p role="alert">No pudimos cargar la experiencia.</p>
        <flux:button wire:click="$refresh" wire:loading.attr="disabled">Reintentar</flux:button>
    @else
        @php
            $formatParameter = static function (array $parameter): string {
                $value = match (true) {
                    $parameter['value_type'] === 'boolean' && $parameter['value'] === '1' => 'Sí',
                    $parameter['value_type'] === 'boolean' && $parameter['value'] === '0' => 'No',
                    default => (string) $parameter['value'],
                };

                return filled($parameter['unit']) ? $value.' '.$parameter['unit'] : $value;
            };
            // Valor y unidad por separado: en la hoja de parámetros el número va grande y la unidad chica.
            $parameterParts = static function (array $parameter): array {
                $value = match (true) {
                    $parameter['value_type'] === 'boolean' && $parameter['value'] === '1' => 'Sí',
                    $parameter['value_type'] === 'boolean' && $parameter['value'] === '0' => 'No',
                    default => (string) $parameter['value'],
                };

                return [$value, filled($parameter['unit']) ? (string) $parameter['unit'] : null];
            };
            $technicalParameters = array_map(static function (array $parameter) use ($parameterParts): array {
                [$parameter['display_value'], $parameter['display_unit']] = $parameterParts($parameter);

                return $parameter;
            }, $revision['technical_parameters']);
            $thickness = $revision['material_thickness'];
            if (is_string($thickness) && str_contains($thickness, '.')) {
                // 3.000 → 3, 2.50 → 2.5: el espesor se muestra sin ceros de relleno y con su unidad.
                $thickness = rtrim(rtrim($thickness, '0'), '.');
                $thickness = $thickness === '' ? '0' : $thickness;
            }
            $thicknessLabel = filled($thickness)
                ? trim($thickness.' '.($revision['material_thickness_unit'] ?? ''))
                : null;
            $machineLabel = trim(($revision['machine']['brand'] ?? '').' '.($revision['machine']['name'] ?? ''));
            $softwareLabel = trim(($revision['software']['name'] ?? '').' '.($revision['software']['version'] ?? ''));
            // Información técnica: solo los datos cargados (los vacíos no se muestran).
            $technicalFields = array_filter([
                'Material base' => $revision['material']['name'] ?? null,
                'Variante' => $revision['material_variant'],
                'Color' => $revision['material_color'],
                'Espesor' => $thicknessLabel,
                'Tipo de trabajo' => $revision['work_type']['name'] ?? null,
                'Tecnología láser' => $revision['laser_technology']['name'] ?? null,
                'Máquina' => $machineLabel !== '' ? $machineLabel : null,
                'Potencia nominal' => $revision['machine']['nominal_power'] ?? null,
                'Software' => $softwareLabel !== '' ? $softwareLabel : null,
            ], static fn (mixed $value): bool => filled($value));
            $tags = array_values(array_filter([
                trim(($revision['material']['name'] ?? '').($thicknessLabel !== null ? ' · '.$thicknessLabel : ''), ' ·'),
                $revision['work_type']['name'] ?? null,
                $revision['laser_technology']['name'] ?? null,
            ], static fn (mixed $value): bool => filled($value)));
            $author = $revision['author'] ?? null;
            $authorInitials = $author === null ? '' : collect(preg_split('/\s+/u', trim($author['name'])) ?: [])
                ->filter()
                ->take(2)
                ->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))
                ->implode('');
            $publishedAt = filled($revision['published_at'] ?? null)
                ? \Illuminate\Support\Carbon::parse($revision['published_at'])->setTimezone(config('app.display_timezone'))->locale('es')
                : null;
            $card = 'min-w-0 rounded-[var(--radius-panel)] border border-rule bg-white p-6 sm:p-7 [overflow-wrap:anywhere] dark:bg-zinc-800';
        @endphp

        <header class="space-y-4 pt-2 pb-4 [overflow-wrap:anywhere] sm:pt-6">
            <h1 id="community-experience-heading" class="font-display max-w-5xl text-[clamp(2.25rem,5vw,4rem)] leading-[0.95] font-semibold tracking-[-0.03em] text-ink dark:text-zinc-100">
                {{ $revision['title'] }}
            </h1>
            @if ($author !== null || $publishedAt !== null)
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-slate-600 dark:text-zinc-300">
                    @if ($author !== null)
                        <span class="inline-flex items-center gap-2">
                            @if ($author['avatar_url'] !== null)
                                <img src="{{ $author['avatar_url'] }}" alt="" class="size-7 shrink-0 rounded-full object-cover">
                            @else
                                <span aria-hidden="true" class="grid size-7 shrink-0 place-items-center rounded-full bg-beam-100 text-xs font-bold text-beam-800 dark:bg-beam/25 dark:text-beam-200">{{ $authorInitials }}</span>
                            @endif
                            <span class="font-semibold text-ink dark:text-zinc-100"><span class="sr-only">Publicada por </span>{{ $author['name'] }}</span>
                        </span>
                    @endif
                    @if ($author !== null && $publishedAt !== null)
                        <span aria-hidden="true" class="h-4 w-px bg-slate-300 dark:bg-zinc-600"></span>
                    @endif
                    @if ($publishedAt !== null)
                        <span class="inline-flex items-center gap-1.5">
                            <flux:icon.calendar class="size-4 shrink-0" aria-hidden="true" />
                            Publicada el <time datetime="{{ $publishedAt->toDateString() }}">{{ $publishedAt->translatedFormat('j \\d\\e F \\d\\e Y') }}</time>
                        </span>
                    @endif
                </div>
            @endif
            @if ($tags !== [])
                <ul role="list" class="flex flex-wrap gap-2" aria-label="Resumen de la experiencia">
                    @foreach ($tags as $tag)
                        <li class="rounded-full border border-rule bg-white px-3.5 py-1.5 text-sm font-medium text-ink dark:bg-zinc-800 dark:text-zinc-100">{{ $tag }}</li>
                    @endforeach
                </ul>
            @endif
        </header>

        {{-- Fotos e información técnica, lado a lado en pantallas anchas. --}}
        <div class="grid gap-5 lg:grid-cols-2">
            @php($photoCount = count($revision['photos']))
            <section
                class="flex min-w-0 flex-col"
                aria-labelledby="community-experience-photos"
                x-data="{ current: 0, open: false, total: {{ $photoCount }}, prev() { this.current = (this.current - 1 + this.total) % this.total }, next() { this.current = (this.current + 1) % this.total } }"
                @if ($photoCount > 1)
                    tabindex="0"
                    x-on:keydown.left.prevent="prev()"
                    x-on:keydown.right.prevent="next()"
                    aria-roledescription="carrusel"
                @endif
            >
                <h2 id="community-experience-photos" class="sr-only">Fotografías</h2>

                @if ($photoCount === 0)
                    <div class="grid aspect-[4/3] flex-1 place-items-center rounded-[var(--radius-panel)] border border-dashed border-slate-300 bg-paper dark:border-zinc-600 dark:bg-zinc-900">
                        <p class="text-slate-600 dark:text-zinc-300">No se registraron fotografías.</p>
                    </div>
                @else
                    <div class="relative flex-1 overflow-hidden rounded-[var(--radius-panel)] bg-paper lg:min-h-64 dark:border-zinc-700 dark:bg-zinc-900">
                        @foreach ($revision['photos'] as $photo)
                            <figure
                                wire:key="experience-photo-{{ $photo['id'] }}"
                                x-data="{ unavailable: false }"
                                @if (! $loop->first) x-cloak @endif
                                x-show="current === {{ $loop->index }}"
                                class="grid aspect-[4/3] place-items-center lg:absolute lg:inset-0 lg:aspect-auto"
                            >
                                <img
                                    src="{{ $photo['url'] }}"
                                    alt="{{ filled($photo['alt_text']) ? $photo['alt_text'] : 'Fotografía de '.$revision['title'] }}"
                                    loading="{{ $loop->first ? 'eager' : 'lazy' }}"
                                    x-show="!unavailable"
                                    x-on:error="unavailable = true"
                                    x-init="$nextTick(() => { if ($el.complete && !$el.naturalWidth) unavailable = true })"
                                    class="h-full w-full object-contain"
                                >
                                <span x-cloak x-show="unavailable" class="px-3 text-center text-sm text-slate-600 dark:text-zinc-300">Fotografía no disponible</span>
                            </figure>
                        @endforeach

                        <button
                            type="button"
                            x-on:click="open = true"
                            aria-haspopup="dialog"
                            class="absolute bottom-3 left-3 inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white/90 px-2.5 py-1 text-xs font-semibold text-ink shadow-sm transition hover:bg-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:border-zinc-600 dark:bg-zinc-800/90 dark:text-zinc-100 dark:hover:bg-zinc-800 dark:focus-visible:outline-beam-200"
                        >
                            <flux:icon.arrows-pointing-out class="size-3.5" aria-hidden="true" />
                            Ver completa
                        </button>

                        @if ($photoCount > 1)
                            <button
                                type="button"
                                x-on:click="prev()"
                                aria-label="Fotografía anterior"
                                class="absolute top-1/2 left-3 grid size-8 -translate-y-1/2 place-items-center rounded-full border border-slate-200 bg-white/90 text-ink shadow-sm transition hover:bg-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:border-zinc-600 dark:bg-zinc-800/90 dark:text-zinc-100 dark:hover:bg-zinc-800 dark:focus-visible:outline-beam-200"
                            >
                                <flux:icon.chevron-left class="size-4" aria-hidden="true" />
                            </button>
                            <button
                                type="button"
                                x-on:click="next()"
                                aria-label="Fotografía siguiente"
                                class="absolute top-1/2 right-3 grid size-8 -translate-y-1/2 place-items-center rounded-full border border-slate-200 bg-white/90 text-ink shadow-sm transition hover:bg-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:border-zinc-600 dark:bg-zinc-800/90 dark:text-zinc-100 dark:hover:bg-zinc-800 dark:focus-visible:outline-beam-200"
                            >
                                <flux:icon.chevron-right class="size-4" aria-hidden="true" />
                            </button>
                            <p
                                aria-live="polite"
                                class="absolute right-3 bottom-3 rounded-full border border-slate-200 bg-white/90 px-2.5 py-0.5 text-xs font-semibold text-ink dark:border-zinc-600 dark:bg-zinc-800/90 dark:text-zinc-100"
                            >
                                <span class="sr-only">Fotografía </span><span x-text="current + 1">1</span> / {{ $photoCount }}
                            </p>
                        @endif
                    </div>

                    {{-- Foto completa en un modal; comparte la foto actual con la galería. --}}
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
                            aria-label="Fotografía completa de {{ $revision['title'] }}"
                            class="fixed inset-0 z-50 flex items-center justify-center bg-black/85 p-4 sm:p-10"
                        >
                            <button
                                type="button"
                                x-on:click="open = false"
                                aria-label="Cerrar"
                                class="absolute top-4 right-4 grid size-10 place-items-center rounded-full bg-white/15 text-white transition hover:bg-white/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                            >
                                <flux:icon.x-mark class="size-5" aria-hidden="true" />
                            </button>

                            @foreach ($revision['photos'] as $photo)
                                <img
                                    wire:key="experience-photo-full-{{ $photo['id'] }}"
                                    x-show="current === {{ $loop->index }}"
                                    src="{{ $photo['url'] }}"
                                    alt="{{ filled($photo['alt_text']) ? $photo['alt_text'] : 'Fotografía de '.$revision['title'] }}"
                                    loading="lazy"
                                    class="max-h-full max-w-full rounded-lg object-contain"
                                >
                            @endforeach

                            @if ($photoCount > 1)
                                <button
                                    type="button"
                                    x-on:click="prev()"
                                    aria-label="Fotografía anterior"
                                    class="absolute top-1/2 left-3 grid size-11 -translate-y-1/2 place-items-center rounded-full bg-white/15 text-white transition hover:bg-white/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white sm:left-6"
                                >
                                    <flux:icon.chevron-left class="size-6" aria-hidden="true" />
                                </button>
                                <button
                                    type="button"
                                    x-on:click="next()"
                                    aria-label="Fotografía siguiente"
                                    class="absolute top-1/2 right-3 grid size-11 -translate-y-1/2 place-items-center rounded-full bg-white/15 text-white transition hover:bg-white/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white sm:right-6"
                                >
                                    <flux:icon.chevron-right class="size-6" aria-hidden="true" />
                                </button>
                                <p aria-live="polite" class="absolute bottom-4 left-1/2 -translate-x-1/2 rounded-full bg-white/15 px-3 py-0.5 text-sm font-semibold text-white">
                                    <span class="sr-only">Fotografía </span><span x-text="current + 1">1</span> / {{ $photoCount }}
                                </p>
                            @endif
                        </div>
                    </template>
                @endif
            </section>

            <section class="min-w-0 rounded-[var(--radius-panel)] border border-rule bg-white px-6 py-5 sm:px-7 [overflow-wrap:anywhere] dark:bg-zinc-800" aria-labelledby="community-experience-technical">
                <h2 id="community-experience-technical" class="text-lg font-semibold text-ink dark:text-zinc-100">Información técnica</h2>

                @if ($technicalFields === [])
                    <p class="mt-3 text-slate-600 dark:text-zinc-300">Sin especificar</p>
                @else
                    <dl class="mt-2 divide-y divide-rule text-sm dark:divide-zinc-700">
                        @foreach ($technicalFields as $label => $value)
                            <div class="flex min-w-0 items-baseline justify-between gap-4 py-2">
                                <dt class="shrink-0 text-slate-600 dark:text-zinc-400">{{ $label }}</dt>
                                <dd class="text-right font-semibold text-ink dark:text-zinc-100">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif

                @if (filled($revision['design_characteristics']))
                    <div class="mt-2 border-t border-slate-200 pt-2 text-sm dark:border-zinc-700">
                        <h3 class="text-sm text-slate-600 dark:text-zinc-400">Características del diseño</h3>
                        <p class="whitespace-pre-wrap font-semibold text-ink dark:text-zinc-100">{{ $revision['design_characteristics'] }}</p>
                    </div>
                @endif
            </section>
        </div>

        {{-- Parámetros técnicos y configuraciones Hatch: siempre visibles, mitad y mitad. --}}
        <div class="grid gap-5 lg:grid-cols-2">
            <section class="flex min-w-0 flex-col rounded-[var(--radius-panel)] bg-night p-6 text-white sm:p-7 [overflow-wrap:anywhere]" aria-labelledby="community-experience-parameters">
                <h2 id="community-experience-parameters" class="flex items-center gap-2 text-lg font-semibold text-white">
                    <flux:icon.adjustments-horizontal class="size-5 shrink-0 text-beam-300" aria-hidden="true" />
                    Parámetros técnicos
                </h2>
                {{-- Hoja de parámetros: celdas separadas por filetes, valor grande con cifras tabulares. --}}
                <dl class="mt-5 grid flex-1 content-start gap-px overflow-hidden rounded-2xl bg-white/10 sm:grid-cols-2 xl:grid-cols-3">
                    @forelse ($technicalParameters as $parameter)
                        {{-- El estilo del valor va en el contenedor: el <dd> del valor queda sin atributos. --}}
                        <div wire:key="technical-parameter-{{ $parameter['id'] }}" class="font-display min-w-0 bg-night px-5 py-4 text-[clamp(1.5rem,2.2vw,2rem)] leading-tight font-medium text-white tabular-nums [overflow-wrap:break-word] hyphens-auto">
                            <dt class="mb-1 font-sans text-sm font-normal tracking-normal text-white/55">{{ $parameter['name'] }}</dt>
                            {{-- Sin @if dentro del <dd>: Livewire agregaría marcadores y los tests esperan <dd>Sí</dd> exacto. --}}
                            <dd>{{ $parameter['display_value'] }}{!! $parameter['display_unit'] !== null ? ' <span class="text-base font-medium text-beam-300">'.e($parameter['display_unit']).'</span>' : '' !!}</dd>
                            @if (filled($parameter['observation']))
                                <dd class="mt-1 whitespace-pre-wrap font-sans text-sm font-normal tracking-normal text-white/55">{{ $parameter['observation'] }}</dd>
                            @endif
                        </div>
                    @empty
                        <div class="col-span-full bg-night p-4 text-center text-white/70">
                            <dt class="sr-only">Estado</dt><dd>No se registraron parámetros técnicos.</dd>
                        </div>
                    @endforelse
                </dl>
            </section>

            <section class="{{ $card }} flex flex-col" aria-labelledby="community-experience-hatch">
                <h2 id="community-experience-hatch" class="flex items-center gap-2 text-lg font-semibold text-ink dark:text-zinc-100">
                    <flux:icon.squares-2x2 class="size-5 shrink-0 text-slate-400 dark:text-zinc-500" aria-hidden="true" />
                    Configuraciones Hatch
                </h2>
                <div class="mt-4 grid flex-1 gap-3">
                    @forelse ($revision['hatch_configurations'] as $configuration)
                        <section wire:key="hatch-configuration-{{ $configuration['id'] }}" class="min-w-0 rounded-[var(--radius-control)] bg-paper p-4 dark:bg-zinc-900">
                            <h3 class="font-semibold text-ink dark:text-zinc-100">{{ $configuration['name'] }}</h3>
                            @if (filled($configuration['observation']))
                                <p class="whitespace-pre-wrap text-sm text-slate-600 dark:text-zinc-400">{{ $configuration['observation'] }}</p>
                            @endif
                            <dl class="mt-3 grid gap-x-4 gap-y-2 border-t border-rule pt-3 sm:grid-cols-2 dark:border-zinc-700">
                                @forelse ($configuration['parameters'] as $parameter)
                                    <div wire:key="hatch-parameter-{{ $parameter['id'] }}" class="font-semibold text-ink tabular-nums dark:text-zinc-100">
                                        <dt class="text-sm font-normal text-slate-600 dark:text-zinc-400">{{ $parameter['name'] }}</dt>
                                        <dd>{{ $formatParameter($parameter) }}</dd>
                                    </div>
                                @empty
                                    <div class="text-sm text-slate-600 dark:text-zinc-400"><dt class="sr-only">Estado</dt><dd>No se registraron parámetros para esta configuración.</dd></div>
                                @endforelse
                            </dl>
                        </section>
                    @empty
                        <p class="grid place-items-center rounded-2xl border border-dashed border-night/15 p-4 text-center text-slate-600 dark:border-zinc-600 dark:text-zinc-300">No se registraron configuraciones Hatch.</p>
                    @endforelse
                </div>
            </section>
        </div>

        {{-- Descripción, resultado y observaciones. --}}
        <div class="grid gap-4 md:grid-cols-3">
            @foreach ([
                'description' => ['Descripción', 'document-text'],
                'result' => ['Resultado', 'check-circle'],
                'observations' => ['Observaciones', 'chat-bubble-bottom-center-text'],
            ] as $field => [$label, $icon])
                <section class="{{ $card }}" aria-labelledby="community-experience-{{ $field }}">
                    <h2 id="community-experience-{{ $field }}" class="flex items-center gap-2 text-lg font-semibold text-ink dark:text-zinc-100">
                        <flux:icon :name="$icon" class="size-5 shrink-0 text-slate-400 dark:text-zinc-500" aria-hidden="true" />
                        {{ $label }}
                    </h2>
                    <p class="mt-2 whitespace-pre-wrap text-slate-700 dark:text-zinc-300">{{ filled($revision[$field]) ? $revision[$field] : 'Sin especificar' }}</p>
                </section>
            @endforeach
        </div>

        {{-- v1.1: enlace para compartir la página pública de la experiencia. --}}
        <div
            x-data="{ copied: false, url: @js(route('community.experiences.show', $experienceId)), title: @js($revision['title']) }"
            class="flex flex-wrap items-center gap-3"
        >
            <button
                type="button"
                x-on:click="navigator.share ? navigator.share({ title, url }).catch(() => {}) : navigator.clipboard.writeText(url).then(() => { copied = true; setTimeout(() => copied = false, 2500) })"
                class="inline-flex min-h-11 items-center gap-2 rounded-[var(--radius-control)] border border-ink/15 px-5 text-sm font-semibold text-night transition-colors hover:border-night/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:border-brand-300 dark:text-brand-300 dark:hover:bg-zinc-800"
            >
                <flux:icon.share class="size-4" aria-hidden="true" />
                Compartir experiencia
            </button>
            <p x-show="copied" x-cloak role="status" class="text-sm text-slate-600 dark:text-zinc-300">Enlace copiado.</p>
        </div>

        @guest
            <aside aria-labelledby="community-experience-join" class="relative overflow-hidden rounded-[var(--radius-panel)] bg-night p-8 text-white sm:p-12">
                <div aria-hidden="true" class="beam-line absolute inset-x-0 top-0"></div>
                <h2 id="community-experience-join" class="font-display text-[clamp(1.75rem,3vw,2.5rem)] leading-none font-semibold tracking-[-0.02em]">¿Tenés tus propios parámetros?</h2>
                <p class="mt-3 max-w-xl text-white/70">Creá una cuenta para publicar tus experiencias, guardar versiones y consultar al asistente de la comunidad.</p>
                <div class="mt-8 flex flex-wrap gap-3">
                    @if (Route::has('register'))
                        <a href="{{ route('register') }}" class="inline-flex min-h-11 items-center justify-center rounded-[var(--radius-control)] bg-white px-6 py-2 font-semibold text-night transition-colors hover:bg-beam-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam-200">Crear una cuenta</a>
                    @endif
                    <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center justify-center rounded-[var(--radius-control)] border border-white/25 px-6 py-2 font-semibold text-white transition-colors hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam-200">Iniciar sesión</a>
                </div>
            </aside>
        @endguest
    @endif
</section>
