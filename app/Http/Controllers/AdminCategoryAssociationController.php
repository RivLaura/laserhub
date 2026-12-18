<?php

namespace App\Http\Controllers;

use App\Actions\Categories\AddCategoryAssociations;
use App\Actions\Categories\ListCategoryAssociationOptions;
use App\Http\Responses\AdminPagination;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminCategoryAssociationController extends Controller
{
    public function options(Request $request, string $category, ListCategoryAssociationOptions $action): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return AdminPagination::response($action->execute($actor, $category, $request->query()));
    }

    public function store(Request $request, string $category, AddCategoryAssociations $action): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        // Decode objects as objects so a JSON object with numeric keys is not accepted as a list.
        $input = $request->isJson() ? json_decode($request->getContent()) : null;

        return response()->json($action->execute($actor, $category, $input instanceof \stdClass ? get_object_vars($input) : []));
    }
}
