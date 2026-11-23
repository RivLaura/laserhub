<?php

namespace App\Http\Controllers;

use App\Actions\Experiences\UpdateExperiencePhotoMetadata;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OwnExperiencePhotoMetadataController extends Controller
{
    public function __invoke(
        Request $request,
        UpdateExperiencePhotoMetadata $action,
        int $experience,
        int $revision,
        int $photo
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        $ownExperience = $user->experiences()
            ->whereKey($experience)
            ->firstOrFail();

        $ownRevision = $ownExperience->revisions()
            ->whereKey($revision)
            ->firstOrFail();

        $ownPhoto = $ownRevision->photos()
            ->whereKey($photo)
            ->firstOrFail();

        $updated = $action->execute(
            $user,
            $ownRevision,
            $ownPhoto,
            $request->all()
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
