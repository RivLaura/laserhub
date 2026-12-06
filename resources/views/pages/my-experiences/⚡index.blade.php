<?php

use App\Actions\Experiences\ListOwnExperiences;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/*
 * SCRUM-216 — "Mis experiencias": listado de las experiencias propias.
 * Los datos y la autorización son de ListOwnExperiences (correo verificado + experiences.update-own; si falta,
 * la AuthorizationException llega sin capturar y Laravel responde 403, como en ⚡create y ⚡edit). La Action
 * valida los filtros: si no son válidos, su ValidationException se muestra bajo el filtro y no se lista nada.
 * La página la toma la Action del resolver de Laravel, que WithPagination conecta con la página del componente.
 * La acción "Editar" depende solo de la bandera can_edit del backend, nunca del status.
 * Las propiedades son mixed (como en el listado comunitario) para que un valor raro en la URL no rompa la
 * hidratación: el tipo lo valida la Action.
 */
new #[Title('Mis experiencias')] class extends Component
{
    use WithPagination;

    private const int PER_PAGE = 15;

    #[Url(except: '')]
    public mixed $status = '';

    #[Url(except: '')]
    public mixed $search = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('status', 'search');
        $this->resetPage();
    }

    public function render()
    {
        $experiences = null;

        // "Todos" llega como cadena vacía: para la Action, sin filtro es null.
        $filters = [
            'status' => $this->status === '' ? null : $this->status,
            'search' => $this->search === '' ? null : $this->search,
            'per_page' => self::PER_PAGE,
        ];

        try {
            $experiences = app(ListOwnExperiences::class)->execute($this->user(), $filters);
            $this->resetErrorBag(['status', 'search']);
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->errors());
        }

        $hasFilters = $this->status !== '' || (is_string($this->search) && trim($this->search) !== '');

        return $this->view([
            'experiences' => $experiences,
            'hasFilters' => $hasFilters,
        ]);
    }

    private function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}; ?>

<div class="w-full min-w-0">
    @php
        $formatDate = static fn (mixed $date): string => \Illuminate\Support\Carbon::parse($date)
            ->timezone(config('app.timezone'))->format('d/m/Y');
        $isoDate = static fn (mixed $date): string => \Illuminate\Support\Carbon::parse($date)->toIso8601String();
    @endphp

    <header class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0 space-y-2">
            <h1 class="text-[1.75rem] font-bold leading-tight tracking-tight text-[#172554] sm:text-[2rem] dark:text-zinc-100">
                {{ __('Mis experiencias') }}
            </h1>
            <p class="text-base leading-relaxed text-[#334155] dark:text-zinc-300">
                {{ __('Tus experiencias, con su estado y la versión vigente.') }}
            </p>
        </div>

        @can('create', \App\Models\Experience::class)
            <flux:button
                :href="route('my-experiences.create')"
                wire:navigate
                icon="plus"
                variant="primary"
                class="min-h-11 w-full shrink-0 sm:w-auto [--color-accent:#3156A3] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:focus-visible:outline-[#C4B5FD]"
            >
                {{ __('Publicar experiencia') }}
            </flux:button>
        @endcan
    </header>

    @if (session('my-experience-notice') === 'deleted')
        <div
            role="status"
            tabindex="0"
            data-experience-deleted
            class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm text-emerald-900 focus-visible:outline-2 focus-visible:outline-offset-2 dark:border-emerald-700/60 dark:bg-emerald-950/40 dark:text-emerald-200"
        >
            {{ __('La experiencia se eliminó correctamente.') }}
        </div>
    @endif

    <div class="mb-6 grid min-w-0 items-end gap-4 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]" data-filters>
        <flux:input
            wire:model.live.debounce.350ms="search"
            :label="__('Buscar por título')"
            type="search"
            icon="magnifying-glass"
            maxlength="100"
        />

        <flux:select wire:model.live="status" :label="__('Estado')">
            <flux:select.option value="">{{ __('Todos') }}</flux:select.option>
            <flux:select.option value="pending">{{ __('Pendiente (borrador o en revisión)') }}</flux:select.option>
            <flux:select.option value="approved">{{ __('Aprobada') }}</flux:select.option>
            <flux:select.option value="rejected">{{ __('Rechazada') }}</flux:select.option>
        </flux:select>
    </div>

    <p wire:loading.delay role="status" class="mb-4 text-sm text-[#475569] dark:text-zinc-300">
        {{ __('Cargando experiencias…') }}
    </p>

    @if ($experiences !== null)
        @if ($experiences->total() === 0)
            @if ($hasFilters)
                <div data-empty-filtered class="rounded-xl border border-slate-200 bg-white px-5 py-7 text-center dark:border-zinc-700 dark:bg-zinc-800">
                    <p class="text-[#334155] dark:text-zinc-300">{{ __('No hay experiencias que coincidan con los filtros.') }}</p>

                    <flux:button wire:click="clearFilters" wire:loading.attr="disabled" class="mt-4 min-h-11 w-full sm:w-auto">
                        {{ __('Limpiar filtros') }}
                    </flux:button>
                </div>
            @else
                <div data-empty class="rounded-xl border border-slate-200 bg-white px-5 py-7 text-center dark:border-zinc-700 dark:bg-zinc-800">
                    <p class="text-[#334155] dark:text-zinc-300">{{ __('Todavía no tenés experiencias.') }}</p>

                    @can('create', \App\Models\Experience::class)
                        <flux:button :href="route('my-experiences.create')" wire:navigate class="mt-4 min-h-11 w-full sm:w-auto">
                            {{ __('Publicar experiencia') }}
                        </flux:button>
                    @endcan
                </div>
            @endif
        @else
            <ul class="grid gap-4" data-experience-list>
                @foreach ($experiences->items() as $experience)
                    @php
                        $revision = $experience['latest_revision'];
                        $rejection = $experience['latest_rejection'];
                        $rejectionUrl = $rejection === null ? null : route('my-experiences.show', ['experience' => $experience['id'], 'revision' => $rejection['revision_id']]);
                        $title = $revision['title'] ?? __('Sin título');
                    @endphp

                    <li wire:key="my-experience-{{ $experience['id'] }}" data-experience-id="{{ $experience['id'] }}">
                        <article class="grid min-w-0 gap-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-5 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-start dark:border-zinc-700 dark:bg-zinc-800">
                            <div class="min-w-0 space-y-2">
                                <h2 class="text-lg font-bold leading-snug text-[#172554] [overflow-wrap:anywhere] dark:text-zinc-100">
                                    {{ $title }}
                                </h2>

                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-[#475569] dark:text-zinc-400">
                                    <x-experience-status-badge
                                        :status="$experience['status']"
                                        :submitted="($revision['submitted_at'] ?? null) !== null"
                                    />

                                    @if ($revision !== null)
                                        <span data-version="{{ $revision['version_number'] }}">{{ __('Versión') }} {{ $revision['version_number'] }} · {{ __('vigente') }}</span>
                                    @endif

                                    <span>
                                        {{ __('Creada el') }}
                                        <time datetime="{{ $isoDate($experience['created_at']) }}">{{ $formatDate($experience['created_at']) }}</time>
                                    </span>

                                    <span>
                                        {{ __('Actualizada el') }}
                                        <time datetime="{{ $isoDate($experience['updated_at']) }}">{{ $formatDate($experience['updated_at']) }}</time>
                                    </span>
                                </div>

                                @if ($experience['status'] === \App\Models\Experience::STATUS_REJECTED && $experience['can_edit'] && $rejection !== null && $revision !== null && $rejection['revision_id'] !== $revision['id'])
                                    <p data-correction-in-progress class="text-sm font-semibold text-[#172554] dark:text-zinc-100">
                                        {{ __('Corrección en preparación') }}
                                    </p>
                                @endif

                                @if ($rejection !== null)
                                    <div data-rejected-revision="{{ $rejection['revision_id'] }}" data-decision="{{ $rejection['decision'] }}" class="space-y-2 rounded-lg border border-slate-200 px-4 py-3 text-sm text-[#334155] [overflow-wrap:anywhere] dark:border-zinc-700 dark:text-zinc-300">
                                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                            <a href="{{ $rejectionUrl }}" class="inline-flex min-h-11 items-center font-semibold text-[#3156A3] underline underline-offset-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-[#93c5fd]">
                                                {{ __('Versión :version rechazada', ['version' => $rejection['version_number']]) }}
                                            </a>
                                            <time datetime="{{ $isoDate($rejection['reviewed_at']) }}">{{ $formatDate($rejection['reviewed_at']) }}</time>
                                        </div>

                                        @if (filled($rejection['reason']) || filled($rejection['observation']))
                                            <dl class="space-y-3">
                                                @if (filled($rejection['reason']))
                                                    <div data-rejection-reason>
                                                        <dt class="font-semibold">{{ __('Motivo del rechazo') }}</dt>
                                                        <dd class="whitespace-pre-wrap">{{ $rejection['reason'] }}</dd>
                                                    </div>
                                                @endif
                                                @if (filled($rejection['observation']))
                                                    <div data-rejection-observation>
                                                        <dt class="font-semibold">{{ __('Observaciones de moderación') }}</dt>
                                                        <dd class="whitespace-pre-wrap">{{ $rejection['observation'] }}</dd>
                                                    </div>
                                                @endif
                                            </dl>
                                        @endif
                                    </div>
                                @endif
                            </div>

                            <div class="flex min-w-0 flex-col gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:flex-wrap lg:max-w-72 lg:justify-end lg:border-t-0 lg:pt-0 dark:border-zinc-700">
                                <flux:button
                                    :href="route('my-experiences.show', ['experience' => $experience['id']])"
                                    wire:navigate
                                    icon="eye"
                                    data-action="view"
                                    class="min-h-11 w-full sm:w-auto"
                                >
                                    {{ __('Ver') }}<span class="sr-only">: {{ $title }}</span>
                                </flux:button>

                                @if ($experience['can_edit'])
                                    <flux:button
                                        :href="route('my-experiences.edit', ['experience' => $experience['id']])"
                                        wire:navigate
                                        icon="pencil-square"
                                        data-action="edit"
                                        class="min-h-11 w-full sm:w-auto"
                                    >
                                        {{ __('Editar') }}<span class="sr-only">: {{ $title }}</span>
                                    </flux:button>
                                @endif

                                @if ($experience['can_create_correction'] && $revision !== null && $rejection !== null && $rejection['revision_id'] === $revision['id'])
                                    <flux:button
                                        :href="$rejectionUrl.'#corregir'"
                                        data-action="correct"
                                        class="min-h-11 w-full sm:w-auto"
                                    >
                                        {{ __('Corregir') }}<span class="sr-only">: {{ $title }}</span>
                                    </flux:button>
                                @endif

                                @if ($experience['can_start_new_revision'] && $revision !== null)
                                    <flux:button
                                        :href="route('my-experiences.show', ['experience' => $experience['id'], 'revision' => $revision['id']]).'#nueva-version'"
                                        wire:navigate
                                        data-action="version"
                                        class="min-h-11 w-full sm:w-auto"
                                    >
                                        {{ __('Generar nueva versión') }}<span class="sr-only">: {{ $title }}</span>
                                    </flux:button>
                                @endif
                            </div>
                        </article>
                    </li>
                @endforeach
            </ul>

            @if ($experiences->hasPages())
                <nav aria-label="{{ __('Paginación de mis experiencias') }}" class="mt-6 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center" data-pagination>
                    @unless ($experiences->onFirstPage())
                        <flux:button wire:click="previousPage" wire:loading.attr="disabled" data-page-action="previous" class="min-h-11 w-full sm:w-auto">
                            {{ __('Anterior') }}
                        </flux:button>
                    @endunless

                    <span class="text-sm text-[#475569] dark:text-zinc-300" data-current-page="{{ $experiences->currentPage() }}">
                        {{ __('Página') }} {{ $experiences->currentPage() }} {{ __('de') }} {{ $experiences->lastPage() }}
                    </span>

                    @if ($experiences->hasMorePages())
                        <flux:button wire:click="nextPage" wire:loading.attr="disabled" data-page-action="next" class="min-h-11 w-full sm:w-auto">
                            {{ __('Siguiente') }}
                        </flux:button>
                    @endif
                </nav>
            @endif
        @endif
    @endif
</div>
