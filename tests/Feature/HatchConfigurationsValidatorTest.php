
<?php

use App\Validators\HatchConfigurationsValidator;
use Illuminate\Validation\ValidationException;

test('validates and normalizes nested hatch parameters', function () {
    $validated = app(HatchConfigurationsValidator::class)
        ->validate([
            [
                'name' => 'Hatch principal',
                'observation' => 'Configuración inicial',
                'display_order' => 1,
                'parameters' => [
                    [
                        'name' => 'Distancia',
                        'value' => 0.08,
                        'unit' => 'mm',
                        'value_type' => 'number',
                    ],
                    [
                        'name' => 'Activado',
                        'value' => false,
                        'value_type' => 'boolean',
                    ],
                    [
                        'name' => 'Modo',
                        'value' => ' Suave ',
                        'value_type' => 'text',
                    ],
                ],
            ],
        ]);

    expect($validated)->toHaveCount(1)
        ->and($validated[0]['name'])->toBe('Hatch principal')
        ->and($validated[0]['parameters'])->toHaveCount(3)
        ->and($validated[0]['parameters'][0]['value'])->toBe('0.08')
        ->and($validated[0]['parameters'][1]['value'])->toBe('0')
        ->and($validated[0]['parameters'][2]['value'])->toBe('Suave');
});

test('allows empty hatch lists and configurations without parameters', function () {
    $validator = app(HatchConfigurationsValidator::class);

    expect($validator->validate([]))->toBe([]);

    $validated = $validator->validate([
        ['name' => 'Hatch pendiente de completar'],
    ]);

    expect($validated)->toHaveCount(1)
        ->and($validated[0]['parameters'])->toBe([]);
});

test('rejects invalid hatch configurations and nested parameters', function (
    array $configurations,
    string $field
) {
    try {
        app(HatchConfigurationsValidator::class)
            ->validate($configurations);

        $this->fail('Se esperaba un error de validación.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
    }
})->with([
    'missing parameter name' => [
        [
            [
                'name' => 'Hatch',
                'parameters' => [
                    [
                        'value' => 0.08,
                        'value_type' => 'number',
                    ],
                ],
            ],
        ],
        'configurations.0.parameters.0.name',
    ],
    'invalid numeric value' => [
        [
            [
                'parameters' => [
                    [
                        'name' => 'Distancia',
                        'value' => 'rápido',
                        'value_type' => 'number',
                    ],
                ],
            ],
        ],
        'configurations.0.parameters.0.value',
    ],
    'invalid boolean' => [
        [
            [
                'parameters' => [
                    [
                        'name' => 'Activado',
                        'value' => 'quizás',
                        'value_type' => 'boolean',
                    ],
                ],
            ],
        ],
        'configurations.0.parameters.0.value',
    ],
    'unsupported value type' => [
        [
            [
                'parameters' => [
                    [
                        'name' => 'Ángulo',
                        'value' => 45,
                        'value_type' => 'unknown',
                    ],
                ],
            ],
        ],
        'configurations.0.parameters.0.value_type',
    ],
    'negative configuration order' => [
        [
            [
                'name' => 'Hatch',
                'display_order' => -1,
            ],
        ],
        'configurations.0.display_order',
    ],
    'parameters must be a list' => [
        [
            [
                'name' => 'Hatch',
                'parameters' => [
                    'first' => [
                        'name' => 'Ángulo',
                        'value' => 45,
                        'value_type' => 'number',
                    ],
                ],
            ],
        ],
        'configurations.0.parameters',
    ],
    'individual observation is not supported' => [
        [
            [
                'parameters' => [
                    [
                        'name' => 'Distancia',
                        'value' => 0.08,
                        'value_type' => 'number',
                        'observation' => 'Dato extra',
                    ],
                ],
            ],
        ],
        'configurations.0.parameters.0.observation',
    ],
    'unexpected configuration field' => [
        [
            [
                'name' => 'Hatch',
                'unexpected' => 'dato',
            ],
        ],
        'configurations.0',
    ],
]);
