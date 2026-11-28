<?php

use App\Services\Ai\TechnicalValueValidator;

/*
 * Validación de valores técnicos (SCRUM-199): qué valores y citas del texto del modelo no
 * figuran en el CONTEXTO ni en la consulta. Sin base ni modelo.
 */

const VALIDATOR_CONTEXT = "[E1]\nMaterial: Madera (Pino, 3 mm)\nMáquina: xTool D1 (10W)\n"
    ."Parámetros: Potencia: 60 %; Velocidad: 33 mm/s; Resolución: 254 DPI; Pasadas: 1; Ángulo: 45°\n"
    ."[E2]\nParámetros: Potencia: 40 %; Velocidad: 2000 mm/min; Frecuencia: 20,5 kHz";

function unverifiedValues(string $answer, string $question = 'grabar pino', int $sources = 2, bool $settingsOnly = false, string $context = VALIDATOR_CONTEXT): array
{
    return app(TechnicalValueValidator::class)->unverified($answer, $context, $question, $sources, $settingsOnly);
}

test('detecta los valores y las citas no verificados', function (string $answer, array $expected) {
    expect(unverifiedValues($answer))->toBe($expected);
})->with([
    'valor presente' => ['Usá 60 % [E1].', []],
    'coma decimal' => ['Frecuencia de 20,5 kHz [E2].', []],
    'punto decimal equivale a coma' => ['Frecuencia de 20.5 kHz.', []],
    'sin espacio' => ['Potencia 60% y 33mm/s.', []],
    'ceros sobrantes' => ['Potencia 60,0 % y 33.00 mm/s.', []],
    'mayúsculas en la unidad' => ['Resolución de 254 dpi.', []],
    'pasadas desde "Pasadas: 1"' => ['Hacé 1 pasada.', []],
    'pasadas en plural' => ['Hacé 1 pasadas.', []],
    'pasadas no registradas' => ['Hacé 3 pasadas.', ['3 pasadas']],
    'grados sin espacio' => ['Con un ángulo de 45°.', []],
    'grados no registrados' => ['Con un ángulo de 90 °.', ['90°']],
    'valor inventado' => ['Usá 55 %.', ['55 %']],
    'rango con guion verificado' => ['Entre potencias 40-60 %.', []],
    'rango con guion no verificado' => ['Usá 50-60 % [E1].', ['50 %']],
    'rango con raya y espacios' => ['Usá 50 – 70 %.', ['50 %', '70 %']],
    'rango con "a"' => ['Velocidad de 1500 a 2000 mm/min.', ['1500 mm/min']],
    'rango con "a" verificado' => ['Potencia de 40 a 60 %.', []],
    'rango con "entre…y"' => ['Potencia entre 50 y 60 %.', ['50 %']],
    'rango con "entre…y" verificado' => ['Potencia entre 40 y 60 %.', []],
    'mm no se confunde con mm/s' => ['Espesor de 33 mm.', ['33 mm']],
    'mm/s no se confunde con mm' => ['Velocidad de 3 mm/s.', ['3 mm/s']],
    'W no matchea dentro de Wh' => ['Consume 10 Wh.', []],
    'W de la máquina' => ['Con tu láser de 10 W.', []],
    'no convierte unidades' => ['Velocidad de 2000 mm/min.', []],
    'mm/min contra mm/s' => ['Velocidad de 33 mm/min.', ['33 mm/min']],
    'cita válida' => ['Según [E1] y [E2].', []],
    'citas inválidas' => ['Según [E0], [E1] y [E9].', ['[E0]', '[E9]']],
    'sin repetidos y en orden' => ['[E9] Usá 55 %, luego 70 % y otra vez 55,0 % [E9] y 3 pasadas.', ['[E9]', '55 %', '70 %', '3 pasadas']],
    'texto sin números' => ['Probá primero en material de descarte.', []],
    'número sin unidad' => ['Seguí estos 3 pasos.', []],
]);

test('"2000 mm/min" no se verifica con "33 mm/s" en el contexto', function () {
    expect(unverifiedValues('Velocidad de 2000 mm/min.', context: 'Velocidad: 33 mm/s'))->toBe(['2000 mm/min']);
});

test('los valores que escribió el usuario se aceptan', function () {
    expect(unverifiedValues('Con tu láser de 5,5 W usá 60 %.', question: 'tengo un láser de 5.5 W, ¿cómo grabo pino?'))->toBe([]);
});

test('con settingsOnly solo cuentan las unidades de configuración', function (string $answer, array $expected) {
    expect(unverifiedValues($answer, question: 'grabar corcho con un láser de 10 W', sources: 0, settingsOnly: true, context: ''))->toBe($expected);
})->with([
    'acepta µm descriptivo' => ['La longitud de onda del CO2 es 10,6 µm.', []],
    'acepta μ griega' => ['La longitud de onda del CO2 es 10,6 μm.', []],
    'acepta nm descriptivo' => ['Un diodo de 450 nm.', []],
    'acepta W de la consulta' => ['Si tu máquina tiene 10 W, empezá bajo.', []],
    'rechaza %' => ['Probá 40 %.', ['40 %']],
    'rechaza velocidad y pasadas' => ['Probá 300 mm/s y 2 pasadas.', ['300 mm/s', '2 pasadas']],
    'rechaza citas' => ['Según [E1].', ['[E1]']],
]);

test('las unidades salen de config', function () {
    config(['ai.validation.units' => ['%']]);

    expect(unverifiedValues('Usá 55 % y 99 mm/s.'))->toBe(['55 %']);
});

/*
 * Separador de miles (SCRUM-203): "1.500" se lee como 1,5 o como 1500, y alcanza con que
 * cualquiera de las dos lecturas figure en el contexto con una unidad compatible.
 */
test('el separador de miles acepta cualquiera de sus dos lecturas', function (string $answer, string $context, array $expected) {
    expect(unverifiedValues($answer, context: $context))->toBe($expected);
})->with([
    '1.500 mm/min con 1500 en el contexto' => ['Velocidad de 1.500 mm/min.', 'Velocidad: 1500 mm/min', []],
    '1.500 mm con 1.5 mm de espesor' => ['Una placa de 1.500 mm.', 'Material: Metal (Acero, 1.5 mm)', []],
    '1.500 mm con 1,5 mm de espesor' => ['Una placa de 1.500 mm.', 'Material: Metal (Acero, 1,5 mm)', []],
    '12.000 mm/min con 12000' => ['Velocidad de 12.000 mm/min.', 'Velocidad: 12000 mm/min', []],
    '1.000.000 mm/min solo como entero' => ['Velocidad de 1.000.000 mm/min.', 'Velocidad: 1000000 mm/min', []],
    'ninguna lectura en el contexto' => ['Velocidad de 2.500 mm/min.', 'Velocidad: 1500 mm/min; Espesor: 1.5 mm', ['2.500 mm/min']],
    'la unidad tiene que ser compatible' => ['Velocidad de 1.500 mm/s.', 'Velocidad: 1500 mm/min', ['1.500 mm/s']],
    'en un rango' => ['Probá 1.500-2.000 mm/min.', 'Velocidad: 1500 mm/min', ['2.000 mm/min']],
    'el contexto con separador también vale' => ['Velocidad de 1500 mm/min.', 'Velocidad: 1.500 mm/min', []],
]);
