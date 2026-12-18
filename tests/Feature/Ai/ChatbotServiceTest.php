<?php

use App\Models\User;
use App\Services\Ai\AiManager;
use App\Services\Ai\ChatbotService;
use App\Services\Ai\EvidenceStatus;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\RagService;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeAiProvider;

/*
 * ChatbotService (SCRUM-194, RNF10): envuelve a RagService::query(), nunca lanza, mide el
 * tiempo de respuesta y registra sin datos del usuario.
 */

const CHATBOT_PRIVATE_QUESTION = 'grabar madera de pino con diodo para el cumple de Zoraida Pérez';

const CHATBOT_PRIVATE_EXCEPTION = 'detalle interno 7f3a con dato privado';

/** Doble de RagService cuyo query() falla de forma inesperada. */
class ChatbotFailingRagService extends RagService
{
    public function query(string $question): array
    {
        throw new RuntimeException(CHATBOT_PRIVATE_EXCEPTION);
    }
}

/** Doble de RagService en el que también falla unavailable(). */
class ChatbotBrokenRagService extends ChatbotFailingRagService
{
    public function unavailable(string $question): array
    {
        throw new LogicException(CHATBOT_PRIVATE_EXCEPTION);
    }
}

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);
    config(['ai.fallback_provider' => null, 'ai.provider_cooldown_seconds' => 0]);
});

function chatbotFake(string|Throwable|null $chat = null): FakeAiProvider
{
    $fake = new FakeAiProvider(name: 'falso', chatResponse: $chat ?? json_encode([['community', 'E1', 'result', null, 'text', 'Excelente detalle en tonos medios. Las zonas oscuras se carbonizan ligeramente y dan contraste. Los blancos puros quedan sin marcar.', null]], JSON_THROW_ON_ERROR));
    app(AiManager::class)->extend('falso', fn (array $config) => $fake);
    config(['ai.provider' => 'falso']);

    return $fake;
}

test('caso normal: agrega response_time_ms al final y responde como RagService', function () {
    chatbotFake();

    $response = app(ChatbotService::class)->ask('grabar madera de pino con diodo');

    expect($response['status'])->toBe(EvidenceStatus::COMMUNITY)
        ->and(array_key_last($response))->toBe('response_time_ms')
        ->and($response['response_time_ms'])->toBeInt()->toBeGreaterThanOrEqual(0);
});

test('si RagService::query lanza, ask() no lanza y devuelve unavailable', function () {
    app()->bind(RagService::class, ChatbotFailingRagService::class);

    $response = app(ChatbotService::class)->ask(CHATBOT_PRIVATE_QUESTION);

    expect($response['status'])->toBe(RagService::UNAVAILABLE)
        ->and($response['origin'])->toBe(RagService::ORIGIN_NONE)
        ->and($response['notice'])->toBe(config('ai.messages.ai_unavailable'))
        ->and($response['degraded'])->toBeTrue()
        ->and($response['backed_by_community'])->toBeFalse()
        ->and($response['answer'])->toBeNull()
        ->and($response['orientation_label'])->toBeNull()
        ->and($response['sources'])->toBe([])
        ->and($response['sources_label'])->toBeNull()
        ->and($response['disclaimer'])->toBe(config('ai.messages.disclaimer'))
        ->and($response['response_time_ms'])->toBeInt()->toBeGreaterThanOrEqual(0);
});

test('si también falla unavailable(), devuelve el mínimo con las mismas claves', function () {
    chatbotFake();
    $normal = app(ChatbotService::class)->ask('grabar madera de pino con diodo');

    app()->bind(RagService::class, ChatbotBrokenRagService::class);
    $response = app(ChatbotService::class)->ask(CHATBOT_PRIVATE_QUESTION);

    expect(array_keys($response))->toBe(array_keys($normal))
        ->and($response['status'])->toBe(RagService::UNAVAILABLE)
        ->and($response['notice'])->toBe(config('ai.messages.ai_unavailable'))
        ->and($response['disclaimer'])->toBe(config('ai.messages.disclaimer'))
        ->and($response['degraded'])->toBeTrue()
        ->and($response['sources'])->toBe([]);
});

test('por el endpoint, una falla inesperada responde 200 con unavailable', function () {
    app()->bind(RagService::class, ChatbotFailingRagService::class);

    $this->actingAs(User::factory()->create())
        ->postJson(route('assistant.ask'), ['question' => CHATBOT_PRIVATE_QUESTION])
        ->assertOk()
        ->assertJsonPath('status', RagService::UNAVAILABLE)
        ->assertJsonPath('degraded', true)
        ->assertJsonPath('sources', []);
});

test('con el modelo caído no es unavailable: community, sources_only y degraded', function () {
    chatbotFake(AiProviderException::connection('Caído'));

    $response = app(ChatbotService::class)->ask('grabar madera de pino con diodo');

    expect($response['status'])->toBe(EvidenceStatus::COMMUNITY)
        ->and($response['status'])->not->toBe(RagService::UNAVAILABLE)
        ->and($response['origin'])->toBe(RagService::ORIGIN_SOURCES_ONLY)
        ->and($response['degraded'])->toBeTrue()
        ->and($response['notice'])->toBe(config('ai.messages.community_without_ai'))
        ->and($response['sources'])->not->toBeEmpty();
});

test('log del caso normal: info con status y response_time_ms, sin la consulta ni el answer', function () {
    chatbotFake();
    $logs = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logs) {
        $logs[] = $event;
    });

    $response = app(ChatbotService::class)->ask(CHATBOT_PRIVATE_QUESTION);

    $info = array_values(array_filter($logs, fn (MessageLogged $log): bool => $log->level === 'info' && $log->message === 'Consulta al asistente'));

    expect($response['origin'])->toBe(RagService::ORIGIN_COMMUNITY_CONTEXT)
        ->and($info)->toHaveCount(1)
        ->and($info[0]->context)->toBe([
            'status' => $response['status'],
            'origin' => $response['origin'],
            'provider' => 'falso',
            'sources' => count($response['sources']),
            'degraded' => false,
            'response_time_ms' => $response['response_time_ms'],
            'unverified_warning' => false,
        ]);

    chatbotExpectNoPrivateData($logs, ['Zoraida', 'Excelente detalle en tonos medios']);
});

test('log de la excepción: error con la clase, sin el mensaje ni la consulta', function () {
    app()->bind(RagService::class, ChatbotFailingRagService::class);
    $logs = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logs) {
        $logs[] = $event;
    });

    app(ChatbotService::class)->ask(CHATBOT_PRIVATE_QUESTION);

    $errors = array_values(array_filter($logs, fn (MessageLogged $log): bool => $log->level === 'error'));

    expect($errors)->toHaveCount(1)
        ->and($errors[0]->context)->toBe(['exception' => RuntimeException::class]);

    $info = array_values(array_filter($logs, fn (MessageLogged $log): bool => $log->level === 'info'));

    expect($info)->toHaveCount(1)
        ->and($info[0]->context['status'])->toBe(RagService::UNAVAILABLE);

    chatbotExpectNoPrivateData($logs, ['Zoraida', '7f3a', 'dato privado']);
});

/**
 * @param  list<MessageLogged>  $logs
 * @param  list<string>  $private
 */
function chatbotExpectNoPrivateData(array $logs, array $private): void
{
    expect($logs)->not->toBeEmpty();

    foreach ($logs as $log) {
        $serialized = $log->message.' '.json_encode($log->context, JSON_UNESCAPED_UNICODE);

        foreach ([...$private, CHATBOT_PRIVATE_QUESTION, CHATBOT_PRIVATE_EXCEPTION] as $text) {
            expect($serialized)->not->toContain($text);
        }
    }
}
