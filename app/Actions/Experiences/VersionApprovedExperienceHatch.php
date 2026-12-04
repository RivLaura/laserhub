<?php

namespace App\Actions\Experiences;

use App\Concerns\Actions\Experiences\CreatesApprovedExperienceVersion;
use App\Models\User;
use App\Validators\ExperienceTechnicalDataValidator;
use App\Validators\HatchConfigurationsValidator;
use Illuminate\Support\Facades\DB;

class VersionApprovedExperienceHatch
{
    use CreatesApprovedExperienceVersion;

    public function __construct(
        private readonly HatchConfigurationsValidator $validator,
        private readonly ExperienceTechnicalDataValidator $technicalValidator,
        private readonly TechnicalCollectionComparator $comparator,
        private readonly LockExperienceRevision $writer,
    ) {}

    /** @param array<array-key, mixed> $configurations */
    public function execute(User $author, int $experienceId, int $sourceRevisionId, array $configurations): ExperienceVersionResult
    {
        return DB::transaction(function () use ($author, $experienceId, $sourceRevisionId, $configurations): ExperienceVersionResult {
            [$experience, $source] = $this->lockApprovedSource($author, $experienceId, $sourceRevisionId);
            $validated = $this->validator->validate($configurations);

            $parameters = $this->versionParameters($source);
            if ($this->comparator->hatch($this->versionConfigurations($source), $validated)) {
                return new ExperienceVersionResult(false, $source);
            }

            $target = $this->createApprovedVersion($experience, $source, [], $parameters, $validated);

            return new ExperienceVersionResult(true, $target);
        });
    }
}
