<?php

namespace App\Http\Controllers;

use App\Actions\Moderations\ListPendingModerationRevisions;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

class ModerationQueueController extends Controller
{
    public function __invoke(
        Request $request,
        ListPendingModerationRevisions $action
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        // Solo los administradores autorizados pueden consultar
        // la bandeja de moderación.
        Gate::forUser($user)->authorize(
            'viewModerationQueue',
            Experience::class
        );

        $validated = $request->validate([
            'per_page' => [
                'sometimes',
                'integer',
                'between:1,100',
            ],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 15);

        // Reutilizar la consulta y las reglas existentes.
        $paginator = $action->execute($user, $perPage);

        // Seleccionar únicamente información segura
        // y necesaria para la bandeja administrativa.
        $items = $paginator->getCollection()->map(
            static function (ExperienceRevision $revision): array {
                return [
                    'experience_id' => $revision->experience_id,
                    'revision_id' => $revision->id,
                    'version_number' => $revision->version_number,
                    'title' => $revision->title,
                    'submitted_at' => $revision->submitted_at,
                    'author' => [
                        'id' => $revision->experience->user->id,
                        'name' => $revision->experience->user->name,
                    ],
                    'material' => $revision->material?->name,
                    'work_type' => $revision->workType?->name,
                    'photo_count' => $revision->photos->count(),
                ];
            }
        );

        $response = new LengthAwarePaginator(
            $items,
            $paginator->total(),
            $paginator->perPage(),
            $paginator->currentPage(),
            [
                'path' => $paginator->path(),
                'pageName' => $paginator->getPageName(),
            ]
        );

        return response()->json(
            $response->appends($validated)
        );
    }
}
