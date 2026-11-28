<?php

use App\Actions\Experiences\ListApprovedExperiences;
use App\Models\Experience;
use App\Models\Photo;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Livewire\Component;

new class extends Component
{
    private const int MAX_PAGE = 10_000;

    public mixed $page = 1;

    public function boot(): void
    {
        Gate::authorize('viewAny', Experience::class);
    }

    public function mount(Request $request): void
    {
        $this->page = ($request->query() + ['page' => 1])['page'];
    }

    public function goToPage(mixed $page): void
    {
        $this->page = $page;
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

        if (! $invalidPage) {
            try {
                $experiences = app(ListApprovedExperiences::class)->execute()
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
        ])->title('Explorar experiencias');
    }
};
?>

<section class="mx-auto w-full max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8" aria-labelledby="community-experiences-heading">
    <header class="space-y-2">
        <h1 id="community-experiences-heading" class="text-3xl font-bold tracking-tight text-[#172554] sm:text-4xl dark:text-zinc-100">
            Explorar experiencias
        </h1>
        <p class="text-lg text-[#334155] dark:text-zinc-300">
            Descubrí los trabajos compartidos por la comunidad.
        </p>
    </header>

    <p wire:loading.delay role="status" class="text-sm text-[#475569] dark:text-zinc-300">
        Cargando experiencias…
    </p>

    @if ($invalidPage)
        <div class="space-y-3">
            <p role="alert">Ingresá un número de página entero entre 1 y {{ $maxPage }}.</p>
            <flux:button wire:click="goToPage(1)" wire:loading.attr="disabled">Ir a la primera página</flux:button>
        </div>
    @elseif ($queryFailed)
        <div class="space-y-3">
            <p role="alert">No pudimos cargar las experiencias.</p>
            <flux:button wire:click="$refresh" wire:loading.attr="disabled">Reintentar</flux:button>
        </div>
    @elseif ($experiences->isEmpty())
        @if ($experiences->currentPage() > 1 || $experiences->total() > 0)
            <div class="space-y-3">
                <p>No hay experiencias para mostrar en esta página.</p>
                <flux:button wire:click="goToPage(1)" wire:loading.attr="disabled">Volver a la primera página</flux:button>
            </div>
        @else
            <p>Todavía no hay experiencias publicadas por la comunidad.</p>
        @endif
    @else
        <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($experiences as $experience)
                @php
                    $revision = $experience->latestRevision;
                    $cover = $covers->get($revision->id);
                @endphp

                <x-experience-card
                    wire:key="experience-{{ $experience->id }}"
                    :href="route('community.experiences.show', ['experience' => $experience->id, 'page' => $experiences->currentPage()])"
                    :title="$revision->title"
                    :material="$revision->material?->name"
                    :work-type="$revision->workType?->name"
                    :image="$cover ? route('experience-photos.show', $cover) : null"
                    :image-alt="$cover ? (filled($cover->alt_text) ? $cover->alt_text : 'Fotografía de '.$revision->title) : ''"
                />
            @endforeach
        </div>

        @if ($experiences->lastPage() > 1 || ! $experiences->onFirstPage())
            <nav aria-label="Paginación de experiencias" class="flex flex-wrap items-center gap-3">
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
</section>
