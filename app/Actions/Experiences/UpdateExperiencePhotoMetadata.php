<?php

namespace App\Actions\Experiences;

use App\Models\ExperienceRevision;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class UpdateExperiencePhotoMetadata
{
    public function __construct(
        private readonly LockExperienceRevision $writer = new LockExperienceRevision
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(
        User $user,
        ExperienceRevision $revision,
        Photo $photo,
        array $data
    ): Photo {
        [$experienceId, $revisionId] = $this->writer->identity($revision);
        [$photoRevisionId, $photoId] = $this->writer->identity($photo);

        if ($photoRevisionId !== $revisionId) {
            throw (new ModelNotFoundException)->setModel(Photo::class);
        }

        return DB::transaction(function () use (
            $user,
            $experienceId,
            $revisionId,
            $photoId,
            $data
        ): Photo {
            $currentRevision = $this->writer->editable($user, $experienceId, $revisionId);

            // La fotografía debe pertenecer a esa revisión.
            $currentPhoto = $currentRevision->photos()
                ->whereKey($photoId)
                ->lockForUpdate()
                ->firstOrFail();

            // No admitir cambios de archivo, ruta,
            // propietario o revisión.
            $validated = Validator::make($data, [
                'alt_text' => [
                    'sometimes',
                    'nullable',
                    'string',
                    'max:255',
                ],
                'display_order' => [
                    'sometimes',
                    'nullable',
                    'integer',
                    'min:0',
                    'max:4294967295',
                ],
            ])->validate();

            if ($validated === []) {
                throw ValidationException::withMessages([
                    'photo_metadata' => __('experiences.photo_metadata_required'),
                ]);
            }

            if (! $currentPhoto->update($validated)) {
                throw new RuntimeException('Photo metadata update was cancelled.');
            }

            return $currentPhoto->refreshForUpdate();
        });
    }
}
