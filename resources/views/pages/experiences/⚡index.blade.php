<?php

use App\Actions\Experiences\ListApprovedExperiences;
use App\Actions\Experiences\ListCommunityFilterOptions;
use App\Models\Experience;
use App\Models\Photo;
use App\Models\User;
use App\Support\LaserParameters\ParameterKind;
use App\Support\LaserParameters\ParameterRange;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    private const int MAX_PAGE = 10_000;

    #[Locked]
    public bool $embedded = false;

    public mixed $page = 1;

    public mixed $search = '';

    public mixed $materialId = '';

    public mixed $workTypeId = '';

    /**
     * v1.2: rangos por parámetro reconocido, por ejemplo ['speed' => ['min' => '100', 'max' => '300']].
     * Se aceptan desde la URL como speed_min / speed_max (power_unit elige % o W).
     *
     * @var array<string, array{min: mixed, max: mixed}>
     */
    public mixed $ranges = [];

    public mixed $powerUnit = '%';

    /** IDs elegidos para comparar (como máximo 3). */
    public mixed $compare = [];

    public function boot(): void
    {
        Gate::authorize('viewAny', Experience::class);
    }

    public function mount(Request $request, bool $embedded = false): void
    {
        $this->embedded = $embedded;
        $query = $request->query();
        $this->page = ($query + ['page' => 1])['page'];
        $this->search = $query['search'] ?? '';
        $this->materialId = $query['material_id'] ?? '';
        $this->workTypeId = $query['work_type_id'] ?? '';
        $this->ranges = self::emptyRanges();
        foreach (ParameterKind::cases() as $kind) {
            foreach (['min', 'max'] as $bound) {
                $value = $query[$kind->value.'_'.$bound] ?? '';
                $this->ranges[$kind->value][$bound] = is_string($value) ? $value : '';
            }
        }
        $this->powerUnit = ($query['power_unit'] ?? '%') === 'W' ? 'W' : '%';
    }

    /**
     * @return array<string, array{min: string, max: string}>
     */
    private static function emptyRanges(): array
    {
        return collect(ParameterKind::cases())
            ->mapWithKeys(fn (ParameterKind $kind): array => [$kind->value => ['min' => '', 'max' => '']])
            ->all();
    }

    public function toggleCompare(mixed $experienceId): void
    {
        $id = is_int($experienceId) || is_string($experienceId)
            ? filter_var($experienceId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        if ($id === false) {
            return;
        }

        $selected = $this->compareIds();
        if (in_array($id, $selected, true)) {
            $selected = array_values(array_diff($selected, [$id]));
        } elseif (count($selected) < 3) {
            $selected[] = $id;
        }

        $this->compare = $selected;
    }

    public function clearCompare(): void
    {
        $this->compare = [];
    }

    /**
     * @return list<int>
     */
    private function compareIds(): array
    {
        if (! is_array($this->compare)) {
            return [];
        }

        $ids = array_filter(array_map(
            static fn (mixed $id): int|false => is_int($id) || is_string($id)
                ? filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                : false,
            $this->compare,
        ));

        return array_slice(array_values(array_unique($ids)), 0, 3);
    }

    /**
     * Valida los rangos: números no negativos y mínimo menor o igual que máximo.
     *
     * Devuelve los rangos válidos, los errores por tipo y los valores para la URL.
     *
     * @return array{list<ParameterRange>, array<string, string>, array<string, string>}
     */
    private function parameterRanges(): array
    {
        $ranges = [];
        $errors = [];
        $query = [];
        $input = is_array($this->ranges) ? $this->ranges : [];
        $powerUnit = $this->powerUnit === 'W' ? 'W' : '%';

        foreach (ParameterKind::cases() as $kind) {
            $bounds = [];
            foreach (['min', 'max'] as $bound) {
                $raw = $input[$kind->value][$bound] ?? '';
                $raw = is_string($raw) || is_int($raw) || is_float($raw) ? trim((string) $raw) : null;
                if ($raw === '') {
                    $bounds[$bound] = null;

                    continue;
                }

                $number = $raw === null ? false : filter_var(str_replace(',', '.', $raw), FILTER_VALIDATE_FLOAT);
                if ($number === false || $number < 0 || $number > 1_000_000) {
                    $errors[$kind->value] = __('experiences.community_range_invalid');

                    continue 2;
                }

                $bounds[$bound] = (float) $number;
            }

            if ($bounds['min'] === null && $bounds['max'] === null) {
                continue;
            }

            if ($bounds['min'] !== null && $bounds['max'] !== null && $bounds['min'] > $bounds['max']) {
                $errors[$kind->value] = __('experiences.community_range_order');

                continue;
            }

            $unit = $kind === ParameterKind::Power ? $powerUnit : $kind->canonicalUnits()[0];
            $ranges[] = new ParameterRange($kind, $unit, $bounds['min'], $bounds['max']);
            foreach ($bounds as $bound => $value) {
                if ($value !== null) {
                    $query[$kind->value.'_'.$bound] = (string) $value;
                }
            }
            if ($kind === ParameterKind::Power) {
                $query['power_unit'] = $unit;
            }
        }

        return [$ranges, $errors, $query];
    }

    public function updated(string $property): void
    {
        if (in_array(explode('.', $property)[0], ['search', 'materialId', 'workTypeId', 'ranges', 'powerUnit'], true)) {
            $this->page = 1;
        }
    }

    public function clearSearch(): void
    {
        $this->reset('search', 'page');
    }

    public function goToPage(mixed $page): void
    {
        $this->page = $page;
    }

    public function clearFilters(): void
    {
        $this->reset('materialId', 'workTypeId', 'page', 'powerUnit');
        $this->ranges = self::emptyRanges();
    }

    /**
     * @param  Collection<int, array{id: int, name: string}>  $options
     * @return array{?int, string}
     */
    private function validateFilter(mixed $value, Collection $options): array
    {
        if ($value === '' || $value === null) {
            return [null, ''];
        }

        $id = is_int($value) || is_string($value)
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;

        if ($id === false) {
            return [null, __('experiences.community_filter_invalid')];
        }

        if (! $options->containsStrict('id', $id)) {
            return [null, __('experiences.community_filter_unavailable')];
        }

        return [$id, ''];
    }

    public function render()
    {
        $experiences = null;
        $covers = collect();
        $queryFailed = false;
        $page = is_int($this->page) || is_string($this->page) ? $this->page : null;
        $pageValidation = Validator::make(['page' => $page], [
            'page' => ['bail', 'required', 'integer', 'between:1,'.self::MAX_PAGE],
        ]);
        $invalidPage = $pageValidation->fails();
        $search = is_string($this->search) ? trim($this->search) : $this->search;
        $searchValidation = Validator::make(['search' => $search], [
            'search' => ['bail', 'nullable', 'string', 'max:100'],
        ], [
            'search.string' => __('experiences.community_search_string'),
            'search.max' => __('experiences.community_search_max'),
        ]);
        $searchError = $searchValidation->errors()->first('search');
        $title = $searchError === '' && $search !== '' ? $search : null;

        $options = null;
        try {
            /** @var User|null $user */
            $user = request()->user();
            $options = app(ListCommunityFilterOptions::class)->execute($user);
        } catch (QueryException $exception) {
            report($exception);
        }

        [$materialId, $materialError] = $options === null
            ? [null, '']
            : $this->validateFilter($this->materialId, $options['materials']);
        [$workTypeId, $workTypeError] = $options === null
            ? [null, '']
            : $this->validateFilter($this->workTypeId, $options['work_types']);

        [$parameterRanges, $rangeErrors, $rangeQuery] = $this->parameterRanges();

        if ($options !== null && ! $invalidPage && $searchError === '' && $materialError === '' && $workTypeError === '' && $rangeErrors === []) {
            try {
                $experiences = app(ListApprovedExperiences::class)->execute(
                    title: $title,
                    materialId: $materialId,
                    workTypeId: $workTypeId,
                    parameterRanges: $parameterRanges,
                    withParameterSummary: true,
                )
                    ->orderByDesc('experiences.created_at')
                    ->orderByDesc('experiences.id')
                    ->paginate(perPage: 15, page: (int) $page);

                $visible = $experiences->getCollection()
                    ->filter(fn (Experience $experience): bool => $experience->latestRevision !== null);
                $experiences->setCollection($visible);

                if ($visible->isNotEmpty()) {
                    $rankedPhotos = Photo::query()
                        ->select('id', 'experience_revision_id', 'alt_text')
                        ->selectRaw('row_number() over (partition by experience_revision_id order by display_order, id) as cover_rank')
                        ->whereIn('experience_revision_id', $visible->pluck('latestRevision.id'));

                    $covers = Photo::query()
                        ->fromSub($rankedPhotos, 'ranked_photos')
                        ->where('cover_rank', 1)
                        ->get(['id', 'experience_revision_id', 'alt_text'])
                        ->keyBy('experience_revision_id');
                }
            } catch (QueryException $exception) {
                report($exception);
                $queryFailed = true;
            }
        }

        return $this->view([
            'experiences' => $experiences,
            'covers' => $covers,
            'invalidPage' => $invalidPage,
            'queryFailed' => $queryFailed,
            'maxPage' => self::MAX_PAGE,
            'searchError' => $searchError,
            'searchTitle' => $title,
            'canClearSearch' => $this->search !== '' && $this->search !== null,
            'options' => $options,
            'materialError' => $materialError,
            'workTypeError' => $workTypeError,
            'hasFilters' => $materialId !== null || $workTypeId !== null || $parameterRanges !== [],
            'canClearFilters' => ! in_array($this->materialId, ['', null], true)
                || ! in_array($this->workTypeId, ['', null], true)
                || $rangeQuery !== [] || $rangeErrors !== [],
            'rangeErrors' => $rangeErrors,
            'selectedPowerUnit' => $this->powerUnit === 'W' ? 'W' : '%',
            'activeRanges' => count($parameterRanges),
            'compareIds' => $this->compareIds(),
            'detailQuery' => array_filter([
                'search' => $title,
                'material_id' => $materialId,
                'work_type_id' => $workTypeId,
                'from' => $this->embedded ? 'dashboard' : null,
            ], static fn (mixed $value): bool => $value !== null),
        ])
            ->title('Explorador de experiencias')
            ->layoutData(['seo' => [
                'description' => 'Parámetros y resultados de trabajos láser (corte, grabado y marcado) compartidos por la comunidad y revisados antes de publicarse. Filtrá por material y tipo de trabajo.',
                // Las búsquedas y filtros no son páginas distintas para los buscadores.
                'canonical' => route('community.experiences.index'),
            ]]);
    }
};
?>

<section class="mx-auto w-full max-w-[100rem] space-y-5 {{ $embedded ? '' : 'px-3 py-5 sm:px-6 sm:py-6' }}" aria-labelledby="community-experiences-heading">
    {{-- El título queda como hijo directo del encabezado: los tests ubican la sección por esa ruta. --}}
    <header class="grid items-end gap-x-6 gap-y-3 pt-2 pb-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:pt-6 sm:pb-6">
        <h1 id="community-experiences-heading" class="font-display text-[clamp(2.25rem,5vw,4rem)] leading-[0.95] font-semibold tracking-[-0.03em] text-ink sm:col-span-2 dark:text-zinc-100">
            Explorador de experiencias
        </h1>
        <p class="text-base text-slate-600 sm:text-lg dark:text-zinc-300">
            Parámetros de corte, grabado y marcado probados por la comunidad.
        </p>

        @if ($experiences !== null && $experiences->total() > 0)
            <p class="text-sm text-slate-600 tabular-nums sm:justify-self-end dark:text-zinc-400">
                <span class="font-semibold text-ink dark:text-zinc-100">{{ number_format($experiences->total(), 0, ',', '.') }}</span>
                {{ $experiences->total() === 1 ? 'experiencia publicada' : 'experiencias publicadas' }}
            </p>
        @endif
    </header>

    <div
        x-data="{ showFilters: @js($materialError !== '' || $workTypeError !== '' || $rangeErrors !== []) }"
        class="grid min-w-0 items-start gap-x-10 gap-y-6 lg:grid-cols-[minmax(0,1fr)_17rem] lg:grid-rows-[auto_1fr]"
    >
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <div class="min-w-[min(100%,12rem)] flex-1">
                    <flux:input
                        wire:model.live.debounce.350ms="search"
                        :aria-label="__('experiences.community_search_label')"
                        placeholder="Buscar por título..."
                        icon="magnifying-glass"
                        maxlength="100"
                        type="search"
                        :aria-invalid="$searchError !== '' ? 'true' : null"
                        :aria-describedby="$searchError !== '' ? 'community-search-error' : null"
                    />
                </div>

                @if ($canClearSearch)
                    <flux:button wire:click="clearSearch" wire:loading.attr="disabled" icon="x-mark" class="min-h-11">
                        {{ __('experiences.community_search_clear') }}
                    </flux:button>
                @endif

                @if ($options !== null)
                    <button
                        type="button"
                        aria-controls="community-filter-panel"
                        x-bind:aria-expanded="showFilters.toString()"
                        x-on:click="showFilters = !showFilters"
                        class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-slate-300 px-3 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-beam lg:hidden dark:border-zinc-600"
                    >
                        <flux:icon.adjustments-horizontal class="size-4" aria-hidden="true" />
                        Filtros
                        @if ($hasFilters)
                            <span class="font-normal">(activos)</span>
                        @endif
                    </button>
                @endif
            </div>

            @if ($searchError !== '')
                <p id="community-search-error" role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $searchError }}</p>
            @endif
        </div>

        @if ($options !== null)
            <aside
                id="community-filter-panel"
                aria-labelledby="community-filter-heading"
                x-bind:class="showFilters ? '' : 'max-lg:hidden'"
                x-cloak
                class="min-w-0 rounded-[var(--radius-panel)] border border-rule bg-paper p-5 max-lg:[&[x-cloak]]:hidden lg:sticky lg:top-20 lg:col-start-2 lg:row-span-2 lg:row-start-1 dark:bg-zinc-800"
            >
                <h2 id="community-filter-heading" class="flex items-center gap-2 text-base font-semibold text-ink dark:text-zinc-100">
                    <flux:icon.funnel class="size-5 shrink-0 text-slate-500 dark:text-zinc-400" aria-hidden="true" />
                    Filtros
                </h2>

                @foreach ([
                    ['materialId', __('experiences.community_filter_material'), 'square-3-stack-3d', __('experiences.community_filter_all_materials'), $options['materials'], $materialError, 'community-material-error'],
                    ['workTypeId', __('experiences.community_filter_work_type'), 'viewfinder-circle', __('experiences.community_filter_all_work_types'), $options['work_types'], $workTypeError, 'community-work-type-error'],
                ] as [$property, $legend, $icon, $allLabel, $choices, $error, $errorId])
                    @php
                        $selected = is_int($this->{$property}) || is_string($this->{$property}) ? (string) $this->{$property} : '';
                        // Se muestran "Todos…" y las primeras opciones; el resto queda en "Ver todos",
                        // salvo la opción elegida, que siempre queda a la vista.
                        $all = collect([['id' => '', 'name' => $allLabel]])->concat($choices);
                        [$visible, $more] = $all->partition(
                            fn (array $choice, int $index): bool => $index <= 5 || (string) $choice['id'] === $selected
                        );
                    @endphp

                    <details open @class(['group mt-3', 'border-t border-slate-200 pt-3 dark:border-zinc-700' => ! $loop->first])>
                        <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 rounded-md font-semibold text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:text-zinc-100 dark:focus-visible:outline-beam-200 [&::-webkit-details-marker]:hidden">
                            <span class="flex items-center gap-2">
                                <flux:icon :name="$icon" class="size-4 shrink-0 text-slate-500 dark:text-zinc-400" aria-hidden="true" />
                                {{ $legend }}
                            </span>
                            <flux:icon.chevron-down class="size-4 shrink-0 text-slate-500 transition group-open:rotate-180 dark:text-zinc-400" aria-hidden="true" />
                        </summary>

                        <fieldset class="space-y-0.5" @if ($error !== '') aria-describedby="{{ $errorId }}" @endif>
                            <legend class="sr-only">{{ $legend }}</legend>

                            @foreach ([$visible, $more] as $group)
                                @if ($loop->last && $group->isNotEmpty())
                                    <details class="group/more">
                                        <summary class="mt-1 flex min-h-9 cursor-pointer list-none items-center gap-1 rounded-md px-1 text-sm font-semibold text-brand hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:text-brand-300 [&::-webkit-details-marker]:hidden">
                                            <span class="group-open/more:hidden">Ver todos ({{ $choices->count() }})</span>
                                            <span class="hidden group-open/more:inline">Ver menos</span>
                                        </summary>
                                @endif

                                @foreach ($group as $choice)
                                    <label class="flex min-h-9 cursor-pointer items-center gap-2.5 rounded-md px-1 text-sm text-[#334155] hover:bg-slate-100 dark:text-zinc-300 dark:hover:bg-zinc-700/60">
                                        <input
                                            type="radio"
                                            name="{{ $property }}"
                                            value="{{ $choice['id'] }}"
                                            wire:model.live="{{ $property }}"
                                            @if ($error !== '') aria-invalid="true" @endif
                                            class="size-4 shrink-0 accent-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:accent-brand-300"
                                        >
                                        <span @class(['font-medium' => (string) $choice['id'] === ''])>{{ $choice['name'] }}</span>
                                    </label>
                                @endforeach

                                @if ($loop->last && $group->isNotEmpty())
                                    </details>
                                @endif
                            @endforeach
                        </fieldset>

                        @if ($error !== '')
                            <p id="{{ $errorId }}" role="alert" class="mt-2 text-sm text-red-700 dark:text-red-300">{{ $error }}</p>
                        @endif
                    </details>
                @endforeach

                {{-- v1.2: filtros por rango sobre los parámetros reconocidos. --}}
                <details open class="group mt-3 border-t border-slate-200 pt-3 dark:border-zinc-700">
                    <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 rounded-md font-semibold text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:text-zinc-100 dark:focus-visible:outline-beam-200 [&::-webkit-details-marker]:hidden">
                        <span class="flex items-center gap-2">
                            <flux:icon.adjustments-vertical class="size-5 shrink-0 text-beam-700 dark:text-beam-200" aria-hidden="true" />
                            {{ __('experiences.community_filter_parameters') }}
                        </span>
                        <flux:icon.chevron-down class="size-4 shrink-0 text-beam-700 transition group-open:rotate-180 dark:text-beam-200" aria-hidden="true" />
                    </summary>

                    <div class="space-y-4">
                        @foreach (\App\Support\LaserParameters\ParameterKind::cases() as $kind)
                            @php
                                $rangeError = $rangeErrors[$kind->value] ?? '';
                                $unitLabel = $kind === \App\Support\LaserParameters\ParameterKind::Power
                                    ? $selectedPowerUnit
                                    : $kind->canonicalUnits()[0];
                            @endphp
                            <fieldset
                                class="space-y-1.5"
                                aria-describedby="community-range-{{ $kind->value }}-hint{{ $rangeError !== '' ? ' community-range-'.$kind->value.'-error' : '' }}"
                            >
                                <legend class="text-sm font-semibold text-[#334155] dark:text-zinc-200">
                                    {{ $kind->label() }}@if ($unitLabel !== '') <span class="font-normal">({{ $unitLabel }})</span>@endif
                                </legend>

                                @if ($kind === \App\Support\LaserParameters\ParameterKind::Power)
                                    <div class="flex gap-3 text-sm text-[#334155] dark:text-zinc-300">
                                        @foreach (['%', 'W'] as $choice)
                                            <label class="flex min-h-9 cursor-pointer items-center gap-1.5">
                                                <input type="radio" name="powerUnit" value="{{ $choice }}" wire:model.live="powerUnit" class="size-4 accent-beam-700 dark:accent-beam-200">
                                                {{ $choice }}
                                            </label>
                                        @endforeach
                                    </div>
                                @endif

                                <div class="grid grid-cols-2 gap-2">
                                    @foreach (['min' => 'Mín.', 'max' => 'Máx.'] as $bound => $boundLabel)
                                        <label class="text-xs text-[#475569] dark:text-zinc-400">
                                            {{ $boundLabel }}
                                            <input
                                                type="text"
                                                inputmode="decimal"
                                                autocomplete="off"
                                                wire:model.live.debounce.500ms="ranges.{{ $kind->value }}.{{ $bound }}"
                                                @if ($rangeError !== '') aria-invalid="true" @endif
                                                class="mt-0.5 block min-h-9 w-full rounded-md border border-slate-300 bg-white px-2 text-sm text-ink focus-visible:outline-2 focus-visible:outline-beam dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-100"
                                            >
                                        </label>
                                    @endforeach
                                </div>

                                <p id="community-range-{{ $kind->value }}-hint" class="text-xs text-[#64748b] dark:text-zinc-400">{{ $kind->hint() }}</p>

                                @if ($rangeError !== '')
                                    <p id="community-range-{{ $kind->value }}-error" role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $rangeError }}</p>
                                @endif
                            </fieldset>
                        @endforeach
                    </div>
                </details>

                @if ($canClearFilters)
                    <div class="mt-4 border-t border-slate-200 pt-4 dark:border-zinc-700">
                        <button
                            type="button"
                            wire:click="clearFilters"
                            wire:loading.attr="disabled"
                            class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-md border border-rule px-4 text-sm font-semibold text-ink hover:bg-paper focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam disabled:opacity-60 dark:border-zinc-600 dark:text-zinc-100 dark:hover:bg-zinc-700/60"
                        >
                            <flux:icon.arrow-path class="size-4" aria-hidden="true" />
                            {{ __('experiences.community_filter_clear') }}
                        </button>
                    </div>
                @endif
            </aside>
        @endif

        <div class="min-w-0 lg:col-start-1 lg:row-start-2">
            <p wire:loading.delay role="status" class="text-sm text-[#475569] dark:text-zinc-300">
                Cargando experiencias…
            </p>

            @if ($options === null)
                <div class="space-y-3">
                    <p role="alert">{{ __('experiences.community_filter_options_failed') }}</p>
                    <flux:button wire:click="$refresh" wire:loading.attr="disabled">Reintentar</flux:button>
                </div>
            @elseif ($invalidPage)
                <div class="space-y-3">
                    <p role="alert">Ingresá un número de página entero entre 1 y {{ $maxPage }}.</p>
                    <flux:button wire:click="goToPage(1)" wire:loading.attr="disabled">Ir a la primera página</flux:button>
                </div>
            @elseif ($queryFailed)
                <div class="space-y-3">
                    <p role="alert">No pudimos cargar las experiencias.</p>
                    <flux:button wire:click="$refresh" wire:loading.attr="disabled">Reintentar</flux:button>
                </div>
            @elseif ($experiences?->isEmpty())
                @if ($hasFilters && $experiences->total() === 0)
                    <p role="status">{{ __('experiences.community_filter_empty') }}</p>
                @elseif ($searchTitle !== null && $experiences->total() === 0)
                    <p role="status">{{ __('experiences.community_search_empty') }}</p>
                @elseif ($experiences->currentPage() > 1 || $experiences->total() > 0)
                    <div class="space-y-3">
                        <p>No hay experiencias para mostrar en esta página.</p>
                        <flux:button wire:click="goToPage(1)" wire:loading.attr="disabled">Volver a la primera página</flux:button>
                    </div>
                @else
                    <p>Todavía no hay experiencias publicadas por la comunidad.</p>
                @endif
            @elseif ($experiences !== null)
                <div class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,16rem),1fr))] gap-x-6 gap-y-10">
                    @foreach ($experiences as $experience)
                        @php
                            $revision = $experience->latestRevision;
                            $cover = $covers->get($revision->id);
                        @endphp

                        <x-experience-card
                            wire:key="experience-{{ $experience->id }}-{{ $cover?->id ?? 'missing' }}"
                            :href="route('community.experiences.show', ['experience' => $experience->id, 'page' => $experiences->currentPage()] + $detailQuery)"
                            :title="$revision->title"
                            :material="$revision->material?->name"
                            :work-type="$revision->workType?->name"
                            :image="$cover ? route('experience-photos.show', $cover) : null"
                            :image-alt="$cover ? (filled($cover->alt_text) ? $cover->alt_text : 'Fotografía de '.$revision->title) : ''"
                            :parameters="\App\Support\LaserParameters\ParameterSummary::forCard($revision->technicalParameters)"
                        >
                            @php $selectedForCompare = in_array($experience->id, $compareIds, true); @endphp
                            <button
                                type="button"
                                wire:click="toggleCompare({{ $experience->id }})"
                                aria-pressed="{{ $selectedForCompare ? 'true' : 'false' }}"
                                @disabled(! $selectedForCompare && count($compareIds) >= 3)
                                class="inline-flex min-h-9 items-center gap-1.5 rounded-full border px-3.5 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam disabled:cursor-not-allowed disabled:opacity-50 {{ $selectedForCompare ? 'border-beam bg-beam-50 text-beam-800 dark:border-beam-200 dark:bg-zinc-700 dark:text-beam-200' : 'border-night/15 text-night hover:border-night/40 dark:border-zinc-600 dark:text-zinc-200 dark:hover:bg-zinc-700' }}"
                            >
                                <flux:icon :name="$selectedForCompare ? 'check' : 'scale'" class="size-4" aria-hidden="true" />
                                {{ $selectedForCompare ? 'En comparación' : 'Comparar' }}
                                <span class="sr-only">{{ $revision->title }}</span>
                            </button>
                        </x-experience-card>
                    @endforeach
                </div>

                @if ($experiences->lastPage() > 1 || ! $experiences->onFirstPage())
                    <nav aria-label="Paginación de experiencias" class="mt-5 flex flex-wrap items-center justify-center gap-3">
                        @unless ($experiences->onFirstPage())
                            <flux:button wire:click="goToPage({{ $experiences->currentPage() - 1 }})" wire:loading.attr="disabled">Anterior</flux:button>
                        @endunless

                        <span class="text-sm text-[#475569] dark:text-zinc-300">Página {{ $experiences->currentPage() }} de {{ min($experiences->lastPage(), $maxPage) }}</span>

                        @if ($experiences->hasMorePages() && $experiences->currentPage() < $maxPage)
                            <flux:button wire:click="goToPage({{ $experiences->currentPage() + 1 }})" wire:loading.attr="disabled">Siguiente</flux:button>
                        @endif
                    </nav>
                @endif
            @endif
        </div>
    </div>

    @if ($compareIds !== [])
        <div role="region" aria-label="Comparación" class="sticky bottom-4 z-10 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-night/10 bg-white/90 p-3 ps-5 shadow-[0_20px_60px_-20px_rgb(12_20_48/0.45)] backdrop-blur dark:border-beam-200 dark:bg-zinc-800">
            <p class="text-sm text-[#334155] dark:text-zinc-200">
                {{ count($compareIds) }} de 3 experiencias elegidas para comparar.
                @if (count($compareIds) < 2)
                    Elegí al menos una más.
                @endif
            </p>
            <div class="flex gap-2">
                <flux:button wire:click="clearCompare" variant="ghost" class="min-h-11">Quitar todas</flux:button>
                @if (count($compareIds) >= 2)
                    <flux:button
                        variant="primary"
                        icon="scale"
                        class="min-h-11"
                        :href="route('community.experiences.compare', ['ids' => implode(',', $compareIds)])"
                        wire:navigate
                    >
                        Comparar
                    </flux:button>
                @endif
            </div>
        </div>
    @endif
</section>
