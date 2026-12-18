<?php

namespace App\Validators;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as LaravelValidator;

class TechnicalParametersValidator
{
    private const VALUE_TYPES = ['number', 'boolean', 'text', 'string'];

    /**
     * @param  array<array-key, mixed>  $parameters
     * @return array<int, array<string, mixed>>
     */
    public function validate(array $parameters): array
    {
        $validator = Validator::make(
            ['parameters' => $parameters],
            [
                'parameters' => ['array', 'list'],
                'parameters.*' => [
                    'required',
                    'array:name,value,unit,value_type,observation,display_order',
                ],
                'parameters.*.name' => [
                    'bail',
                    'required',
                    'string',
                    'max:255',
                ],
                'parameters.*.value' => ['present'],
                'parameters.*.value_type' => [
                    'bail',
                    'required',
                    'string',
                    Rule::in(self::VALUE_TYPES),
                ],
                'parameters.*.unit' => [
                    'bail',
                    'nullable',
                    'string',
                    'max:255',
                ],
                'parameters.*.observation' => [
                    'nullable',
                    'string',
                ],
                'parameters.*.display_order' => [
                    'bail',
                    'nullable',
                    'integer',
                    'min:0',
                    'max:4294967295',
                ],
            ]
        );

        $normalizedValues = [];

        $validator->after(function (LaravelValidator $validator) use ($parameters, &$normalizedValues): void {
            if (! array_is_list($parameters)) {
                return;
            }

            foreach ($parameters as $index => $parameter) {
                if (! is_array($parameter) || ! array_key_exists('value', $parameter)) {
                    continue;
                }

                $type = $parameter['value_type'] ?? null;

                if (! in_array($type, self::VALUE_TYPES, true)) {
                    continue;
                }

                $value = $parameter['value'];
                $field = "parameters.{$index}.value";

                if ($type === 'number') {
                    if (
                        is_bool($value)
                        || ! is_numeric($value)
                        || (is_float($value) && ! is_finite($value))
                    ) {
                        $validator->errors()->add($field, __('experiences.parameter_numeric'));

                        continue;
                    }

                    $normalized = (string) $value;
                } elseif ($type === 'boolean') {
                    if (! in_array($value, [
                        true, false, 0, 1, '0', '1',
                    ], true)) {
                        $validator->errors()->add($field, __('experiences.parameter_boolean'));

                        continue;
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
                        $validator->errors()->add($field, __('experiences.parameter_text'));

                        continue;
                    }

                    $normalized = trim($value);
                }

                if (mb_strlen($normalized) > 255) {
                    $validator->errors()->add($field, __('experiences.parameter_max_length'));

                    continue;
                }

                $normalizedValues[$index] = $normalized;
            }
        });

        /** @var array<int, array<string, mixed>> $items */
        $items = $validator->validate()['parameters'];

        foreach ($normalizedValues as $index => $value) {
            $items[$index]['value'] = $value;
        }

        return $items;
    }
}
