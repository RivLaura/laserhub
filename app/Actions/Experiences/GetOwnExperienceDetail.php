<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\HatchConfiguration;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Gate;

class GetOwnExperienceDetail
{
    /**
     * @return array<string, mixed>
     */
    public function execute(
        User $user,
        int $experienceId,
        ?int $revisionId = null
    ): array {
        // Buscar exclusivamente experiencias del usuario.
        $experience = $user->experiences()
            ->whereKey($experienceId)
            ->firstOrFail();

        Gate::forUser($user)->authorize(
            'manageOwn',
            $experience
        );

        $latestRevisionId = $experience->latestRevision()
            ->value('id');

        // La revisión solicitada también debe pertenecer
        // a la experiencia autorizada.
        $query = $experience->revisions();

        if ($revisionId !== null) {
            $query->whereKey($revisionId);
        } else {
            $query->orderByDesc('version_number')
                ->orderByDesc('id');
        }

        $revision = $query->firstOrFail();

        $revision->load([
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
            'moderations',
        ]);

        $isLatest = $latestRevisionId !== null
            && (int) $latestRevisionId === $revision->id;

        // Si hay una máquina, su tecnología es la fuente
        // de verdad. Si no, se utiliza la tecnología directa.
        $technology = $revision->machine_id === null
            ? $revision->laserTechnology
            : $revision->machine->laserTechnology;

        $history = $experience->revisions()
            ->orderByDesc('version_number')
            ->orderByDesc('id')
            ->get([
                'id',
                'experience_id',
                'version_number',
                'title',
                'submitted_at',
            ]);

        return [
            'experience' => [
                'id' => $experience->id,
                'status' => $experience->status,
                'created_at' => $experience->created_at,
                'updated_at' => $experience->updated_at,
            ],

            'revision' => [
                ...$revision->only([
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

                'material' => $revision->material?->only([
                    'id',
                    'name',
                    'active',
                ]),

                'work_type' => $revision->workType?->only([
                    'id',
                    'name',
                    'active',
                ]),

                'laser_technology' => $technology?->only([
                    'id',
                    'name',
                    'active',
                ]),

                'machine' => $revision->machine?->only([
                    'id',
                    'name',
                    'brand',
                    'nominal_power',
                    'laser_technology_id',
                    'active',
                ]),

                'software' => $revision->software?->only([
                    'id',
                    'name',
                    'version',
                    'active',
                ]),

                'technical_parameters' => $revision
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

                'hatch_configurations' => $revision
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

                'photos' => $revision->photos
                    ->map(fn (Photo $photo): array => [
                        'id' => $photo->id,
                        'file_name' => $photo->file_name,
                        'mime_type' => $photo->mime_type,
                        'file_size' => $photo->file_size,
                        'alt_text' => $photo->alt_text,
                        'display_order' => $photo->display_order,
                        'url' => route(
                            'experience-photos.show',
                            $photo
                        ),
                    ])
                    ->all(),

                'moderations' => $revision->moderations
                    ->map(fn ($moderation): array => $moderation->only([
                        'id',
                        'decision',
                        'reason',
                        'observation',
                        'reviewed_at',
                    ]))
                    ->all(),
            ],

            'revision_history' => $history
                ->map(fn (ExperienceRevision $item): array => $item->only([
                    'id',
                    'version_number',
                    'title',
                    'submitted_at',
                ]))
                ->all(),

            'is_latest_revision' => $isLatest,

            'can_delete' => Gate::forUser($user)->allows('delete', $experience),

            'can_edit' => $isLatest
                && Gate::forUser($user)->allows(
                    'update',
                    $revision
                ),

            'can_start_new_revision' => $isLatest
                && Gate::forUser($user)->allows(
                    'resubmitApproved',
                    $experience
                ),

            'can_create_correction' => $isLatest
                && Gate::forUser($user)->allows(
                    'correctRejected',
                    $experience
                )
                && $revision->moderations()
                    ->where(
                        'decision',
                        Experience::STATUS_REJECTED
                    )
                    ->exists(),
        ];
    }
}
