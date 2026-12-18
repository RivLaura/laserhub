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
            'counts' => app(ListOwnExperiences::class)->statusCounts($this->user()),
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
            ->timezone(config('app.display_timezone'))->format('d/m/Y');
        $isoDate = static fn (mixed $date): string => \Illuminate\Support\Carbon::parse($date)->toIso8601String();
    @endphp

    <header class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0 space-y-2">
            <h1 class="font-display text-4xl leading-none font-extrabold tracking-[-0.03em] text-night [font-stretch:75%]! sm:text-[2.75rem] dark:text-zinc-100">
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
                class="min-h-11 w-full shrink-0 sm:w-auto [--color-accent:var(--color-night)] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:focus-visible:outline-beam-200"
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

    @php
        $statusTabs = [
            '' => [__('Todas'), $counts['all']],
            \App\Actions\Experiences\ListOwnExperiences::FILTER_DRAFT => [__('Borradores'), $counts['draft']],
            \App\Actions\Experiences\ListOwnExperiences::FILTER_IN_REVIEW => [__('En revisión'), $counts['in_review']],
            \App\Models\Experience::STATUS_APPROVED => [__('Publicadas'), $counts['approved']],
            \App\Models\Experience::STATUS_REJECTED => [__('Rechazadas'), $counts['rejected']],
        ];
    @endphp

    <div class="mb-6 flex min-w-0 flex-col gap-4 lg:flex-row lg:items-center" data-filters>
        <div class="min-w-0">
            <div role="group" aria-label="{{ __('Filtrar por estado') }}" class="flex flex-wrap gap-2" data-status-tabs>
                @foreach ($statusTabs as $value => [$label, $total])
                    @php
                        $selected = is_string($status) && $status === (string) $value;
                    @endphp
                    <button
                        type="button"
                        wire:click="$set('status', '{{ $value }}')"
                        aria-pressed="{{ $selected ? 'true' : 'false' }}"
                        data-status-tab="{{ $value === '' ? 'all' : $value }}"
                        @class([
                            'inline-flex min-h-10 items-center gap-2 rounded-full border px-4 text-sm font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:focus-visible:outline-beam-200',
                            'border-beam bg-beam-100 text-beam-800 dark:border-beam-200/60 dark:bg-beam/25 dark:text-beam-200' => $selected,
                            'border-slate-200 bg-white text-[#334155] hover:border-beam/50 hover:bg-[#F7F4FD] dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700' => ! $selected,
                        ])
                    >
                        {{ $label }}
                        <span @class([
                            'rounded-full px-1.5 text-xs',
                            'bg-white/70 dark:bg-zinc-900/40' => $selected,
                            'bg-slate-100 text-[#475569] dark:bg-zinc-700 dark:text-zinc-300' => ! $selected,
                        ])>{{ $total }}</span>
                    </button>
                @endforeach
            </div>
            <flux:error name="status" class="mt-2" />
        </div>

        <div class="min-w-0 lg:ml-auto lg:w-80">
            <flux:input
                wire:model.live.debounce.350ms="search"
                :aria-label="__('Buscar por título')"
                :placeholder="__('Buscar por título')"
                type="search"
                icon="magnifying-glass"
                maxlength="100"
            />
        </div>
    </div>

    <p wire:loading.delay role="status" class="mb-4 text-sm text-[#475569] dark:text-zinc-300">
        {{ __('Cargando experiencias…') }}
    </p>

    @if ($experiences !== null)
        @if ($experiences->total() === 0)
            @if ($hasFilters)
                <div data-empty-filtered class="rounded-2xl border border-night/[0.07] bg-white px-5 py-7 text-center dark:border-zinc-700 dark:bg-zinc-800">
                    <p class="text-[#334155] dark:text-zinc-300">{{ __('No hay experiencias que coincidan con los filtros.') }}</p>

                    <flux:button wire:click="clearFilters" wire:loading.attr="disabled" class="mt-4 min-h-11 w-full sm:w-auto">
                        {{ __('Limpiar filtros') }}
                    </flux:button>
                </div>
            @else
                <div data-empty class="rounded-2xl border border-night/[0.07] bg-white px-5 py-7 text-center dark:border-zinc-700 dark:bg-zinc-800">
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
                        $submitted = ($revision['submitted_at'] ?? null) !== null;
                        $state = match (true) {
                            $experience['status'] === \App\Models\Experience::STATUS_PENDING && ! $submitted => 'draft',
                            $experience['status'] === \App\Models\Experience::STATUS_PENDING => 'in_review',
                            default => $experience['status'],
                        };
                        // La fecha que importa según el estado.
                        [$dateLabel, $dateValue] = match ($state) {
                            'in_review' => [__('Enviada el'), $revision['submitted_at']],
                            \App\Models\Experience::STATUS_APPROVED => [__('Publicada el'), $revision['approved_at'] ?? $experience['updated_at']],
                            default => [__('Actualizada el'), $experience['updated_at']],
                        };
                    @endphp

                    <li wire:key="my-experience-{{ $experience['id'] }}" data-experience-id="{{ $experience['id'] }}">
                        <article class="grid min-w-0 gap-4 rounded-2xl border border-night/[0.07] bg-white p-4 sm:grid-cols-[5rem_minmax(0,1fr)] sm:p-5 lg:grid-cols-[5rem_minmax(0,1fr)_auto] lg:items-start dark:border-zinc-700 dark:bg-zinc-800">
                            <div class="hidden size-20 shrink-0 overflow-hidden rounded-lg border border-slate-200 bg-slate-50 sm:grid sm:place-items-center dark:border-zinc-700 dark:bg-zinc-900" data-cover>
                                @if (($revision['cover_url'] ?? null) !== null)
                                    <img src="{{ $revision['cover_url'] }}" alt="" loading="lazy" class="h-full w-full object-cover">
                                @else
                                    <flux:icon.photo class="size-7 text-slate-400 dark:text-zinc-500" aria-hidden="true" />
                                @endif
                            </div>

                            <div class="min-w-0 space-y-2">
                                <h2 class="text-lg font-bold leading-snug text-ink [overflow-wrap:anywhere] dark:text-zinc-100">
                                    {{ $title }}
                                </h2>

                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-[#475569] dark:text-zinc-400">
                                    <x-experience-status-badge
                                        :status="$experience['status']"
                                        :submitted="$submitted"
                                    />

                                    @if (filled($revision['material'] ?? null) || filled($revision['work_type'] ?? null))
                                        <span>{{ collect([$revision['material'] ?? null, $revision['work_type'] ?? null])->filter()->implode(' · ') }}</span>
                                        <span aria-hidden="true">·</span>
                                    @endif

                                    @if ($revision !== null)
                                        <span data-version="{{ $revision['version_number'] }}">{{ __('Versión') }} {{ $revision['version_number'] }}</span>
                                        <span aria-hidden="true">·</span>
                                    @endif

                                    <span>
                                        {{ $dateLabel }}
                                        <time datetime="{{ $isoDate($dateValue) }}">{{ $formatDate($dateValue) }}</time>
                                    </span>
                                </div>

                                @if ($state === 'draft')
                                    <p class="flex items-center gap-1.5 text-sm text-[#475569] dark:text-zinc-400" data-state-hint="draft">
                                        <flux:icon.pencil class="size-4 shrink-0" aria-hidden="true" />
                                        {{ __('Todavía no la enviaste a revisión.') }}
                                    </p>
                                @elseif ($state === 'in_review')
                                    <p class="flex items-center gap-1.5 text-sm text-amber-800 dark:text-amber-200" data-state-hint="in_review">
                                        <flux:icon.clock class="size-4 shrink-0" aria-hidden="true" />
                                        {{ __('Moderación la está revisando.') }}
                                    </p>
                                @endif

                                @if ($experience['status'] === \App\Models\Experience::STATUS_REJECTED && $experience['can_edit'] && $rejection !== null && $revision !== null && $rejection['revision_id'] !== $revision['id'])
                                    <p data-correction-in-progress class="text-sm font-semibold text-ink dark:text-zinc-100">
                                        {{ __('Corrección en preparación') }}
                                    </p>
                                @endif

                                @if ($rejection !== null)
                                    <div data-rejected-revision="{{ $rejection['revision_id'] }}" data-decision="{{ $rejection['decision'] }}" class="space-y-2 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-950 [overflow-wrap:anywhere] dark:border-red-800/60 dark:bg-red-950/30 dark:text-red-100">
                                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                            <a href="{{ $rejectionUrl }}" class="inline-flex min-h-11 items-center font-semibold text-brand underline underline-offset-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:text-brand-300">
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

                            {{-- Acciones solo con íconos: el nombre va en el cartel y en aria-label. --}}
                            <div class="flex min-w-0 flex-wrap items-center gap-2 border-t border-slate-200 pt-3 sm:col-span-2 sm:justify-end lg:col-span-1 lg:border-t-0 lg:pt-0 dark:border-zinc-700" data-actions-row>
                                <flux:tooltip :content="__('Ver')">
                                    <flux:button
                                        :href="route('my-experiences.show', ['experience' => $experience['id']])"
                                        wire:navigate
                                        icon="eye"
                                        square
                                        data-action="view"
                                        :aria-label="__('Ver').': '.$title"
                                        class="size-10 border border-slate-300 bg-white text-ink hover:border-beam hover:bg-[#F7F4FD] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-100 dark:hover:bg-zinc-700 dark:focus-visible:outline-beam-200"
                                    />
                                </flux:tooltip>

                                @if ($experience['can_edit'])
                                    <flux:tooltip :content="__('Editar')">
                                        <flux:button
                                            variant="primary"
                                            :href="route('my-experiences.edit', ['experience' => $experience['id']])"
                                            wire:navigate
                                            icon="pencil"
                                            square
                                            data-action="edit"
                                            :aria-label="__('Editar').': '.$title"
                                            class="size-10 [--color-accent:var(--color-night)] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:focus-visible:outline-beam-200"
                                        />
                                    </flux:tooltip>
                                @endif

                                @if ($experience['can_create_correction'] && $revision !== null && $rejection !== null && $rejection['revision_id'] === $revision['id'])
                                    <flux:tooltip :content="__('Corregir')">
                                        <flux:button
                                            variant="primary"
                                            :href="$rejectionUrl.'#corregir'"
                                            icon="wrench"
                                            square
                                            data-action="correct"
                                            :aria-label="__('Corregir').': '.$title"
                                            class="size-10 [--color-accent:var(--color-night)] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:focus-visible:outline-beam-200"
                                        />
                                    </flux:tooltip>
                                @endif

                                @if ($experience['can_start_new_revision'] && $revision !== null)
                                    <flux:tooltip :content="__('Nueva versión')">
                                        <flux:button
                                            variant="primary"
                                            :href="route('my-experiences.show', ['experience' => $experience['id'], 'revision' => $revision['id']]).'#nueva-version'"
                                            wire:navigate
                                            icon="document-duplicate"
                                            square
                                            data-action="version"
                                            :aria-label="__('Nueva versión').': '.$title"
                                            class="size-10 [--color-accent:var(--color-night)] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:focus-visible:outline-beam-200"
                                        />
                                    </flux:tooltip>
                                @endif

                                @if ($experience['can_delete'])
                                    <livewire:my-experiences.delete-experience
                                        :experience-id="$experience['id']"
                                        :compact="true"
                                        :experience-title="$title"
                                        :key="'list-experience-delete-'.$experience['id']"
                                    />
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
