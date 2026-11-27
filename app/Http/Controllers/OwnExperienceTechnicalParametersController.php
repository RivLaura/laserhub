<?php

namespace App\Http\Controllers;

use App\Actions\Experiences\ResolveEditableExperienceRevision;
use App\Actions\Experiences\StoreTechnicalParameters;
use App\Models\TechnicalParameter;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OwnExperienceTechnicalParametersController extends Controller
{
    public function __invoke(
        Request $request,
        ResolveEditableExperienceRevision $resolver,
        StoreTechnicalParameters $action,
        int $experience,
        int $revision
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        $ownRevision = $resolver->execute($user, $experience, $revision);

        // Permitir un arreglo vacío para eliminar todos
        // los parámetros de una revisión editable.
        $validated = $request->validate([
            'parameters' => [
                'present',
                'array',
                'list',
            ],
        ]);

        /**
         * La validación detallada de cada elemento
         * corresponde a TechnicalParametersValidator.
         *
         * @var array<int, array{
         *     name: string,
         *     value: string|int|float|bool,
         *     value_type: string,
         *     unit?: string|null,
         *     observation?: string|null,
         *     display_order?: int|null
         * }> $parameters
         */
        $parameters = $validated['parameters'];

        $stored = $action->execute(
            $user,
            $ownRevision,
            $parameters
        );

        return response()->json([
            'experience_id' => $ownRevision->experience_id,
            'revision_id' => $ownRevision->id,
            'parameters' => $stored
                ->map(
                    fn (TechnicalParameter $parameter): array => $parameter->only([
                        'id',
                        'name',
                        'value',
                        'unit',
                        'value_type',
                        'observation',
                        'display_order',
                    ])
                )
                ->values()
                ->all(),
        ]);
    }
}
