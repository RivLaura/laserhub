<?php

namespace App\Actions\Experiences;
use Illuminate\Support\Facades\Gate;

use App\Models\Experience;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateExperience
{
    /**
     * @param  array{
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
        Gate::forUser($user)->authorize('create', Experience::class);

        return DB::transaction(function () use ($user, $data): Experience {
            $experience = $user->experiences()->create([
                'status' => Experience::STATUS_PENDING,
            ]);

            $experience->revisions()->create([
                'version_number' => 1,
                'material_id' => $data['material_id'],
                'material_color' => $data['material_color'] ?? null,
                'material_variant' => $data['material_variant'] ?? null,
                'material_thickness' => $data['material_thickness'] ?? null,
                'material_thickness_unit' => $data['material_thickness_unit'] ?? null,
                'work_type_id' => $data['work_type_id'],
                'laser_technology_id' => $data['laser_technology_id'] ?? null,
                'machine_id' => $data['machine_id'] ?? null,
                'software_id' => $data['software_id'] ?? null,
                'title' => $data['title'],
                'description' => $data['description'],
                'result' => $data['result'],
                'observations' => $data['observations'] ?? null,
                'design_characteristics' => $data['design_characteristics'] ?? null,
            ]);

            return $experience->load('revisions');
        });
    }
}
