<?php

use App\Models\Experience;
use App\Models\User;
use App\Services\Ai\AiManager;
use App\Services\Ai\EvidenceStatus;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\RagService;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeAiProvider;

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);

    $this->fake = new FakeAiProvider(name: 'falso', chatResponse: 'Respuesta de prueba [E1]');
    app(AiManager::class)->extend('falso', fn (array $config) => $this->fake);
    config(['ai.provider' => 'falso', 'ai.fallback_provider' => null]);
});

/** @return array<string, mixed> */
function rag(string $question): array
{
    return app(RagService::class)->query($question);
}

function ragExperience(string $titleStart): Experience
{
    return Experience::withTrashed()
        ->whereHas('revisions', fn ($query) => $query->where('title', 'like', $titleStart.'%'))
        ->firstOrFail();
}

test('fuera de tema: sin modelo y sin consultas a la base', function () {
    DB::flushQueryLog();
    DB::enableQueryLog();

    $response = rag('¿Cuál es la capital de Francia?');

    expect(DB::getQueryLog())->toBe([]);
    DB::disableQueryLog();

    expect($response['status'])->toBe(RagService::OUT_OF_SCOPE)
        ->and($response['notice'])->toBe(config('ai.messages.out_of_scope'))
        ->and($response['answer'])->toBeNull()
        ->and($response['sources'])->toBe([])
        ->and($response['backed_by_community'])->toBeFalse()
        ->and($this->fake->chatCalls)->toBe([]);
});

test('relacionada: out_of_scope con el aviso de tema relacionado, sin modelo', function () {
    $response = rag('configurar una CNC router');

    expect($response['status'])->toBe(RagService::OUT_OF_SCOPE)
        ->and($response['notice'])->toBe(config('ai.messages.out_of_scope_related'))
        ->and($this->fake->chatCalls)->toBe([]);
});

test('consulta vacía: out_of_scope', function () {
    expect(rag('   ')['status'])->toBe(RagService::OUT_OF_SCOPE)
        ->and($this->fake->chatCalls)->toBe([]);
});

test('corcho: insufficient con no_experiences y sin modelo', function () {
    $response = rag('grabar corcho');

    expect($response['status'])->toBe(EvidenceStatus::INSUFFICIENT)
        ->and($response['notice'])->toContain('no tiene experiencias aprobadas sobre corcho')
        ->and($response['answer'])->toBeNull()
        ->and($response['sources'])->toBe([])
        ->and($response['backed_by_community'])->toBeFalse()
        ->and($this->fake->chatCalls)->toBe([]);
});

test('roble: insufficient sin modelo y sin mostrar las relacionadas', function () {
    $response = rag('grabar madera de roble');

    expect($response['status'])->toBe(EvidenceStatus::INSUFFICIENT)
        ->and($response['notice'])->toBe(config('ai.messages.insufficient'))
        ->and($response['sources'])->toBe([])
        ->and($this->fake->chatCalls)->toBe([]);
});

test('pino con diodo: community con el contexto controlado y la fuente exacta', function () {
    $response = rag('¿qué parámetros usar para grabar madera de pino con diodo?');
    $pine = ragExperience('Grabado fotográfico en madera de pino');

    expect($this->fake->chatCalls)->toHaveCount(1);

    $call = $this->fake->chatCalls[0];
    $content = $call['messages'][0]['content'];

    expect($call['system'])->toContain('CONTEXTO', '[E1]', 'no inventes valores')
        ->and($call['messages'])->toHaveCount(1)
        ->and($call['messages'][0]['role'])->toBe('user')
        ->and($content)->toStartWith("CONTEXTO:\n[E1]\n")
        ->and($content)->toContain('Tecnología: Diodo', 'Parámetros: Potencia: 60 %', "CONSULTA:\n¿qué parámetros usar")
        ->and($response['status'])->toBe(EvidenceStatus::COMMUNITY)
        ->and($response['notice'])->toBe(config('ai.messages.community'))
        ->and($response['answer'])->toBe('Respuesta de prueba [E1]')
        ->and($response['provider'])->toBe('falso')
        ->and($response['degraded'])->toBeFalse()
        ->and($response['backed_by_community'])->toBeTrue()
        ->and($response['sources'])->toHaveCount(1)
        ->and($response['sources'][0])->toMatchArray([
            'ref' => 'E1',
            'experience_id' => $pine->id,
            'revision_id' => $pine->latestRevision?->id,
            'title' => 'Grabado fotográfico en madera de pino 3 mm - Retrato familiar',
            'material' => 'Madera (Pino, 3 mm)',
            'technology' => 'Diodo',
            'relevance' => 'exacta',
            'cited' => true,
            'url' => '/experiences/'.$pine->id,
        ]);
});

test('el contrato de respuesta tiene todas las claves', function () {
    $response = rag('grabar madera de pino con diodo');

    expect(array_keys($response))->toBe(['question', 'status', 'origin', 'backed_by_community', 'notice', 'answer', 'orientation_label',
        'disclaimer', 'unverified_warning', 'sources', 'sources_label', 'provider', 'degraded', 'timestamp'])
        ->and($response['orientation_label'])->toBe(config('ai.messages.labels.community_answer'))
        ->and($response['disclaimer'])->toBe(config('ai.messages.disclaimer'))
        ->and($response['unverified_warning'])->toBeNull()
        ->and(strtotime($response['timestamp']))->not->toBeFalse()
        ->and(array_keys($response['sources'][0]))->toBe(['ref', 'experience_id', 'revision_id', 'title', 'material', 'work_type',
            'technology', 'machine', 'parameters', 'relevance', 'relevance_reason', 'cited', 'url']);
});

test('madera genérica: partial con la instrucción de material genérico completa', function () {
    $response = rag('grabar madera');
    $system = $this->fake->chatCalls[0]['system'];

    expect($response['status'])->toBe(EvidenceStatus::PARTIAL)
        ->and($response['notice'])->toContain('preguntaste por madera en general')
        ->and($system)->toContain('el usuario nombró madera en general y las experiencias del CONTEXTO son de madera (pino, 3 mm)')
        ->and($system)->not->toMatch('/:[a-z_]+/');
});

test('cortar madera con CO2: instrucciones de trabajo, tecnología y material genérico en orden', function () {
    $response = rag('cortar madera con CO2');
    $system = $this->fake->chatCalls[0]['system'];

    $work = strpos($system, 'el usuario pidió corte');
    $technology = strpos($system, 'ninguna experiencia del CONTEXTO indica usar CO2');
    $generic = strpos($system, 'el usuario nombró madera en general');

    expect($response['status'])->toBe(EvidenceStatus::PARTIAL)
        ->and($work)->not->toBeFalse()
        ->and($technology)->not->toBeFalse()
        ->and($generic)->not->toBeFalse()
        ->and($work < $technology && $technology < $generic)->toBeTrue()
        ->and($system)->not->toMatch('/:[a-z_]+/');
});

test('el contexto nunca incluye experiencias no publicables ni datos de usuarios', function () {
    $forbidden = ['bambú', 'kraft', 'goma EVA', 'aluminio anodizado', 'haya', 'espejado', 'Corte de acrílico 5 mm'];

    foreach (User::all() as $user) {
        array_push($forbidden, $user->name.' '.$user->last_name, $user->email);
    }

    foreach (['grabar madera', 'grabar madera de bambú', 'cortar acrílico', 'marcar metal', 'grabado con CO2', 'cortar papel kraft', 'grabar con diodo'] as $question) {
        rag($question);
    }

    expect($this->fake->chatCalls)->not->toBeEmpty();

    foreach ($this->fake->chatCalls as $call) {
        $context = $call['messages'][0]['content'];
        $context = substr($context, 0, (int) strpos($context, "\n\nCONSULTA:"));

        foreach ($forbidden as $value) {
            expect(mb_strtolower($context))->not->toContain(mb_strtolower($value));
        }
    }
});

test('respeta el límite de contexto: con poco presupuesto entra solo el primer bloque', function () {
    $full = rag('grabado con CO2');
    expect(count($full['sources']))->toBeGreaterThan(1);

    config(['ai.rag.max_context_tokens' => 50]);
    $response = rag('grabado con CO2');
    $content = $this->fake->chatCalls[1]['messages'][0]['content'];

    expect($response['sources'])->toHaveCount(1)
        ->and($response['sources'][0]['ref'])->toBe('E1')
        ->and($content)->toContain('[E1]')
        ->and($content)->not->toContain('[E2]')
        ->and(mb_strlen(substr($content, strlen("CONTEXTO:\n"), (int) strpos($content, "\n\nCONSULTA:") - strlen("CONTEXTO:\n"))))->toBeLessThanOrEqual(200);
});

test('las refs de las fuentes coinciden con los bloques del contexto', function () {
    $response = rag('grabado con CO2');
    $content = $this->fake->chatCalls[0]['messages'][0]['content'];

    foreach ($response['sources'] as $index => $source) {
        expect($source['ref'])->toBe('E'.($index + 1))
            ->and($content)->toContain("[{$source['ref']}]\nTítulo: {$source['title']}");
    }
});

test('si el proveedor falla se muestran las experiencias con su aviso', function () {
    $this->fake = new FakeAiProvider(name: 'caido', chatResponse: AiProviderException::connection('Caído'));
    app(AiManager::class)->extend('caido', fn (array $config) => $this->fake);
    config(['ai.provider' => 'caido', 'ai.provider_cooldown_seconds' => 0]);

    $response = rag('grabar madera de pino con diodo');

    expect($response['status'])->toBe(EvidenceStatus::COMMUNITY)
        ->and($response['notice'])->toBe(config('ai.messages.community_without_ai'))
        ->and($response['answer'])->toBeNull()
        ->and($response['provider'])->toBeNull()
        ->and($response['degraded'])->toBeTrue()
        ->and($response['backed_by_community'])->toBeTrue()
        ->and($response['sources'])->toHaveCount(1)
        ->and($response['sources'][0]['ref'])->toBe('E1');
});

test('la cerámica usa la revisión versión 2', function () {
    $response = rag('grabar cerámica');
    $ceramic = ragExperience('Grabado en cerámica');
    $content = $this->fake->chatCalls[0]['messages'][0]['content'];

    expect($response['sources'])->toHaveCount(1)
        ->and($response['sources'][0]['revision_id'])->toBe($ceramic->latestRevision?->id)
        ->and($ceramic->latestRevision?->version_number)->toBe(2)
        ->and($content)->toContain('mascarilla FFP3');
});
