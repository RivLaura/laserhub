<?php

use App\Actions\Experiences\DeleteExperience;
use App\Actions\Experiences\ResubmitApprovedExperience;
use App\Actions\Experiences\StorePhoto;
use App\Actions\Experiences\SubmitExperienceRevision;
use App\Actions\Moderations\ApproveExperienceRevision;
use App\Actions\Moderations\RejectExperienceRevision;
use App\Jobs\IndexExperienceEmbedding;
use App\Models\Experience;
use App\Models\ExperienceEmbedding;
use App\Models\ExperienceRevision;
use App\Models\Moderation;
use App\Models\User;
use App\Services\Ai\AiManager;
use App\Services\Ai\EmbeddingService;
use App\Services\Ai\Exceptions\AiProviderException;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\Support\FakeAiProvider;

/*
 * Sincronización del índice de embeddings con la moderación (SCRUM-193), con las Actions
 * reales de Laura. El seeder corre con auto_generate en false (phpunit.xml), así que el
 * índice empieza vacío; cada test lo activa.
 */

/** Doble de EmbeddingService que falla de forma inesperada al indexar. */
class SyncFailingEmbeddingService extends EmbeddingService
{
    public function index(Experience $experience, bool $force = false): int
    {
        throw new LogicException('detalle interno del índice');
    }
}

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);
    config([
        'ai.provider' => 'uno',
        'ai.fallback_provider' => null,
        'ai.provider_cooldown_seconds' => 0,
        'ai.embeddings.auto_generate' => true,
        'ai.embeddings.queue_connection' => 'sync',
    ]);

    $this->moderator = User::query()->where('email', AiExperienceSeeder::MODERATOR_EMAIL)->firstOrFail();
    $this->uno = syncFake();
});

function syncFake(?Throwable $failure = null): FakeAiProvider
{
    $fake = new FakeAiProvider(name: 'uno', embedding: [1.0, 0.0, 0.0], embeddingModel: 'modelo-uno', embedFailure: $failure);
    app(AiManager::class)->extend('uno', fn (array $config) => $fake);

    return $fake;
}

function syncExperience(string $titleStart): Experience
{
    return Experience::withTrashed()
        ->whereHas('revisions', fn ($query) => $query->where('title', 'like', $titleStart.'%'))
        ->firstOrFail();
}

/** @return list<int> */
function indexedRevisionIds(Experience $experience): array
{
    return ExperienceEmbedding::query()
        ->whereIn('experience_revision_id', $experience->revisions()->select('id'))
        ->pluck('experience_revision_id')->map(fn ($id): int => (int) $id)->all();
}

function latestRevisionOf(Experience $experience): ExperienceRevision
{
    return $experience->revisions()->orderByDesc('version_number')->firstOrFail();
}

/** Aprueba la revisión vigente de una experiencia pendiente enviada (papel kraft). */
function approvePending(string $titleStart = 'Corte de papel kraft'): Experience
{
    $experience = syncExperience($titleStart);
    app(ApproveExperienceRevision::class)->execute(test()->moderator, latestRevisionOf($experience), 'Aprobada en el test.');

    return $experience->fresh();
}

test('aprobar indexa la revisión aprobada', function () {
    $experience = approvePending();

    expect($experience->status)->toBe(Experience::STATUS_APPROVED)
        ->and(indexedRevisionIds($experience))->toBe([latestRevisionOf($experience)->id])
        ->and($this->uno->embedCalls)->toHaveCount(1);
});

test('modificar una aprobada la quita; aprobar la nueva revisión la indexa solo con esa', function () {
    $experience = approvePending();
    $approved = latestRevisionOf($experience);
    expect(indexedRevisionIds($experience))->toBe([$approved->id]);

    $revision = app(ResubmitApprovedExperience::class)->execute($experience->user, $approved, [
        'observations' => 'Se repitió la prueba con otra lente.',
    ]);

    expect($experience->fresh()->status)->toBe(Experience::STATUS_PENDING)
        ->and(indexedRevisionIds($experience))->toBe([]);

    app(StorePhoto::class)->execute(
        $experience->user,
        $revision,
        new UploadedFile(database_path('seeders/images/acrilico-corte.jpg'), 'acrilico-corte.jpg', 'image/jpeg', null, true),
        'Resultado de la nueva prueba',
        1,
    );
    app(SubmitExperienceRevision::class)->execute($experience->user, $revision->refresh());
    app(ApproveExperienceRevision::class)->execute($this->moderator, $revision->refresh(), 'Aprobada la versión 2.');

    expect($revision->version_number)->toBe($approved->version_number + 1)
        ->and(indexedRevisionIds($experience))->toBe([$revision->id]);
});

test('rechazar no indexa', function () {
    $experience = syncExperience('Grabado en madera de bambú');

    app(RejectExperienceRevision::class)->execute($this->moderator, latestRevisionOf($experience), 'Faltan datos de la prueba.');

    expect($experience->fresh()->status)->toBe(Experience::STATUS_REJECTED)
        ->and(indexedRevisionIds($experience))->toBe([])
        ->and($this->uno->embedCalls)->toBe([]);
});

test('eliminar (DeleteExperience) la quita del índice', function () {
    $experience = approvePending();
    expect(indexedRevisionIds($experience))->not->toBe([]);

    app(DeleteExperience::class)->execute($experience->user, $experience);

    expect($experience->fresh()->trashed())->toBeTrue()
        ->and(indexedRevisionIds($experience))->toBe([]);
});

test('restaurar una aprobada eliminada la vuelve a indexar', function () {
    $experience = syncExperience('Corte de acrílico espejado');
    expect($experience->trashed())->toBeTrue()
        ->and(indexedRevisionIds($experience))->toBe([]);

    $experience->restore();

    expect(indexedRevisionIds($experience))->toBe([latestRevisionOf($experience)->id]);
});

test('la eliminación definitiva no falla por la FK y no deja embeddings', function () {
    $experience = approvePending();
    expect(indexedRevisionIds($experience))->not->toBe([]);
    $revisionIds = $experience->revisions()->pluck('id');

    // Como en AiSeedersTest: las FK del dominio son restrictivas, se borran los hijos antes.
    foreach ($experience->revisions as $revision) {
        $revision->technicalParameters()->delete();
        foreach ($revision->hatchConfigurations as $configuration) {
            $configuration->hatchParameters()->delete();
            $configuration->delete();
        }
        $revision->photos()->delete();
        $revision->moderations()->delete();
        $revision->delete();
    }
    $experience->forceDelete();

    expect(Experience::withTrashed()->find($experience->id))->toBeNull()
        ->and(ExperienceEmbedding::query()->whereIn('experience_revision_id', $revisionIds)->exists())->toBeFalse();
});

test('forceDeleting limpia en línea, antes del borrado, aunque auto_generate esté apagado', function () {
    $experience = approvePending();
    expect(indexedRevisionIds($experience))->not->toBe([]);
    config(['ai.embeddings.auto_generate' => false]);

    // Dentro de una transacción: si la limpieza esperara al commit, al fallar el borrado
    // (las revisiones siguen ahí) los embeddings seguirían en la base.
    DB::beginTransaction();

    try {
        $experience->forceDelete();
    } catch (QueryException) {
        // Esperado: la FK de experience_revisions impide borrar la experiencia.
    }

    $remaining = indexedRevisionIds($experience);
    DB::rollBack();

    expect($remaining)->toBe([]);
});

test('si el proveedor falla, la aprobación se completa igual', function () {
    $this->uno = syncFake(AiProviderException::connection('Uno'));

    $experience = approvePending();

    expect($experience->status)->toBe(Experience::STATUS_APPROVED)
        ->and(Moderation::query()->where('experience_revision_id', latestRevisionOf($experience)->id)->where('decision', 'approved')->exists())->toBeTrue()
        ->and(indexedRevisionIds($experience))->toBe([])
        ->and($this->uno->embedCalls)->toHaveCount(1);
});

test('si la sincronización lanza cualquier Throwable, la aprobación se completa y el log no tiene el mensaje', function () {
    app()->bind(EmbeddingService::class, SyncFailingEmbeddingService::class);
    $logs = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logs) {
        $logs[] = $event;
    });

    $experience = approvePending();

    $errors = array_values(array_filter($logs, fn (MessageLogged $log): bool => $log->message === 'No se pudo sincronizar el índice de embeddings'));

    expect($experience->status)->toBe(Experience::STATUS_APPROVED)
        ->and(Moderation::query()->where('experience_revision_id', latestRevisionOf($experience)->id)->exists())->toBeTrue()
        ->and($errors)->toHaveCount(1)
        ->and($errors[0]->context)->toBe(['experience_id' => $experience->id, 'action' => 'updated', 'exception' => LogicException::class]);

    foreach ($logs as $log) {
        expect(json_encode($log->context, JSON_UNESCAPED_UNICODE))->not->toContain('detalle interno');
    }
});

test('si la transacción hace rollback, el índice no se escribe', function () {
    $experience = syncExperience('Corte de papel kraft');

    try {
        DB::transaction(function () use ($experience) {
            app(ApproveExperienceRevision::class)->execute($this->moderator, latestRevisionOf($experience), 'Aprobada.');

            throw new RuntimeException('Falla después de aprobar');
        });
    } catch (RuntimeException) {
        // Esperado.
    }

    expect($experience->fresh()->status)->toBe(Experience::STATUS_PENDING)
        ->and(indexedRevisionIds($experience))->toBe([])
        ->and($this->uno->embedCalls)->toBe([]);
});

test('con auto_generate en false, aprobar no indexa', function () {
    config(['ai.embeddings.auto_generate' => false]);

    $experience = approvePending();

    expect($experience->status)->toBe(Experience::STATUS_APPROVED)
        ->and(indexedRevisionIds($experience))->toBe([])
        ->and($this->uno->embedCalls)->toBe([]);
});

test('con una cola distinta de sync se encola el job y no se indexa en línea', function () {
    Queue::fake();
    config(['ai.embeddings.queue_connection' => 'database']);

    $experience = approvePending();

    Queue::assertPushed(IndexExperienceEmbedding::class, fn (IndexExperienceEmbedding $job): bool => $job->experienceId === $experience->id
        && $job->connection === 'database'
        && $job->maxExceptions === 3
        && $job->backoff === 60);

    expect(indexedRevisionIds($experience))->toBe([])
        ->and($this->uno->embedCalls)->toBe([]);
});

test('el job indexa, y lanza para reintentar si fallan todos los proveedores', function () {
    config(['ai.embeddings.auto_generate' => false]);
    $experience = approvePending();

    app()->call([new IndexExperienceEmbedding($experience->id), 'handle']);

    expect(indexedRevisionIds($experience))->toBe([latestRevisionOf($experience)->id]);

    app(EmbeddingService::class)->forget($experience);
    syncFake(AiProviderException::timeout('Uno'));

    expect(fn () => app()->call([new IndexExperienceEmbedding($experience->id), 'handle']))
        ->toThrow(RuntimeException::class, "experiencia {$experience->id}");

    $lock = Cache::store('database')->lock("ai:embeddings:experience:{$experience->id}", 30);
    expect($lock->get())->toBeTrue();
    $lock->release();
});

test('el job no lanza si la experiencia no es publicable o ya no existe', function () {
    syncFake(AiProviderException::timeout('Uno'));
    $pending = syncExperience('Corte de papel kraft');

    app()->call([new IndexExperienceEmbedding($pending->id), 'handle']);
    app()->call([new IndexExperienceEmbedding(999999), 'handle']);

    expect(ExperienceEmbedding::query()->count())->toBe(0);
});

test('los cambios que no tocan status no sincronizan', function () {
    // Aprobada pero sin indexar (el seeder corrió con auto_generate en false).
    $experience = syncExperience('Grabado en cerámica');

    $experience->touch();

    expect(indexedRevisionIds($experience))->toBe([])
        ->and($this->uno->embedCalls)->toBe([]);
});

test('la conexión dedicada publica en su propia cola y conserva la reserva de database', function () {
    Queue::fake();
    config([
        'ai.embeddings.queue_connection' => 'embeddings',
        'queue.connections.database.retry_after' => 91,
        'queue.connections.embeddings.retry_after' => 241,
    ]);

    $experience = approvePending();

    Queue::assertPushedOn('embeddings', IndexExperienceEmbedding::class, fn (IndexExperienceEmbedding $job): bool => $job->experienceId === $experience->id
        && $job->connection === 'embeddings'
        && ! property_exists($job, 'timeout'));
    expect(config('queue.connections.database.retry_after'))->toBe(91)
        ->and(config('queue.connections.embeddings.retry_after'))->toBe(241)
        ->and($this->uno->embedCalls)->toBe([]);
});

test('la contención preserva el job que indexa la revisión nueva y la repetición evita HTTP', function () {
    config([
        'ai.embeddings.auto_generate' => false,
        'ai.embeddings.lock_wait_seconds' => 5,
        'ai.embeddings.lock_seconds' => 225,
    ]);
    $origin = now()->startOfSecond();
    $this->travelTo($origin);
    Sleep::fake(true, true);
    $experience = approvePending();
    $old = latestRevisionOf($experience);
    $first = new IndexExperienceEmbedding($experience->id);
    $second = new IndexExperienceEmbedding($experience->id);
    $cache = Cache::store('database');
    $owner = $cache->lock("ai:embeddings:experience:{$experience->id}", 225);
    $queue = Queue::connection('embeddings');
    $worker = app('queue.worker')->setCache($cache);
    $queue->push($second, '', 'embeddings');

    expect($owner->get())->toBeTrue();

    try {
        $revision = app(ResubmitApprovedExperience::class)->execute($experience->user, $old, [
            'observations' => 'Se repitió el corte con otra lente.',
        ]);
        app(StorePhoto::class)->execute(
            $experience->user,
            $revision,
            new UploadedFile(database_path('seeders/images/acrilico-corte.jpg'), 'acrilico-corte.jpg', 'image/jpeg', null, true),
            'Resultado de la nueva prueba',
            1,
        );
        app(SubmitExperienceRevision::class)->execute($experience->user, $revision->refresh());
        app(ApproveExperienceRevision::class)->execute($this->moderator, $revision->refresh(), 'Aprobada la versión nueva.');

        foreach ([1000, 65750, 130500] as $milliseconds) {
            $this->travelTo($origin->copy()->addMilliseconds($milliseconds));
            $reserved = $queue->pop('embeddings');
            $worker->process('embeddings', $reserved, new WorkerOptions);

            expect($reserved->isReleased())->toBeTrue()
                ->and($reserved->hasFailed())->toBeFalse()
                ->and($cache->get('job-exceptions:'.$reserved->uuid()))->toBeNull()
                ->and($queue->size('embeddings'))->toBe(1);
        }

        expect($this->uno->embedCalls)->toBe([]);
        $this->travelTo($origin->copy()->addSeconds(148));
    } finally {
        $owner->release();
        Sleep::fake(false);
    }

    $this->travelTo($origin->copy()->addMilliseconds(195250));
    $reserved = $queue->pop('embeddings');
    $worker->process('embeddings', $reserved, new WorkerOptions);
    $this->travelBack();
    app()->call([$first, 'handle']);

    expect(indexedRevisionIds($experience))->toBe([$revision->id])
        ->and($this->uno->embedCalls)->toHaveCount(1)
        ->and($queue->size('embeddings'))->toBe(0);
});

test('la cola conserva tres fallos reales y el backoff aunque la ventana permita más reservas', function () {
    config(['ai.embeddings.auto_generate' => false]);
    $experience = approvePending();
    syncFake(AiProviderException::timeout('uno'));
    $queue = Queue::connection('embeddings');
    $worker = app('queue.worker')->setCache(Cache::store('database'));
    $origin = now()->startOfSecond();
    $this->travelTo($origin);
    $queue->push(new IndexExperienceEmbedding($experience->id), '', 'embeddings');

    foreach ([0, 60, 120] as $seconds) {
        $this->travelTo($origin->copy()->addSeconds($seconds));
        $reserved = $queue->pop('embeddings');
        expect(fn () => $worker->process('embeddings', $reserved, new WorkerOptions))
            ->toThrow(RuntimeException::class, 'Ningún proveedor pudo generar el embedding');
        expect($reserved->hasFailed())->toBe($seconds === 120);

        if ($seconds < 120) {
            $this->travel(59)->seconds();
            expect($queue->pop('embeddings'))->toBeNull();
        }
    }

    expect($queue->size('embeddings'))->toBe(0);
    $this->travelBack();
});

test('la ventana vencida falla el job antes de llamar a los proveedores', function () {
    config(['ai.embeddings.auto_generate' => false]);
    $experience = approvePending();
    $queue = Queue::connection('embeddings');
    $worker = app('queue.worker')->setCache(Cache::store('database'));
    $queue->push(new IndexExperienceEmbedding($experience->id), '', 'embeddings');
    $this->travel(21)->minutes();

    $reserved = $queue->pop('embeddings');
    expect(fn () => $worker->process('embeddings', $reserved, new WorkerOptions))
        ->toThrow(MaxAttemptsExceededException::class);
    expect($reserved->hasFailed())->toBeTrue()
        ->and($this->uno->embedCalls)->toBe([])
        ->and($queue->size('embeddings'))->toBe(0);
    $this->travelBack();
});

test('la readquisición contabiliza la terminación abrupta anterior como tercer fallo', function () {
    config(['ai.embeddings.auto_generate' => false, 'queue.connections.embeddings.retry_after' => 15]);
    $experience = approvePending();
    $queue = Queue::connection('embeddings');
    $cache = Cache::store('database');
    $worker = app('queue.worker')->setCache($cache);
    $queue->push(new IndexExperienceEmbedding($experience->id), '', 'embeddings');
    $abandoned = $queue->pop('embeddings');
    $cache->put('job-exceptions:'.$abandoned->uuid(), 2, now()->addDay());
    $cache->put('job-processing:'.$abandoned->uuid(), true, now()->addDay());

    $this->travel(16)->seconds();
    $reserved = $queue->pop('embeddings');

    expect($reserved->uuid())->toBe($abandoned->uuid());
    expect(fn () => $worker->process('embeddings', $reserved, new WorkerOptions))
        ->toThrow(MaxAttemptsExceededException::class);
    expect($reserved->hasFailed())->toBeTrue()
        ->and($this->uno->embedCalls)->toBe([])
        ->and($queue->size('embeddings'))->toBe(0);
    $this->travelBack();
});

test('un resultado tardío conserva el vector nuevo incluso en una pasada completa', function (bool $pass) {
    config(['ai.embeddings.auto_generate' => false]);
    $experience = approvePending();
    $old = latestRevisionOf($experience);
    config([
        'ai.provider' => 'ollama',
        'ai.providers.ollama.url' => 'http://ollama.test',
    ]);
    $next = null;
    $currentEmbedding = null;

    Http::fake(['*/api/embed' => function (Request $request) use ($experience, $old, &$next, &$currentEmbedding) {
        if ($next !== null || ! str_contains($request['input'], $old->title)) {
            return Http::response(['embeddings' => [[0.0, 1.0, 0.0]]]);
        }

        $next = app(ResubmitApprovedExperience::class)->execute($experience->user, $old, [
            'observations' => 'Se repitió el corte con otra lente.',
        ]);
        app(StorePhoto::class)->execute(
            $experience->user,
            $next,
            new UploadedFile(database_path('seeders/images/acrilico-corte.jpg'), 'acrilico-corte.jpg', 'image/jpeg', null, true),
            'Resultado de la nueva prueba',
            1,
        );
        app(SubmitExperienceRevision::class)->execute($experience->user, $next->refresh());
        app(ApproveExperienceRevision::class)->execute($this->moderator, $next->refresh(), 'Aprobada la versión nueva.');
        expect(app(EmbeddingService::class)->index($experience->fresh()))->toBe(1);
        $currentEmbedding = $next->embeddings()->sole();

        return Http::response(['embeddings' => [[1.0, 0.0, 0.0]]]);
    }]);

    $service = app(EmbeddingService::class);

    if ($pass) {
        $service->sync();
    } else {
        expect($service->index($experience))->toBe(0);
    }

    expect($currentEmbedding)->not->toBeNull()
        ->and(indexedRevisionIds($experience))->toBe([$next->id])
        ->and($next->embeddings()->sole()->getAttributes())->toBe($currentEmbedding->getAttributes())
        ->and($old->embeddings()->exists())->toBeFalse()
        ->and($service->hasIndex('ollama', $currentEmbedding->model))->toBeTrue();
})->with([false, true]);

test('el resultado se descarta si cambia el hash o la publicabilidad sin cambiar la revisión', function (bool $staysPublishable) {
    config(['ai.embeddings.auto_generate' => false]);
    $experience = approvePending();
    $revision = latestRevisionOf($experience);
    config([
        'ai.provider' => 'ollama',
        'ai.providers.ollama.url' => 'http://ollama.test',
    ]);

    Http::fake(['*/api/embed' => function () use ($experience, $revision, $staysPublishable) {
        if ($staysPublishable) {
            $revision->newQuery()->whereKey($revision->id)->update(['title' => 'Corte con documento modificado']);
        } else {
            app(DeleteExperience::class)->execute($experience->user, $experience);
        }

        return Http::response(['embeddings' => [[1.0, 0.0, 0.0]]]);
    }]);

    expect(app(EmbeddingService::class)->index($experience))->toBe(0)
        ->and(indexedRevisionIds($experience))->toBe([]);
    Http::assertSentCount(1);
})->with([true, false]);

test('si el modo de embeddings no está configurado se indexa en línea', function () {
    Queue::fake();
    config(['ai.embeddings.queue_connection' => null]);

    $experience = approvePending();

    Queue::assertNothingPushed();
    expect(indexedRevisionIds($experience))->toBe([latestRevisionOf($experience)->id])
        ->and($this->uno->embedCalls)->toHaveCount(1);
});

test('un job puede recuperarse cuando vence el lock abandonado', function () {
    config(['ai.embeddings.auto_generate' => false, 'ai.embeddings.lock_wait_seconds' => 0]);
    $experience = approvePending();
    $owner = Cache::store('database')->lock("ai:embeddings:experience:{$experience->id}", 10);
    $job = new IndexExperienceEmbedding($experience->id);

    expect($owner->get())->toBeTrue();
    expect(fn () => app()->call([$job, 'handle']))->toThrow(LockTimeoutException::class);

    $this->travel(11)->seconds();

    try {
        app()->call([$job, 'handle']);

        expect(indexedRevisionIds($experience))->toBe([latestRevisionOf($experience)->id])
            ->and($this->uno->embedCalls)->toHaveCount(1);
    } finally {
        $this->travelBack();
    }
});
