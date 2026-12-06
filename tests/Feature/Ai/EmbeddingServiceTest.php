<?php

use App\Models\Experience;
use App\Models\ExperienceEmbedding;
use App\Models\ExperienceRevision;
use App\Models\Moderation;
use App\Models\User;
use App\Services\Ai\AiManager;
use App\Services\Ai\ChatbotService;
use App\Services\Ai\EmbeddingService;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\Knowledge\PublishableExperiences;
use App\Services\Ai\Knowledge\RevisionTechnicalText;
use App\Services\Ai\PrivacySanitizer;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeAiProvider;

/*
 * Índice de embeddings (SCRUM-192): solo las experiencias publicables, un embedding por
 * revisión + proveedor + modelo, sin volver a llamar al proveedor si nada cambió, y una
 * búsqueda por similitud coseno con doble control de vigencia. Todavía no lo usa el RAG
 * (SCRUM-203).
 */

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);
    config([
        'ai.provider' => 'uno',
        'ai.fallback_provider' => null,
        'ai.provider_cooldown_seconds' => 0,
        'ai.health.cache_seconds' => 0,
    ]);

    $this->uno = embeddingFake('uno', [1.0, 0.0, 0.0], 'modelo-uno');
});

function embeddingFake(string $name, array $vector, string $model, ?Throwable $failure = null): FakeAiProvider
{
    $fake = new FakeAiProvider(name: $name, embedding: $vector, embeddingModel: $model, embedFailure: $failure);
    app(AiManager::class)->extend($name, fn (array $config) => $fake);

    return $fake;
}

function embeddings(): EmbeddingService
{
    return app(EmbeddingService::class);
}

function embeddingExperience(string $titleStart): Experience
{
    return Experience::withTrashed()
        ->whereHas('revisions', fn ($query) => $query->where('title', 'like', $titleStart.'%'))
        ->firstOrFail();
}

/** @return list<int> ids de las revisiones vigentes publicables */
function publishableRevisionIds(): array
{
    return app(PublishableExperiences::class)->query()->get()
        ->map(fn (Experience $experience): int => (int) $experience->latestRevision?->id)
        ->sort()->values()->all();
}

function storeEmbedding(int $revisionId, array $vector, string $provider = 'uno', string $model = 'modelo-uno', ?string $hash = null): void
{
    if ($hash === null) {
        $revision = ExperienceRevision::query()->with(RevisionTechnicalText::eagerLoads())->findOrFail($revisionId);
        $document = app(AiManager::class)->prepareEmbeddingDocument(
            app(RevisionTechnicalText::class)->technical($revision),
            $revision->title,
        );
        expect($document)->not->toBeNull();
        $hash = $document['hash'];
    }

    ExperienceEmbedding::query()->create([
        'experience_revision_id' => $revisionId,
        'provider' => $provider,
        'model' => $model,
        'dimensions' => count($vector),
        'vector' => $vector,
        'content_hash' => $hash,
    ]);
}

test('solo se indexan las 10 publicables, con su revisión vigente', function () {
    $written = embeddings()->indexMissing();

    $indexed = ExperienceEmbedding::query()->orderBy('experience_revision_id')->pluck('experience_revision_id')->all();

    expect($written)->toBe(10)
        ->and($indexed)->toBe(publishableRevisionIds())
        ->and(ExperienceEmbedding::query()->where(['provider' => 'uno', 'model' => 'modelo-uno', 'dimensions' => 3])->count())->toBe(10);

    foreach (['Corte de papel kraft', 'Grabado en madera de bambú', 'Corte de acrílico 5 mm', 'Grabado en goma EVA',
        'Marcado en aluminio anodizado', 'Grabado en madera de haya', 'Corte de acrílico espejado'] as $title) {
        $revisionIds = embeddingExperience($title)->revisions()->pluck('id');

        expect(ExperienceEmbedding::query()->whereIn('experience_revision_id', $revisionIds)->exists())->toBeFalse();
    }
});

test('guarda el hash de los argumentos autorizados y metadata sin datos del autor', function () {
    $experience = embeddingExperience('Grabado en cerámica');
    embeddings()->index($experience);

    $embedding = ExperienceEmbedding::query()->firstOrFail();
    $revision = $experience->fresh()->latestRevision;

    $sent = $this->uno->embedCalls[0];
    $identity = json_encode([1, $sent['text'], $sent['title']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    expect($embedding->experience_revision_id)->toBe($revision->id)
        ->and($embedding->content_hash)->toBe(hash('sha256', $identity))
        ->and($embedding->metadata)->toBe(['experience_id' => $experience->id, 'version_number' => $revision->version_number])
        ->and($this->uno->embedCalls[0]['type'])->toBe('document')
        ->and($this->uno->embedCalls[0]['title'])->toBe($revision->title);
});

test('una experiencia no publicable no se indexa y sale del índice', function () {
    $experience = embeddingExperience('Grabado en goma EVA');
    storeEmbedding((int) $experience->revisions()->value('id'), [1.0, 0.0, 0.0]);

    expect(embeddings()->index($experience))->toBe(0)
        ->and(ExperienceEmbedding::query()->count())->toBe(0)
        ->and($this->uno->embedCalls)->toBe([]);
});

test('una revisión nueva aprobada reemplaza el embedding de la anterior', function () {
    $experience = embeddingExperience('Grabado en cerámica');
    embeddings()->index($experience);
    $old = $experience->fresh()->latestRevision;

    $new = $old->replicate();
    $new->version_number = $old->version_number + 1;
    $new->title = $old->title.' (versión mejorada)';
    $new->save();
    Moderation::query()->create([
        'experience_revision_id' => $new->id,
        'moderator_id' => User::query()->where('email', AiExperienceSeeder::MODERATOR_EMAIL)->value('id'),
        'decision' => 'approved',
        'reviewed_at' => now(),
    ]);

    expect(embeddings()->index($experience->fresh()))->toBe(1)
        ->and(ExperienceEmbedding::query()->pluck('experience_revision_id')->all())->toBe([$new->id]);
});

test('sin cambios de contenido no se vuelve a llamar al proveedor; con force, sí', function () {
    expect(embeddings()->indexMissing())->toBe(10)
        ->and($this->uno->embedCalls)->toHaveCount(10);

    expect(embeddings()->indexMissing())->toBe(0)
        ->and($this->uno->embedCalls)->toHaveCount(10);

    expect(embeddings()->regenerateAll())->toBe(10)
        ->and($this->uno->embedCalls)->toHaveCount(20)
        ->and(ExperienceEmbedding::query()->count())->toBe(10);
});

test('indexMissing borra los embeddings de una experiencia que dejó de ser publicable', function () {
    embeddings()->indexMissing();
    $experience = embeddingExperience('Grabado en cerámica');
    $revisionIds = $experience->revisions()->pluck('id');

    // Por ejemplo, se rechazó después de indexarse (sin pasar por index()).
    Experience::query()->whereKey($experience->id)->update(['status' => Experience::STATUS_REJECTED]);

    $report = embeddings()->sync();

    expect($report['removed'])->toBe(1)
        ->and($report['experiences'])->toBe(9)
        ->and(ExperienceEmbedding::query()->whereIn('experience_revision_id', $revisionIds)->exists())->toBeFalse()
        ->and(ExperienceEmbedding::query()->count())->toBe(9);
});

test('forget borra los embeddings de todas las revisiones', function () {
    embeddings()->indexMissing();
    $experience = embeddingExperience('Grabado en cerámica');

    embeddings()->forget($experience);

    expect(ExperienceEmbedding::query()->count())->toBe(9)
        ->and(ExperienceEmbedding::query()->whereIn('experience_revision_id', $experience->revisions()->pluck('id'))->exists())->toBeFalse();
});

test('si un proveedor falla, el otro igual indexa, y el log no tiene el texto', function () {
    $dos = embeddingFake('dos', [0.0, 1.0], 'modelo-dos', AiProviderException::connection('Dos'));
    config(['ai.fallback_provider' => 'dos']);
    $logs = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logs) {
        $logs[] = $event;
    });

    $report = embeddings()->sync();

    expect($report['written'])->toBe(10)
        ->and($report['providers']['uno'])->toBe(['model' => 'modelo-uno', 'written' => 10, 'skipped' => 0, 'failed' => 0])
        ->and($report['providers']['dos'])->toBe(['model' => 'modelo-dos', 'written' => 0, 'skipped' => 0, 'failed' => 10])
        ->and(embeddings()->hasIndex('uno', 'modelo-uno'))->toBeTrue()
        ->and(embeddings()->hasIndex('dos', 'modelo-dos'))->toBeFalse()
        ->and($dos->embedCalls)->toHaveCount(10);

    $warnings = array_values(array_filter($logs, fn (MessageLogged $log): bool => $log->message === 'No se pudo generar el embedding de una experiencia'));

    expect($warnings)->toHaveCount(10)
        ->and(array_keys($warnings[0]->context))->toBe(['experience_id', 'provider', 'reason'])
        ->and($warnings[0]->context['provider'])->toBe('dos');

    foreach ($logs as $log) {
        expect(json_encode($log->context, JSON_UNESCAPED_UNICODE))->not->toContain('Parámetros:')
            ->not->toContain('Título:');
    }
});

test('el texto enviado a embedDocument no contiene datos del autor', function () {
    embeddings()->indexMissing();
    $authors = User::query()->whereIn('email', [AiExperienceSeeder::AUTHOR_EMAIL, AiExperienceSeeder::SECOND_AUTHOR_EMAIL])->get();

    expect($this->uno->embedCalls)->toHaveCount(10)->and($authors)->toHaveCount(2);

    foreach ($this->uno->embedCalls as $call) {
        foreach ($authors as $author) {
            expect($call['text'])->not->toContain($author->email)
                ->not->toContain($author->name.' '.$author->last_name)
                ->and((string) $call['title'])->not->toContain($author->email);
        }
    }
});

test('search ordena por similitud, respeta el umbral, el modelo, la dimensión y la vigencia', function () {
    $experiences = app(PublishableExperiences::class)->query()->orderBy('id')->get()->values();
    [$a, $b, $c, $d] = [$experiences[0], $experiences[1], $experiences[2], $experiences[3]];

    storeEmbedding($a->latestRevision->id, [1.0, 0.0, 0.0]);
    storeEmbedding($b->latestRevision->id, [0.8, 0.6, 0.0]);
    storeEmbedding($c->latestRevision->id, [0.0, 1.0, 0.0]);
    // Otro modelo o proveedor, aunque el vector sea idéntico.
    storeEmbedding($c->latestRevision->id, [1.0, 0.0, 0.0], model: 'modelo-otro');
    storeEmbedding($c->latestRevision->id, [1.0, 0.0, 0.0], provider: 'dos');
    // Otra dimensión: se ignora sin error.
    storeEmbedding($d->latestRevision->id, [1.0, 0.0]);
    // Revisión que ya no es la vigente (la cerámica se corrigió a la versión 2).
    $ceramic = embeddingExperience('Grabado en cerámica');
    $staleRevision = $ceramic->revisions()->orderBy('version_number')->firstOrFail();
    expect($staleRevision->id)->not->toBe($ceramic->latestRevision->id);
    storeEmbedding($staleRevision->id, [1.0, 0.0, 0.0]);

    $hits = embeddings()->search('uno', 'modelo-uno', [1.0, 0.0, 0.0], 0.5);

    expect(array_map(fn (array $hit): int => $hit['experience']->id, $hits))->toBe([$a->id, $b->id])
        ->and($hits[0]['similarity'])->toEqualWithDelta(1.0, 1e-9)
        ->and($hits[1]['similarity'])->toEqualWithDelta(0.8, 1e-9)
        ->and($hits[0]['revision'])->toBeInstanceOf(ExperienceRevision::class)
        ->and($hits[0]['revision']->id)->toBe($a->latestRevision->id);

    expect(embeddings()->search('uno', 'modelo-uno', [1.0, 0.0, 0.0], -1.0))->toHaveCount(3)
        ->and(embeddings()->search('uno', 'modelo-uno', [1.0, 0.0, 0.0], 0.5, 1))->toHaveCount(1)
        ->and(embeddings()->search('uno', 'modelo-otro', [1.0, 0.0, 0.0], 0.5))->toHaveCount(1)
        ->and(embeddings()->search('uno', 'modelo-uno', [], 0.5))->toBe([])
        ->and(embeddings()->search('uno', 'modelo-uno', [1.0, 0.0, 0.0, 0.0], -1.0))->toBe([]);
});

test('search ignora el embedding que quedó de una experiencia no publicable', function (string $titleStart) {
    // Un embedding sobrante (por ejemplo, un cambio de estado masivo que no disparó la
    // sincronización) en todas las revisiones, idéntico a la consulta: igual no se devuelve.
    $experience = embeddingExperience($titleStart);

    foreach ($experience->revisions()->pluck('id') as $revisionId) {
        storeEmbedding((int) $revisionId, [1.0, 0.0, 0.0]);
    }

    $ids = array_map(fn (array $hit): int => (int) $hit['experience']->id, embeddings()->search('uno', 'modelo-uno', [1.0, 0.0, 0.0], -1.0));

    expect(ExperienceEmbedding::query()->count())->toBeGreaterThan(0)
        ->and($ids)->not->toContain((int) $experience->id);
})->with([
    'pendiente' => 'Corte de papel kraft',
    'borrador' => 'Corte de acrílico 5 mm',
    'rechazada' => 'Grabado en goma EVA',
    'aprobada y modificada (revisión 2 pendiente)' => 'Grabado en madera de haya',
    'aprobada y eliminada (soft delete)' => 'Corte de acrílico espejado',
]);

test('la identidad depende del texto y título preparados y es idempotente', function () {
    $manager = app(AiManager::class);
    $first = $manager->prepareEmbeddingDocument('Campo A | uno@example.test', 'Título A');
    $equivalent = $manager->prepareEmbeddingDocument('Campo A | dos@example.test', 'Título A');
    $newText = $manager->prepareEmbeddingDocument('Campo B | dos@example.test', 'Título A');
    $newTitle = $manager->prepareEmbeddingDocument('Campo A | dos@example.test', 'Título B');

    expect($first)->not->toBeNull()
        ->and($equivalent)->toBe($first)
        ->and($manager->prepareEmbeddingDocument($first['text'], $first['title']))->toBe($first)
        ->and($newText['hash'])->not->toBe($first['hash'])
        ->and($newTitle['hash'])->not->toBe($first['hash']);
});

test('los hashes históricos se excluyen antes del límite y se reemplazan al indexar', function () {
    [$stale, $valid] = app(PublishableExperiences::class)->query()->orderBy('id')->get()->take(2)->all();
    $historical = hash('sha256', app(RevisionTechnicalText::class)->technical($stale->latestRevision));
    storeEmbedding($stale->latestRevision->id, [1, 0, 0], hash: $historical);

    expect(embeddings()->indexedCount('uno', 'modelo-uno'))->toBe(1)
        ->and(embeddings()->hasIndex('uno', 'modelo-uno'))->toBeFalse();

    storeEmbedding($valid->latestRevision->id, [0.8, 0.6, 0]);

    $hits = embeddings()->search('uno', 'modelo-uno', [1, 0, 0], 0.5, 1);

    expect(embeddings()->hasIndex('uno', 'modelo-uno'))->toBeTrue()
        ->and($hits)->toHaveCount(1)
        ->and($hits[0]['revision']->id)->toBe($valid->latestRevision->id)
        ->and(embeddings()->index($stale))->toBe(1)
        ->and(embeddings()->index($stale))->toBe(0)
        ->and($this->uno->embedCalls)->toHaveCount(1);
});

test('un documento inutilizable conserva la fila histórica fuera de la búsqueda', function () {
    $experience = app(PublishableExperiences::class)->query()->firstOrFail();
    storeEmbedding($experience->latestRevision->id, [1, 0, 0]);
    $this->mock(RevisionTechnicalText::class)->shouldReceive('contextFields')->andReturn([
        'title' => ['label' => 'Título', 'value' => 'Título A'],
        'description' => ['label' => 'Descripción', 'value' => PrivacySanitizer::OMITTED],
    ]);

    expect(embeddings()->index($experience, force: true))->toBe(0)
        ->and($this->uno->embedCalls)->toBe([])
        ->and(embeddings()->indexedCount('uno', 'modelo-uno'))->toBe(1)
        ->and(embeddings()->hasIndex('uno', 'modelo-uno'))->toBeFalse()
        ->and(embeddings()->search('uno', 'modelo-uno', [1, 0, 0], -1.0))->toBe([]);
});

test('una actualización fallida mantiene el vector almacenado fuera de búsqueda', function () {
    $experience = app(PublishableExperiences::class)->query()->firstOrFail();
    $historical = hash('sha256', 'Documento histórico A');
    storeEmbedding($experience->latestRevision->id, [1, 0, 0], hash: $historical);
    embeddingFake('uno', [], 'modelo-uno', AiProviderException::connection('uno'));

    $report = embeddings()->indexWithReport($experience);

    expect($report['providers']['uno']['failed'])->toBe(1)
        ->and(ExperienceEmbedding::query()->value('content_hash'))->toBe($historical)
        ->and(embeddings()->hasIndex('uno', 'modelo-uno'))->toBeFalse()
        ->and(embeddings()->search('uno', 'modelo-uno', [1, 0, 0], -1.0))->toBe([]);
});

test('cosineSimilarity', function (array $a, array $b, float $expected) {
    expect(embeddings()->cosineSimilarity($a, $b))->toEqualWithDelta($expected, 1e-9);
})->with([
    'idénticos' => [[0.3, 0.4, 0.5], [0.3, 0.4, 0.5], 1.0],
    'proporcionales' => [[1, 2], [2, 4], 1.0],
    'ortogonales' => [[1.0, 0.0], [0.0, 1.0], 0.0],
    'opuestos' => [[1.0, 0.0], [-1.0, 0.0], -1.0],
    'vector nulo' => [[0.0, 0.0], [1.0, 0.0], 0.0],
    'vacíos' => [[], [], 0.0],
    'distinta dimensión' => [[1.0, 0.0], [1.0, 0.0, 0.0], 0.0],
]);

test('ai:embeddings:generate indexa y muestra las cantidades por proveedor', function () {
    $this->artisan('ai:embeddings:generate')
        ->expectsOutputToContain('Experiencias publicables: 10')
        ->expectsOutputToContain('- uno (modelo-uno): 10 generados, 0 al día, 0 con error; índice: 10 experiencias')
        ->expectsOutputToContain('Embeddings escritos: 10')
        ->assertExitCode(0);

    $this->artisan('ai:embeddings:generate')
        ->expectsOutputToContain('- uno (modelo-uno): 0 generados, 10 al día, 0 con error; índice: 10 experiencias')
        ->assertExitCode(0);
});

test('ai:embeddings:regenerate vuelve a vectorizar todo', function () {
    embeddings()->indexMissing();

    $this->artisan('ai:embeddings:regenerate')
        ->expectsOutputToContain('- uno (modelo-uno): 10 generados, 0 al día, 0 con error; índice: 10 experiencias')
        ->assertExitCode(0);

    expect($this->uno->embedCalls)->toHaveCount(20);
});

test('los comandos terminan con código 1 si todos los proveedores fallan', function (string $command) {
    embeddingFake('uno', [1.0, 0.0, 0.0], 'modelo-uno', AiProviderException::timeout('Uno'));

    $this->artisan($command)
        ->expectsOutputToContain('- uno (modelo-uno): 0 generados, 0 al día, 10 con error')
        ->expectsOutputToContain('Ningún proveedor pudo generar embeddings')
        ->assertExitCode(1);
})->with(['ai:embeddings:generate', 'ai:embeddings:regenerate']);

test('los comandos terminan con código 1 si no hay proveedores configurados', function () {
    embeddingFake('uno', [1.0, 0.0, 0.0], 'modelo-uno');
    app(AiManager::class)->extend('uno', fn (array $config) => new FakeAiProvider(name: 'uno', configured: false));

    $this->artisan('ai:embeddings:generate')
        ->expectsOutputToContain('No hay proveedores de IA configurados')
        ->assertExitCode(1);
});

test('health() informa indexed_experiences por proveedor + modelo', function () {
    embeddingFake('dos', [0.0, 1.0], 'modelo-dos');
    config(['ai.fallback_provider' => 'dos']);
    embeddings()->indexMissing();
    // Un embedding de otro modelo del mismo proveedor no cuenta.
    storeEmbedding(publishableRevisionIds()[0], [1.0, 0.0], 'dos', 'modelo-viejo');

    $providers = app(ChatbotService::class)->health()['providers'];

    expect($providers[0])->toMatchArray(['name' => 'uno', 'indexed_experiences' => 10])
        ->and($providers[1])->toMatchArray(['name' => 'dos', 'indexed_experiences' => 10]);

    app(AiManager::class)->extend('dos', fn (array $config) => new FakeAiProvider(name: 'dos', configured: false, embeddingModel: 'modelo-dos'));

    expect(app(ChatbotService::class)->health()['providers'][1])->toMatchArray(['configured' => false, 'indexed_experiences' => 0]);
});
