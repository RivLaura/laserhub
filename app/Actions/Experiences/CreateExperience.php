<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\User;
use App\Validators\ExperienceContentValidator;
use App\Validators\ExperienceTechnicalDataValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CreateExperience
{
    public function __construct(
        private readonly ExperienceTechnicalDataValidator $technicalValidator,
        private readonly ExperienceContentValidator $contentValidator
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $user, array $data): Experience
    {
        Gate::forUser($user)->authorize(
            'create',
            Experience::class
        );

        $validated = $this->technicalValidator->validateForCreation($data, $this->contentValidator->creationRules());

        return DB::transaction(function () use (
            $user,
            $validated
        ): Experience {
            $experience = $user->experiences()->create([
                'status' => Experience::STATUS_PENDING,
            ]);

            $experience->revisions()->create([
                'version_number' => 1,
                ...$validated,
            ]);

            return $experience->load('revisions');
        });
    }
}
