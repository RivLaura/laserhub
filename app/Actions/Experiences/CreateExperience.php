<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\User;
use App\Validators\ExperienceTechnicalDataValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class CreateExperience
{
    public function __construct(
        private readonly ExperienceTechnicalDataValidator $technicalValidator
    ) {}

    /**
     * @param array{
     *     material_id: int,
     *     material_color?: string|null,
     *     material_variant?: string|null,
     *     material_thickness?: float|int|string|null,
     *     material_thickness_unit?: string|null,
     *     work_type_id: int,
     *     laser_technology_id?: int|null,
     *     machine_id?: int|null,
     *     software_id?: int|null,
     *     title: string,
     *     description: string,
     *     result: string,
     *     observations?: string|null,
     *     design_characteristics?: string|null
     * } $data
     */
    public function execute(User $user, array $data): Experience
    {
        Gate::forUser($user)->authorize(
            'create',
            Experience::class
        );

        $technicalData = $this->technicalValidator->validate($data);

        $contentData = Validator::make($data, [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'result' => ['required', 'string'],
        ])->validate();

        return DB::transaction(function () use (
            $user,
            $technicalData,
            $contentData
        ): Experience {
            $experience = $user->experiences()->create([
                'status' => Experience::STATUS_PENDING,
            ]);

            $experience->revisions()->create([
                'version_number' => 1,
                ...$technicalData,
                ...$contentData,
            ]);

            return $experience->load('revisions');
        });
    }
}
