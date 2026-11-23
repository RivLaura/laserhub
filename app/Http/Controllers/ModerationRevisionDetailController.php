<?php

namespace App\Http\Controllers;

use App\Models\Experience;
use App\Models\HatchConfiguration;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ModerationRevisionDetailController extends Controller
{
    public function __invoke(
        Request $request,
        int $experience,
        int $revision
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        Gate::forUser($user)->authorize(
            'viewModerationQueue',
            Experience::class
        );

        // Solo experiencias pendientes y no eliminadas.
        $experienceModel = Experience::query()
            ->whereKey($experience)
            ->where('status', Experience::STATUS_PENDING)
            ->firstOrFail();

        // La revisión debe pertenecer a la experiencia,
        // estar enviada y no tener una decisión previa.

        $revisionModel = $experienceModel->revisions()
            ->whereKey($revision)
            ->whereNotNull('submitted_at')
            ->whereDoesntHave('moderations')
            ->whereHas('photos', function (Builder $query): void {
                $query
                    ->whereIn(
                        'mime_type',
                        (array) config('photos.allowed_mime_types')
                    )
                    ->where('file_size', '>', 0)
                    ->where(
                        'file_size',
                        '<=',
                        (int) config('photos.max_size_kb') * 1024
                    );
            })
            ->whereRaw("TRIM(experience_revisions.title) <> ''")
            ->whereRaw("TRIM(experience_revisions.description) <> ''")
            ->whereRaw("TRIM(experience_revisions.result) <> ''")
            ->firstOrFail();

        // No exponer revisiones históricas como pendientes.
        $latestRevisionId = $experienceModel
            ->latestRevision()
            ->value('id');

        abort_unless(
            (int) $latestRevisionId === $revisionModel->id,
            404
        );

        $revisionModel->load([
            'material',
            'workType',
            'laserTechnology',
            'machine.laserTechnology',
            'software',
            'technicalParameters' => function (HasMany $query): void {
                $query->orderBy('display_order')
                    ->orderBy('id');
            },
            'hatchConfigurations' => function (HasMany $query): void {
                $query->orderBy('display_order')
                    ->orderBy('id');
            },
            'hatchConfigurations.hatchParameters' => function (HasMany $query): void {
                $query->orderBy('display_order')
                    ->orderBy('id');
            },
            'photos' => function (HasMany $query): void {
                $query->orderBy('display_order')
                    ->orderBy('id');
            },
        ]);

        // La tecnología de la máquina prevalece sobre
        // la tecnología indicada directamente.
        $technology = $revisionModel->machine_id === null
            ? $revisionModel->laserTechnology
            : $revisionModel->machine?->laserTechnology;

        return response()->json([
            'experience' => [
                'id' => $experienceModel->id,
                'status' => $experienceModel->status,
                'author' => [
                    'id' => $experienceModel->user->id,
                    'name' => $experienceModel->user->name,
                ],
            ],

            'revision' => [
                ...$revisionModel->only([
                    'id',
                    'version_number',
                    'title',
                    'description',
                    'result',
                    'observations',
                    'design_characteristics',
                    'material_id',
                    'material_color',
                    'material_variant',
                    'material_thickness',
                    'material_thickness_unit',
                    'work_type_id',
                    'laser_technology_id',
                    'machine_id',
                    'software_id',
                    'submitted_at',
                ]),

                'material' => $revisionModel->material?->only([
                    'id',
                    'name',
                ]),

                'work_type' => $revisionModel->workType?->only([
                    'id',
                    'name',
                ]),

                'laser_technology' => $technology?->only([
                    'id',
                    'name',
                ]),

                'machine' => $revisionModel->machine?->only([
                    'id',
                    'name',
                    'brand',
                    'nominal_power',
                    'laser_technology_id',
                ]),

                'software' => $revisionModel->software?->only([
                    'id',
                    'name',
                    'version',
                ]),

                'technical_parameters' => $revisionModel
                    ->technicalParameters
                    ->map(fn ($parameter): array => $parameter->only([
                        'id',
                        'name',
                        'value',
                        'unit',
                        'value_type',
                        'observation',
                        'display_order',
                    ]))
                    ->all(),

                'hatch_configurations' => $revisionModel
                    ->hatchConfigurations
                    ->map(function (HatchConfiguration $configuration): array {
                        return [
                            ...$configuration->only([
                                'id',
                                'name',
                                'observation',
                                'display_order',
                            ]),
                            'parameters' => $configuration
                                ->hatchParameters
                                ->map(fn ($parameter): array => $parameter->only([
                                    'id',
                                    'name',
                                    'value',
                                    'unit',
                                    'value_type',
                                    'display_order',
                                ]))
                                ->all(),
                        ];
                    })
                    ->all(),

                'photos' => $revisionModel->photos
                    ->map(fn (Photo $photo): array => [
                        ...$photo->only([
                            'id',
                            'file_name',
                            'mime_type',
                            'file_size',
                            'alt_text',
                            'display_order',
                        ]),
                        'url' => route(
                            'experience-photos.show',
                            $photo
                        ),
                    ])
                    ->all(),
            ],
        ]);
    }
}
