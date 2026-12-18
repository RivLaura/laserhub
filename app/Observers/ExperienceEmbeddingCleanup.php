<?php

namespace App\Observers;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Services\Ai\EmbeddingService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Limpieza del índice antes de un borrado físico (SCRUM-193). La FK de
 * experience_embeddings → experience_revisions es restrictOnDelete, así que los
 * embeddings tienen que borrarse ANTES, en la misma transacción.
 *
 * Por eso NO implementa ShouldHandleEventsAfterCommit: con esa interfaz el dispatcher
 * difiere todos los métodos de la clase hasta el commit, y la limpieza llegaría tarde.
 * Corre siempre, aunque ai.embeddings.auto_generate esté en false.
 *
 * - revisionDeleting: el punto que de verdad destraba la FK. Un borrado definitivo de una
 *   experiencia exige borrar antes sus revisiones (experience_revisions también es
 *   restrictOnDelete), y ahí es donde los embeddings bloquearían.
 * - experienceForceDeleting: borra los de todas sus revisiones antes del forceDelete.
 */
class ExperienceEmbeddingCleanup
{
    public function __construct(private readonly EmbeddingService $embeddings) {}

    public function experienceForceDeleting(Experience $experience): void
    {
        try {
            $this->embeddings->forget($experience);
        } catch (Throwable $e) {
            $this->logFailure((int) $experience->id, 'force_deleting', $e);
        }
    }

    public function revisionDeleting(ExperienceRevision $revision): void
    {
        try {
            $this->embeddings->forgetRevision($revision);
        } catch (Throwable $e) {
            $this->logFailure((int) $revision->experience_id, 'revision_deleting', $e);
        }
    }

    private function logFailure(int $experienceId, string $action, Throwable $e): void
    {
        Log::error('No se pudo sincronizar el índice de embeddings', [
            'experience_id' => $experienceId,
            'action' => $action,
            'exception' => $e::class,
        ]);
    }
}
