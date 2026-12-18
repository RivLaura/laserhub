<?php

use App\Actions\Experiences\TechnicalCollectionComparator;

test('compares numeric parameter values exactly', function (string $left, string $right, bool $equivalent) {
    $parameter = ['name' => 'Potencia', 'value_type' => 'number'];

    expect((new TechnicalCollectionComparator)->parameters(
        [[...$parameter, 'value' => $left]],
        [[...$parameter, 'value' => $right]],
    ))->toBe($equivalent);
})->with([
    ['10', '10', true],
    ['10.0', '1e1', true],
    ["\f +001.000e+1\t", '10', true],
    ['-.100', '-1e-1', true],
    ['-0e999999999999999999999', '0', true],
    ['9007199254740992', '9007199254740993', false],
    ['0.123456789012345678901', '0.123456789012345678902', false],
    ['10e999999999999999999999', '1e1000000000000000000000', true],
    ['.01e-999999999999999999999', '1e-1000000000000000000001', true],
    ['1e999999999999999999999', '1e1000000000000000000000', false],
    ['1e-999999999999999999999', '10e-1000000000000000000000', true],
    ['1e+9223372036854775808', '1e+9223372036854775807', false],
    ['historical value', '0', false],
]);

test('compares parameters in visible order preserving ties and multiplicity', function () {
    $comparator = new TechnicalCollectionComparator;
    $first = ['name' => 'A', 'value' => '1', 'value_type' => 'boolean', 'display_order' => null, 'id' => 2];
    $second = ['name' => 'B', 'value' => '2', 'value_type' => 'number', 'display_order' => 0, 'id' => 1];
    $renumbered = [
        [...$first, 'id' => 7, 'value' => true, 'unit' => null, 'observation' => null, 'display_order' => 4],
        [...$second, 'id' => 6, 'display_order' => 4],
    ];

    expect($comparator->parameters([$first, $second], $renumbered))->toBeTrue()
        ->and($comparator->parameters([$first, $second], array_reverse($renumbered)))->toBeFalse()
        ->and($comparator->parameters([$first, $first], [$first]))->toBeFalse()
        ->and($comparator->parameters([$first], []))->toBeFalse()
        ->and($comparator->parameters([], []))->toBeTrue()
        ->and($comparator->parameters([$first], [[...$first, 'value_type' => 'number']]))->toBeFalse()
        ->and($comparator->parameters([$first], [[...$first, 'unit' => '%']]))->toBeFalse()
        ->and($comparator->parameters([$first], [[...$first, 'observation' => 'Nueva']]))->toBeFalse()
        ->and($comparator->parameters([[...$first, 'value_type' => 'text']], [[...$first, 'value_type' => 'string']]))->toBeFalse();
});

test('compares Hatch by configuration sequence and by the children within each configuration', function () {
    $comparator = new TechnicalCollectionComparator;
    $first = ['name' => 'A', 'value' => '1e1', 'value_type' => 'number'];
    $second = ['name' => 'B', 'value' => '20', 'value_type' => 'number'];
    $configuration = ['name' => 'Hatch', 'display_order' => null, 'parameters' => [$first, $second]];
    $empty = ['name' => 'Vacía', 'display_order' => 5];

    expect($comparator->hatch([$configuration, $empty], [
        [...$configuration, 'id' => 88, 'observation' => null, 'display_order' => 1,
            'parameters' => [[...$first, 'value' => '10.0', 'display_order' => 1], [...$second, 'display_order' => 2]]],
        [...$empty, 'parameters' => [], 'display_order' => 2],
    ]))->toBeTrue()
        ->and($comparator->hatch([$configuration, $empty], [[...$configuration, 'parameters' => [$second, $first]], $empty]))->toBeFalse()
        ->and($comparator->hatch([$configuration, $empty], [[...$configuration, 'parameters' => [$first]], [...$empty, 'parameters' => [$second]]]))->toBeFalse()
        ->and($comparator->hatch([$configuration, $empty], [[...$configuration, 'display_order' => 6], $empty]))->toBeFalse()
        ->and($comparator->hatch([$configuration], [[...$configuration, 'name' => 'Otro']]))->toBeFalse()
        ->and($comparator->hatch([$configuration], [[...$configuration, 'observation' => 'Nueva']]))->toBeFalse()
        ->and($comparator->hatch([$empty, $empty], [$empty]))->toBeFalse()
        ->and($comparator->hatch([], []))->toBeTrue();
});
