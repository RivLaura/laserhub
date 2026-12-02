<?php

namespace App\Validators;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ExperienceContentValidator
{
    /** @return array<string, list<string>> */
    public function creationRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'result' => ['required', 'string'],
        ];
    }

    /** @return array<string, list<string>> */
    public function combinedRules(): array
    {
        return [...$this->creationRules(), ...$this->sharedRules()];
    }

    /** @return array<string, list<string>> */
    public function sharedRules(): array
    {
        return [
            'observations' => ['nullable', 'string'],
            'design_characteristics' => ['nullable', 'string'],
        ];
    }

    /** @return array<string, list<string>> */
    public function partialRules(): array
    {
        return array_map(fn (array $rules): array => ['sometimes', ...$rules], $this->combinedRules());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function validatePartial(array $data): array
    {
        return Validator::make($this->forValidation($data), $this->partialRules())->validate();
    }

    /**
     * Represent whitespace-only required text as empty for validation only.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function forValidation(array $data): array
    {
        foreach (array_keys($this->creationRules()) as $field) {
            $value = $data[$field] ?? null;

            if (is_string($value) && Str::trim($value) === '') {
                $data[$field] = '';
            }
        }

        return $data;
    }
}
