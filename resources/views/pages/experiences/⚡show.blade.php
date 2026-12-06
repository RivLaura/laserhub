<?php

use App\Actions\Experiences\GetApprovedExperienceDetail;
use App\Models\Experience;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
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
        $this->returnToDashboard = $request->query('from') === 'dashboard';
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

        return $this->view([
            'revision' => $revision,
            'returnUrl' => route($this->returnToDashboard ? 'dashboard' : 'community.experiences.index', $returnQuery),
        ])->title($revision['title'] ?? 'Detalle de experiencia');
    }
};
?>

<section class="mx-auto w-full max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8" aria-labelledby="community-experience-heading">
    <a href="{{ $returnUrl }}" wire:navigate class="inline-flex min-h-11 items-center gap-2 rounded-sm font-semibold text-[#3156A3] hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 dark:text-[#93c5fd]">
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
            $technicalGroups = [
                'Material' => [
                    'Material base' => $revision['material']['name'] ?? null,
                    'Color' => $revision['material_color'],
                    'Variante' => $revision['material_variant'],
                    'Espesor' => $revision['material_thickness'],
                    'Unidad del espesor' => $revision['material_thickness_unit'],
                ],
                'Proceso' => [
                    'Tipo de trabajo' => $revision['work_type']['name'] ?? null,
                    'Tecnología láser' => $revision['laser_technology']['name'] ?? null,
                ],
                'Equipamiento' => [
                    'Máquina' => $revision['machine']['name'] ?? null,
                    'Marca' => $revision['machine']['brand'] ?? null,
                    'Potencia nominal' => $revision['machine']['nominal_power'] ?? null,
                ],
                'Software' => [
                    'Nombre' => $revision['software']['name'] ?? null,
                    'Versión' => $revision['software']['version'] ?? null,
                ],
            ];
        @endphp

        <header class="space-y-2 [overflow-wrap:anywhere]">
            <h1 id="community-experience-heading" class="text-3xl font-bold tracking-tight text-[#172554] sm:text-4xl dark:text-zinc-100">
                {{ $revision['title'] }}
            </h1>
            <p class="text-slate-700 dark:text-zinc-300">
                {{ $revision['material']['name'] ?? 'Material sin especificar' }}
                <span aria-hidden="true"> · </span>
                {{ $revision['work_type']['name'] ?? 'Tipo de trabajo sin especificar' }}
            </p>
        </header>

        <div class="grid gap-6 lg:grid-cols-2">
            <section class="min-w-0 space-y-4" aria-labelledby="community-experience-photos">
                <h2 id="community-experience-photos" class="text-xl font-semibold">Fotografías</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    @forelse ($revision['photos'] as $photo)
                        <figure wire:key="experience-photo-{{ $photo['id'] }}" x-data="{ unavailable: false }" class="grid aspect-[4/3] place-items-center overflow-hidden rounded-xl border border-slate-200 bg-slate-50 dark:border-zinc-700 dark:bg-zinc-900">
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
                    @empty
                        <p class="text-slate-600 dark:text-zinc-300">No se registraron fotografías.</p>
                    @endforelse
                </div>
            </section>

            <section class="min-w-0 space-y-4 [overflow-wrap:anywhere]" aria-labelledby="community-experience-general">
                <h2 id="community-experience-general" class="text-xl font-semibold">Información general</h2>
                @foreach (['description' => 'Descripción', 'result' => 'Resultado', 'observations' => 'Observaciones', 'design_characteristics' => 'Características del diseño'] as $field => $label)
                    <div>
                        <h3 class="font-semibold">{{ $label }}</h3>
                        <p class="whitespace-pre-wrap text-slate-700 dark:text-zinc-300">{{ filled($revision[$field]) ? $revision[$field] : 'Sin especificar' }}</p>
                    </div>
                @endforeach
            </section>
        </div>

        <section class="space-y-4 rounded-xl border border-slate-200 bg-slate-50 p-4 [overflow-wrap:anywhere] sm:p-6 dark:border-zinc-700 dark:bg-zinc-900" aria-labelledby="community-experience-technical">
            <h2 id="community-experience-technical" class="text-xl font-semibold">Información técnica</h2>
            <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($technicalGroups as $group => $fields)
                    <div class="min-w-0 space-y-2">
                        <h3 class="font-semibold">{{ $group }}</h3>
                        <dl class="space-y-2 text-sm">
                            @foreach ($fields as $label => $value)
                                <div>
                                    <dt class="text-slate-600 dark:text-zinc-300">{{ $label }}</dt>
                                    <dd>{{ filled($value) ? $value : 'Sin especificar' }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>
                @endforeach
            </div>
        </section>

        <details class="rounded-xl border border-slate-200 p-4 [overflow-wrap:anywhere] dark:border-zinc-700">
            <summary class="cursor-pointer rounded-sm font-semibold focus-visible:outline-2 focus-visible:outline-offset-2"><h2 class="inline text-xl">Parámetros técnicos</h2></summary>
            <dl class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @forelse ($revision['technical_parameters'] as $parameter)
                    <div wire:key="technical-parameter-{{ $parameter['id'] }}" class="min-w-0 rounded-lg bg-slate-50 p-3 dark:bg-zinc-900">
                        <dt class="font-semibold">{{ $parameter['name'] }}</dt>
                        <dd>{{ $formatParameter($parameter) }}</dd>
                        @if (filled($parameter['observation']))
                            <dd class="whitespace-pre-wrap text-sm text-slate-600 dark:text-zinc-300">{{ $parameter['observation'] }}</dd>
                        @endif
                    </div>
                @empty
                    <div class="col-span-full"><dt class="sr-only">Estado</dt><dd>No se registraron parámetros técnicos.</dd></div>
                @endforelse
            </dl>
        </details>

        <details class="rounded-xl border border-slate-200 p-4 [overflow-wrap:anywhere] dark:border-zinc-700">
            <summary class="cursor-pointer rounded-sm font-semibold focus-visible:outline-2 focus-visible:outline-offset-2"><h2 class="inline text-xl">Configuraciones Hatch</h2></summary>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                @forelse ($revision['hatch_configurations'] as $configuration)
                    <section wire:key="hatch-configuration-{{ $configuration['id'] }}" class="min-w-0 space-y-2 rounded-lg bg-slate-50 p-3 dark:bg-zinc-900">
                        <h3 class="font-semibold">{{ $configuration['name'] }}</h3>
                        @if (filled($configuration['observation']))
                            <p class="whitespace-pre-wrap text-sm text-slate-600 dark:text-zinc-300">{{ $configuration['observation'] }}</p>
                        @endif
                        <dl class="space-y-2">
                            @forelse ($configuration['parameters'] as $parameter)
                                <div wire:key="hatch-parameter-{{ $parameter['id'] }}">
                                    <dt class="text-sm text-slate-600 dark:text-zinc-300">{{ $parameter['name'] }}</dt>
                                    <dd>{{ $formatParameter($parameter) }}</dd>
                                </div>
                            @empty
                                <div><dt class="sr-only">Estado</dt><dd>No se registraron parámetros para esta configuración.</dd></div>
                            @endforelse
                        </dl>
                    </section>
                @empty
                    <p>No se registraron configuraciones Hatch.</p>
                @endforelse
            </div>
        </details>
    @endif
</section>
