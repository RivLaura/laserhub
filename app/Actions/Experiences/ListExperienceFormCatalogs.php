<?php

namespace App\Actions\Experiences;

use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\Software;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ListExperienceFormCatalogs
{
    /**
     * @return array{
     *     materials: Collection<int, Material>,
     *     work_types: Collection<int, WorkType>,
     *     laser_technologies: Collection<int, LaserTechnology>,
     *     machines: Collection<int, Machine>,
     *     software: Collection<int, Software>
     * }
     */
    public function execute(User $user): array
    {
        if (
            ! $user->hasVerifiedEmail()
            || (
                ! $user->can('experiences.create')
                && ! $user->can('experiences.update-own')
            )
        ) {
            throw new AuthorizationException(
                'No tiene permisos para consultar los catálogos de experiencias.'
            );
        }

        return [
            'materials' => Material::query()
                ->where('active', true)
                ->orderBy('name')
                ->orderBy('id')
                ->get(),

            'work_types' => WorkType::query()
                ->where('active', true)
                ->orderBy('name')
                ->orderBy('id')
                ->get(),

            'laser_technologies' => LaserTechnology::query()
                ->where('active', true)
                ->orderBy('name')
                ->orderBy('id')
                ->get(),

            'machines' => Machine::query()
                ->with('laserTechnology')
                ->where('active', true)
                ->whereHas(
                    'laserTechnology',
                    function (Builder $query): void {
                        $query->where('active', true);
                    }
                )
                ->orderBy('name')
                ->orderBy('id')
                ->get(),

            'software' => Software::query()
                ->where('active', true)
                ->orderBy('name')
                ->orderBy('version')
                ->orderBy('id')
                ->get(),
        ];
    }
}
