<?php

namespace App\Validators;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as LaravelValidator;

class HatchConfigurationsValidator
{
    public function __construct(
        private readonly TechnicalParametersValidator $parametersValidator
    ) {}

    /**
     * @param  array<array-key, mixed>  $configurations
     * @return array<int, array<string, mixed>>
     */
    public function validate(array $configurations): array
    {
        $validator = Validator::make(
            ['configurations' => $configurations],
            [
                'configurations' => [
                    'array',
                    'list',
                    'max:50',
                ],
                'configurations.*' => [
                    'required',
                    'array:name,observation,display_order,parameters',
                ],
                'configurations.*.name' => [
                    'bail',
                    'nullable',
                    'string',
                    'max:255',
                ],
                'configurations.*.observation' => [
                    'nullable',
                    'string',
                ],
                'configurations.*.display_order' => [
                    'bail',
                    'nullable',
                    'integer',
                    'min:0',
                    'max:4294967295',
                ],
                'configurations.*.parameters' => [
                    'bail',
                    'sometimes',
                    'array',
                    'list',
                    'max:100',
                ],
            ]
        );

        $normalizedParameters = [];

        $validator->after(function (LaravelValidator $validator) use ($configurations, &$normalizedParameters): void {
            $errors = $validator->errors();

            if (! array_is_list($configurations) || $errors->has('configurations')) {
                return;
            }

            foreach ($configurations as $index => $configuration) {
                $prefix = "configurations.{$index}";

                if (! is_array($configuration) || $errors->has("{$prefix}.parameters")) {
                    continue;
                }

                $parameters = $configuration['parameters'] ?? [];

                if (! is_array($parameters)) {
                    continue;
                }

                foreach ($parameters as $parameterIndex => $parameter) {
                    if (is_array($parameter) && array_key_exists('observation', $parameter)) {
                        $errors->add(
                            "{$prefix}.parameters.{$parameterIndex}.observation",
                            __('experiences.hatch_parameter_observation')
                        );
                    }
                }

                try {
                    $normalizedParameters[$index] = $this->parametersValidator->validate($parameters);
                } catch (ValidationException $exception) {
                    foreach ($exception->errors() as $field => $messages) {
                        if ($errors->has("{$prefix}.{$field}")) {
                            continue;
                        }

                        foreach ($messages as $message) {
                            $errors->add("{$prefix}.{$field}", $message);
                        }
                    }
                }
            }
        });

        /** @var array<int, array<string, mixed>> $items */
        $items = $validator->validate()['configurations'];

        foreach ($normalizedParameters as $index => $parameters) {
            $items[$index]['parameters'] = $parameters;
        }

        return $items;
    }
}
