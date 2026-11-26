<?php

use App\Services\Ai\AiManager;
use App\Services\Ai\EvidenceStatus;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\RagService;
use App\Services\Ai\TechnicalValueValidator;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeAiProvider;

/*
 * Validación de valores técnicos en RagService (SCRUM-199, RF20 y RNF09): si el modelo
 * inventa valores o citas, se pide una corrección al mismo proveedor y, si siguen, se
 * descarta el texto con unverified_warning. Las fuentes se siguen mostrando.
 */

const PINE_QUESTION = 'grabar madera de pino con diodo';

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);
    config(['ai.fallback_provider' => null, 'ai.provider_cooldown_seconds' => 0]);
});

/**
 * FakeAiProvider que devuelve una respuesta distinta en cada llamada (la última se repite).
 * Se extiende en el test para no cambiar FakeAiProvider, que usan los demás tests.
 *
 * @param  list<string|Throwable>  $responses
 */
function sequenceFake(array $responses, string $name = 'falso'): FakeAiProvider
{
    $fake = new class($name, $responses) extends FakeAiProvider
    {
        /** @param list<string|Throwable> $responses */
        public function __construct(string $name, private array $responses)
        {
            parent::__construct(name: $name);
        }

        public function chat(string $system, array $messages): string
        {
            $this->chatCalls[] = ['system' => $system, 'messages' => $messages];
            $response = count($this->responses) > 1 ? array_shift($this->responses) : $this->responses[0];

            if ($response instanceof Throwable) {
                throw $response;
            }

            return $response;
        }
    };

    app(AiManager::class)->extend($name, fn (array $config) => $fake);

    return $fake;
}

/** @return array<string, mixed> */
function validationQuery(array $responses, string $question = PINE_QUESTION): array
{
    sequenceFake($responses);
    config(['ai.provider' => 'falso']);

    return app(RagService::class)->query($question);
}

/**
 * Un valor real de la experiencia de pino, leído de las fuentes de una primera consulta
 * (no se hardcodea): por ejemplo "60 %".
 */
function realPineValue(): string
{
    $response = validationQuery(['Respuesta sin cifras [E1]']);
    preg_match('/Potencia:\s*(\d+(?:[.,]\d+)?\s*%)/u', implode('; ', $response['sources'][0]['parameters']), $match);

    expect($match)->not->toBeEmpty();

    return $match[1];
}

test('respuesta con un valor del contexto: se acepta sin corrección', function () {
    $value = realPineValue();
    $fake = sequenceFake(["Usá {$value} [E1]."]);

    $response = app(RagService::class)->query(PINE_QUESTION);

    expect($response['answer'])->toBe("Usá {$value} [E1].")
        ->and($response['origin'])->toBe(RagService::ORIGIN_COMMUNITY_CONTEXT)
        ->and($response['unverified_warning'])->toBeNull()
        ->and($response['sources'][0]['cited'])->toBeTrue()
        ->and($fake->chatCalls)->toHaveCount(1);
});

test('valores inventados: se pide una corrección al mismo proveedor y se usa la corregida', function () {
    $value = realPineValue();
    $fake = sequenceFake(['Usá 50-60 % [E1].', "Usá {$value} [E1]."]);

    $response = app(RagService::class)->query(PINE_QUESTION);

    expect($response['answer'])->toBe("Usá {$value} [E1].")
        ->and($response['origin'])->toBe(RagService::ORIGIN_COMMUNITY_CONTEXT)
        ->and($response['unverified_warning'])->toBeNull()
        ->and($response['provider'])->toBe('falso')
        ->and($fake->chatCalls)->toHaveCount(2);

    $first = $fake->chatCalls[0];
    $retry = $fake->chatCalls[1];
    $messages = $retry['messages'];
    $last = $messages[count($messages) - 1];
    $original = $messages[count($messages) - 2];

    // Mismo system y misma conversación, más la respuesta original y el pedido.
    expect($retry['system'])->toBe($first['system'])
        ->and(array_slice($messages, 0, count($first['messages'])))->toBe($first['messages'])
        ->and($original)->toBe(['role' => 'assistant', 'content' => 'Usá 50-60 % [E1].'])
        ->and($last['role'])->toBe('user')
        ->and($last['content'])->toContain('50 %');

    // Se listan exactamente los extremos que no figuran en el contexto. Si la potencia
    // real del pino es 60 %, ese extremo está verificado y no se pide corregirlo.
    $context = $first['messages'][0]['content'];
    $unverified = app(TechnicalValueValidator::class)->unverified('Usá 50-60 % [E1].', $context, PINE_QUESTION, 1);

    expect($unverified)->toContain('50 %');

    foreach (['50 %', '60 %'] as $end) {
        in_array($end, $unverified, true)
            ? expect($last['content'])->toContain($end)
            : expect($last['content'])->not->toContain($end);
    }
});

test('si la corrección también inventa: se descarta el texto y quedan las fuentes', function () {
    $valid = validationQuery(['Respuesta sin cifras [E1]']);
    $response = validationQuery(['Usá 55 % [E1].', 'Usá 57 % [E1].']);

    expect($response['answer'])->toBeNull()
        ->and($response['origin'])->toBe(RagService::ORIGIN_SOURCES_ONLY)
        ->and($response['sources'])->not->toBeEmpty()
        ->and(array_column($response['sources'], 'cited'))->each->toBeFalse()
        ->and($response['unverified_warning'])->toBe(config('ai.messages.answer_discarded'))
        ->and($response['degraded'])->toBeFalse()
        ->and($response['status'])->toBe($valid['status'])
        ->and($response['notice'])->toBe($valid['notice'])
        ->and($response['provider'])->toBe('falso')
        ->and($response['orientation_label'])->toBeNull()
        ->and($response['sources_label'])->toBe(config('ai.messages.labels.matching_sources'))
        ->and($response['disclaimer'])->toBe(config('ai.messages.disclaimer'));
});

test('citas a experiencias inexistentes: se descarta si la corrección las mantiene', function () {
    $response = validationQuery(['Según [E9].', 'Según [E9] otra vez.'], 'grabado con CO2');

    expect(count($response['sources']))->toBeGreaterThanOrEqual(2)
        ->and(count($response['sources']))->toBeLessThan(9)
        ->and($response['answer'])->toBeNull()
        ->and($response['origin'])->toBe(RagService::ORIGIN_SOURCES_ONLY)
        ->and($response['unverified_warning'])->toBe(config('ai.messages.answer_discarded'));
});

test('si la corrección falla: se descarta sin excepción', function () {
    $response = validationQuery(['Usá 55 % [E1].', AiProviderException::connection('Caído')]);

    expect($response['answer'])->toBeNull()
        ->and($response['origin'])->toBe(RagService::ORIGIN_SOURCES_ONLY)
        ->and($response['unverified_warning'])->toBe(config('ai.messages.answer_discarded'))
        ->and($response['degraded'])->toBeFalse()
        ->and($response['sources'])->not->toBeEmpty();
});

test('la corrección se pide al proveedor que respondió, nunca al alternativo', function (string|Throwable $correction) {
    $value = realPineValue();
    $uno = sequenceFake(['Usá 55 % [E1].', $correction instanceof Throwable ? $correction : str_replace(':value', $value, $correction)], 'uno');
    $dos = sequenceFake(["Usá {$value} [E1]."], 'dos');
    config(['ai.provider' => 'uno', 'ai.fallback_provider' => 'dos']);

    app(RagService::class)->query(PINE_QUESTION);

    expect($uno->chatCalls)->toHaveCount(2)
        ->and($dos->chatCalls)->toBe([]);
})->with([
    'corrección válida' => ['Usá :value [E1].'],
    'corrección caída' => [fn () => AiProviderException::connection('Uno')],
]);

test('con la validación apagada el texto llega intacto', function () {
    config(['ai.validation.enabled' => false]);
    $fake = sequenceFake(['Usá 55 % y 1500 mm/min [E1].']);
    config(['ai.provider' => 'falso']);

    $response = app(RagService::class)->query(PINE_QUESTION);

    expect($response['answer'])->toBe('Usá 55 % y 1500 mm/min [E1].')
        ->and($response['unverified_warning'])->toBeNull()
        ->and($fake->chatCalls)->toHaveCount(1);
});

describe('orientación sin evidencia', function () {
    beforeEach(function () {
        config(['ai.orientation.enabled' => true, 'ai.orientation.providers' => ['falso'], 'ai.provider' => 'falso']);
    });

    test('con configuraciones inventadas se pide corrección y, si siguen, se descarta', function () {
        $fake = sequenceFake(['Probá 40 % y 300 mm/s.', 'Probá 35 %.']);

        $response = app(RagService::class)->query('grabar corcho');

        expect($response['status'])->toBe(EvidenceStatus::INSUFFICIENT)
            ->and($response['origin'])->toBe(RagService::ORIGIN_NONE)
            ->and($response['answer'])->toBeNull()
            ->and($response['orientation_label'])->toBeNull()
            ->and($response['sources'])->toBe([])
            ->and($response['unverified_warning'])->toBe(config('ai.messages.orientation_discarded'))
            ->and($fake->chatCalls)->toHaveCount(2)
            ->and($fake->chatCalls[1]['system'])->toBe($fake->chatCalls[0]['system'])
            ->and($fake->chatCalls[1]['messages'][1])->toBe(['role' => 'assistant', 'content' => 'Probá 40 % y 300 mm/s.'])
            ->and($fake->chatCalls[1]['messages'][2]['content'])->toContain('40 %')->toContain('300 mm/s');
    });

    test('se acepta la corrección sin cifras', function () {
        $fake = sequenceFake(['Probá 40 %.', 'Probá de menor a mayor potencia en material de descarte.']);

        $response = app(RagService::class)->query('grabar corcho');

        expect($response['origin'])->toBe(RagService::ORIGIN_AI_ORIENTATION)
            ->and($response['answer'])->toBe('Probá de menor a mayor potencia en material de descarte.')
            ->and($response['unverified_warning'])->toBeNull()
            ->and($fake->chatCalls)->toHaveCount(2);
    });

    test('se aceptan valores descriptivos y los que escribió el usuario', function (string $question, string $answer) {
        $fake = sequenceFake([$answer]);

        $response = app(RagService::class)->query($question);

        expect($response['status'])->toBe(EvidenceStatus::INSUFFICIENT)
            ->and($response['origin'])->toBe(RagService::ORIGIN_AI_ORIENTATION)
            ->and($response['answer'])->toBe($answer)
            ->and($response['unverified_warning'])->toBeNull()
            ->and($fake->chatCalls)->toHaveCount(1);
    })->with([
        'longitud de onda en µm' => ['grabar corcho', 'La longitud de onda del CO2 es 10,6 µm, que el corcho absorbe bien.'],
        'potencia de la máquina' => ['grabar corcho con un láser de 10 W', 'Si tu máquina tiene 10 W, empezá con poca potencia.'],
        'porcentaje de la consulta' => ['grabar corcho al 40 %', 'Si ya probaste 40 %, bajá de a poco.'],
    ]);
});

test('el log registra la cantidad y el proveedor, nunca el texto ni la consulta', function () {
    $logs = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logs) {
        $logs[] = $event;
    });

    validationQuery(['Usá 55 % y 1234 mm/min [E1].', 'Usá 57 % [E1].']);

    $info = array_values(array_filter($logs, fn (MessageLogged $log): bool => $log->level === 'info'
        && $log->message === 'Valores técnicos no verificados en la respuesta de IA'));

    expect($info)->toHaveCount(1)
        ->and($info[0]->context)->toBe([
            'unverified_count' => 2,
            'provider' => 'falso',
            'kind' => 'answer',
            'corrected' => false,
            'discarded' => true,
        ]);

    foreach ($logs as $log) {
        $serialized = $log->message.' '.json_encode($log->context, JSON_UNESCAPED_UNICODE);

        foreach (['55 %', '1234', '57 %', 'Usá', PINE_QUESTION, 'pino'] as $private) {
            expect($serialized)->not->toContain($private);
        }
    }
});
