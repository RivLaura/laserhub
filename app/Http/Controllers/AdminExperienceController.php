<?php

namespace App\Http\Controllers;

use App\Actions\Experiences\GetAdminExperienceCurrentRevision;
use App\Actions\Experiences\ListAdminExperiences;
use App\Http\Responses\AdminPagination;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminExperienceController extends Controller
{
    public function index(Request $request, ListAdminExperiences $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return AdminPagination::response($action->execute($user, $request->query()));
    }

    public function show(Request $request, string $experience, GetAdminExperienceCurrentRevision $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $id = filter_var($experience, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if(! ctype_digit($experience) || $id === false, 404);

        return response()->json($action->execute($user, $id));
    }
}
