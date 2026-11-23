<?php

namespace App\Http\Controllers;

use App\Actions\Experiences\CreateExperience;
use App\Actions\Experiences\CreateRejectedExperienceCorrection;
use App\Actions\Experiences\DeleteExperience;
use App\Actions\Experiences\GetOwnExperienceDetail;
use App\Actions\Experiences\ListOwnExperiences;
use App\Actions\Experiences\ResubmitApprovedExperience;
use App\Actions\Experiences\ResubmitRejectedExperience;
use App\Actions\Experiences\SubmitExperienceRevision;
use App\Actions\Experiences\UpdateExperienceRevision;
use App\Models\Experience;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class OwnExperienceController extends Controller
{
    public function index(
        Request $request,
        ListOwnExperiences $action
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        $experiences = $action->execute(
            $user,
            $request->query()
        );

        return response()->json($experiences);
    }

    public function show(
        Request $request,
        GetOwnExperienceDetail $action,
        int $experience
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        $validated = Validator::make(
            $request->query(),
            [
                'revision_id' => [
                    'sometimes',
                    'integer',
                    'min:1',
                ],
            ]
        )->validate();

        $revisionId = isset($validated['revision_id'])
            ? (int) $validated['revision_id']
            : null;

        $detail = $action->execute(
            $user,
            $experience,
            $revisionId
        );

        return response()->json($detail);
    }

    public function store(
        Request $request,
        CreateExperience $action
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        $experience = $action->execute(
            $user,
            $request->all()
        );

        $revision = $experience->revisions()
            ->firstOrFail();

        return response()->json([
            'experience' => [
                'id' => $experience->id,
                'status' => $experience->status,
            ],
            'revision' => [
                'id' => $revision->id,
                'version_number' => $revision->version_number,
            ],
        ], 201)->header(
            'Location',
            route('experiences.own.show', $experience->id)
        );
    }

    public function update(
        Request $request,
        UpdateExperienceRevision $action,
        int $experience,
        int $revision
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        // La experiencia debe pertenecer al usuario autenticado.
        $ownExperience = $user->experiences()
            ->whereKey($experience)
            ->firstOrFail();

        // La revisión debe pertenecer a esa misma experiencia.
        $ownRevision = $ownExperience->revisions()
            ->whereKey($revision)
            ->firstOrFail();

        // Comprobar permisos antes de validar o modificar.
        Gate::forUser($user)->authorize('update', $ownRevision);

        /** @var array{
         *     title?: string,
         *     description?: string,
         *     result?: string,
         *     observations?: string|null,
         *     design_characteristics?: string|null
         * } $validated
         */
        $validated = $request->validate([
            'title' => [
                'sometimes',
                'required',
                'string',
                'max:255',
            ],
            'description' => [
                'sometimes',
                'required',
                'string',
            ],
            'result' => [
                'sometimes',
                'required',
                'string',
            ],
            'observations' => [
                'sometimes',
                'nullable',
                'string',
            ],
            'design_characteristics' => [
                'sometimes',
                'nullable',
                'string',
            ],
        ]);

        $updatedRevision = $action->execute(
            $user,
            $ownRevision,
            $validated
        );

        return response()->json([
            'experience' => [
                'id' => $ownExperience->id,
                'status' => $ownExperience->status,
            ],
            'revision' => $updatedRevision->only([
                'id',
                'version_number',
                'title',
                'description',
                'result',
                'observations',
                'design_characteristics',
            ]),
        ]);
    }

    public function destroy(
        Request $request,
        DeleteExperience $action,
        int $experience
    ): Response {
        /** @var User $user */
        $user = $request->user();

        // Buscar exclusivamente experiencias del usuario autenticado.
        $ownExperience = $user->experiences()
            ->whereKey($experience)
            ->firstOrFail();

        // La Action verifica los permisos y realiza el soft delete.
        $action->execute($user, $ownExperience);

        return response()->noContent();
    }

    public function storeCorrection(
        Request $request,
        CreateRejectedExperienceCorrection $action,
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

        // La Action valida estado, moderación,
        // revisión vigente y permisos.
        $newRevision = $action->execute(
            $user,
            $ownRevision
        );

        return response()->json([
            'experience' => [
                'id' => $ownExperience->id,
                'status' => $ownExperience->fresh()->status,
            ],
            'revision' => [
                'id' => $newRevision->id,
                'version_number' => $newRevision->version_number,
                'submitted_at' => $newRevision->submitted_at,
            ],
        ], 201)->header(
            'Location',
            route('experiences.own.show', $ownExperience->id)
                .'?revision_id='.$newRevision->id
        );
    }

    public function submit(
        Request $request,
        SubmitExperienceRevision $submitAction,
        ResubmitRejectedExperience $resubmitAction,
        int $experience,
        int $revision
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        // Buscar exclusivamente experiencias del propietario.
        $ownExperience = $user->experiences()
            ->whereKey($experience)
            ->firstOrFail();

        // La revisión debe pertenecer a esta experiencia.
        $ownRevision = $ownExperience->revisions()
            ->whereKey($revision)
            ->firstOrFail();

        // Reutilizar el flujo de negocio correspondiente.
        $submittedRevision =
            $ownExperience->status === Experience::STATUS_REJECTED
            ? $resubmitAction->execute($user, $ownRevision)
            : $submitAction->execute($user, $ownRevision);

        return response()->json([
            'experience' => [
                'id' => $ownExperience->id,
                'status' => $ownExperience->fresh()->status,
            ],
            'revision' => [
                'id' => $submittedRevision->id,
                'version_number' => $submittedRevision->version_number,
                'submitted_at' => $submittedRevision->submitted_at,
            ],
        ]);
    }

    public function storeApprovedVersion(
        Request $request,
        ResubmitApprovedExperience $action,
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

        // Aceptar únicamente los campos que esta operación
        // puede modificar.
        $validated = $request->validate([
            'title' => [
                'sometimes',
                'required',
                'string',
                'max:255',
            ],
            'description' => [
                'sometimes',
                'required',
                'string',
            ],
            'result' => [
                'sometimes',
                'required',
                'string',
            ],
            'material_id' => [
                'sometimes',
                'required',
                'integer',
            ],
            'material_color' => [
                'sometimes',
                'nullable',
                'string',
                'max:255',
            ],
            'material_variant' => [
                'sometimes',
                'nullable',
                'string',
                'max:255',
            ],
            'material_thickness' => [
                'sometimes',
                'nullable',
                'numeric',
                'min:0',
                'max:9999999.999',
                'decimal:0,3',
            ],
            'material_thickness_unit' => [
                'sometimes',
                'nullable',
                'string',
                'max:30',
            ],
            'work_type_id' => [
                'sometimes',
                'required',
                'integer',
            ],
            'laser_technology_id' => [
                'sometimes',
                'nullable',
                'integer',
            ],
            'machine_id' => [
                'sometimes',
                'nullable',
                'integer',
            ],
            'software_id' => [
                'sometimes',
                'nullable',
                'integer',
            ],
            'observations' => [
                'sometimes',
                'nullable',
                'string',
            ],
            'design_characteristics' => [
                'sometimes',
                'nullable',
                'string',
            ],
        ]);

        // La Action detecta cambios y preserva el historial.
        $newRevision = $action->execute(
            $user,
            $ownRevision,
            $validated
        );

        // Si no existen cambios relevantes, la Action
        // devuelve la revisión original.
        $created = $newRevision->id !== $ownRevision->id;

        $response = response()->json([
            'created' => $created,
            'experience' => [
                'id' => $ownExperience->id,
                'status' => $ownExperience->fresh()->status,
            ],
            'revision' => [
                'id' => $newRevision->id,
                'version_number' => $newRevision->version_number,
                'submitted_at' => $newRevision->submitted_at,
            ],
        ], $created ? 201 : 200);

        if ($created) {
            $response->header(
                'Location',
                route('experiences.own.show', $ownExperience->id)
                    .'?revision_id='.$newRevision->id
            );
        }

        return $response;
    }
}
