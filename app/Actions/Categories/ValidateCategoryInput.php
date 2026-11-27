<?php

namespace App\Actions\Categories;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

class ValidateCategoryInput
{
    /** @return array<string, list<string|In>> */
    public static function creation(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', Rule::in(['material', 'work_type'])],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, list<string|In>> */
    public static function edition(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, list<string|In>> */
    public static function status(): array
    {
        return [
            'active' => ['required', 'boolean:strict'],
        ];
    }
}
