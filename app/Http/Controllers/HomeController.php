<?php

namespace App\Http\Controllers;

use App\Actions\Experiences\ListApprovedExperiences;
use App\Actions\Experiences\ListCommunityFilterOptions;
use App\Models\Experience;
use App\Models\Photo;
use App\Models\User;
use App\Support\LaserParameters\ParameterSummary;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Portada: el muestrario de materiales y los últimos trabajos publicados salen del catálogo real.
 * Si la base no responde, la portada se muestra igual, sin cifras ni listado.
 */
class HomeController extends Controller
{
    private const int RECENT_LIMIT = 5;

    public function __invoke(Request $request, ListCommunityFilterOptions $options, ListApprovedExperiences $experiences): View
    {
        /** @var User|null $user */
        $user = $request->user();

        try {
            $catalog = Cache::remember('home.catalog', now()->addMinutes(10), function () use ($user, $options, $experiences): array {
                $filters = $options->execute($user);

                $count = static fn (?int $materialId = null, ?int $workTypeId = null): int => $experiences
                    ->execute(materialId: $materialId, workTypeId: $workTypeId)
                    ->count();

                return [
                    'total' => $count(),
                    'materials' => $filters['materials']
                        ->map(fn (array $material): array => $material + [
                            'slug' => Str::slug($material['name']),
                            'count' => $count(materialId: $material['id']),
                        ])
                        ->values()
                        ->all(),
                    'work_types' => $filters['work_types']
                        ->map(fn (array $workType): array => $workType + [
                            'slug' => Str::slug($workType['name']),
                            'count' => $count(workTypeId: $workType['id']),
                        ])
                        ->values()
                        ->all(),
                ];
            });

            $recent = $this->recent($experiences);
        } catch (QueryException $exception) {
            report($exception);
            $catalog = null;
            $recent = [];
        }

        return view('welcome', [
            'catalog' => $catalog,
            'recent' => $recent,
        ]);
    }

    /**
     * Últimas experiencias publicadas, con su foto de portada y los parámetros reconocidos.
     *
     * @return list<array{id: int, title: string, material: ?string, work_type: ?string, image: ?string, image_alt: string, parameters: list<array{label: string, value: string}>}>
     */
    private function recent(ListApprovedExperiences $experiences): array
    {
        $latest = $experiences->execute(withParameterSummary: true)
            ->orderByDesc('experiences.created_at')
            ->orderByDesc('experiences.id')
            ->limit(self::RECENT_LIMIT)
            ->get()
            ->filter(fn (Experience $experience): bool => $experience->latestRevision !== null);

        if ($latest->isEmpty()) {
            return [];
        }

        $covers = Photo::query()
            ->whereIn('experience_revision_id', $latest->pluck('latestRevision.id'))
            ->orderBy('display_order')
            ->orderBy('id')
            ->get(['id', 'experience_revision_id', 'alt_text'])
            ->unique('experience_revision_id')
            ->keyBy('experience_revision_id');

        return array_values($latest->map(function (Experience $experience) use ($covers): array {
            $revision = $experience->latestRevision;
            $cover = $covers->get($revision->id);

            return [
                'id' => $experience->id,
                'title' => $revision->title,
                'material' => $revision->material?->name,
                'work_type' => $revision->workType?->name,
                'image' => $cover ? route('experience-photos.show', $cover) : null,
                'image_alt' => $cover && filled($cover->alt_text) ? $cover->alt_text : 'Fotografía de '.$revision->title,
                'parameters' => ParameterSummary::forCard($revision->technicalParameters, 2),
            ];
        })->all());
    }
}
