<?php

namespace App\Actions\Experiences;

use App\Concerns\Actions\Experiences\CreatesApprovedExperienceVersion;
use App\Models\User;
use App\Validators\ExperienceTechnicalDataValidator;
use App\Validators\TechnicalParametersValidator;
use Illuminate\Support\Facades\DB;

class VersionApprovedExperienceParameters
{
    use CreatesApprovedExperienceVersion;

    public function __construct(
        private readonly TechnicalParametersValidator $validator,
        private readonly ExperienceTechnicalDataValidator $technicalValidator,
        private readonly TechnicalCollectionComparator $comparator,
        private readonly LockExperienceRevision $writer,
    ) {}

    /** @param array<array-key, mixed> $parameters */
    public function execute(User $author, int $experienceId, int $sourceRevisionId, array $parameters): ExperienceVersionResult
    {
        return DB::transaction(function () use ($author, $experienceId, $sourceRevisionId, $parameters): ExperienceVersionResult {
            [$experience, $source] = $this->lockApprovedSource($author, $experienceId, $sourceRevisionId);
            $validated = $this->validator->validate($parameters);

            if ($this->comparator->parameters($this->versionParameters($source), $validated)) {
                return new ExperienceVersionResult(false, $source);
            }

            $target = $this->createApprovedVersion($experience, $source, [], parameters: $validated);

            return new ExperienceVersionResult(true, $target);
        });
    }
}
