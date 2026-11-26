<?php

namespace App\Validators;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TechnicalParametersValidator
{
    /**
     * @param  array<int, array<string, mixed>>  $parameters
     * @return array<int, array<string, mixed>>
     */
    public function validate(array $parameters): array
    {
        $validated = Validator::make(
            ['parameters' => $parameters],
            [
                'parameters' => ['array', 'list'],
                'parameters.*' => [
                    'required',
                    'array:name,value,unit,value_type,observation,display_order',
                ],
                'parameters.*.name' => [
                    'required',
                    'string',
                    'max:255',
                ],
                'parameters.*.value' => ['present'],
                'parameters.*.value_type' => [
                    'required',
                    'string',
                    Rule::in(['number', 'boolean', 'text', 'string']),
                ],
                'parameters.*.unit' => [
                    'nullable',
                    'string',
                    'max:255',
                ],
                'parameters.*.observation' => [
                    'nullable',
                    'string',
                ],
                'parameters.*.display_order' => [
                    'nullable',
                    'integer',
                    'min:0',
                    'max:4294967295',
                ],
            ]
        )->validate();

        /** @var array<int, array<string, mixed>> $items */
        $items = $validated['parameters'];

        foreach ($items as $index => $parameter) {
            $value = $parameter['value'];
            $type = $parameter['value_type'];

            if ($type === 'number') {
                if (
                    is_bool($value)
                    || ! is_numeric($value)
                    || (is_float($value) && ! is_finite($value))
                ) {
                    throw ValidationException::withMessages([
                        "parameters.{$index}.value" => __('experiences.parameter_numeric'),
                    ]);
                }

                $normalized = (string) $value;
            } elseif ($type === 'boolean') {
                if (! in_array($value, [
                    true, false, 0, 1, '0', '1',
                ], true)) {
                    throw ValidationException::withMessages([
                        "parameters.{$index}.value" => __('experiences.parameter_boolean'),
                    ]);
                }

                $normalized = in_array(
                    $value,
                    [true, 1, '1'],
                    true
                ) ? '1' : '0';
            } else {
                if (
                    ! is_string($value)
                    || trim($value) === ''
                ) {
                    throw ValidationException::withMessages([
                        "parameters.{$index}.value" => __('experiences.parameter_text'),
                    ]);
                }

                $normalized = trim($value);
            }

            if (mb_strlen($normalized) > 255) {
                throw ValidationException::withMessages([
                    "parameters.{$index}.value" => __('experiences.parameter_max_length'),
                ]);
            }

            $items[$index]['value'] = $normalized;
        }

        return $items;
    }
}
