<?php

namespace App\Actions\Experiences;

use App\Models\ExperienceRevision;
use App\Models\Photo;
use Illuminate\Support\Facades\Storage;

class RevisionPhotoValidator
{
    public function hasValidPhoto(ExperienceRevision $revision, bool $lockForUpdate = false): bool
    {
        $allowedMimeTypes = (array) config('photos.allowed_mime_types');
        $maxBytes = (int) config('photos.max_size_kb') * 1024;
        $disk = (string) config('photos.disk');

        $photos = $revision->photos()
            ->when($lockForUpdate, fn ($query) => $query->lockForUpdate())
            ->get();

        return $photos->contains(
            function (Photo $photo) use (
                $allowedMimeTypes,
                $maxBytes,
                $disk
            ): bool {
                return in_array($photo->mime_type, $allowedMimeTypes, true)
                    && $photo->file_size > 0
                    && $photo->file_size <= $maxBytes
                    && Storage::disk($disk)->exists($photo->path);
            }
        );
    }
}
