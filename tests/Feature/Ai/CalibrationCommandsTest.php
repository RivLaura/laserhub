<?php

use App\Models\User;
use App\Services\Ai\AiManager;
use App\Services\Ai\Calibration\CalibrationBank;
use App\Services\Ai\EmbeddingService;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeAiProvider;

/*
 * Comandos de calibración (SCRUM-203): ai:probe y ai:benchmark con el proveedor falso.
 * Ninguno llama al chat. El informe de ai:benchmark va a un storage temporal.
 */

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);
    config([
        'ai.provider' => 'uno',
        'ai.fallback_provider' => null,
        'ai.provider_cooldown_seconds' => 0,
    ]);

    $this->fake = new FakeAiProvider(name: 'uno', embedding: [1.0, 0.0, 0.0], embeddingModel: 'modelo-uno', threshold: 0.6);
    app(AiManager::class)->extend('uno', fn (array $config) => $this->fake);

    $this->originalStorage = storage_path();
    $this->storage = sys_get_temp_dir().'/calibracion-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->storage);
    app()->useStoragePath($this->storage);
});

afterEach(function () {
    app()->useStoragePath($this->originalStorage);
    File::deleteDirectory($this->storage);
});

/** @return list<string> */
function calibrationBenchmarkFiles(): array
{
    return File::glob(storage_path('app/ai-benchmark/*.json')) ?: [];
}

/**
 * Corre ai:probe y devuelve la salida completa (varias columnas de una misma fila de la
 * tabla no se pueden verificar con expectsOutputToContain, que consume una escritura por
 * expectativa).
 *
 * @param  array<string, mixed>  $arguments
 * @return array{code: int, output: string, rows: list<string>}
 */
function calibrationProbe(array $arguments): array
{
    $code = Artisan::call('ai:probe', $arguments);
    $output = Artisan::output();

    return [
        'code' => $code,
        'output' => $output,
        'rows' => array_values(array_filter(explode("\n", $output), fn (string $line): bool => str_starts_with($line, '| ') && ! str_starts_with($line, '| Id '))),
    ];
}

test('ai:probe muestra la detección, el origen, la similitud, la relevancia y el estado', function () {
    app(EmbeddingService::class)->sync();

    $probe = calibrationProbe(['question' => 'grabar madera de pino con diodo']);
    $pine = array_values(array_filter($probe['rows'], fn (string $row): bool => str_contains($row, 'madera de pino')));

    expect($probe['code'])->toBe(0)
        ->and($probe['output'])->toContain('Tema: en tema')
        ->and($probe['output'])->toContain('Materiales: Madera (madera, pino)')
        ->and($probe['output'])->toContain('Tecnologías: Diodo')
        ->and($probe['output'])->toContain('Trabajos: Grabado')
        ->and($probe['output'])->toContain('Índice: uno (modelo-uno) · umbral 0.600')
        ->and($probe['output'])->toContain('Estado: community')
        ->and($pine)->toHaveCount(1)
        ->and($pine[0])->toMatch('/\|\s*ambos\s*\|\s*1\.000\s*\|\s*sí\s*\|\s*hit exacta\s*\|/')
        ->and($this->fake->chatCalls)->toBe([])
        ->and(array_column($this->fake->embedCalls, 'type'))->toContain('query');
});

test('ai:probe marca como vectorial y relacionado un resultado de otro material, y lista los descartados', function () {
    app(EmbeddingService::class)->sync();

    $probe = calibrationProbe(['question' => 'grabar madera de pino con diodo']);
    $vector = array_values(array_filter($probe['rows'], fn (string $row): bool => str_contains($row, '| vectorial ')));

    expect($vector)->not->toBeEmpty()
        ->and(array_filter($vector, fn (string $row): bool => (bool) preg_match('/\|\s*related\s*\|\s*otro material: /', $row)))->not->toBeEmpty()
        ->and($probe['output'])->toContain('Descartadas')
        ->and(array_filter($vector, fn (string $row): bool => str_contains($row, 'descartado')))->not->toBeEmpty();
});

test('ai:probe sin índice avisa y sigue con la estructurada', function () {
    $probe = calibrationProbe(['question' => 'cortar madera de pino', '--provider' => 'uno']);

    expect($probe['code'])->toBe(0)
        ->and($probe['output'])->toContain('El proveedor uno no tiene índice de embeddings')
        ->and($probe['output'])->not->toContain('Índice: ')
        ->and($probe['rows'])->toHaveCount(1)
        ->and($probe['rows'][0])->toMatch('/\|\s*estructurado\s*\|\s*—\s*\|\s*—\s*\|\s*hit parcial\s*\|\s*otro tipo de trabajo: Grabado/')
        ->and($probe['output'])->toContain('Estado: partial (motivo: work)')
        ->and($this->fake->embedCalls)->toBe([]);
});

test('ai:probe con un proveedor desconocido termina con error', function () {
    $this->artisan('ai:probe', ['question' => 'grabar pino', '--provider' => 'inexistente'])
        ->expectsOutputToContain('Proveedor de IA desconocido: inexistente')
        ->assertExitCode(1);
});

test('ai:benchmark sin índice corre el banco con la estructurada y guarda el informe', function () {
    $this->artisan('ai:benchmark')
        ->expectsOutputToContain('No hay índice de embeddings')
        ->expectsOutputToContain('modo: estructurada')
        ->expectsOutputToContain('con_evidencia')
        ->expectsOutputToContain('TOTAL')
        ->expectsOutputToContain('Fallan:')
        ->expectsOutputToContain('Similitudes: no disponibles')
        ->expectsOutputToContain('Informe: ')
        ->assertExitCode(0);

    $files = calibrationBenchmarkFiles();

    expect($files)->toHaveCount(1)
        ->and(basename($files[0]))->toMatch('/^ninguno-estructurada-\d{8}-\d{6}\.json$/');

    $report = json_decode((string) File::get($files[0]), true);

    expect($report['mode'])->toBe('estructurada')
        ->and($report['totals']['total'])->toBe(count($report['questions']))
        ->and($report['similarity']['available'])->toBeFalse()
        ->and(collect($report['failures'])->every(fn (array $failure): bool => $failure['known_gap'] === true))->toBeTrue()
        ->and($this->fake->chatCalls)->toBe([]);
});

test('ai:benchmark --vector usa el índice del proveedor y resume las similitudes', function () {
    app(EmbeddingService::class)->sync();

    $this->artisan('ai:benchmark', ['--provider' => 'uno', '--vector' => true])
        ->expectsOutputToContain('modo: vector · proveedor: uno (modelo-uno, umbral 0.600)')
        ->expectsOutputToContain('mínima de las correctas: 1.000')
        ->expectsOutputToContain('máxima de las incorrectas: 1.000')
        ->assertExitCode(0);

    $files = calibrationBenchmarkFiles();

    expect($files)->toHaveCount(1)
        ->and(basename($files[0]))->toStartWith('uno-vector-');

    $report = json_decode((string) File::get($files[0]), true);
    $first = $report['questions'][0];

    expect($report['similarity'])->toMatchArray(['available' => true, 'provider' => 'uno', 'model' => 'modelo-uno', 'threshold' => 0.6])
        ->and($first['evidence'])->not->toBeEmpty()
        ->and($first['evidence'][0])->toHaveKeys(['experience_id', 'revision_id', 'title', 'relevance', 'origin', 'similarity'])
        ->and($first['max_correct_similarity'])->toEqualWithDelta(1.0, 0.0001)
        ->and($this->fake->chatCalls)->toBe([])
        // Una sola vectorización por pregunta en tema: similarities() y assess() comparten el vector.
        ->and(count(array_filter($this->fake->embedCalls, fn (array $call): bool => $call['type'] === 'query')))
        ->toBe(count(array_filter($report['questions'], fn (array $q): bool => $q['obtained_status'] !== 'out_of_scope')));
});

test('el informe de ai:benchmark no tiene datos de usuarios', function () {
    app(EmbeddingService::class)->sync();

    $this->artisan('ai:benchmark', ['--provider' => 'uno', '--vector' => true])->assertExitCode(0);

    $content = (string) File::get(calibrationBenchmarkFiles()[0]);
    $report = json_decode($content, true);

    foreach (User::query()->get() as $user) {
        foreach ([$user->email, $user->name, $user->last_name] as $value) {
            if (is_string($value) && trim($value) !== '') {
                expect($content)->not->toContain($value);
            }
        }
    }

    expect(array_keys($report))->toBe(['provider', 'mode', 'vector_requested', 'generated_at', 'totals', 'categories', 'failures', 'similarity', 'questions'])
        ->and($content)->not->toContain('author')
        ->and($content)->not->toContain('user_id')
        ->and($content)->not->toContain('password');

    foreach ($report['questions'] as $question) {
        foreach ([...$question['evidence'], ...$question['related']] as $item) {
            expect(array_keys($item))->toBe(['experience_id', 'revision_id', 'title', 'relevance', 'origin', 'similarity']);
        }
    }
});

test('ai:benchmark sin el banco (despliegue sin tests) muestra un error claro y termina con 1', function () {
    app()->instance(CalibrationBank::class, new class extends CalibrationBank
    {
        public static function path(): string
        {
            return base_path('tests/Fixtures/ai/no-existe.json');
        }
    });

    $code = Artisan::call('ai:benchmark');
    $output = Artisan::output();

    expect($code)->toBe(1)
        ->and($output)->toContain('No se encontró el banco de calibración (tests/Fixtures/ai/no-existe.json)')
        ->and($output)->not->toContain('Exception')
        ->and($output)->not->toContain(base_path())
        ->and($output)->not->toContain('#0 ')
        ->and(calibrationBenchmarkFiles())->toBe([]);
});

test('ai:benchmark con un proveedor desconocido termina con error y no escribe nada', function () {
    $this->artisan('ai:benchmark', ['--provider' => 'inexistente'])
        ->expectsOutputToContain('Proveedor de IA desconocido: inexistente')
        ->assertExitCode(1);

    expect(calibrationBenchmarkFiles())->toBe([]);
});
