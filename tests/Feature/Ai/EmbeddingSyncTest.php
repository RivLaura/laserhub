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
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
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
        && $job->tries === 3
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
