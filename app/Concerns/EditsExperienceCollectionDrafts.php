<?php

namespace App\Concerns;

use App\Support\LaserParameters\ParameterKind;
use Illuminate\Support\Str;

trait EditsExperienceCollectionDrafts
{
    /** Topes de HatchConfigurationsValidator. Solo evitan agregar de más: la regla es del backend. */
    public const MAX_CONFIGURATIONS = 50;

    public const MAX_HATCH_PARAMETERS = 100;

    /**
     * Filas tal como las edita el usuario. `uid` solo sirve para wire:key y no se envía.
     *
     * @var array<int, array{uid: string, name: string, value_type: string, value: string, unit: string, observation?: string}>
     */
    public array $parameters = [];

    public bool $parametersSaved = false;

    /**
     * Configuraciones Hatch tal como las edita el usuario. Los `uid` (de la configuración y de cada
     * parámetro) solo sirven para wire:key y no se envían. Los parámetros Hatch no tienen observación.
     *
     * @var array<int, array{uid: string, name: string, observation: string, parameters: array<int, array{uid: string, name: string, value_type: string, value: string, unit: string}>}>
     */
    public array $configurations = [];

    public bool $configurationsSaved = false;

    /** @param array<string, mixed> $revision */
    private function loadCollectionDrafts(array $revision, bool $preserveStringType = false): void
    {
        $this->parameters = array_values(array_map(
            fn (array $parameter): array => $this->rowFromBackend($parameter, withObservation: true, preserveStringType: $preserveStringType),
            $revision['technical_parameters'],
        ));

        $this->configurations = array_values(array_map(
            fn (array $configuration): array => [
                'uid' => (string) Str::uuid(),
                'name' => (string) ($configuration['name'] ?? ''),
                'observation' => (string) ($configuration['observation'] ?? ''),
                'parameters' => array_values(array_map(
                    fn (array $parameter): array => $this->rowFromBackend($parameter, withObservation: false, preserveStringType: $preserveStringType),
                    $configuration['parameters'],
                )),
            ],
            $revision['hatch_configurations'],
        ));
    }

    public function addParameter(): void
    {
        $this->parameters[] = $this->emptyRow();
        $this->parametersSaved = false;
    }

    /**
     * v1.2: agrega un parámetro reconocido (potencia, velocidad…) con nombre y unidad sugeridos.
     */
    public function addPresetParameter(string $kind): void
    {
        $preset = ParameterKind::tryFrom($kind)?->preset();
        abort_if($preset === null, 404);

        $this->parameters[] = [...$this->emptyRow(), ...$preset];
        $this->parametersSaved = false;
    }

    public function removeParameter(int $index): void
    {
        unset($this->parameters[$index]);
        // Reindexar para que las claves sigan siendo 0..n-1, como las del backend (parameters.N.*).
        $this->parameters = array_values($this->parameters);
        // Los errores apuntaban a los índices anteriores: se limpian para no mostrarlos en otra fila.
        $this->resetErrorBag(['parameters', 'parameters.*']);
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

    public function addConfiguration(): void
    {
        if (count($this->configurations) >= self::MAX_CONFIGURATIONS) {
            return;
        }

        $this->configurations[] = ['uid' => (string) Str::uuid(), 'name' => '', 'observation' => '', 'parameters' => []];
        $this->configurationsSaved = false;
    }

    public function removeConfiguration(int $configurationIndex): void
    {
        unset($this->configurations[$configurationIndex]);
        // Reindexar para que las claves sigan siendo 0..n-1, como las del backend (configurations.N.*).
        $this->configurations = array_values($this->configurations);
        $this->resetErrorBag(['configurations', 'configurations.*']);
        $this->configurationsSaved = false;
    }

    public function addHatchParameter(int $configurationIndex): void
    {
        if (
            ! isset($this->configurations[$configurationIndex])
            || count($this->configurations[$configurationIndex]['parameters']) >= self::MAX_HATCH_PARAMETERS
        ) {
            return;
        }

        $this->configurations[$configurationIndex]['parameters'][] = $this->emptyRow(withObservation: false);
        $this->configurationsSaved = false;
    }

    public function removeHatchParameter(int $configurationIndex, int $parameterIndex): void
    {
        if (! isset($this->configurations[$configurationIndex])) {
            return;
        }

        unset($this->configurations[$configurationIndex]['parameters'][$parameterIndex]);
        $this->configurations[$configurationIndex]['parameters'] = array_values($this->configurations[$configurationIndex]['parameters']);
        $this->resetErrorBag(['configurations', 'configurations.*']);
        $this->configurationsSaved = false;
    }

    /**
     * Igual que updatedParameters: al cambiar el tipo de un parámetro Hatch se limpia su valor.
     * Clave esperada: "{configuración}.parameters.{parámetro}.value_type".
     */
    public function updatedConfigurations(mixed $value, ?string $key = null): void
    {
        // $key = null: se asignó la lista completa, no hay tipo puntual que limpiar.
        if ($key === null || ! preg_match('/^(\d+)\.parameters\.(\d+)\.value_type$/', $key, $matches)) {
            return;
        }

        [, $ci, $pi] = $matches;

        if (isset($this->configurations[(int) $ci]['parameters'][(int) $pi])) {
            $this->configurations[(int) $ci]['parameters'][(int) $pi]['value'] = '';
            $this->resetErrorBag("configurations.{$ci}.parameters.{$pi}.value");
        }
    }

    /**
     * Datos que espera el backend, en el orden de la pantalla. Sin `uid`.
     *
     * @param  array<string, array<string, string>>  $historicalOptionals
     * @return list<array<string, string|int|null>>
     */
    private function parametersPayload(array $historicalOptionals = []): array
    {
        return array_map(
            fn (array $row, int $index): array => $this->rowPayload(
                $row, $index, withObservation: true, historicalOptionals: $historicalOptionals[$row['uid']] ?? [],
            ),
            array_values($this->parameters),
            array_keys(array_values($this->parameters)),
        );
    }

    /**
     * Datos que espera StoreHatchConfigurations, en el orden de la pantalla. Sin `uid`.
     * Los parámetros van sin la clave `observation`: el validador de Hatch la rechaza aunque sea null.
     *
     * @param  array<string, array<string, string>>  $historicalOptionals
     * @return list<array{name: ?string, observation: ?string, display_order: int, parameters: list<array<string, mixed>>}>
     */
    private function configurationsPayload(array $historicalOptionals = []): array
    {
        $payload = [];

        foreach (array_values($this->configurations) as $ci => $configuration) {
            $parameters = [];

            foreach (array_values($configuration['parameters']) as $pi => $row) {
                $parameters[] = $this->rowPayload(
                    $row, $pi, withObservation: false, historicalOptionals: $historicalOptionals[$row['uid']] ?? [],
                );
            }

            $historicalConfiguration = $historicalOptionals[$configuration['uid']] ?? [];
            $payload[] = [
                'name' => $this->blankToNull($configuration['name'], $historicalConfiguration['name'] ?? null),
                'observation' => $this->blankToNull($configuration['observation'], $historicalConfiguration['observation'] ?? null),
                'display_order' => $ci + 1,
                'parameters' => $parameters,
            ];
        }

        return $payload;
    }

    /**
     * Una fila tal como la espera TechnicalParametersValidator (lo usan las dos Actions).
     * Mismo orden de claves y mismas conversiones que tenía parametersPayload().
     *
     * @param  array<string, string>  $row
     * @param  array<string, string>  $historicalOptionals  Optional fields stored as empty strings.
     * @return array<string, string|int|null>
     */
    private function rowPayload(array $row, int $index, bool $withObservation, array $historicalOptionals): array
    {
        $payload = [
            'name' => $row['name'],
            'value' => $row['value_type'] === 'number'
                ? $this->normalizeDecimal($row['value'])
                : $row['value'],
            'unit' => $this->blankToNull($row['unit'], $historicalOptionals['unit'] ?? null),
            'value_type' => $row['value_type'],
        ];

        if ($withObservation) {
            $payload['observation'] = $this->blankToNull($row['observation'], $historicalOptionals['observation'] ?? null);
        }

        $payload['display_order'] = $index + 1;

        return $payload;
    }

    /**
     * Fila editable a partir de lo que devuelve GetOwnExperienceDetail.
     *
     * @param  array<string, mixed>  $parameter
     * @return array{uid: string, name: string, value_type: string, value: string, unit: string, observation?: string}
     */
    private function rowFromBackend(array $parameter, bool $withObservation, bool $preserveStringType): array
    {
        $row = [
            'uid' => (string) Str::uuid(),
            'name' => (string) $parameter['name'],
            // El editor tradicional muestra string como texto. El versionado conserva el tipo histórico.
            'value_type' => ! $preserveStringType && $parameter['value_type'] === 'string' ? 'text' : (string) $parameter['value_type'],
            'value' => (string) $parameter['value'],
            'unit' => (string) ($parameter['unit'] ?? ''),
        ];

        if ($withObservation) {
            $row['observation'] = (string) ($parameter['observation'] ?? '');
        }

        return $row;
    }

    /**
     * @return array{uid: string, name: string, value_type: string, value: string, unit: string, observation?: string}
     */
    private function emptyRow(bool $withObservation = true): array
    {
        $row = ['uid' => (string) Str::uuid(), 'name' => '', 'value_type' => 'number', 'value' => '', 'unit' => ''];

        if ($withObservation) {
            $row['observation'] = '';
        }

        return $row;
    }

    private function blankToNull(string $value, ?string $historicalEmpty = null): ?string
    {
        return $value === '' ? $historicalEmpty : $value;
    }

    /**
     * Como en creación, recorta los bordes y convierte una única coma si no hay punto.
     * El backend valida el valor resultante.
     */
    private function normalizeDecimal(string $value): string
    {
        $value = trim($value);

        if (substr_count($value, ',') === 1 && ! str_contains($value, '.')) {
            return str_replace(',', '.', $value);
        }

        return $value;
    }
}
