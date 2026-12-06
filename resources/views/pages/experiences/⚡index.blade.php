<?php

use App\Actions\Experiences\ListApprovedExperiences;
use App\Actions\Experiences\ListCommunityFilterOptions;
use App\Models\Experience;
use App\Models\Photo;
use App\Models\User;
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
    }

    public function updated(string $property): void
    {
        if (in_array(explode('.', $property)[0], ['search', 'materialId', 'workTypeId'], true)) {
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
        $this->reset('materialId', 'workTypeId', 'page');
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

        if ($options !== null && ! $invalidPage && $searchError === '' && $materialError === '' && $workTypeError === '') {
            try {
                $experiences = app(ListApprovedExperiences::class)->execute(
                    title: $title,
                    materialId: $materialId,
                    workTypeId: $workTypeId,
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
            'hasFilters' => $materialId !== null || $workTypeId !== null,
            'canClearFilters' => ! in_array($this->materialId, ['', null], true)
                || ! in_array($this->workTypeId, ['', null], true),
            'detailQuery' => array_filter([
                'search' => $title,
                'material_id' => $materialId,
                'work_type_id' => $workTypeId,
                'from' => $this->embedded ? 'dashboard' : null,
            ], static fn (mixed $value): bool => $value !== null),
        ])->title('Explorador de experiencias');
    }
};
?>

<section class="mx-auto w-full max-w-[100rem] space-y-5 {{ $embedded ? '' : 'px-3 py-5 sm:px-6 sm:py-6' }}" aria-labelledby="community-experiences-heading">
    <header class="space-y-2">
        <h1 id="community-experiences-heading" class="text-3xl font-bold tracking-tight text-[#172554] sm:text-4xl dark:text-zinc-100">
            Explorador de experiencias
        </h1>
        <p class="text-lg text-[#334155] dark:text-zinc-300">
            Consultá experiencias compartidas por la comunidad.
        </p>
    </header>

    <div
        x-data="{ showFilters: @js($materialError !== '' || $workTypeError !== '') }"
        class="grid min-w-0 items-start gap-x-5 gap-y-4 lg:grid-cols-[minmax(0,1fr)_12rem] lg:grid-rows-[auto_1fr]"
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
                        class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-slate-300 px-3 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-[#8050C7] lg:hidden dark:border-zinc-600"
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
                class="min-w-0 space-y-4 rounded-lg bg-slate-100 p-4 max-lg:[&[x-cloak]]:hidden lg:col-start-2 lg:row-span-2 lg:row-start-1 dark:bg-zinc-800"
            >
                <h2 id="community-filter-heading" class="font-bold">Filtros</h2>
                <div class="min-w-0 space-y-2">
                    <flux:select
                        wire:model.live="materialId"
                        label="Material base"
                        :aria-invalid="$materialError !== '' ? 'true' : null"
                        :aria-describedby="$materialError !== '' ? 'community-material-error' : null"
                    >
                        <flux:select.option value="">{{ __('experiences.community_filter_all_materials') }}</flux:select.option>
                        @foreach ($options['materials'] as $material)
                            <flux:select.option value="{{ $material['id'] }}">{{ $material['name'] }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    @if ($materialError !== '')
                        <p id="community-material-error" role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $materialError }}</p>
                    @endif
                </div>

                <div class="min-w-0 space-y-2">
                    <flux:select
                        wire:model.live="workTypeId"
                        :label="__('experiences.community_filter_work_type')"
                        :aria-invalid="$workTypeError !== '' ? 'true' : null"
                        :aria-describedby="$workTypeError !== '' ? 'community-work-type-error' : null"
                    >
                        <flux:select.option value="">{{ __('experiences.community_filter_all_work_types') }}</flux:select.option>
                        @foreach ($options['work_types'] as $workType)
                            <flux:select.option value="{{ $workType['id'] }}">{{ $workType['name'] }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    @if ($workTypeError !== '')
                        <p id="community-work-type-error" role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $workTypeError }}</p>
                    @endif
                </div>

                @if ($canClearFilters)
                    <flux:button wire:click="clearFilters" wire:loading.attr="disabled" icon="x-mark" class="min-h-11 w-full">
                        {{ __('experiences.community_filter_clear') }}
                    </flux:button>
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
                <div class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,15rem),1fr))] gap-4">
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
                        />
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
</section>
