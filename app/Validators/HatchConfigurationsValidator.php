<?php

namespace App\Validators;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class HatchConfigurationsValidator
{
    public function __construct(
        private readonly TechnicalParametersValidator $parametersValidator
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $configurations
     * @return array<int, array<string, mixed>>
     */
    public function validate(array $configurations): array
    {
        $validated = Validator::make(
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
                    'nullable',
                    'string',
                    'max:255',
                ],
                'configurations.*.observation' => [
                    'nullable',
                    'string',
                ],
                'configurations.*.display_order' => [
                    'nullable',
                    'integer',
                    'min:0',
                    'max:4294967295',
                ],
                'configurations.*.parameters' => [
                    'sometimes',
                    'array',
                    'list',
                    'max:100',
                ],
            ]
        )->validate();

        /** @var array<int, array<string, mixed>> $items */
        $items = $validated['configurations'];

        foreach ($items as $index => $configuration) {
            /** @var array<int, array<string, mixed>> $parameters */
            $parameters = $configuration['parameters'] ?? [];

            try {
                $normalized = $this->parametersValidator
                    ->validate($parameters);
            } catch (ValidationException $exception) {
                $errors = [];

                foreach ($exception->errors() as $field => $messages) {
                    $errors["configurations.{$index}.{$field}"] = $messages;
                }

                throw ValidationException::withMessages($errors);
            }

            foreach ($normalized as $parameterIndex => $parameter) {
                if (array_key_exists('observation', $parameter)) {
                    throw ValidationException::withMessages([
                        "configurations.{$index}.parameters.{$parameterIndex}.observation" => 'Los parámetros Hatch no admiten observaciones individuales.',
                    ]);
                }
            }

            $items[$index]['parameters'] = $normalized;
        }

        return $items;
    }
}
