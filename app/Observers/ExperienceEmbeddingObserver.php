<?php

namespace App\Observers;

use App\Jobs\IndexExperienceEmbedding;
use App\Models\Experience;
use App\Services\Ai\EmbeddingService;
use App\Services\Ai\Knowledge\PublishableExperiences;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mantiene el índice de embeddings sincronizado con la moderación (SCRUM-193). Guía:
 * docs/ai/embeddings.md, "Sincronización al moderar".
 *
 * - updated (solo si cambió status), restored: si la experiencia es publicable se indexa
 *   (en línea o en la cola ai.embeddings.queue_connection); si no, sale del índice.
 * - deleted (lógico): sale del índice.
 *
 * Corre DESPUÉS del commit (ShouldHandleEventsAfterCommit): si la transacción de la Action
 * hace rollback, no se toca el índice. Una falla nunca afecta la moderación: se registra
 * solo experience_id, la acción y la clase de la excepción. Con ai.embeddings.auto_generate
 * en false no hace nada.
 *
 * La limpieza previa a un borrado definitivo no puede esperar al commit (la FK es
 * restrictOnDelete): la hace ExperienceEmbeddingCleanup, en línea.
 */
class ExperienceEmbeddingObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(
        private readonly EmbeddingService $embeddings,
        private readonly PublishableExperiences $publishable,
    ) {}

    public function updated(Experience $experience): void
    {
        if ($experience->wasChanged('status')) {
            $this->sync($experience, 'updated');
        }
    }

    public function deleted(Experience $experience): void
    {
        if (! $this->enabled()) {
            return;
        }

        try {
            $this->embeddings->forgetIfNotPublishable($experience);
        } catch (Throwable $e) {
            $this->logFailure($experience, 'deleted', $e);
        }
    }

    public function restored(Experience $experience): void
    {
        $this->sync($experience, 'restored');
    }

    /**
     * Publicable: se indexa (en línea con 'sync' o con IndexExperienceEmbedding en la
     * cola). No publicable: se quita en línea, porque no necesita la IA.
     */
    private function sync(Experience $experience, string $action): void
    {
        if (! $this->enabled()) {
            return;
        }

        try {
            // Instancia nueva: las relaciones cargadas durante la Action pueden estar viejas.
            $fresh = Experience::withTrashed()->find($experience->id);

            if ($fresh === null || ! $this->publishable->isPublishable($fresh)) {
                $this->embeddings->forgetIfNotPublishable($fresh ?? $experience);

                return;
            }

            $connection = config('ai.embeddings.queue_connection', 'sync');

            if (! is_string($connection) || $connection === '' || $connection === 'sync') {
                $this->embeddings->index($fresh);

                return;
            }

            $dispatch = IndexExperienceEmbedding::dispatch((int) $fresh->id)->onConnection($connection);

            if ($connection === 'embeddings') {
                $dispatch->onQueue(config('queue.connections.embeddings.queue'));
            }
        } catch (Throwable $e) {
            $this->logFailure($experience, $action, $e);
        }
    }

    private function enabled(): bool
    {
        return (bool) config('ai.embeddings.auto_generate', true);
    }

    private function logFailure(Experience $experience, string $action, Throwable $e): void
    {
        // Sin el mensaje ni el texto: pueden contener datos.
        Log::error('No se pudo sincronizar el índice de embeddings', [
            'experience_id' => $experience->id,
            'action' => $action,
            'exception' => $e::class,
        ]);
    }
}
