
<?php

use App\Validators\HatchConfigurationsValidator;
use App\Validators\TechnicalParametersValidator;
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
        ->and($validated[0]['observation'])->toBe('Configuración inicial')
        ->and($validated[0]['display_order'])->toBe(1)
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

test('accumulates configuration and nested parameter errors with original indices', function () {
    try {
        app(HatchConfigurationsValidator::class)->validate([
            [
                'name' => new stdClass,
                'display_order' => -1,
                'parameters' => [
                    ['name' => 'Distancia', 'value' => 'mal', 'value_type' => 'number'],
                    ['name' => 'Aire', 'value' => 1.0, 'value_type' => 'boolean'],
                    null,
                    [],
                ],
            ],
            null,
            'escalar',
            ['name' => 'Configuración', 'parameters' => [
                ['value' => ' ', 'value_type' => 'text', 'observation' => null],
                ['name' => 'Modo', 'value' => 'suave', 'value_type' => 'text', 'observation' => new stdClass],
                ['name' => 'Modo', 'value' => 'suave', 'value_type' => 'text', 'observation' => ''],
                ['name' => 'Modo', 'value' => 'suave', 'value_type' => 'text', 'observation' => 'Nota'],
            ]],
            ['parameters' => new stdClass],
            ['parameters' => [2 => ['name' => 'Modo']]],
        ]);

        $this->fail('Se esperaba un error de validación.');
    } catch (ValidationException $exception) {
        $errors = $exception->errors();

        expect($errors)->toHaveKeys([
            'configurations.0.name', 'configurations.0.display_order',
            'configurations.0.parameters.2', 'configurations.0.parameters.3',
            'configurations.1', 'configurations.2', 'configurations.3.parameters.0.name',
            'configurations.4.parameters', 'configurations.5.parameters',
        ]);

        foreach ([
            'configurations.0.parameters.0.value' => 'parameter_numeric',
            'configurations.0.parameters.1.value' => 'parameter_boolean',
            'configurations.3.parameters.0.value' => 'parameter_text',
            'configurations.3.parameters.0.observation' => 'hatch_parameter_observation',
            'configurations.3.parameters.1.observation' => 'hatch_parameter_observation',
            'configurations.3.parameters.2.observation' => 'hatch_parameter_observation',
            'configurations.3.parameters.3.observation' => 'hatch_parameter_observation',
        ] as $field => $message) {
            expect($errors[$field])->toBe([__("experiences.{$message}")]);
        }
    }
});

test('preserves the Hatch configuration and parameter limits', function () {
    $validator = app(HatchConfigurationsValidator::class);
    $parameter = ['name' => 'Distancia', 'value' => 1, 'value_type' => 'number'];
    $configurations = array_fill(0, 50, ['name' => 'Hatch', 'parameters' => []]);
    $configurations[0]['parameters'] = array_fill(0, 100, $parameter);

    $validated = $validator->validate($configurations);

    expect($validated)->toHaveCount(50)
        ->and($validated[0]['parameters'])->toHaveCount(100)
        ->and($validated[0]['parameters'][99]['value'])->toBe('1')
        ->and($validated[49]['parameters'])->toBe([]);
});

test('rejects 51 Hatch configurations without delegating nested validation', function () {
    $this->mock(TechnicalParametersValidator::class)->shouldNotReceive('validate');
    $parameter = ['name' => 'Distancia', 'value' => 1, 'value_type' => 'number'];
    $configurations = array_fill(0, 51, ['name' => 'Hatch', 'parameters' => [$parameter]]);
    $configurations[0]['parameters'] = array_fill(0, 101, $parameter);

    try {
        app(HatchConfigurationsValidator::class)->validate($configurations);

        $this->fail('Se esperaba un error de validación.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKeys(['configurations', 'configurations.0.parameters']);
    }
});

test('rejects 101 Hatch parameters and accumulates errors from another configuration', function () {
    $parameter = ['name' => 'Distancia', 'value' => 1, 'value_type' => 'number'];

    try {
        app(HatchConfigurationsValidator::class)->validate([
            ['parameters' => array_fill(0, 101, $parameter)],
            [
                'name' => 42,
                'parameters' => [['name' => 'Distancia', 'value' => 'inválido', 'value_type' => 'number']],
            ],
        ]);

        $this->fail('Se esperaba un error de validación.');
    } catch (ValidationException $exception) {
        $errors = $exception->errors();

        expect($errors)->toHaveKeys(['configurations.0.parameters', 'configurations.1.name'])
            ->not->toHaveKey('configurations');
        expect($errors['configurations.1.parameters.0.value'])->toBe([__('experiences.parameter_numeric')]);
    }
});
