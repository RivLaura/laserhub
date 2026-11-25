<?php

namespace App\Http\Controllers;

use App\Actions\Experiences\GetApprovedExperienceDetail;
use App\Actions\Experiences\ListApprovedExperiences;
use App\Actions\Experiences\ListCommunityFilterOptions;
use App\Models\Experience;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class CommunityExperienceController extends Controller
{
    private const MAX_PAGE = 10000;

    /**
     * TrimStrings normaliza search antes de validar. Una búsqueda vacía equivale a omitirla.
     * El total puede reflejar la selección inicial si se pierde la publicación durante la precarga.
     * last_page conserva el número real de páginas. last_page_url apunta a la última
     * página accesible, que es la 10000 si el resultado supera ese límite.
     */
    public function index(Request $request, ListApprovedExperiences $action): JsonResponse
    {
        Gate::authorize('viewAny', Experience::class);

        $validated = Validator::make($request->query(), [
            'search' => ['nullable', 'string', 'max:100'],
            'material_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'work_type_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'page' => ['sometimes', 'required', 'integer', 'between:1,'.self::MAX_PAGE],
            'per_page' => ['sometimes', 'required', 'integer', 'between:1,100'],
        ])->validate();

        $pagination = $action->execute(
            title: $validated['search'] ?? null,
            materialId: isset($validated['material_id']) ? (int) $validated['material_id'] : null,
            workTypeId: isset($validated['work_type_id']) ? (int) $validated['work_type_id'] : null,
        )
            ->orderByDesc('experiences.created_at')
            ->orderByDesc('experiences.id')
            ->paginate(perPage: (int) ($validated['per_page'] ?? 15), page: (int) ($validated['page'] ?? 1))
            ->appends($validated);

        $data = [];
        foreach ($pagination->items() as $experience) {
            $revision = $experience->latestRevision;
            if ($revision === null) {
                continue;
            }

            $data[] = [
                'id' => $experience->id,
                'status' => $experience->status,
                'created_at' => $experience->created_at?->toISOString(),
                'latest_revision' => [
                    'id' => $revision->id,
                    'version_number' => $revision->version_number,
                    'title' => $revision->title,
                    'material' => $revision->material?->only(['id', 'name']),
                    'work_type' => $revision->workType?->only(['id', 'name']),
                ],
            ];
        }

        return response()->json([
            'data' => $data,
            'current_page' => $pagination->currentPage(),
            'per_page' => $pagination->perPage(),
            'total' => $pagination->total(),
            'last_page' => $pagination->lastPage(),
            'first_page_url' => $pagination->url(1),
            'last_page_url' => $pagination->url(min($pagination->lastPage(), self::MAX_PAGE)),
            'prev_page_url' => $pagination->previousPageUrl(),
            'next_page_url' => $pagination->currentPage() < self::MAX_PAGE ? $pagination->nextPageUrl() : null,
        ]);
    }

    public function show(string $experience, GetApprovedExperienceDetail $action): JsonResponse
    {
        $experienceId = filter_var($experience, FILTER_VALIDATE_INT);
        abort_if($experienceId === false, 404);

        return response()->json($action->execute($experienceId));
    }

    public function filterOptions(Request $request, ListCommunityFilterOptions $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($action->execute($user));
    }
}
