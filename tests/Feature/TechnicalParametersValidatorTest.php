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
