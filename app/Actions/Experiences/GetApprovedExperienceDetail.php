<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\HatchConfiguration;
use App\Models\HatchParameter;
use App\Models\Photo;
use App\Models\TechnicalParameter;
use App\Models\User;
use App\Services\Ai\Knowledge\PublishableExperiences;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @phpstan-type CatalogEntry array{id: int, name: string, active: bool}
 * @phpstan-type Parameter array{id: int, name: string, value: string, unit: ?string, value_type: string, display_order: ?int}
 * @phpstan-type TechnicalDetail array{id: int, name: string, value: string, unit: ?string, value_type: string, observation: ?string, display_order: ?int}
 * @phpstan-type MachineDetail array{id: int, name: string, brand: ?string, nominal_power: ?string, laser_technology_id: int, active: bool}
 * @phpstan-type SoftwareDetail array{id: int, name: string, version: ?string, active: bool}
 * @phpstan-type HatchDetail array{id: int, name: string, observation: ?string, display_order: ?int, parameters: list<Parameter>}
 * @phpstan-type AuthorDetail array{name: string, avatar_url: ?string}
 * @phpstan-type PhotoDetail array{id: int, file_name: string, mime_type: string, file_size: int, alt_text: ?string, display_order: ?int, url: string}
 */
class GetApprovedExperienceDetail
{
    public function __construct(
        private readonly ListApprovedExperiences $listApprovedExperiences,
        private readonly PublishableExperiences $publishableExperiences,
    ) {}

    /**
     * @return array{
     *     experience: array{id: int, status: string},
     *     revision: array{
     *         id: int, version_number: int, title: string, description: string, result: string,
     *         observations: ?string, design_characteristics: ?string,
     *         material_color: ?string, material_variant: ?string, material_thickness: ?string,
     *         material_thickness_unit: ?string, material: ?CatalogEntry, work_type: ?CatalogEntry,
     *         laser_technology: ?CatalogEntry,
     *         machine: ?MachineDetail, software: ?SoftwareDetail,
     *         technical_parameters: list<TechnicalDetail>, hatch_configurations: list<HatchDetail>,
     *         photos: list<PhotoDetail>, author: ?AuthorDetail, published_at: ?string
     *     }
     * }
     *
     * @throws ModelNotFoundException
     */
    public function execute(int $experienceId): array
    {
        $query = $this->listApprovedExperiences->execute();
        $experience = $query->with([
            ...$query->getEagerLoads(),
            'user:id,name,avatar_path',
            'latestRevision.moderations' => function (HasMany $query): void {
                $query->where('decision', Experience::STATUS_APPROVED)
                    ->select('id', 'experience_revision_id', 'decision', 'reviewed_at');
            },
        ])->findOrFail($experienceId);

        $revision = $this->publishableExperiences->revisionFor($experience);

        if ($revision === null) {
            throw (new ModelNotFoundException)->setModel(Experience::class, $experienceId);
        }

        $order = static fn (HasMany $query) => $query->orderBy('display_order')->orderBy('id');

        $revision->load([
            $revision->machine_id === null ? 'laserTechnology' : 'machine.laserTechnology',
            'software',
            'technicalParameters' => $order,
            'hatchConfigurations' => $order,
            'hatchConfigurations.hatchParameters' => $order,
            'photos' => $order,
        ]);

        $machine = $revision->machine_id === null ? null : $revision->machine;
        $technology = $revision->machine_id === null
            ? $revision->laserTechnology
            : $machine?->laserTechnology;

        // Se publica cuando Moderación aprueba la versión vigente; si hubo más de una aprobación, vale la última.
        $publishedAt = $revision->moderations
            ->where('decision', Experience::STATUS_APPROVED)
            ->map(fn ($moderation): mixed => $moderation->getAttribute('reviewed_at'))
            ->filter(fn (mixed $reviewedAt): bool => $reviewedAt instanceof CarbonInterface)
            ->sort()
            ->last();
        $author = $experience->getRelation('user');

        return [
            'experience' => [
                'id' => $experience->id,
                'status' => $experience->status,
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
                    'material_color',
                    'material_variant',
                    'material_thickness',
                    'material_thickness_unit',
                ]),
                'material' => $revision->material?->only(['id', 'name', 'active']),
                'work_type' => $revision->workType?->only(['id', 'name', 'active']),
                'laser_technology' => $technology?->only(['id', 'name', 'active']),
                'machine' => $machine?->only([
                    'id', 'name', 'brand', 'nominal_power', 'laser_technology_id', 'active',
                ]),
                'software' => $revision->software?->only(['id', 'name', 'version', 'active']),
                'technical_parameters' => array_values($revision->technicalParameters
                    ->map(fn (TechnicalParameter $parameter): array => $parameter->only([
                        'id', 'name', 'value', 'unit', 'value_type', 'observation', 'display_order',
                    ]))
                    ->all()),
                'hatch_configurations' => array_values($revision->hatchConfigurations
                    ->map(fn (HatchConfiguration $configuration): array => [
                        ...$configuration->only(['id', 'name', 'observation', 'display_order']),
                        'parameters' => array_values($configuration->hatchParameters
                            ->map(fn (HatchParameter $parameter): array => $parameter->only([
                                'id', 'name', 'value', 'unit', 'value_type', 'display_order',
                            ]))
                            ->all()),
                    ])
                    ->all()),
                'photos' => array_values($revision->photos
                    ->map(fn (Photo $photo): array => [
                        ...$photo->only(['id', 'file_name', 'mime_type', 'file_size', 'alt_text', 'display_order']),
                        'url' => route('experience-photos.show', $photo),
                    ])
                    ->all()),
                'author' => $author instanceof User ? [
                    'name' => $author->name,
                    'avatar_url' => $author->avatar_path === null ? null : route('users.photo', [
                        'user' => $author->id,
                        'v' => substr(md5($author->avatar_path), 0, 10),
                    ]),
                ] : null,
                'published_at' => $publishedAt instanceof CarbonInterface ? $publishedAt->toIso8601String() : null,
            ],
        ];
    }
}
