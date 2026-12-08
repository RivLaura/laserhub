<?php

namespace App\Jobs;

use App\Models\Experience;
use App\Services\Ai\EmbeddingService;
use DateTimeInterface;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\CountCrashesAsExceptions;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Indexa una experiencia en segundo plano (SCRUM-193). Lo encola ExperienceEmbeddingObserver
 * cuando ai.embeddings.queue_connection es distinto de 'sync' (requiere queue:work).
 *
 * Si la experiencia es publicable y fallaron TODOS los proveedores, lanza una excepción
 * para que la cola reintente (3 fallos de ejecución, 60 s entre intentos). Si no es publicable, la
 * saca del índice; si ya no existe, no hace nada.
 */
#[CountCrashesAsExceptions]
class IndexExperienceEmbedding implements ShouldQueue
{
    use Queueable;

    public int $maxExceptions = 3;

    public int $backoff = 60;

    public function __construct(public readonly int $experienceId) {}

    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(20);
    }

    public function handle(EmbeddingService $embeddings): void
    {
        $ttl = (int) config('ai.embeddings.lock_seconds');
        $wait = (int) config('ai.embeddings.lock_wait_seconds');

        if ($ttl <= 0 || $wait < 0 || $wait >= $ttl) {
            throw new RuntimeException('Configuración inválida del lock de indexación.');
        }

        $store = Cache::store('database')->getStore();

        if (! $store instanceof LockProvider) {
            throw new RuntimeException('El almacenamiento de caché database no admite locks de indexación.');
        }

        $lock = $store->lock("ai:embeddings:experience:{$this->experienceId}", $ttl);

        try {
            $lock->block($wait);
        } catch (LockTimeoutException $exception) {
            if ($this->job === null || $this->job instanceof SyncJob || ! $this->job->retryUntil()) {
                throw $exception;
            }

            $this->release($this->backoff);

            return;
        }

        try {
            $this->index($embeddings);
        } finally {
            $lock->release();
        }
    }

    private function index(EmbeddingService $embeddings): void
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
