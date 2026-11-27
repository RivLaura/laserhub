<?php

namespace App\Jobs;

use App\Models\Experience;
use App\Services\Ai\EmbeddingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

/**
 * Indexa una experiencia en segundo plano (SCRUM-193). Lo encola ExperienceEmbeddingObserver
 * cuando ai.embeddings.queue_connection es distinto de 'sync' (requiere queue:work).
 *
 * Si la experiencia es publicable y fallaron TODOS los proveedores, lanza una excepción
 * para que la cola reintente (3 intentos, 60 s entre cada uno). Si no es publicable, la
 * saca del índice; si ya no existe, no hace nada.
 */
class IndexExperienceEmbedding implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public readonly int $experienceId) {}

    public function handle(EmbeddingService $embeddings): void
    {
        $experience = Experience::withTrashed()->find($this->experienceId);

        if ($experience === null) {
            return;
        }

        $report = $embeddings->indexWithReport($experience);

        if (! $report['publishable'] || $report['providers'] === []) {
            return;
        }

        foreach ($report['providers'] as $provider) {
            if ($provider['failed'] === 0 || $provider['written'] + $provider['skipped'] > 0) {
                return;
            }
        }

        // Solo el id: el motivo de cada proveedor ya quedó en el log de EmbeddingService.
        throw new RuntimeException("Ningún proveedor pudo generar el embedding de la experiencia {$this->experienceId}.");
    }
}
