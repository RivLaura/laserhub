<?php

namespace App\Http\Controllers;

use App\Actions\Moderations\GetModerationRevisionDetail;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ModerationRevisionDetailController extends Controller
{
    public function __invoke(
        Request $request,
        GetModerationRevisionDetail $action,
        int $experience,
        int $revision
    ): JsonResponse {
        /** @var User $moderator */
        $moderator = $request->user();

        return response()->json($action->execute($moderator, $experience, $revision));
    }
}
