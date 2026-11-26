<?php

namespace App\Http\Controllers;

use App\Actions\Users\ListAdminUsers;
use App\Http\Responses\AdminPagination;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminUserController extends Controller
{
    public function index(Request $request, ListAdminUsers $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return AdminPagination::response($action->execute($user, $request->query()));
    }
}
