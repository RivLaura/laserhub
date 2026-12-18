<?php

namespace App\Http\Controllers;

use App\Actions\Experiences\StorePhoto;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

class OwnExperiencePhotoUploadController extends Controller
{
    public function __invoke(
        Request $request,
        StorePhoto $action,
        int $experience,
        int $revision
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        // Buscar solo experiencias del usuario autenticado.
        $ownExperience = $user->experiences()
            ->whereKey($experience)
            ->firstOrFail();

        // La revisión debe pertenecer a esa experiencia.
        $ownRevision = $ownExperience->revisions()
            ->whereKey($revision)
            ->firstOrFail();

        // Comprobar que la revisión sea editable.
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

        // StorePhoto valida formato, tamaño,
        // autorización y almacenamiento privado.
        $photo = $action->execute(
            $user,
            $ownRevision,
            $file,
            $altText,
            $displayOrder
        );

        $photoUrl = route(
            'experience-photos.show',
            $photo
        );

        return response()->json([
            'experience_id' => $ownExperience->id,
            'revision_id' => $ownRevision->id,
            'photo' => [
                ...$photo->only([
                    'id',
                    'file_name',
                    'mime_type',
                    'file_size',
                    'alt_text',
                    'display_order',
                ]),
                'url' => $photoUrl,
            ],
        ], 201)->header('Location', $photoUrl);
    }
}
