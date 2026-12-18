<?php

use App\Services\Ai\AiManager;
use App\Services\Ai\EvidenceStatus;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\PrivacySanitizer;
use App\Services\Ai\RagService;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeAiProvider;

/*
 * Orientación adicional sin evidencia (SCRUM-198, RF19 y RNF09): apagada por defecto. Con
 * insufficient y habilitada, el modelo redacta una orientación general que va después del
 * aviso, con origin ai_orientation, su rótulo y sin fuentes. Si falla, se omite.
 */

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);
    config(['ai.fallback_provider' => null, 'ai.provider_cooldown_seconds' => 0]);
});

function orientationFake(string|Throwable $chat = 'Orientación general de prueba', string $name = 'falso'): FakeAiProvider
{
    $fake = new FakeAiProvider(name: $name, chatResponse: $chat);
    app(AiManager::class)->extend($name, fn (array $config) => $fake);

    return $fake;
}

function enableOrientation(array $providers = ['falso']): void
{
    config(['ai.orientation.enabled' => true, 'ai.orientation.providers' => $providers]);
}

function expectLabelInvariant(array $response): void
{
    expect($response['orientation_label'] !== null)->toBe($response['answer'] !== null);
}

test('por defecto está apagada: insufficient no llama al modelo', function () {
    $fake = orientationFake();
    config(['ai.provider' => 'falso']);

    $response = app(RagService::class)->query('grabar corcho');

    expect(config('ai.orientation.enabled'))->toBeFalse()
        ->and($response['status'])->toBe(EvidenceStatus::INSUFFICIENT)
        ->and($response['origin'])->toBe(RagService::ORIGIN_NONE)
        ->and($response['answer'])->toBeNull()
        ->and($fake->chatCalls)->toBe([]);
    expectLabelInvariant($response);
});

test('habilitada: insufficient trae la orientación con su origen y rótulo, sin fuentes', function () {
    $fake = orientationFake();
    config(['ai.provider' => 'falso']);
    $notice = app(RagService::class)->query('grabar corcho')['notice'];

    enableOrientation();
    $response = app(RagService::class)->query('grabar corcho');

    expect($response['status'])->toBe(EvidenceStatus::INSUFFICIENT)
        ->and($response['origin'])->toBe(RagService::ORIGIN_AI_ORIENTATION)
        ->and($response['answer'])->toBe('Orientación general de prueba')
        ->and($response['orientation_label'])->toBe(config('ai.messages.labels.orientation_answer'))
        ->and($response['sources_label'])->toBeNull()
        ->and($response['sources'])->toBe([])
        ->and($response['backed_by_community'])->toBeFalse()
        ->and($response['notice'])->toBe($notice)
        ->and($response['notice'])->toBeIn([
            str_replace(':material', 'corcho', (string) config('ai.messages.no_experiences')),
            config('ai.messages.insufficient'),
        ])
        ->and($response['disclaimer'])->toBe(config('ai.messages.disclaimer'))
        ->and($response['provider'])->toBe('falso')
        ->and($response['degraded'])->toBeFalse();
    expectLabelInvariant($response);

    expect($fake->chatCalls)->toHaveCount(1)
        ->and($fake->chatCalls[0]['system'])->toBe(app(PrivacySanitizer::class)->clean((string) config('ai.orientation.prompt')))
        ->and($fake->chatCalls[0]['messages'])->toBe([
            ['role' => 'user', 'content' => app(PrivacySanitizer::class)->clean('grabar corcho')],
        ])
        ->and($fake->chatCalls[0]['messages'][0]['content'])->not->toContain('CONTEXTO');
});

test('habilitada: si la orientación no está disponible se omite sin excepción', function (string|Throwable $chat) {
    orientationFake($chat);
    config(['ai.provider' => 'falso']);
    enableOrientation();

    $response = app(RagService::class)->query('grabar corcho');

    expect($response['status'])->toBe(EvidenceStatus::INSUFFICIENT)
        ->and($response['origin'])->toBe(RagService::ORIGIN_NONE)
        ->and($response['answer'])->toBeNull()
        ->and($response['orientation_label'])->toBeNull()
        ->and($response['provider'])->toBeNull()
        ->and($response['degraded'])->toBeFalse();
    expectLabelInvariant($response);
})->with([
    'proveedor caído' => [AiProviderException::connection('Caído')],
    'respuesta vacía' => ['   '],
]);

test('habilitada: un proveedor no admitido no se llama', function () {
    $fake = orientationFake();
    config(['ai.provider' => 'falso']);
    enableOrientation(['gemini']);

    $response = app(RagService::class)->query('grabar corcho');

    expect($fake->chatCalls)->toBe([])
        ->and($response['origin'])->toBe(RagService::ORIGIN_NONE)
        ->and($response['answer'])->toBeNull();
    expectLabelInvariant($response);
});

test('habilitada: con dos proveedores en la cadena solo se llama al admitido', function () {
    $uno = orientationFake('Orientación de uno', 'uno');
    $dos = orientationFake('Orientación de dos', 'dos');
    config(['ai.provider' => 'uno', 'ai.fallback_provider' => 'dos']);
    enableOrientation(['dos']);

    $response = app(RagService::class)->query('grabar corcho');

    expect($uno->chatCalls)->toBe([])
        ->and($dos->chatCalls)->toHaveCount(1)
        ->and($response['answer'])->toBe('Orientación de dos')
        ->and($response['provider'])->toBe('dos');
});

test('habilitada: con evidencia o fuera de tema el resultado no cambia', function (string $question, string $status, string $origin, bool $callsModel) {
    $fake = new class(name: 'falso') extends FakeAiProvider
    {
        public function chat(string $system, array $messages): string
        {
            parent::chat($system, $messages);
            $block = explode("\n\n", $messages[0]['content'], 2)[0];
            preg_match('/^Resultado: ([^\r\n]+)/m', $block, $result);

            return json_encode([['community', 'E1', 'result', null, 'text', $result[1] ?? '', null]], JSON_THROW_ON_ERROR);
        }
    };
    app(AiManager::class)->extend('falso', fn (array $config) => $fake);
    config(['ai.provider' => 'falso']);
    $off = app(RagService::class)->query($question);
    $offCalls = $fake->chatCalls;
    $fake->chatCalls = [];

    enableOrientation();
    $on = app(RagService::class)->query($question);

    $comparable = fn (array $response): array => array_diff_key($response, ['timestamp' => true]);

    expect($comparable($on))->toBe($comparable($off))
        ->and($on['status'])->toBe($status)
        ->and($on['origin'])->toBe($origin)
        ->and($fake->chatCalls)->toBe($offCalls);
    expectLabelInvariant($on);

    if ($callsModel) {
        expect($fake->chatCalls)->toHaveCount(1)
            ->and($fake->chatCalls[0]['system'])->toStartWith(app(PrivacySanitizer::class)->clean((string) config('ai.rag.community_prompt')))
            ->and($fake->chatCalls[0]['system'])->not->toBe(app(PrivacySanitizer::class)->clean((string) config('ai.orientation.prompt')));
    } else {
        expect($fake->chatCalls)->toBe([]);
    }
})->with([
    'pino con diodo (community)' => ['grabar madera de pino con diodo', EvidenceStatus::COMMUNITY, RagService::ORIGIN_COMMUNITY_CONTEXT, true],
    'madera genérica (partial)' => ['grabar madera', EvidenceStatus::PARTIAL, RagService::ORIGIN_COMMUNITY_CONTEXT, true],
    'fuera de tema' => ['¿Cuál es la capital de Francia?', RagService::OUT_OF_SCOPE, RagService::ORIGIN_NONE, false],
]);

test('la orientación conserva su rótulo pero descarta un dato que no figura en la consulta', function () {
    $fake = orientationFake("Dato del usuario: «muestra ajena».\nConsiderá el acabado buscado.");
    config(['ai.provider' => 'falso']);
    enableOrientation();

    $response = app(RagService::class)->query('grabar corcho');

    expect($response['status'])->toBe(EvidenceStatus::INSUFFICIENT)
        ->and($response['origin'])->toBe(RagService::ORIGIN_NONE)
        ->and($response['answer'])->toBeNull()
        ->and($response['sources'])->toBe([])
        ->and($response['unverified_warning'])->toBe(config('ai.messages.orientation_discarded'))
        ->and($fake->chatCalls)->toHaveCount(2)
        ->and($fake->chatCalls[1]['messages'][1]['content'])->not->toContain('muestra ajena');
});

test('la lista de proveedores admitidos se arma desde el string de entorno', function (?string $value, array $expected) {
    // Se evalúa config/ai.php con la variable definida, sin tocar el resto de la configuración.
    $key = 'AI_ORIENTATION_PROVIDERS';
    $previous = ['env' => $_ENV[$key] ?? null, 'server' => $_SERVER[$key] ?? null, 'putenv' => getenv($key)];

    $set = function (?string $value) use ($key): void {
        if ($value === null) {
            unset($_ENV[$key], $_SERVER[$key]);
            putenv($key);
        } else {
            $_ENV[$key] = $_SERVER[$key] = $value;
            putenv("{$key}={$value}");
        }
    };

    try {
        $set($value);
        $config = require base_path('config/ai.php');

        expect($config['orientation']['providers'])->toBe($expected);
    } finally {
        $set(null);

        if ($previous['env'] !== null) {
            $_ENV[$key] = $previous['env'];
        }

        if ($previous['server'] !== null) {
            $_SERVER[$key] = $previous['server'];
        }

        if ($previous['putenv'] !== false) {
            putenv("{$key}={$previous['putenv']}");
        }
    }
})->with([
    'por defecto' => [null, ['gemini']],
    'espacios y comas vacías' => [' gemini , ,ollama,, ', ['gemini', 'ollama']],
    'vacío: todos' => ['', []],
]);
