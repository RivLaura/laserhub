<?php

use App\Actions\Experiences\GetOwnExperienceDetail;
use App\Actions\Experiences\StoreTechnicalParameters;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * SCRUM-87 — Editar la revisión vigente de una experiencia propia: parámetros técnicos.
 * Hatch se suma en el tercer commit de SCRUM-87; datos descriptivos y técnicos, listado
 * y navegación son de SCRUM-216.
 * Precarga con GetOwnExperienceDetail (solo experiencias propias: 404 si es ajena) y guarda con
 * StoreTechnicalParameters, que autoriza la revisión editable, valida y reemplaza el conjunto.
 * Los controles dependen de la bandera can_edit del backend, nunca del status.
 */
new #[Title('Editar experiencia')] class extends Component
{
    #[Locked]
    public int $experienceId;

    #[Locked]
    public int $revisionId;

    #[Locked]
    public bool $canEdit = false;

    #[Locked]
    public string $experienceTitle = '';

    /**
     * Filas tal como las edita el usuario. `uid` solo sirve para wire:key y no se envía.
     *
     * @var list<array{uid: string, name: string, value_type: string, value: string, unit: string, observation: string}>
     */
    public array $parameters = [];

    public bool $parametersSaved = false;

    public function mount(int $experience): void
    {
        $detail = app(GetOwnExperienceDetail::class)->execute($this->user(), $experience);

        $this->experienceId = (int) $detail['experience']['id'];
        $this->revisionId = (int) $detail['revision']['id'];
        $this->experienceTitle = (string) $detail['revision']['title'];
        $this->canEdit = (bool) $detail['can_edit'];

        $this->parameters = array_values(array_map(
            fn (array $parameter): array => [
                'uid' => (string) Str::uuid(),
                'name' => (string) $parameter['name'],
                // "string" no se ofrece en la interfaz: se muestra como texto (equivalente para el backend).
                'value_type' => $parameter['value_type'] === 'string' ? 'text' : (string) $parameter['value_type'],
                'value' => (string) $parameter['value'],
                'unit' => (string) ($parameter['unit'] ?? ''),
                'observation' => (string) ($parameter['observation'] ?? ''),
            ],
            $detail['revision']['technical_parameters'],
        ));
    }

    public function addParameter(): void
    {
        $this->parameters[] = $this->emptyRow();
        $this->parametersSaved = false;
    }

    public function removeParameter(int $index): void
    {
        unset($this->parameters[$index]);
        // Reindexar para que las claves sigan siendo 0..n-1, como las del backend (parameters.N.*).
        $this->parameters = array_values($this->parameters);
        // Los errores apuntaban a los índices anteriores: se limpian para no mostrarlos en otra fila.
        $this->resetErrorBag();
        $this->parametersSaved = false;
    }

    /**
     * Al cambiar el tipo, el valor anterior ya no corresponde al nuevo control: se limpia.
     */
    public function updatedParameters(mixed $value, ?string $key = null): void
    {
        // Livewire pasa $key = null cuando se asigna la lista completa: no hay tipo puntual que limpiar.
        if ($key === null || ! str_ends_with($key, '.value_type')) {
            return;
        }

        $index = (int) Str::before($key, '.');

        if (isset($this->parameters[$index])) {
            $this->parameters[$index]['value'] = '';
            $this->resetErrorBag("parameters.{$index}.value");
        }
    }

    /**
     * Reemplaza todos los parámetros de la revisión (lista vacía = borrar todos).
     */
    public function saveParameters(StoreTechnicalParameters $storeTechnicalParameters): void
    {
        $this->parametersSaved = false;

        $storeTechnicalParameters->execute($this->user(), $this->ownRevision(), $this->parametersPayload());

        $this->resetErrorBag();
        $this->parametersSaved = true;
    }

    /**
     * Datos que espera el backend, en el orden de la pantalla. Sin `uid`.
     *
     * @return list<array{name: string, value: string, unit: ?string, value_type: string, observation: ?string, display_order: int}>
     */
    private function parametersPayload(): array
    {
        $payload = [];

        foreach (array_values($this->parameters) as $index => $row) {
            $payload[] = [
                'name' => $row['name'],
                'value' => $row['value_type'] === 'number'
                    ? $this->normalizeDecimal($row['value'])
                    : $row['value'],
                'unit' => $this->blankToNull($row['unit']),
                'value_type' => $row['value_type'],
                'observation' => $this->blankToNull($row['observation']),
                'display_order' => $index + 1,
            ];
        }

        return $payload;
    }

    /**
     * @return array{uid: string, name: string, value_type: string, value: string, unit: string, observation: string}
     */
    private function emptyRow(): array
    {
        return ['uid' => (string) Str::uuid(), 'name' => '', 'value_type' => 'number', 'value' => '', 'unit' => '', 'observation' => ''];
    }

    /**
     * Revisión acotada al usuario, igual que OwnExperienceTechnicalParametersController.
     * La Action vuelve a autorizar (revisión vigente, sin envío y sin moderación).
     */
    private function ownRevision(): ExperienceRevision
    {
        return $this->user()->experiences()
            ->whereKey($this->experienceId)
            ->firstOrFail()
            ->revisions()
            ->whereKey($this->revisionId)
            ->firstOrFail();
    }

    private function blankToNull(string $value): ?string
    {
        return $value === '' ? null : $value;
    }

    /**
     * Copia de ⚡create::normalizeDecimal (acuerdo con Laura del 27/11): "3,5" → "3.5" solo si hay
     * una única coma y ningún punto; cualquier otro caso se envía tal cual y lo valida el backend.
     */
    private function normalizeDecimal(string $value): string
    {
        if (substr_count($value, ',') === 1 && ! str_contains($value, '.')) {
            return str_replace(',', '.', $value);
        }

        return $value;
    }

    private function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}; ?>

<div class="mx-auto w-full max-w-4xl lg:px-3">
    <div class="mb-8">
        <a
            href="{{ route('dashboard') }}"
            wire:navigate
            class="inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-[#3156A3] hover:text-[#8050C7] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-[#93c5fd] dark:hover:text-[#c4b5fd]"
        >
            <flux:icon.arrow-left class="size-4" aria-hidden="true" />
            {{ __('Volver al inicio') }}
        </a>

        <h1 class="mt-2 text-3xl font-bold leading-tight tracking-tight text-[#172554] sm:text-4xl dark:text-zinc-100">
            {{ __('Editar experiencia') }}
        </h1>

        <p class="mt-3 max-w-2xl break-words text-base leading-relaxed text-[#334155] dark:text-zinc-300">
            {{ $experienceTitle }}
        </p>
    </div>

    @if (! $canEdit)
        <div role="note" class="rounded-xl border border-slate-200 bg-slate-50 px-5 py-4 text-sm leading-relaxed text-[#334155] dark:border-zinc-700 dark:bg-zinc-900/40 dark:text-zinc-300">
            {{ __('Esta revisión ya no se puede editar: fue enviada a revisión o ya tiene una decisión de moderación.') }}
        </div>
    @endif

    <x-experience-form.section
        :title="__('Parámetros técnicos')"
        :description="__('Agregá los parámetros que usaste (potencia, velocidad, frecuencia, etc.). Al guardar se reemplaza la lista completa.')"
        class="mt-6"
    >
        @if ($canEdit)
            <form wire:submit="saveParameters" novalidate class="grid gap-5">
                @if ($errors->isNotEmpty())
                    <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-800/60 dark:bg-red-950/40 dark:text-red-200">
                        {{ __('No pudimos guardar los parámetros. Revisá los campos marcados.') }}
                    </div>
                @endif

                @if ($parametersSaved)
                    <div role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-700/60 dark:bg-emerald-950/40 dark:text-emerald-100">
                        {{ __('Parámetros guardados.') }}
                    </div>
                @endif

                <x-experience-form.parameter-rows
                    model="parameters"
                    :rows="$parameters"
                    add="addParameter"
                    remove="removeParameter"
                />

                <div class="flex justify-end">
                    <flux:button type="submit" variant="primary" class="min-h-11">
                        {{ __('Guardar parámetros') }}
                    </flux:button>
                </div>
            </form>
        @elseif ($parameters === [])
            <p class="text-sm text-[#64748b] dark:text-zinc-400">{{ __('Sin parámetros registrados.') }}</p>
        @else
            <dl class="grid gap-2 text-sm">
                @foreach ($parameters as $parameter)
                    <div class="flex flex-wrap gap-x-2">
                        <dt class="font-semibold text-[#172554] dark:text-zinc-100">{{ $parameter['name'] }}:</dt>
                        <dd class="text-[#334155] dark:text-zinc-300">
                            @if ($parameter['value_type'] === 'boolean')
                                {{ $parameter['value'] === '1' ? __('Sí') : __('No') }}
                            @else
                                {{ $parameter['value'] }} {{ $parameter['unit'] }}
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        @endif
    </x-experience-form.section>
</div>
