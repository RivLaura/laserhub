<?php

namespace App\Actions\Experiences;

use App\Models\ExperienceRevision;

final readonly class ExperienceVersionResult
{
    public function __construct(
        public bool $created,
        public ExperienceRevision $revision,
    ) {}
}
