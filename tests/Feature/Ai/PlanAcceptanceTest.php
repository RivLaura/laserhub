<?php

use App\Models\Experience;
use App\Models\ExperienceEmbedding;
use App\Models\User;
use App\Services\Ai\AiManager;
use App\Services\Ai\ChatbotService;
use App\Services\Ai\EvidenceStatus;
use App\Services\Ai\Knowledge\PublishableExperiences;
use App\Services\Ai\Knowledge\RevisionTechnicalText;
use App\Services\Ai\RagService;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/*
 * Casos de aceptación del Plan de Trabajo (SCRUM-176): POST /assistant/ask de punta a
 * punta, con un usuario verificado, los datos de AiExperienceSeeder y los proveedores
 * reales (GeminiProvider y OllamaProvider) detrás de Http::fake. Las preguntas son las
 * mismas de docs/ai/evidencia-manual.md:
 *
 * - caso 1: "grabar madera de pino con diodo" (seeder: la experiencia de pino con diodo;
 *   mismo caso que EvidenceStatusTest y el banco de calibración);
 * - caso 2: "¿cómo grabar corcho?" (banco de calibración: no hay corcho en el seeder).
 *
 * Matriz: docs/ai/matriz-pruebas.md.
 */

const PLAN_GEMINI_HOST = 'gemini-plan.test';
const PLAN_OLLAMA_HOST = 'ollama-plan.test';
const PLAN_CASE_1 = 'grabar madera de pino con diodo';
const PLAN_CASE_2 = '¿cómo grabar corcho?';
const PLAN_RESULT = 'Excelente detalle en tonos medios. Las zonas oscuras se carbonizan ligeramente y dan contraste. Los blancos puros quedan sin marcar.';
const PLAN_ANSWER = 'Resultado: '.PLAN_RESULT.' [E1]';
const PLAN_ORIENTATION = 'Conviene hacer una matriz de pruebas en un retazo antes de la pieza final.';

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);

    config([
        'ai.provider' => 'gemini',
        'ai.fallback_provider' => 'ollama',
        'ai.provider_cooldown_seconds' => 0,
        'ai.simulate_unavailable' => [],
        'ai.health.cache_seconds' => 0,
        'ai.providers.gemini.url' => 'https://'.PLAN_GEMINI_HOST.'/v1beta/',
        'ai.providers.gemini.api_key' => 'clave-de-prueba-plan',
        'ai.providers.gemini.embed_dimensions' => 3,
        'ai.providers.ollama.url' => 'http://'.PLAN_OLLAMA_HOST.':11434',
    ]);
});

/**
 * Gemini y Ollama simulados por HTTP. Un proveedor caído responde 503 (Gemini) o 500
 * (Ollama) a todo: chat, embeddings y salud.
 */
function planFakeProviders(bool $gemini = true, bool $ollama = true, ?string $answer = null): void
{
    $answer ??= json_encode([['community', 'E1', 'result', null, 'text', PLAN_RESULT, null]], JSON_THROW_ON_ERROR);

    Http::fake(function (Request $request) use ($gemini, $ollama, $answer) {
        $url = $request->url();

        if (str_contains($url, PLAN_GEMINI_HOST)) {
            if (! $gemini) {
                return Http::response(['error' => ['message' => 'no disponible']], 503);
            }

            if (str_contains($url, ':embedContent')) {
                return Http::response(['embedding' => ['values' => [1.0, 0.0, 0.0]]]);
            }

            if (str_contains($url, '/interactions')) {
                return Http::response(['status' => 'completed', 'steps' => [
                    ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => $answer]]],
                ]]);
            }

            return Http::response(['name' => 'models/'.config('ai.providers.gemini.embed_model')]);
        }

        if (str_contains($url, PLAN_OLLAMA_HOST)) {
            if (! $ollama) {
                return Http::response([], 500);
            }

            if (str_contains($url, '/api/tags')) {
                return Http::response(['models' => [
                    ['name' => config('ai.providers.ollama.chat_model').':latest'],
                    ['name' => config('ai.providers.ollama.embed_model').':latest'],
                ]]);
            }

            if (str_contains($url, '/api/embed')) {
                return Http::response(['embeddings' => [[1.0, 0.0, 0.0]]]);
            }

            return Http::response(['message' => ['role' => 'assistant', 'content' => $answer]]);
        }

        return Http::response([], 404);
    });
}

function planAsk(string $question): TestResponse
{
    return test()->actingAs(User::factory()->create())
        ->postJson(route('assistant.ask'), ['question' => $question])
        ->assertOk();
}

function planSentTo(string $host, string $fragment = ''): int
{
    return Http::recorded(fn (Request $request): bool => str_contains($request->url(), $host)
        && str_contains($request->url(), $fragment))->count();
}

/** Las fuentes son solo experiencias publicables, con su revisión vigente aprobada. */
function planExpectOnlyPublishableSources(array $sources): void
{
    $publishable = app(PublishableExperiences::class)->query()->get()
        ->mapWithKeys(fn (Experience $experience): array => [(int) $experience->id => (int) $experience->latestRevision?->id])
        ->all();

    expect($sources)->not->toBeEmpty();

    foreach ($sources as $source) {
        expect($publishable)->toHaveKey($source['experience_id'])
            ->and($source['revision_id'])->toBe($publishable[$source['experience_id']]);
    }
}

/** Índice de embeddings del proveedor para la experiencia de pino, con el vector de la consulta. */
function planIndexPine(string $provider, string $model): void
{
    $pine = Experience::query()
        ->whereHas('revisions', fn ($query) => $query->where('title', 'like', 'Grabado fotográfico en madera de pino%'))
        ->firstOrFail();

    $revision = $pine->latestRevision()->with(RevisionTechnicalText::eagerLoads())->firstOrFail();
    $document = app(AiManager::class)->prepareEmbeddingDocument(
        app(RevisionTechnicalText::class)->technical($revision),
        $revision->title,
    );
    expect($document)->not->toBeNull();

    ExperienceEmbedding::query()->create([
        'experience_revision_id' => $revision->id,
        'provider' => $provider,
        'model' => $model,
        'dimensions' => 3,
        'vector' => [1.0, 0.0, 0.0],
        'content_hash' => $document['hash'],
    ]);
}

test('caso 1: consulta con información pertinente disponible', function () {
    planFakeProviders();

    $json = planAsk(PLAN_CASE_1)->json();

    expect($json['status'])->toBe(EvidenceStatus::COMMUNITY)
        ->and($json['origin'])->toBe(RagService::ORIGIN_COMMUNITY_CONTEXT)
        ->and($json['backed_by_community'])->toBeTrue()
        ->and($json['answer'])->toBe(PLAN_ANSWER)
        ->and($json['answer'])->toMatch('/\[E\d+\]/')
        ->and($json['provider'])->toBe('gemini')
        ->and($json['degraded'])->toBeFalse()
        ->and($json['notice'])->toBe(config('ai.messages.community'))
        ->and($json['disclaimer'])->toBe(config('ai.messages.disclaimer'))
        ->and($json['sources'][0]['ref'])->toBe('E1')
        ->and($json['sources'][0]['cited'])->toBeTrue()
        ->and($json['sources'][0]['title'])->toBe('Grabado fotográfico en madera de pino 3 mm - Retrato familiar');

    planExpectOnlyPublishableSources($json['sources']);

    expect(planSentTo(PLAN_GEMINI_HOST, '/interactions'))->toBe(1)
        ->and(planSentTo(PLAN_OLLAMA_HOST))->toBe(0);
});

test('caso 2: consulta sin evidencia suficiente', function () {
    planFakeProviders();

    $json = planAsk(PLAN_CASE_2)->json();

    expect($json['status'])->toBe(EvidenceStatus::INSUFFICIENT)
        ->and($json['origin'])->toBe(RagService::ORIGIN_NONE)
        ->and($json['backed_by_community'])->toBeFalse()
        ->and($json['answer'])->toBeNull()
        ->and($json['orientation_label'])->toBeNull()
        ->and($json['sources'])->toBe([])
        ->and($json['sources_label'])->toBeNull()
        ->and($json['degraded'])->toBeFalse()
        ->and($json['notice'])->toBe(str_replace(':material', 'corcho', (string) config('ai.messages.no_experiences')))
        ->and($json['notice'])->not->toBe(config('ai.messages.ai_unavailable'))
        ->and($json['disclaimer'])->toBe(config('ai.messages.disclaimer'));

    // Sin evidencia y con la orientación apagada (por defecto) no se llama a ningún modelo.
    Http::assertNothingSent();
});

test('caso 2: consulta sin evidencia suficiente, con la orientación habilitada (RF19)', function () {
    planFakeProviders(answer: PLAN_ORIENTATION);
    config(['ai.orientation.enabled' => true, 'ai.orientation.providers' => ['gemini']]);

    $json = planAsk(PLAN_CASE_2)->json();

    expect($json['status'])->toBe(EvidenceStatus::INSUFFICIENT)
        ->and($json['origin'])->toBe(RagService::ORIGIN_AI_ORIENTATION)
        ->and($json['backed_by_community'])->toBeFalse()
        ->and($json['answer'])->toBe(PLAN_ORIENTATION)
        ->and($json['orientation_label'])->toBe(config('ai.messages.labels.orientation_answer'))
        ->and($json['sources'])->toBe([])
        ->and($json['sources_label'])->toBeNull()
        ->and($json['provider'])->toBe('gemini')
        // La insuficiencia se informa igual, antes que la orientación.
        ->and($json['notice'])->toBe(str_replace(':material', 'corcho', (string) config('ai.messages.no_experiences')))
        ->and(array_search('notice', array_keys($json), true))->toBeLessThan(array_search('answer', array_keys($json), true));

    expect(planSentTo(PLAN_GEMINI_HOST, '/interactions'))->toBe(1);
});

test('caso 3: indisponibilidad del proveedor externo — (a) Gemini falla y responde Ollama', function (bool $vector) {
    planFakeProviders(gemini: false);

    if ($vector) {
        config(['ai.retrieval.vector.enabled' => true]);
        planIndexPine('gemini', (string) config('ai.providers.gemini.embed_model'));
        planIndexPine('ollama', (string) config('ai.providers.ollama.embed_model'));
    }

    $json = planAsk(PLAN_CASE_1)->json();

    expect($json['status'])->toBe(EvidenceStatus::COMMUNITY)
        ->and($json['origin'])->toBe(RagService::ORIGIN_COMMUNITY_CONTEXT)
        ->and($json['provider'])->toBe('ollama')
        ->and($json['answer'])->toBe(PLAN_ANSWER)
        ->and($json['degraded'])->toBeFalse();

    planExpectOnlyPublishableSources($json['sources']);

    expect(planSentTo(PLAN_GEMINI_HOST, '/interactions'))->toBe(1)
        ->and(planSentTo(PLAN_OLLAMA_HOST, '/api/chat'))->toBe(1);

    if ($vector) {
        // La consulta la vectorizó Ollama, con su modelo, después de que fallara Gemini.
        // Que se busque con el índice y el umbral de Ollama lo prueba
        // HybridRetrieverTest::"usa el umbral y el modelo del proveedor que vectorizó": la
        // similitud no forma parte de la respuesta del asistente.
        $ollamaEmbed = Http::recorded(fn (Request $request): bool => str_contains($request->url(), PLAN_OLLAMA_HOST.':11434/api/embed'));

        expect(planSentTo(PLAN_GEMINI_HOST, ':embedContent'))->toBe(1)
            ->and($ollamaEmbed)->toHaveCount(1)
            ->and($ollamaEmbed->first()[0]['model'])->toBe(config('ai.providers.ollama.embed_model'));
    }
})->with([
    'búsqueda vectorial apagada' => [false],
    'búsqueda vectorial encendida' => [true],
]);

test('caso 3: indisponibilidad del proveedor externo — (b) Gemini simulado caído con AI_SIMULATE_UNAVAILABLE', function () {
    planFakeProviders();
    config(['ai.simulate_unavailable' => ['gemini']]);

    $json = planAsk(PLAN_CASE_1)->json();

    expect($json['status'])->toBe(EvidenceStatus::COMMUNITY)
        ->and($json['origin'])->toBe(RagService::ORIGIN_COMMUNITY_CONTEXT)
        ->and($json['provider'])->toBe('ollama')
        ->and($json['answer'])->toBe(PLAN_ANSWER)
        ->and($json['degraded'])->toBeFalse();

    planExpectOnlyPublishableSources($json['sources']);

    // La simulación corta antes de la llamada: a Gemini no le llega nada.
    expect(planSentTo(PLAN_GEMINI_HOST))->toBe(0)
        ->and(planSentTo(PLAN_OLLAMA_HOST, '/api/chat'))->toBe(1);
});

test('caso 3: indisponibilidad del proveedor externo — (c) todos caídos', function () {
    planFakeProviders(gemini: false, ollama: false);

    $json = planAsk(PLAN_CASE_1)->json();

    expect($json['status'])->toBe(EvidenceStatus::COMMUNITY)
        ->and($json['status'])->not->toBe(RagService::UNAVAILABLE)
        ->and($json['origin'])->toBe(RagService::ORIGIN_SOURCES_ONLY)
        ->and($json['degraded'])->toBeTrue()
        ->and($json['answer'])->toBeNull()
        ->and($json['orientation_label'])->toBeNull()
        ->and($json['notice'])->toBe(config('ai.messages.community_without_ai'))
        ->and(array_column($json['sources'], 'cited'))->each->toBeFalse();

    planExpectOnlyPublishableSources($json['sources']);

    // Con la misma configuración, la salud informa que no hay IA, pero sí fuentes.
    $health = test()->actingAs(User::factory()->create())
        ->getJson(route('assistant.health'))
        ->assertStatus(503);

    expect($health->json('status'))->toBe(ChatbotService::HEALTH_UNAVAILABLE)
        ->and($health->json('sources_available'))->toBeTrue()
        ->and($health->json('providers.0'))->toMatchArray(['name' => 'gemini', 'reachable' => false])
        ->and($health->json('providers.1'))->toMatchArray(['name' => 'ollama', 'reachable' => false]);
});
