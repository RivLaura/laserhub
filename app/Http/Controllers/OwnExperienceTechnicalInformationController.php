<?php

namespace App\Http\Controllers;

use App\Actions\Experiences\UpdateTechnicalInformation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OwnExperienceTechnicalInformationController extends Controller
{
    public function __invoke(
        Request $request,
        UpdateTechnicalInformation $action,
        int $experience,
        int $revision
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        // La experiencia debe pertenecer al usuario.
        $ownExperience = $user->experiences()
            ->whereKey($experience)
            ->firstOrFail();

        // La revisión debe pertenecer a esa experiencia.
        $ownRevision = $ownExperience->revisions()
            ->whereKey($revision)
            ->firstOrFail();

        // Aceptar exclusivamente campos técnicos permitidos.
        $data = $request->only([
            'material_id',
            'material_color',
            'material_variant',
            'material_thickness',
            'material_thickness_unit',
            'work_type_id',
            'laser_technology_id',
            'machine_id',
            'software_id',
            'observations',
            'design_characteristics',
        ]);

        // La Action autoriza y valida los datos.
        $updated = $action->execute(
            $user,
            $ownRevision,
            $data
        );

        return response()->json([
            'experience' => [
                'id' => $ownExperience->id,
                'status' => $ownExperience->status,
            ],
            'revision' => $updated->only([
                'id',
                'version_number',
                'material_id',
                'material_color',
                'material_variant',
                'material_thickness',
                'material_thickness_unit',
                'work_type_id',
                'laser_technology_id',
                'machine_id',
                'software_id',
                'observations',
                'design_characteristics',
            ]),
        ]);
    }
}
