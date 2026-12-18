<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Services\Ai\Knowledge\PublishableExperiences;
use App\Support\LaserParameters\ParameterRange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ListApprovedExperiences
{
    public function __construct(
        private readonly PublishableExperiences $publishableExperiences,
    ) {}

    /**
     * La equivalencia de acentos depende de la semántica LIKE y la colación del motor.
     * El futuro listado HTTP deberá descartar las filas con latestRevision === null
     * cuando la experiencia deje de ser publicable entre consultas.
     *
     * v1.2: cada rango de $parameterRanges exige que la revisión tenga al menos un parámetro
     * reconocido de ese tipo dentro del rango, ya sea técnico o de una configuración Hatch.
     *
     * Con $withParameterSummary se precargan los parámetros reconocidos de la revisión,
     * para el resumen de la tarjeta del catálogo.
     *
     * @param  list<ParameterRange>  $parameterRanges
     * @return Builder<Experience>
     */
    public function execute(
        ?string $title = null,
        ?int $materialId = null,
        ?int $workTypeId = null,
        array $parameterRanges = [],
        bool $withParameterSummary = false,
    ): Builder {
        $title = trim($title ?? '');
        $pattern = $title === '' ? null : '%'.strtr($title, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        /** @param Builder<ExperienceRevision> $revision */
        $matchesFilters = static function (Builder $revision) use ($pattern, $materialId, $workTypeId, $parameterRanges): void {
            if ($pattern !== null) {
                $revision->whereRaw("experience_revisions.title LIKE ? ESCAPE '!'", [$pattern]);
            }

            if ($materialId !== null) {
                $revision->where('experience_revisions.material_id', $materialId);
            }

            if ($workTypeId !== null) {
                $revision->where('experience_revisions.work_type_id', $workTypeId);
            }

            foreach ($parameterRanges as $range) {
                $inRange = static fn (Builder $parameter) => $parameter->withinRange($range->kind, $range->unit, $range->min, $range->max);
                $revision->where(static fn (Builder $any) => $any
                    ->whereHas('technicalParameters', $inRange)
                    ->orWhereHas('hatchConfigurations.hatchParameters', $inRange));
            }
        };

        $publishableExperiences = $this->publishableExperiences->query();
        $query = clone $publishableExperiences;
        if ($pattern !== null || $materialId !== null || $workTypeId !== null || $parameterRanges !== []) {
            $query->whereHas('latestRevision', $matchesFilters);
        }

        $eagerLoads = [
            'latestRevision' => static function (HasOne $revision) use ($publishableExperiences, $matchesFilters): void {
                $revision->whereIn(
                    'experience_revisions.experience_id',
                    (clone $publishableExperiences)->select('experiences.id'),
                );
                $matchesFilters($revision->getQuery());
            },
            'latestRevision.material',
            'latestRevision.workType',
        ];

        if ($withParameterSummary) {
            $eagerLoads['latestRevision.technicalParameters'] = static fn (HasMany $parameters) => $parameters
                ->whereNotNull('kind')
                ->orderBy('display_order')
                ->orderBy('id');
        }

        return $query->withOnly($eagerLoads);
    }
}
