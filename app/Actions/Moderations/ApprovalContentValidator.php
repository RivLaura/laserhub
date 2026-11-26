<?php

namespace App\Actions\Moderations;

use App\Models\ExperienceRevision;
use Illuminate\Validation\ValidationException;

class ApprovalContentValidator
{
    public function validate(ExperienceRevision $revision): void
    {
        foreach (['title', 'description', 'result'] as $field) {
            if (trim((string) $revision->getAttribute($field)) === '') {
                throw ValidationException::withMessages([
                    $field => __('experiences.required_content'),
                ]);
            }
        }
    }
}
