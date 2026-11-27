<?php

use App\Actions\Experiences\CreateExperience;
use App\Actions\Experiences\ListExperienceFormCatalogs;
use App\Models\Experience;
use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\Software;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * SCRUM-78 — Publicar experiencia (borrador).
 * La pantalla junta los datos y llama a las Actions del backend:
 * permisos, validaciones y persistencia quedan en CreateExperience.
 */
new #[Title('Publicar experiencia')] class extends Component
{
    // Mismos nombres que las claves que valida el backend,
    // para que cada error se muestre bajo su campo.
    public string $title = '';

    public string $description = '';

    public string $result = '';

    public int|string|null $material_id = null;

    public int|string|null $work_type_id = null;

    public int|string|null $machine_id = null;

    public int|string|null $laser_technology_id = null;

    public string $material_color = '';

    public string $material_variant = '';

    // Texto tal como lo escribe el usuario: el formato numérico lo valida el backend.
    public string $material_thickness = '';

    public string $material_thickness_unit = '';

    public int|string|null $software_id = null;

    public string $observations = '';

    public string $design_characteristics = '';

    public ?int $savedExperienceId = null;

    public ?string $savedStatusLabel = null;

    public function mount(): void
    {
        // Decide la política del backend (correo verificado + permiso experiences.create).
        Gate::forUser($this->user())->authorize('create', Experience::class);
    }

    /**
     * Catálogos activos para los selectores.
     *
     * @return array{
     *     materials: Collection<int, Material>,
     *     work_types: Collection<int, WorkType>,
     *     laser_technologies: Collection<int, LaserTechnology>,
     *     machines: Collection<int, Machine>,
     *     software: Collection<int, Software>
     * }
     */
    #[Computed]
    public function catalogs(): array
    {
        return app(ListExperienceFormCatalogs::class)->execute($this->user());
    }

    /**
     * Guarda la experiencia como borrador. No la envía a moderación.
     */
    public function save(CreateExperience $createExperience): void
    {
        try {
            $experience = $createExperience->execute($this->user(), [
                'title' => $this->title,
                'description' => $this->description,
                'result' => $this->result,
                'material_id' => $this->blankToNull($this->material_id),
                'work_type_id' => $this->blankToNull($this->work_type_id),
                'machine_id' => $this->blankToNull($this->machine_id),
                // Con máquina, la tecnología la aporta la máquina: no se envía.
                'laser_technology_id' => filled($this->machine_id)
                    ? null
                    : $this->blankToNull($this->laser_technology_id),
                'material_color' => $this->blankToNull($this->material_color),
                'material_variant' => $this->blankToNull($this->material_variant),
                'material_thickness' => $this->blankToNull($this->normalizeDecimal($this->material_thickness)),
                'material_thickness_unit' => $this->blankToNull($this->material_thickness_unit),
                'software_id' => $this->blankToNull($this->software_id),
                'observations' => $this->blankToNull($this->observations),
                'design_characteristics' => $this->blankToNull($this->design_characteristics),
            ]);
        } catch (ValidationException $exception) {
            // Señal para la vista: llevar la vista y el foco al aviso de errores.
            $this->dispatch('experience-form-invalid');

            throw $exception;
        }

        $revision = $experience->revisions->first();

        $this->savedExperienceId = $experience->id;
        $this->savedStatusLabel = $experience->status === Experience::STATUS_PENDING
            && $revision?->submitted_at === null
                ? __('Borrador')
                : __('Pendiente de moderación');

        $this->resetErrorBag();
    }

    public function startAnother(): void
    {
        $this->reset();
    }

    /**
     * Los campos y selectores vacíos envían '': se normaliza a null (no es una regla de negocio).
     */
    private function blankToNull(int|string|null $value): int|string|null
    {
        return $value === '' ? null : $value;
    }

    /**
     * Coma decimal (acuerdo con Laura del 27/11): "3,5" → "3.5" solo si hay una única coma y ningún punto.
     * Cualquier otro caso ("1.234,5", "1,2,3", texto sin coma) se envía tal cual y lo valida el backend.
     * No es una regla de negocio: solo adapta el separador decimal local.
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
            {{ __('Publicar experiencia') }}
        </h1>

        <p class="mt-3 max-w-2xl text-base leading-relaxed text-[#334155] dark:text-zinc-300">
            {{ __('Documentá un nuevo trabajo de grabado láser. Por ahora se guarda como borrador; vas a poder completarlo y enviarlo a revisión más adelante.') }}
        </p>
    </div>

    @if ($savedExperienceId)
        <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-5 text-emerald-900 dark:border-emerald-700/60 dark:bg-emerald-950/40 dark:text-emerald-100">
            <p class="text-lg font-semibold">
                {{ __('Experiencia guardada como borrador') }}
            </p>

            <p class="mt-1 text-sm">
                {{ __('Estado:') }} <strong>{{ $savedStatusLabel }}</strong>
            </p>

            <p class="mt-2 text-sm leading-relaxed">
                {{ __('Ya podés agregarle los parámetros técnicos. Las configuraciones Hatch, las fotografías y el envío a revisión estarán disponibles próximamente.') }}
            </p>

            <div class="mt-4 flex flex-col gap-3 sm:flex-row">
                <flux:button
                    :href="route('my-experiences.edit', $savedExperienceId)"
                    wire:navigate
                    variant="primary"
                    class="min-h-11"
                >
                    {{ __('Agregar parámetros técnicos') }}
                </flux:button>

                <flux:button wire:click="startAnother" class="min-h-11">
                    {{ __('Publicar otra experiencia') }}
                </flux:button>

                <flux:button :href="route('dashboard')" wire:navigate class="min-h-11">
                    {{ __('Volver al inicio') }}
                </flux:button>
            </div>
        </div>
    @else
        <form
            wire:submit="save"
            novalidate
            class="grid gap-6"
            x-data
            x-on:experience-form-invalid.window="
                const alert = $el.querySelector('#experience-form-errors');
                if (alert) {
                    alert.focus({ preventScroll: true });
                    alert.scrollIntoView({ block: 'start' });
                }
            "
        >
            <p class="text-sm text-[#64748b] dark:text-zinc-400">
                {{ __('Los campos marcados como «Obligatorio» se tienen que completar para guardar el borrador.') }}
            </p>

            @if ($errors->any())
                <div
                    id="experience-form-errors"
                    tabindex="-1"
                    role="alert"
                    class="scroll-mt-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800 focus:outline-2 focus:outline-offset-2 focus:outline-[#8050C7] dark:border-red-700/60 dark:bg-red-950/40 dark:text-red-200"
                >
                    {{ __('No pudimos guardar el borrador. Revisá los campos marcados.') }}
                </div>
            @endif

            <x-experience-form.section :title="__('Información general')">
                <flux:input
                    wire:model="title"
                    :label="__('Título')"
                    :badge="__('Obligatorio')"
                />

                <flux:textarea
                    wire:model="description"
                    :label="__('Descripción')"
                    :description="__('Contá cómo preparaste el diseño y el procedimiento que seguiste.')"
                    :badge="__('Obligatorio')"
                    rows="5"
                />
            </x-experience-form.section>

            <x-experience-form.section :title="__('Material')">
                <flux:select
                    wire:model="material_id"
                    :label="__('Material base')"
                    :badge="__('Obligatorio')"
                >
                    <flux:select.option value="">{{ __('Elegí un material') }}</flux:select.option>

                    @foreach ($this->catalogs['materials'] as $material)
                        <flux:select.option value="{{ $material->id }}">{{ $material->name }}</flux:select.option>
                    @endforeach
                </flux:select>

                <x-experience-form.material-fields />
            </x-experience-form.section>

            <x-experience-form.section :title="__('Trabajo y equipo')">
                <flux:select
                    wire:model="work_type_id"
                    :label="__('Tipo de trabajo')"
                    :badge="__('Obligatorio')"
                >
                    <flux:select.option value="">{{ __('Elegí un tipo de trabajo') }}</flux:select.option>

                    @foreach ($this->catalogs['work_types'] as $workType)
                        <flux:select.option value="{{ $workType->id }}">{{ $workType->name }}</flux:select.option>
                    @endforeach
                </flux:select>

                <x-experience-form.equipment-fields
                    :machines="$this->catalogs['machines']"
                    :laser-technologies="$this->catalogs['laser_technologies']"
                    :machine-id="$machine_id"
                    :software="$this->catalogs['software']"
                />
            </x-experience-form.section>

            <x-experience-form.section :title="__('Parámetros técnicos')">
                <p class="text-sm leading-relaxed text-[#334155] dark:text-zinc-300">
                    {{ __('Los parámetros de grabado (potencia, velocidad, etc.) se cargan después de guardar el borrador.') }}
                </p>

                <x-experience-form.coming-soon :title="__('Configuraciones Hatch')" task="SCRUM-87" />
            </x-experience-form.section>

            <x-experience-form.section :title="__('Resultado y observaciones')">
                <flux:textarea
                    wire:model="result"
                    :label="__('Resultado')"
                    :description="__('Describí el resultado final obtenido.')"
                    :badge="__('Obligatorio')"
                    rows="4"
                />

                <flux:textarea
                    wire:model="observations"
                    :label="__('Observaciones')"
                    rows="4"
                />

                <flux:textarea
                    wire:model="design_characteristics"
                    :label="__('Características del diseño')"
                    rows="4"
                />
            </x-experience-form.section>

            <x-experience-form.section :title="__('Fotografías')">
                <x-experience-form.coming-soon :title="__('Carga de fotografías')" task="SCRUM-90">
                    {{ __('Para enviar la experiencia a revisión vas a necesitar al menos una fotografía del resultado.') }}
                </x-experience-form.coming-soon>
            </x-experience-form.section>

            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                <span title="{{ __('Próximamente') }}" class="inline-flex">
                    <flux:button
                        type="button"
                        disabled
                        aria-disabled="true"
                        class="min-h-11 w-full sm:w-auto"
                    >
                        {{ __('Enviar a revisión (próximamente)') }}
                    </flux:button>
                </span>

                <flux:button type="submit" variant="primary" class="min-h-11 w-full sm:w-auto">
                    {{ __('Guardar borrador') }}
                </flux:button>
            </div>
        </form>
    @endif
</div>
