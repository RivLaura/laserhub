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

<section class="mx-auto w-full max-w-[88rem] {{ $embedded ? '' : 'px-5 pt-8 sm:px-8 sm:pt-12' }}" aria-labelledby="community-experiences-heading">
    {{-- El título queda como hijo directo del encabezado: los tests ubican la sección por esa ruta. --}}
    <header class="grid items-end gap-x-8 gap-y-3 pb-8 sm:grid-cols-[minmax(0,1fr)_auto]">
        <h1 id="community-experiences-heading" class="font-display text-[clamp(2rem,4.6vw,3.75rem)] leading-[0.98] font-extrabold text-grafito sm:col-span-2 dark:text-zinc-100">
            Explorador de experiencias
        </h1>
        <p class="text-lg text-grafito-700 dark:text-zinc-300">
            Consultá experiencias compartidas por la comunidad.
        </p>

        @if ($experiences !== null && $experiences->total() > 0)
            <p class="text-sm text-grafito-500 tabular-nums sm:justify-self-end dark:text-zinc-400">
                <span class="font-display text-2xl font-bold text-grafito dark:text-zinc-100">{{ number_format($experiences->total(), 0, ',', '.') }}</span>
                {{ $experiences->total() === 1 ? 'experiencia publicada' : 'experiencias publicadas' }}
            </p>
        @endif
    </header>

    {{-- Material: el muestrario de la portada, en chico. Cada muestra es una opción del filtro. --}}
    @if ($options !== null)
        <fieldset class="min-w-0" @if ($materialError !== '') aria-describedby="community-material-error" @endif>
            <legend class="mb-3 text-sm font-semibold text-grafito dark:text-zinc-100">{{ __('experiences.community_filter_material') }}</legend>
            <div class="honeycomb -mx-5 overflow-x-auto px-5 py-3 sm:mx-0 sm:rounded-[10px] sm:px-3 dark:bg-zinc-800 dark:bg-none">
                <ul role="list" class="flex w-max gap-2.5 2xl:w-full">
                    @foreach (collect([['id' => '', 'name' => __('experiences.community_filter_all_materials')]])->concat($options['materials']) as $choice)
                        @php
                            $swatch = 'images/landing/materiales/'.\Illuminate\Support\Str::slug($choice['name']).'.webp';
                            $hasSwatch = $choice['id'] !== '' && file_exists(public_path($swatch));
                        @endphp
                        <li wire:key="material-{{ $choice['id'] === '' ? 'all' : $choice['id'] }}" class="2xl:min-w-0 2xl:flex-1">
                            <label class="group relative block cursor-pointer">
                                <input
                                    type="radio"
                                    name="materialId"
                                    value="{{ $choice['id'] }}"
                                    wire:model.live="materialId"
                                    @if ($materialError !== '') aria-invalid="true" @endif
                                    class="peer sr-only"
                                >
                                <span class="relative isolate flex h-[5.5rem] w-[6.5rem] flex-col 2xl:w-full justify-end overflow-hidden rounded-[4px] bg-grafito p-2 text-white shadow-[0_2px_0_rgb(28_33_38/0.2),0_8px_14px_-8px_rgb(28_33_38/0.5)] transition-transform duration-200 group-hover:-translate-y-0.5 peer-checked:ring-3 peer-checked:ring-ventana peer-checked:ring-offset-2 peer-checked:ring-offset-aluminio peer-focus-visible:outline-3 peer-focus-visible:outline-offset-4 peer-focus-visible:outline-ventana motion-reduce:transition-none">
                                    @if ($hasSwatch)
                                        <img src="{{ asset($swatch) }}" alt="" width="640" height="480" loading="lazy" class="absolute inset-0 -z-10 size-full object-cover">
                                        <span aria-hidden="true" class="absolute inset-0 -z-10 bg-gradient-to-t from-grafito/85 via-grafito/20 to-transparent"></span>
                                    @endif
                                    <span @class(['text-[0.8125rem] leading-tight font-semibold', 'font-normal text-white/85' => $choice['id'] === ''])>{{ $choice['name'] }}</span>
                                </span>
                            </label>
                        </li>
                    @endforeach
                </ul>
            </div>
            @if ($materialError !== '')
                <p id="community-material-error" role="alert" class="mt-2 text-sm text-red-700 dark:text-red-300">{{ $materialError }}</p>
            @endif
        </fieldset>
    @endif

    <div
        x-data="{ showFilters: @js($rangeErrors !== [] || $activeRanges > 0) }"
        class="mt-6 min-w-0"
    >
        <div class="flex flex-wrap items-center gap-x-4 gap-y-3 border-b-2 border-grafito pb-4 dark:border-zinc-600">
            @if ($options !== null)
                <fieldset class="min-w-0" @if ($workTypeError !== '') aria-describedby="community-work-type-error" @endif>
                    <legend class="sr-only">{{ __('experiences.community_filter_work_type') }}</legend>
                    <div class="flex flex-wrap gap-1 rounded-[8px] bg-aluminio-100 p-1 dark:bg-zinc-800">
                        @foreach (collect([['id' => '', 'name' => __('experiences.community_filter_all_work_types')]])->concat($options['work_types']) as $choice)
                            <label wire:key="work-type-{{ $choice['id'] === '' ? 'all' : $choice['id'] }}" class="relative cursor-pointer">
                                <input
                                    type="radio"
                                    name="workTypeId"
                                    value="{{ $choice['id'] }}"
                                    wire:model.live="workTypeId"
                                    @if ($workTypeError !== '') aria-invalid="true" @endif
                                    class="peer sr-only"
                                >
                                <span class="flex min-h-10 items-center rounded-[6px] px-3.5 text-sm font-medium text-grafito-700 transition-colors hover:text-grafito peer-checked:bg-grafito peer-checked:text-white peer-focus-visible:outline-3 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-ventana dark:text-zinc-300 dark:peer-checked:bg-zinc-100 dark:peer-checked:text-zinc-900">{{ $choice['name'] }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endif

            <div class="flex min-w-[min(100%,16rem)] flex-1 items-center gap-2">
                <div class="min-w-0 flex-1">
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
                    <flux:button wire:click="clearSearch" wire:loading.attr="disabled" icon="x-mark" class="min-h-10">
                        {{ __('experiences.community_search_clear') }}
                    </flux:button>
                @endif
            </div>

            @if ($options !== null)
                <button
                    type="button"
                    aria-controls="community-filter-panel"
                    x-bind:aria-expanded="showFilters.toString()"
                    x-on:click="showFilters = !showFilters"
                    class="inline-flex min-h-10 items-center justify-center gap-2 rounded-[6px] px-3.5 text-sm font-semibold text-grafito shadow-[inset_0_0_0_1px_rgb(28_33_38/0.2)] hover:bg-white focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-ventana aria-expanded:bg-grafito aria-expanded:text-white dark:text-zinc-100 dark:shadow-[inset_0_0_0_1px_rgb(255_255_255/0.2)]"
                >
                    <flux:icon.adjustments-horizontal class="size-4" aria-hidden="true" />
                    {{ __('experiences.community_filter_parameters') }}
                    @if ($activeRanges > 0)
                        <span class="grid size-5 place-items-center rounded-full bg-ventana text-xs font-bold text-grafito tabular-nums">{{ $activeRanges }}</span>
                    @endif
                </button>
            @endif
        </div>

        @if ($searchError !== '')
            <p id="community-search-error" role="alert" class="mt-2 text-sm text-red-700 dark:text-red-300">{{ $searchError }}</p>
        @endif
        @if ($workTypeError !== '')
            <p id="community-work-type-error" role="alert" class="mt-2 text-sm text-red-700 dark:text-red-300">{{ $workTypeError }}</p>
        @endif

        @if ($options !== null)
            {{-- v1.2: filtros por rango sobre los parámetros reconocidos, en una placa desplegable. --}}
            <div
                id="community-filter-panel"
                role="group"
                aria-labelledby="community-filter-heading"
                x-show="showFilters"
                x-cloak
                class="plate mt-4 rounded-[10px] p-5 dark:bg-zinc-800"
            >
                <h2 id="community-filter-heading" class="sr-only">{{ __('experiences.community_filter_parameters') }}</h2>
                <div class="grid gap-x-6 gap-y-5 sm:grid-cols-2 lg:grid-cols-5">
                    @foreach (\App\Support\LaserParameters\ParameterKind::cases() as $kind)
                        @php
                            $rangeError = $rangeErrors[$kind->value] ?? '';
                            $unitLabel = $kind === \App\Support\LaserParameters\ParameterKind::Power
                                ? $selectedPowerUnit
                                : $kind->canonicalUnits()[0];
                        @endphp
                        <fieldset
                            class="min-w-0 space-y-1.5"
                            aria-describedby="community-range-{{ $kind->value }}-hint{{ $rangeError !== '' ? ' community-range-'.$kind->value.'-error' : '' }}"
                        >
                            <legend class="text-sm font-semibold text-grafito dark:text-zinc-200">
                                {{ $kind->label() }}@if ($unitLabel !== '') <span class="font-normal text-grafito-500">({{ $unitLabel }})</span>@endif
                            </legend>

                            @if ($kind === \App\Support\LaserParameters\ParameterKind::Power)
                                <div class="flex gap-3 text-sm text-grafito-700 dark:text-zinc-300">
                                    @foreach (['%', 'W'] as $choice)
                                        <label class="flex min-h-8 cursor-pointer items-center gap-1.5">
                                            <input type="radio" name="powerUnit" value="{{ $choice }}" wire:model.live="powerUnit" class="size-4 accent-grafito dark:accent-zinc-100">
                                            {{ $choice }}
                                        </label>
                                    @endforeach
                                </div>
                            @endif

                            <div class="grid grid-cols-2 gap-2">
                                @foreach (['min' => 'Mín.', 'max' => 'Máx.'] as $bound => $boundLabel)
                                    <label class="text-xs text-grafito-500 dark:text-zinc-400">
                                        {{ $boundLabel }}
                                        <input
                                            type="text"
                                            inputmode="decimal"
                                            autocomplete="off"
                                            wire:model.live.debounce.500ms="ranges.{{ $kind->value }}.{{ $bound }}"
                                            @if ($rangeError !== '') aria-invalid="true" @endif
                                            class="mt-0.5 block min-h-9 w-full rounded-[6px] border border-grafito/20 bg-white px-2 text-sm text-grafito tabular-nums focus-visible:outline-3 focus-visible:outline-ventana dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-100"
                                        >
                                    </label>
                                @endforeach
                            </div>

                            <p id="community-range-{{ $kind->value }}-hint" class="text-xs text-grafito-500 dark:text-zinc-400">{{ $kind->hint() }}</p>

                            @if ($rangeError !== '')
                                <p id="community-range-{{ $kind->value }}-error" role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $rangeError }}</p>
                            @endif
                        </fieldset>
                    @endforeach
                </div>
            </div>

            @if ($canClearFilters)
                <div class="mt-3 flex justify-end">
                    <button
                        type="button"
                        wire:click="clearFilters"
                        wire:loading.attr="disabled"
                        class="inline-flex min-h-10 items-center gap-2 rounded-[6px] px-2 text-sm font-semibold text-grafito underline decoration-ventana decoration-2 underline-offset-4 hover:decoration-4 focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-ventana disabled:opacity-60 dark:text-zinc-100"
                    >
                        {{ __('experiences.community_filter_clear') }}
                    </button>
                </div>
            @endif
        @endif

        <div class="min-w-0 pt-2">
            <p wire:loading.delay role="status" class="py-3 text-sm text-grafito-500 dark:text-zinc-300">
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
                <div>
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
                                class="inline-flex min-h-9 items-center gap-1.5 rounded-[6px] px-3 text-sm font-semibold transition-colors focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-ventana disabled:cursor-not-allowed disabled:opacity-50 {{ $selectedForCompare ? 'bg-ventana text-grafito' : 'text-grafito-700 shadow-[inset_0_0_0_1px_rgb(28_33_38/0.18)] hover:bg-white dark:text-zinc-200 dark:shadow-[inset_0_0_0_1px_rgb(255_255_255/0.2)] dark:hover:bg-zinc-700' }}"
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

                        <span class="text-sm text-grafito-500 dark:text-zinc-300">Página {{ $experiences->currentPage() }} de {{ min($experiences->lastPage(), $maxPage) }}</span>

                        @if ($experiences->hasMorePages() && $experiences->currentPage() < $maxPage)
                            <flux:button wire:click="goToPage({{ $experiences->currentPage() + 1 }})" wire:loading.attr="disabled">Siguiente</flux:button>
                        @endif
                    </nav>
                @endif
            @endif
        </div>
    </div>

    @if ($compareIds !== [])
        <div role="region" aria-label="Comparación" class="sticky bottom-4 z-10 mt-6 flex flex-wrap items-center justify-between gap-3 rounded-[10px] bg-grafito p-3 ps-5 text-white shadow-[0_20px_50px_-20px_rgb(28_33_38/0.7)] dark:bg-zinc-800">
            <p class="text-sm text-white/85">
                {{ count($compareIds) }} de 3 experiencias elegidas para comparar.
                @if (count($compareIds) < 2)
                    Elegí al menos una más.
                @endif
            </p>
            <div class="flex gap-2">
                <flux:button wire:click="clearCompare" variant="ghost" class="min-h-11 text-white! hover:bg-white/10!">Quitar todas</flux:button>
                @if (count($compareIds) >= 2)
                    <flux:button
                        variant="primary"
                        icon="scale"
                        class="min-h-11 bg-ventana! text-grafito! hover:bg-[#FF6F30]!"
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
