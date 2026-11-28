<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ReorderExperiencePhotos
{
    private const int MAX_DISPLAY_ORDER = 4294967295;

    /**
     * @param  array<array-key, mixed>  $photoIds
     */
    public function execute(
        User $user,
        ExperienceRevision $revision,
        array $photoIds,
    ): void {
        $revisionId = $revision->getRawOriginal('id');
        $experienceId = $revision->getRawOriginal('experience_id');

        if (! $revision->exists || $revisionId === null || $experienceId === null
            || $revision->isDirty(['id', 'experience_id'])) {
            throw (new ModelNotFoundException)->setModel(ExperienceRevision::class);
        }

        DB::transaction(function () use ($user, $revisionId, $experienceId, $photoIds): void {
            $experience = Experience::query()
                ->whereKey($experienceId)
                ->lockForUpdate()
                ->firstOrFail();

            $currentRevision = $experience->revisions()
                ->whereKey($revisionId)
                ->lockForUpdate()
                ->firstOrFail();

            $currentRevision->setRelation('experience', $experience);

            $latestRevision = $experience->revisions()
                ->orderByDesc('version_number')
                ->lockForUpdate()
                ->first();

            // An outer InnoDB transaction may have opened an older snapshot before taking the lock.
            if (! $currentRevision->is($latestRevision)
                || $currentRevision->moderations()->lockForUpdate()->first() !== null) {
                throw new AuthorizationException;
            }

            Gate::forUser($user)->authorize('update', $currentRevision);

            $photos = $currentRevision->photos()->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $photoCount = count($photoIds);

            if (! array_is_list($photoIds) || $photoCount > self::MAX_DISPLAY_ORDER || $photoCount !== $photos->count()) {
                throw $this->invalidPhotoIds();
            }

            $seen = [];
            foreach ($photoIds as $photoId) {
                if (! is_int($photoId) || $photoId <= 0 || isset($seen[$photoId]) || ! $photos->has($photoId)) {
                    throw $this->invalidPhotoIds();
                }
                $seen[$photoId] = true;
            }

            foreach ($photoIds as $index => $photoId) {
                if (! $photos[$photoId]->update(['display_order' => $index + 1])) {
                    throw new RuntimeException('No se pudo actualizar la posición de la fotografía.');
                }
            }
        });
    }

    private function invalidPhotoIds(): ValidationException
    {
        return ValidationException::withMessages([
            'photo_ids' => __('El orden de las fotografías no es válido. Recargá el listado y volvé a intentarlo.'),
        ]);
    }
}
