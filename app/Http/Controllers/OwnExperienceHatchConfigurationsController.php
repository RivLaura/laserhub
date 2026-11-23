<?php

namespace App\Http\Controllers;

use App\Actions\Experiences\StoreHatchConfigurations;
use App\Models\HatchConfiguration;
use App\Models\HatchParameter;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class OwnExperienceHatchConfigurationsController extends Controller
{
    public function __invoke(
        Request $request,
        StoreHatchConfigurations $action,
        int $experience,
        int $revision
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        // Buscar exclusivamente experiencias propias.
        $ownExperience = $user->experiences()
            ->whereKey($experience)
            ->firstOrFail();

        // La revisión debe pertenecer a la experiencia.
        $ownRevision = $ownExperience->revisions()
            ->whereKey($revision)
            ->firstOrFail();

        // Autorizar antes de validar o reemplazar.
        Gate::forUser($user)->authorize(
            'update',
            $ownRevision
        );

        $validated = $request->validate([
            'configurations' => [
                'present',
                'array',
                'list',
                'max:50',
            ],
        ]);

        /**
         * HatchConfigurationsValidator valida los
         * elementos y sus parámetros anidados.
         *
         * @var array<int, array{
         *     name?: string|null,
         *     observation?: string|null,
         *     display_order?: int|null,
         *     parameters?: array<int, array{
         *         name: string,
         *         value: string|int|float|bool,
         *         value_type: string,
         *         unit?: string|null,
         *         display_order?: int|null
         *     }>
         * }> $configurations
         */
        $configurations = $validated['configurations'];

        $stored = $action->execute(
            $user,
            $ownRevision,
            $configurations
        );

        return response()->json([
            'experience_id' => $ownExperience->id,
            'revision_id' => $ownRevision->id,

            'configurations' => $stored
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
                            ->map(
                                fn (HatchParameter $parameter): array => $parameter->only([
                                    'id',
                                    'name',
                                    'value',
                                    'unit',
                                    'value_type',
                                    'display_order',
                                ])
                            )
                            ->values()
                            ->all(),
                    ];
                })
                ->values()
                ->all(),
        ]);
    }
}
