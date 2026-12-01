<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class UpdateExperienceRevision
{
    /**
     * @param  array{
     *     title?: string,
     *     description?: string,
     *     result?: string,
     *     observations?: string|null,
     *     design_characteristics?: string|null
     * } $data
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function execute(
        User $user,
        ExperienceRevision $revision,
        array $data
    ): ExperienceRevision {
        $revisionId = $revision->getRawOriginal('id');
        $experienceId = $revision->getRawOriginal('experience_id');

        if (! $revision->exists || $revisionId === null || $experienceId === null
            || $revision->isDirty(['id', 'experience_id'])) {
            throw (new ModelNotFoundException)->setModel(ExperienceRevision::class);
        }

        return DB::transaction(function () use ($user, $revisionId, $experienceId, $data): ExperienceRevision {
            $experience = Experience::query()
                ->whereKey($experienceId)
                ->lockForUpdate()
                ->firstOrFail();

            $currentRevision = $experience->revisions()
                ->whereKey($revisionId)
                ->lockForUpdate()
                ->firstOrFail();

            $currentRevision->setRelation('experience', $experience);

            Gate::forUser($user)->authorize('update', $currentRevision);

            $currentRevision->update([
                'title' => $data['title'] ?? $currentRevision->title,
                'description' => $data['description'] ?? $currentRevision->description,
                'result' => $data['result'] ?? $currentRevision->result,
                'observations' => array_key_exists('observations', $data)
                    ? $data['observations']
                    : $currentRevision->observations,
                'design_characteristics' => array_key_exists('design_characteristics', $data)
                    ? $data['design_characteristics']
                    : $currentRevision->design_characteristics,
            ]);

            return $currentRevision->refresh();
        });
    }
}
