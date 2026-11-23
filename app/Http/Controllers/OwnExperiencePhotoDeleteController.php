<?php

namespace App\Http\Controllers;

use App\Actions\Experiences\DeleteExperiencePhoto;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OwnExperiencePhotoDeleteController extends Controller
{
    public function __invoke(
        Request $request,
        DeleteExperiencePhoto $action,
        int $experience,
        int $revision,
        int $photo
    ): Response {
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

        $action->execute(
            $user,
            $ownRevision,
            $ownPhoto
        );

        return response()->noContent();
    }
}
