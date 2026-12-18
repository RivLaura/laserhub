<?php

use App\Models\Experience;
use App\Models\ExperienceEmbedding;
use App\Models\ExperienceRevision;
use App\Models\User;
use App\Services\Ai\AiManager;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\Knowledge\RevisionTechnicalText;
use App\Services\Ai\PrivacySanitizer;
use App\Services\Ai\RagService;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeAiProvider;

const PRIVACY_PERSONAL_DATA = ['juan.perez@mail.com', '11 4567-8901', '4567-8901', 'https://mitaller.com', '12.345.678', '@mitaller_laser'];

beforeEach(function () {
    Http::preventStrayRequests();
});

/**
 * Registra los proveedores falsos como principal y alternativo.
 *
 * @param  array<int, FakeAiProvider>  $fakes
 */
function privacyManager(array $fakes, string $primary, ?string $fallback = null): AiManager
{
    $manager = app(AiManager::class);

    foreach ($fakes as $fake) {
        $manager->extend($fake->name(), fn (array $config) => $fake);
    }

    config(['ai.provider' => $primary, 'ai.fallback_provider' => $fallback]);

    return $manager;
}

function privacyText(): string
{
    return 'Soy Juan, escribime a juan.perez@mail.com o al 11 4567-8901, mirá https://mitaller.com o @mitaller_laser; '
        .'DNI 12.345.678. Usé 70 %, 1200 mm/s, 30 kHz y 0,05 mm.';
}

function expectSanitized(string $sent): void
{
    foreach (PRIVACY_PERSONAL_DATA as $personal) {
        expect($sent)->not->toContain($personal);
    }

    expect($sent)->toContain('[correo omitido]', '[número omitido]', '[enlace omitido]', '[usuario omitido]',
        '70 %', '1200 mm/s', '30 kHz', '0,05 mm');
}

test('chat() envía el system y cada mensaje sanitizados', function () {
    $fake = new FakeAiProvider(name: 'falso');
    $manager = privacyManager([$fake], 'falso');

    $manager->chat('Contexto: '.privacyText(), [
        ['role' => 'user', 'content' => privacyText()],
        ['role' => 'assistant', 'content' => 'Anotado: '.privacyText()],
        ['role' => 'user', 'content' => '¿Y para MDF de 6 mm?'],
    ]);

    $call = $fake->chatCalls[0];

    expectSanitized($call['system']);
    expectSanitized($call['messages'][0]['content']);
    expectSanitized($call['messages'][1]['content']);

    expect($call['messages'][2])->toBe(['role' => 'user', 'content' => '¿Y para MDF de 6 mm?'])
        ->and(array_column($call['messages'], 'role'))->toBe(['user', 'assistant', 'user']);
});

test('el alternativo también recibe el texto sanitizado', function () {
    $primary = new FakeAiProvider(name: 'principal', chatResponse: new AiProviderException('Sin conexión.'));
    $fallback = new FakeAiProvider(name: 'alternativo');
    $manager = privacyManager([$primary, $fallback], 'principal', 'alternativo');

    expect($manager->chat('Sistema', [['role' => 'user', 'content' => privacyText()]])['provider'])->toBe('alternativo');

    expectSanitized($primary->chatCalls[0]['messages'][0]['content']);
    expectSanitized($fallback->chatCalls[0]['messages'][0]['content']);
});

test('embedQuery() envía el texto sanitizado', function () {
    $fake = new FakeAiProvider(name: 'falso');

    privacyManager([$fake], 'falso')->embedQuery(privacyText());

    expect($fake->embedCalls[0]['type'])->toBe('query');
    expectSanitized($fake->embedCalls[0]['text']);
});

test('embedDocument() envía el texto y el título sanitizados y devuelve el vector con su clave', function () {
    $fake = new FakeAiProvider(name: 'falso', embedding: [0.5, 0.5]);

    $result = privacyManager([$fake], 'falso')->embedDocument(privacyText(), 'Taller de juan.perez@mail.com');

    expect($result)->toBe(['vector' => [0.5, 0.5], 'provider' => 'falso', 'model' => 'fake-embed', 'key' => 'falso:fake-embed:2'])
        ->and($fake->embedCalls[0]['type'])->toBe('document')
        ->and($fake->embedCalls[0]['title'])->toBe('Taller de [correo omitido]');
    expectSanitized($fake->embedCalls[0]['text']);
});

test('embedDocument() usa el alternativo y respeta $only', function () {
    $primary = new FakeAiProvider(name: 'principal', embedFailure: new AiProviderException('Sin conexión.'));
    $fallback = new FakeAiProvider(name: 'alternativo');
    $manager = privacyManager([$primary, $fallback], 'principal', 'alternativo');

    expect($manager->embedDocument('Grabado en MDF')['provider'])->toBe('alternativo')
        ->and($manager->embedDocument('Grabado en MDF', null, ['alternativo'])['provider'])->toBe('alternativo')
        ->and($primary->embedCalls)->toHaveCount(1);

    expect(fn () => $manager->embedDocument('Grabado en MDF', null, ['otro']))->toThrow(AiProviderException::class);
});

test('el filtro de salida reemplaza contenido inválido en chat', function () {
    $fake = new FakeAiProvider(name: 'falso');
    $manager = privacyManager([$fake], 'falso');
    $invalid = "dato@example.test\xFF";

    $manager->chat('Instrucción fija', [['role' => 'user', 'content' => $invalid]]);

    expect($fake->chatCalls[0]['messages'][0]['content'])->toBe(PrivacySanitizer::OMITTED);
});

test('el contenido inutilizable se rechaza antes de contactar a cualquier proveedor', function (string $text) {
    $primary = new FakeAiProvider(name: 'principal');
    $fallback = new FakeAiProvider(name: 'alternativo');
    $manager = privacyManager([$primary, $fallback], 'principal', 'alternativo');
    config(['ai.provider_cooldown_seconds' => 60]);
    Event::fake([MessageLogged::class]);

    foreach ([fn () => $manager->embedQuery($text), fn () => $manager->embedDocument($text, 'Título A')] as $embed) {
        try {
            $embed();
            $this->fail('Se esperaba el rechazo local de la vectorización.');
        } catch (AiProviderException $exception) {
            expect($exception->reason)->toBe(AiProviderException::INVALID_RESPONSE)
                ->and($exception->retryable())->toBeFalse();
        }
    }

    expect($primary->embedCalls)->toBe([])
        ->and($fallback->embedCalls)->toBe([])
        ->and($manager->isCoolingDown('principal'))->toBeFalse()
        ->and($manager->isCoolingDown('alternativo'))->toBeFalse();
    Event::assertNotDispatched(MessageLogged::class);
})->with([
    'vacío' => '',
    'espacios' => " \t ",
    'omisión completa' => PrivacySanitizer::OMITTED,
    'marcadores y separadores' => 'dato@example.test | '.PrivacySanitizer::OMITTED,
    'codificación inválida' => "dato@example.test\xFF",
]);

test('vectoriza texto parcialmente sanitizado y omite un título inutilizable', function () {
    $fake = new FakeAiProvider(name: 'falso');
    $manager = privacyManager([$fake], 'falso');

    $manager->embedDocument('Campo A | contacto@example.test', 'titulo@example.test');

    expect($fake->embedCalls[0]['text'])->toContain('Campo A')->not->toContain('contacto@example.test')
        ->and($fake->embedCalls[0]['title'])->toBeNull();
});

test('el JSON enviado a Gemini no contiene datos personales', function () {
    config([
        'ai.provider' => 'gemini',
        'ai.fallback_provider' => null,
        'ai.providers.gemini' => [
            'url' => 'https://gemini-privacidad.test/v1beta/',
            'api_key' => 'clave-de-prueba-privacidad',
            'api_revision' => '2026-05-20',
            'timeout' => 30,
            'connect_timeout' => 5,
            'chat_model' => 'gemini-3.5-flash-lite',
            'embed_model' => 'gemini-embedding-2',
            'embed_dimensions' => 3,
            'max_output_tokens' => 1024,
            'similarity_threshold' => 0.6,
        ],
    ]);

    Http::fake([
        '*/interactions' => Http::response(['status' => 'completed', 'steps' => [
            ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'OK']]],
        ]]),
        '*:embedContent' => Http::response(['embedding' => ['values' => [0.1, 0.2, 0.3]]]),
    ]);

    $manager = app(AiManager::class);
    $manager->chat('Sistema con '.privacyText(), [['role' => 'user', 'content' => privacyText()]]);
    $manager->embedQuery(privacyText());
    $manager->embedDocument(privacyText(), 'Contacto juan.perez@mail.com');

    Http::assertSentCount(3);
    Http::assertSent(function (Request $request): bool {
        // Se compara sobre los datos sin escapar (\u00fa, \/), igual que los lee Gemini.
        expectSanitized((string) json_encode($request->data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return true;
    });
});

test('de punta a punta: POST /assistant/ask no envía a Gemini ni registra datos personales', function () {
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);
    config([
        'ai.provider' => 'gemini',
        'ai.fallback_provider' => null,
        'ai.provider_cooldown_seconds' => 0,
        'ai.retrieval.vector.enabled' => true,
        'ai.providers.gemini.url' => 'https://gemini-privacidad.test/v1beta/',
        'ai.providers.gemini.api_key' => 'clave-de-prueba-privacidad',
        'ai.providers.gemini.embed_dimensions' => 3,
    ]);

    // Datos personales también del lado de la experiencia: en las observaciones de la
    // revisión vigente del pino, que llegan al contexto.
    $pine = Experience::query()
        ->whereHas('revisions', fn ($query) => $query->where('title', 'like', 'Grabado fotográfico en madera de pino%'))
        ->firstOrFail();
    $revisionId = (int) $pine->latestRevision?->id;
    DB::table('experience_revisions')->where('id', $revisionId)
        ->update(['observations' => 'Consultas a juan.perez@mail.com o al 11 4567-8901. Domicilio: Calle Imaginaria 731.']);

    $answer = json_encode([
        ['community', 'E1', 'result', null, 'text', $pine->latestRevision?->result, null],
    ], JSON_THROW_ON_ERROR);

    // Índice vigente de Gemini para que también salga la vectorización de la consulta.
    $revision = ExperienceRevision::query()->with(RevisionTechnicalText::eagerLoads())->findOrFail($revisionId);
    $document = app(AiManager::class)->prepareEmbeddingDocument(
        app(RevisionTechnicalText::class)->technical($revision),
        $revision->title,
    );
    expect($document)->not->toBeNull();

    ExperienceEmbedding::query()->create([
        'experience_revision_id' => $revisionId,
        'provider' => 'gemini',
        'model' => (string) config('ai.providers.gemini.embed_model'),
        'dimensions' => 3,
        'vector' => [0.1, 0.2, 0.3],
        'content_hash' => $document['hash'],
    ]);

    Http::fake([
        '*/interactions' => Http::response(['status' => 'completed', 'steps' => [
            ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => $answer]]],
        ]]),
        '*:embedContent' => Http::response(['embedding' => ['values' => [0.1, 0.2, 0.3]]]),
    ]);

    $logs = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logs) {
        $logs[] = $event->message.' '.json_encode($event->context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    });

    $asker = User::factory()->create(['name' => 'Rosaura', 'last_name' => 'Quintanilla', 'email' => 'rosaura.quintanilla@privado.test']);

    $response = $this->actingAs($asker)->postJson(route('assistant.ask'), [
        'question' => 'grabar madera de pino con diodo, mi nombre es Alba Ejemplo, escribime a juan.perez@mail.com o al 11 4567-8901',
    ])->assertOk();

    expect($response->json('origin'))->toBe(RagService::ORIGIN_COMMUNITY_CONTEXT)
        ->and($response->json('provider'))->toBe('gemini');

    $sent = Http::recorded()
        ->map(fn (array $pair): string => (string) json_encode($pair[0]->data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
        ->implode("\n");

    expect(Http::recorded(fn (Request $request): bool => str_contains($request->url(), ':embedContent')))->toHaveCount(1)
        ->and(Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/interactions')))->toHaveCount(1)
        ->and($sent)->toContain('[correo omitido]', '[número omitido]', '[nombre omitido]', '[dirección omitida]');

    $personal = ['juan.perez@mail.com', '11 4567-8901', '4567-8901', 'Rosaura', 'Quintanilla', 'rosaura.quintanilla@privado.test', 'Alba Ejemplo', 'Calle Imaginaria 731'];

    foreach (User::query()->get(['name', 'last_name', 'email']) as $user) {
        $personal[] = $user->email;
        $personal[] = $user->name.' '.$user->last_name;
    }

    foreach (array_unique($personal) as $value) {
        expect($sent)->not->toContain($value);

        foreach ($logs as $log) {
            expect($log)->not->toContain($value);
        }
    }
});
