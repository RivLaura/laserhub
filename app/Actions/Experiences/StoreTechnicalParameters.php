<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\TechnicalParameter;
use App\Models\User;
use App\Validators\TechnicalParametersValidator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class StoreTechnicalParameters
{
    public function __construct(
        private readonly TechnicalParametersValidator $parametersValidator
    ) {}

    /**
     * @param  array<int, array{
     *     name: string,
     *     value: string|int|float|bool,
     *     unit?: string|null,
     *     value_type: string,
     *     observation?: string|null,
     *     display_order?: int|null
     * }>  $parameters
     * @return Collection<int, TechnicalParameter>
     */
    public function execute(
        User $user,
        ExperienceRevision $revision,
        array $parameters
    ): Collection {
        return DB::transaction(function () use (
            $user,
            $revision,
            $parameters
        ): Collection {
            $experience = Experience::query()
                ->whereKey($revision->experience_id)
                ->lockForUpdate()
                ->firstOrFail();

            $currentRevision = $experience->revisions()
                ->whereKey($revision->id)
                ->firstOrFail();

            Gate::forUser($user)->authorize(
                'update',
                $currentRevision
            );

            $validatedParameters = $this->parametersValidator
                ->validate($parameters);

            $currentRevision->technicalParameters()->delete();

            foreach ($validatedParameters as $parameter) {
                $currentRevision->technicalParameters()->create([
                    'name' => $parameter['name'],
                    'value' => $parameter['value'],
                    'unit' => $parameter['unit'] ?? null,
                    'value_type' => $parameter['value_type'],
                    'observation' => $parameter['observation'] ?? null,
                    'display_order' => $parameter['display_order'] ?? null,
                ]);
            }

            return $currentRevision->technicalParameters()
                ->orderBy('display_order')
                ->orderBy('id')
                ->get();
        });
    }
}
