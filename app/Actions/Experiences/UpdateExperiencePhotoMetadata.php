<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class UpdateExperiencePhotoMetadata
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(
        User $user,
        ExperienceRevision $revision,
        Photo $photo,
        array $data
    ): Photo {
        return DB::transaction(function () use (
            $user,
            $revision,
            $photo,
            $data
        ): Photo {
            $experience = Experience::query()
                ->whereKey($revision->experience_id)
                ->lockForUpdate()
                ->firstOrFail();

            $currentRevision = $experience->revisions()
                ->whereKey($revision->id)
                ->firstOrFail();

            // Solo puede modificarse una revisión editable.
            Gate::forUser($user)->authorize(
                'update',
                $currentRevision
            );

            // La fotografía debe pertenecer a esa revisión.
            $currentPhoto = $currentRevision->photos()
                ->whereKey($photo->id)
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
                    'photo_metadata' => 'Debe indicar al menos un metadato válido para actualizar.',
                ]);
            }

            $currentPhoto->update($validated);

            return $currentPhoto->refresh();
        });
    }
}
