<?php

use App\Support\LaserParameters\ParameterClassifier;
use App\Support\LaserParameters\ParameterKind;

test('recognizes the main laser parameters and normalizes their unit', function (
    string $name,
    string|int|float $value,
    ?string $unit,
    ParameterKind $kind,
    float $normalized,
    string $canonicalUnit,
) {
    $classified = ParameterClassifier::classify($name, $value, $unit, 'number');

    expect($classified)->not->toBeNull()
        ->and($classified->kind)->toBe($kind)
        ->and($classified->value)->toEqualWithDelta($normalized, 0.000001)
        ->and($classified->unit)->toBe($canonicalUnit);
})->with([
    'potencia en %' => ['Potencia', '30', '%', ParameterKind::Power, 30, '%'],
    'potencia de corte' => ['Potencia de corte', 100, '%', ParameterKind::Power, 100, '%'],
    'potencia en W' => ['Potencia', '5,5', 'W', ParameterKind::Power, 5.5, 'W'],
    'potencia en mW' => ['Power', '500', 'mW', ParameterKind::Power, 0.5, 'W'],
    'velocidad en mm/s' => ['Velocidad', '300', 'mm/s', ParameterKind::Speed, 300, 'mm/s'],
    'velocidad en mm/min' => ['Velocidad de corte', '400', 'mm/min', ParameterKind::Speed, 400 / 60, 'mm/s'],
    'velocidad en m/min' => ['Speed', '1,2', 'm/min', ParameterKind::Speed, 20, 'mm/s'],
    'frecuencia en kHz' => ['Frecuencia', '40', 'kHz', ParameterKind::Frequency, 40, 'kHz'],
    'frecuencia sin unidad' => ['Frecuencia', '30', null, ParameterKind::Frequency, 30, 'kHz'],
    'frecuencia en Hz' => ['Frequency', '20000', 'Hz', ParameterKind::Frequency, 20, 'kHz'],
    'pasadas' => ['Pasadas', '2', null, ParameterKind::Passes, 2, ''],
    'pasadas de corte' => ['Pasadas de corte', 3, 'x', ParameterKind::Passes, 3, ''],
    'intervalo en mm' => ['Intervalo', '0.03', 'mm', ParameterKind::LineInterval, 0.03, 'mm'],
    'intervalo en µm' => ['Intervalo de línea', '50', 'µm', ParameterKind::LineInterval, 0.05, 'mm'],
    'resolución en DPI' => ['Resolución', '254', 'DPI', ParameterKind::LineInterval, 0.1, 'mm'],
    'DPI sin unidad' => ['DPI', '508', null, ParameterKind::LineInterval, 0.05, 'mm'],
    'unidad pegada al valor' => ['Velocidad', '250 mm/s', null, ParameterKind::Speed, 250, 'mm/s'],
    'sin tildes ni mayúsculas' => ['RESOLUCION', '300', 'dpi', ParameterKind::LineInterval, 25.4 / 300, 'mm'],
]);

test('keeps as free text what cannot be recognized safely', function (?string $name, mixed $value, ?string $unit, string $type) {
    expect(ParameterClassifier::classify($name, $value, $unit, $type))->toBeNull();
})->with([
    'potencia sin unidad' => ['Potencia', '30', null, 'number'],
    'potencia mayor a 100 %' => ['Potencia', '130', '%', 'number'],
    'velocidad sin unidad' => ['Velocidad', '300', null, 'number'],
    'velocidad de salto' => ['Velocidad de salto', '3000', 'mm/s', 'number'],
    'potencia del tubo' => ['Potencia del tubo', '60', 'W', 'number'],
    'rango' => ['Potencia', '20-30', '%', 'text'],
    'texto' => ['Velocidad', 'lenta', 'mm/s', 'text'],
    'pasadas no enteras' => ['Pasadas', '1.5', null, 'number'],
    'cero' => ['Velocidad', '0', 'mm/s', 'number'],
    'sí/no' => ['Pasadas', '1', null, 'boolean'],
    'unidad desconocida' => ['Intervalo', '2', 's', 'number'],
    'otro parámetro' => ['Ángulo', '45', '°', 'number'],
    'sin nombre' => [null, '45', '%', 'number'],
]);

test('builds the columns to store and formats values in spanish', function () {
    expect(ParameterClassifier::columns('Velocidad', '2000', 'mm/min'))->toBe([
        'kind' => 'speed',
        'normalized_value' => '33.333333',
        'normalized_unit' => 'mm/s',
    ])->and(ParameterClassifier::columns('Modo', 'Línea', null, 'text'))->toBe([
        'kind' => null,
        'normalized_value' => null,
        'normalized_unit' => null,
    ])->and(ParameterClassifier::format(0.0846666, 'mm'))->toBe('0,0847 mm')
        ->and(ParameterClassifier::format(1500, 'mm/s'))->toBe('1.500 mm/s')
        ->and(ParameterClassifier::format(2, ''))->toBe('2');
});
