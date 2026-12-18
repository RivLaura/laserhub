<?php

namespace App\Http\Controllers;

use App\Actions\Experiences\ListExperienceFormCatalogs;
use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\Software;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExperienceCatalogController extends Controller
{
    public function __invoke(
        Request $request,
        ListExperienceFormCatalogs $action
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        $catalogs = $action->execute($user);

        return response()->json([
            'materials' => $catalogs['materials']
                ->map(fn (Material $material): array => $material->only([
                    'id',
                    'name',
                    'description',
                ]))
                ->values()
                ->all(),

            'work_types' => $catalogs['work_types']
                ->map(fn (WorkType $workType): array => $workType->only([
                    'id',
                    'name',
                    'description',
                ]))
                ->values()
                ->all(),

            'laser_technologies' => $catalogs['laser_technologies']
                ->map(fn (LaserTechnology $technology): array => $technology->only([
                    'id',
                    'name',
                    'description',
                ]))
                ->values()
                ->all(),

            'machines' => $catalogs['machines']
                ->map(fn (Machine $machine): array => [
                    ...$machine->only([
                        'id',
                        'name',
                        'brand',
                        'nominal_power',
                        'description',
                        'laser_technology_id',
                    ]),
                    'laser_technology' => $machine
                        ->laserTechnology
                        ->only([
                            'id',
                            'name',
                        ]),
                ])
                ->values()
                ->all(),

            'software' => $catalogs['software']
                ->map(fn (Software $software): array => $software->only([
                    'id',
                    'name',
                    'version',
                    'description',
                ]))
                ->values()
                ->all(),
        ]);
    }
}
