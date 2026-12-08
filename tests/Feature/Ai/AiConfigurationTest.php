<?php

use Illuminate\Support\Facades\File;
use Pdo\Mysql;

test('el límite SQL de embeddings solo se incorpora a MySQL cuando el proceso lo configura', function () {
    if (! extension_loaded('pdo_mysql')) {
        $this->markTestSkipped('La opción de sesión requiere PDO MySQL.');
    }

    $key = 'AI_EMBEDDINGS_WORKER_MYSQL_LOCK_WAIT_SECONDS';
    $previous = $_SERVER[$key] ?? null;

    try {
        $_SERVER[$key] = '';
        $config = require config_path('database.php');
        expect($config['connections']['mysql']['options'])->not->toHaveKey(Mysql::ATTR_INIT_COMMAND);

        $_SERVER[$key] = '2';
        $config = require config_path('database.php');
        expect($config['connections']['mysql']['options'][Mysql::ATTR_INIT_COMMAND])
            ->toBe('SET SESSION innodb_lock_wait_timeout = 2')
            ->and($config['connections']['mariadb']['options'])->not->toHaveKey(Mysql::ATTR_INIT_COMMAND);

        $_SERVER[$key] = '0';
        expect(fn () => require config_path('database.php'))->toThrow(InvalidArgumentException::class);
    } finally {
        if ($previous === null) {
            unset($_SERVER[$key]);
        } else {
            $_SERVER[$key] = $previous;
        }
    }
});

test('la configuración de ia carga los proveedores ollama y gemini', function () {
    expect(config('ai.provider'))->toBe('ollama')
        ->and(config('ai.providers'))->toBeArray()->toHaveKeys(['ollama', 'gemini'])
        ->and(config('ai.providers.ollama'))->toHaveKeys([
            'url', 'timeout', 'connect_timeout', 'chat_model', 'embed_model',
            'max_output_tokens', 'query_prefix', 'document_prefix', 'similarity_threshold', 'think',
        ])
        ->and(config('ai.providers.gemini'))->toHaveKeys([
            'url', 'api_key', 'api_revision', 'timeout', 'connect_timeout', 'chat_model',
            'embed_model', 'embed_dimensions', 'max_output_tokens', 'similarity_threshold',
        ]);
});

test('la url de ollama por defecto apunta al servicio de sail', function () {
    $config = require config_path('ai.php');

    // Con OLLAMA_URL definida en el entorno se respeta; sin ella, el valor por defecto es el servicio de Sail.
    $expected = env('OLLAMA_URL') ?: 'http://ollama:11434';

    expect($config['providers']['ollama']['url'])->toBe($expected)
        ->and(File::get(config_path('ai.php')))->toContain("env('OLLAMA_URL', 'http://ollama:11434')");
});

test('los tests no usan una clave real de gemini', function () {
    expect(config('ai.providers.gemini.api_key'))->toBeIn([null, '']);
});

test('env example deja la clave de gemini vacía', function () {
    $contents = File::get(base_path('.env.example'));

    expect(preg_match('/^GEMINI_API_KEY=\s*$/m', $contents))->toBe(1)
        ->and(preg_match('/^GEMINI_API_KEY=\S+/m', $contents))->toBe(0);
});

test('ninguna variable vite de env example expone configuración de ia', function () {
    $viteLines = collect(preg_split('/\R/', File::get(base_path('.env.example'))) ?: [])
        ->filter(fn (string $line): bool => str_starts_with($line, 'VITE_'));

    expect($viteLines)->not->toBeEmpty();

    $viteLines->each(function (string $line): void {
        expect($line)->not->toContain('AI_')
            ->and($line)->not->toContain('OLLAMA_')
            ->and($line)->not->toContain('GEMINI_');
    });
});

test('gitignore excluye el archivo env', function () {
    $lines = array_map('trim', preg_split('/\R/', File::get(base_path('.gitignore'))) ?: []);

    expect($lines)->toContain('.env');
});

test('la clave de gemini no se lee fuera de la configuración', function () {
    $offending = collect(['app', 'resources', 'routes'])
        ->flatMap(fn (string $directory) => File::allFiles(base_path($directory)))
        ->filter(fn (SplFileInfo $file): bool => str_ends_with($file->getFilename(), '.php'))
        ->filter(fn (SplFileInfo $file): bool => str_contains((string) file_get_contents($file->getPathname()), 'GEMINI_API_KEY'))
        ->map(fn (SplFileInfo $file): string => $file->getPathname())
        ->values()
        ->all();

    expect($offending)->toBe([]);
});
