<?php

namespace App\Http\Controllers;

use App\Models\Photo;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExperiencePhotoController extends Controller
{
    public function __invoke(Photo $photo): StreamedResponse
    {
        $revision = $photo->experienceRevision;

        // No exponer fotografías de revisiones inexistentes
        // o experiencias eliminadas lógicamente.
        if (
            $revision === null
            || $revision->experience === null
        ) {
            abort(404);
        }

        Gate::authorize('view', $revision);

        // La fotografía debe estar dentro del directorio
        // correspondiente a su propia revisión.
        $expectedDirectory = sprintf(
            'experiences/%d/revisions/%d/',
            $revision->experience_id,
            $revision->id
        );

        if (! str_starts_with($photo->path, $expectedDirectory)) {
            abort(404);
        }

        if (! in_array(
            $photo->mime_type,
            (array) config('photos.allowed_mime_types'),
            true
        )) {
            abort(404);
        }

        $disk = Storage::disk((string) config('photos.disk'));

        if (! $disk->exists($photo->path)) {
            abort(404);
        }

        return $disk->response(
            $photo->path,
            null,
            [
                'Content-Type' => $photo->mime_type,
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
            ],
            'inline'
        );
    }
}
