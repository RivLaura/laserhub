<?php

namespace App\Validators;

final class ModerationDecisionValidator
{
    /**
     * @return array{observation: list<string>}
     */
    public static function approvalRules(): array
    {
        return ['observation' => ['sometimes', 'nullable', 'string', 'max:2000']];
    }

    /**
     * @return array{reason: list<string>, observation: list<string>}
     */
    public static function rejectionRules(): array
    {
        return ['reason' => ['required', 'string', 'max:2000'], ...self::approvalRules()];
    }
}
