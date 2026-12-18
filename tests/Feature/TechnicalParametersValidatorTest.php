<?php

use App\Validators\TechnicalParametersValidator;
use Illuminate\Validation\ValidationException;

test('validates and normalizes different technical value types', function () {
    $parameters = [
        [
            'name' => 'Potencia',
            'value' => 60,
            'unit' => '%',
            'value_type' => 'number',
            'display_order' => 1,
        ],
        [
            'name' => 'Aire asistido',
            'value' => false,
            'value_type' => 'boolean',
        ],
        [
            'name' => 'Observación técnica',
            'value' => ' Grabado uniforme ',
            'value_type' => 'text',
        ],
    ];

    $validated = app(TechnicalParametersValidator::class)
        ->validate($parameters);

    expect($validated)->toHaveCount(3)
        ->and($validated[0]['value'])->toBe('60')
        ->and($validated[1]['value'])->toBe('0')
        ->and($validated[2]['value'])->toBe('Grabado uniforme');
});

test('allows an empty parameter list', function () {
    $validated = app(TechnicalParametersValidator::class)
        ->validate([]);

    expect($validated)->toBe([]);
});

test('rejects invalid technical parameters', function (
    array $parameters,
    string $field
) {
    try {
        app(TechnicalParametersValidator::class)
            ->validate($parameters);

        $this->fail('Se esperaba un error de validación.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
    }
})->with([
    'missing name' => [
        [
            [
                'value' => 50,
                'value_type' => 'number',
            ],
        ],
        'parameters.0.name',
    ],
    'non-numeric number' => [
        [
            [
                'name' => 'Potencia',
                'value' => 'alto',
                'value_type' => 'number',
            ],
        ],
        'parameters.0.value',
    ],
    'invalid boolean' => [
        [
            [
                'name' => 'Aire',
                'value' => 'quizás',
                'value_type' => 'boolean',
            ],
        ],
        'parameters.0.value',
    ],
    'unsupported value type' => [
        [
            [
                'name' => 'Potencia',
                'value' => 50,
                'value_type' => 'unknown',
            ],
        ],
        'parameters.0.value_type',
    ],
    'negative display order' => [
        [
            [
                'name' => 'Velocidad',
                'value' => 300,
                'value_type' => 'number',
                'display_order' => -1,
            ],
        ],
        'parameters.0.display_order',
    ],
    'empty text value' => [
        [
            [
                'name' => 'Material',
                'value' => '   ',
                'value_type' => 'text',
            ],
        ],
        'parameters.0.value',
    ],
]);

test('accumulates independent structural and semantic parameter errors', function () {
    try {
        app(TechnicalParametersValidator::class)->validate([
            ['value' => true, 'value_type' => 'number', 'unit' => new stdClass],
            ['name' => 'Velocidad', 'value' => '1,25', 'value_type' => 'number', 'display_order' => new stdClass],
            ['name' => 'Aire', 'value' => 'false', 'value_type' => 'boolean'],
            ['name' => 'Modo', 'value' => [], 'value_type' => 'text', 'observation' => []],
            ['name' => 'Sin tipo', 'value' => new stdClass],
            ['name' => 'Tipo inválido', 'value' => new stdClass, 'value_type' => new stdClass],
            ['name' => 'Sin valor', 'value_type' => 'text'],
            ['name' => 'Valor nulo', 'value_type' => 'text', 'value' => null],
            [],
            null,
            'escalar',
            new stdClass,
            ['name' => 'Clave adicional', 'value' => INF, 'value_type' => 'number', 'extra' => true],
        ]);

        $this->fail('Se esperaba un error de validación.');
    } catch (ValidationException $exception) {
        $errors = $exception->errors();

        expect($errors)->toHaveKeys([
            'parameters.0.name', 'parameters.0.unit', 'parameters.1.display_order',
            'parameters.3.observation', 'parameters.4.value_type', 'parameters.5.value_type',
            'parameters.8', 'parameters.9', 'parameters.10', 'parameters.11', 'parameters.12',
        ])->not->toHaveKey('parameters.4.value')->not->toHaveKey('parameters.5.value');

        foreach ([
            0 => 'parameter_numeric',
            1 => 'parameter_numeric',
            2 => 'parameter_boolean',
            3 => 'parameter_text',
            7 => 'parameter_text',
            12 => 'parameter_numeric',
        ] as $index => $message) {
            expect($errors["parameters.{$index}.value"])->toBe([__("experiences.{$message}")]);
        }

        expect($errors['parameters.6.value'])->toHaveCount(1)
            ->not->toBe([__('experiences.parameter_text')]);
    }
});

test('rejects malformed parameter lists without reindexing', function (array $parameters) {
    try {
        app(TechnicalParametersValidator::class)->validate($parameters);

        $this->fail('Se esperaba un error de validación.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['parameters' => ['El campo parámetros técnicos debe ser una lista.']]);
    }
})->with([
    'associative' => [['first' => ['name' => 'Modo', 'value' => 'suave', 'value_type' => 'text']]],
    'with a gap' => [[2 => ['name' => 'Modo', 'value' => 'suave', 'value_type' => 'text']]],
]);

test('preserves technical representations and optional fields', function (string $type, mixed $value, string $expected) {
    $parameter = [
        'name' => 'Parámetro',
        'value' => $value,
        'value_type' => $type,
        'unit' => null,
        'observation' => 'Nota',
        'display_order' => 4294967295,
    ];

    expect(app(TechnicalParametersValidator::class)->validate([$parameter]))
        ->toBe([array_replace($parameter, ['value' => $expected])]);
})->with([
    ['number', -12, '-12'],
    ['number', '-0.123456789123456789', '-0.123456789123456789'],
    ['number', '1.2300e-7', '1.2300e-7'],
    ['boolean', true, '1'],
    ['boolean', 1, '1'],
    ['boolean', '1', '1'],
    ['boolean', false, '0'],
    ['boolean', 0, '0'],
    ['boolean', '0', '0'],
    ['text', '  dos  espacios  ', 'dos  espacios'],
    ['string', '  alias  de texto  ', 'alias  de texto'],
    ['text', '  '.str_repeat('á', 255).'  ', str_repeat('á', 255)],
]);

test('reports exactly one error for incompatible or overlong values', function (string $type, mixed $value, string $message) {
    try {
        app(TechnicalParametersValidator::class)->validate([
            ['name' => 'Parámetro', 'value' => $value, 'value_type' => $type],
        ]);

        $this->fail('Se esperaba un error de validación.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['parameters.0.value' => [__("experiences.{$message}")]]);
    }
})->with([
    ['boolean', 'true', 'parameter_boolean'],
    ['boolean', 0.0, 'parameter_boolean'],
    ['boolean', 1.0, 'parameter_boolean'],
    ['number', NAN, 'parameter_numeric'],
    ['number', new stdClass, 'parameter_numeric'],
    ['string', new stdClass, 'parameter_text'],
    ['text', '  '.str_repeat('á', 256).'  ', 'parameter_max_length'],
    ['number', str_repeat('1', 256), 'parameter_max_length'],
]);
