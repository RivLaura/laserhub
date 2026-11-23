<?php

namespace App\Http\Controllers;

use App\Actions\Experiences\ReplacePhoto;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

class OwnExperiencePhotoReplaceController extends Controller
{
    public function __invoke(
        Request $request,
        ReplacePhoto $action,
        int $experience,
        int $revision,
        int $photo
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        // Verificar que la experiencia pertenezca al usuario.
        $ownExperience = $user->experiences()
            ->whereKey($experience)
            ->firstOrFail();

        // La revisión debe pertenecer a esa experiencia.
        $ownRevision = $ownExperience->revisions()
            ->whereKey($revision)
            ->firstOrFail();

        // La fotografía debe pertenecer a esa revisión.
        $ownPhoto = $ownRevision->photos()
            ->whereKey($photo)
            ->firstOrFail();

        // Solo se permiten modificaciones en revisiones editables.
        Gate::forUser($user)->authorize(
            'update',
            $ownRevision
        );

        $validated = $request->validate([
            'photo' => [
                'required',
                'file',
            ],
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
        ]);

        /** @var UploadedFile $file */
        $file = $validated['photo'];

        /** @var string|null $altText */
        $altText = $validated['alt_text'] ?? null;

        $displayOrder = isset($validated['display_order'])
            ? (int) $validated['display_order']
            : null;

        // La Action aplica validaciones de formato y tamaño,
        // reemplaza el archivo y gestiona el almacenamiento.
        $updated = $action->execute(
            $user,
            $ownPhoto,
            $file,
            $altText,
            $displayOrder
        );

        return response()->json([
            'experience_id' => $ownExperience->id,
            'revision_id' => $ownRevision->id,
            'photo' => [
                ...$updated->only([
                    'id',
                    'file_name',
                    'mime_type',
                    'file_size',
                    'alt_text',
                    'display_order',
                ]),
                'url' => route(
                    'experience-photos.show',
                    $updated
                ),
            ],
        ]);
    }
}
