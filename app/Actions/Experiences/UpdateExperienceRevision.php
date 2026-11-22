<?php

namespace App\Actions\Experiences;

use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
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
     */
    public function execute(
        User $user,
        ExperienceRevision $revision,
        array $data
    ): ExperienceRevision {
        Gate::forUser($user)->authorize('update', $revision);

        $revision->update([
            'title' => $data['title'] ?? $revision->title,
            'description' => $data['description'] ?? $revision->description,
            'result' => $data['result'] ?? $revision->result,
            'observations' => array_key_exists('observations', $data)
                ? $data['observations']
                : $revision->observations,
            'design_characteristics' => array_key_exists('design_characteristics', $data)
                ? $data['design_characteristics']
                : $revision->design_characteristics,
        ]);

        return $revision->refresh();
    }
}
