<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * @phpstan-import-type AdminAuthor from AdminExperienceSummary
 * @phpstan-import-type AdminRevision from AdminExperienceSummary
 */
class GetAdminExperienceCurrentRevision
{
    public function __construct(private AdminExperienceSummary $summary) {}

    /**
     * La experiencia y sus relaciones se leen en la misma transacción.
     *
     * @return array{experience: array{id: int, status: string, author: AdminAuthor}, latest_revision: AdminRevision}
     */
    public function execute(User $actor, int $experienceId): array
    {
        Gate::forUser($actor)->authorize('viewAdminList', Experience::class);

        return DB::transaction(function () use ($experienceId): array {
            $experience = $this->summary->query()->findOrFail($experienceId);
            $revision = $this->summary->revision($experience);
            abort_if($revision === null, 404);

            return [
                'experience' => $this->summary->experience($experience),
                'latest_revision' => $revision,
            ];
        });
    }
}
