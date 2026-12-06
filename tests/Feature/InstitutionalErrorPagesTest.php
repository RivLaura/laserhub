<?php

use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

beforeEach(function () {
    config(['app.debug' => false, 'logging.default' => 'null']);
});

test('the exception handler renders institutional HTML without a Vite manifest', function (
    int $status,
    string $title,
    string $message,
    array $headers = [],
) {
    $missingAsset = 'institutional-error-test-'.Str::uuid();
    app(Vite::class)
        ->useHotFile(sys_get_temp_dir().'/'.$missingAsset.'.hot')
        ->useManifestFilename($missingAsset.'.json')
        ->useFontsManifestFilename($missingAsset.'-fonts.json');

    $internalDetails = [
        'SQL SELECT synthetic_private_column FROM synthetic_private_table',
        '#0 /srv/fictitious/internal.php(123)',
        'synthetic_token=not-a-real-secret',
    ];

    Route::get('/__tests/institutional-error', function () use ($status, $headers, $internalDetails): never {
        $details = implode(' | ', $internalDetails);

        if ($status === 500) {
            throw new RuntimeException($details);
        }

        if ($status === 405) {
            throw new MethodNotAllowedHttpException(['POST', 'PUT'], $details);
        }

        throw new HttpException($status, $details, headers: $headers);
    });

    $response = $this->get('/__tests/institutional-error', ['Accept' => 'text/html'])
        ->assertStatus($status)
        ->assertHeader('Content-Type', 'text/html; charset=utf-8')
        ->assertDontSee($internalDetails, false);

    foreach ($headers as $name => $value) {
        $response->assertHeader($name, $value);
    }

    $document = new DOMDocument;
    expect($document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING))->toBeTrue();

    $xpath = new DOMXPath($document);
    expect($xpath->query('//title')->length)->toBe(1)
        ->and($xpath->evaluate('normalize-space(/html/head/title)'))->toBe($title.' - Comunidad Láser')
        ->and($xpath->evaluate('normalize-space(//main//h1)'))->toBe($title)
        ->and($xpath->evaluate('normalize-space(//p[@class="error-code"])'))->toBe((string) $status)
        ->and($xpath->evaluate('normalize-space(//p[@class="error-message"])'))->toBe($message)
        ->and($xpath->evaluate('normalize-space(//header/span)'))->toBe('Comunidad Láser')
        ->and($xpath->evaluate('string(//header/img/@src)'))->toBe(asset('images/comunidad-laser-simbolo.png'));

    $links = $xpath->query('//body//a');
    expect($links->length)->toBe(1)
        ->and(trim($links->item(0)->textContent))->toBe('Volver al inicio')
        ->and($links->item(0)->getAttribute('href'))->toBe(route('home'))
        ->and($xpath->query('//body//form')->length)->toBe(0);

    $icons = $xpath->query('/html/head/link[@rel="icon" or @rel="apple-touch-icon"]');
    expect($icons->length)->toBe(3);

    $iconReferences = [];
    foreach ($icons as $icon) {
        $iconReferences[] = explode('?v=', $icon->getAttribute('href'), 2)[0];
    }

    expect($iconReferences)->toEqualCanonicalizing([
        asset('favicon.ico'),
        asset('favicon-32x32.png'),
        asset('apple-touch-icon.png'),
    ]);
})->with([
    '401' => [401, 'Autenticación requerida.', 'Necesitás iniciar sesión para acceder a este recurso.'],
    '402' => [402, 'Se requiere un pago.', 'No se puede completar esta solicitud.'],
    '403' => [403, 'Acceso no autorizado.', 'No tenés los permisos necesarios para acceder a esta página.'],
    '404' => [404, 'Página no encontrada.', 'La página que estás buscando no está disponible.'],
    '419' => [419, 'La sesión ha expirado.', 'Volvé al inicio e intentá realizar la operación nuevamente.'],
    '429 con Retry-After' => [429, 'Demasiadas solicitudes.', 'Intentá nuevamente dentro de unos momentos.', ['Retry-After' => '60']],
    '500' => [500, 'Ocurrió un error inesperado.', 'No pudimos completar tu solicitud. Intentá nuevamente más tarde.'],
    '503 con Retry-After' => [503, 'Servicio temporalmente no disponible.', 'En este momento no podemos atender tu solicitud. Intentá nuevamente más tarde.', ['Retry-After' => '120']],
    '405 mediante 4xx con Allow' => [405, 'No se pudo completar la solicitud.', 'Volvé al inicio e intentá realizar la operación nuevamente.', ['Allow' => 'POST, PUT']],
    '502 mediante 5xx' => [502, 'No pudimos atender tu solicitud.', 'Intentá nuevamente más tarde.'],
]);

test('the exception handler keeps JSON status headers and body when JSON rendering applies', function (
    string $path,
    string $accept,
) {
    Route::get($path, function (): never {
        throw new HttpException(503, 'Servicio de prueba no disponible.', headers: ['Retry-After' => '120']);
    });

    $this->get($path, ['Accept' => $accept])
        ->assertStatus(503)
        ->assertHeader('Content-Type', 'application/json')
        ->assertHeader('Retry-After', '120')
        ->assertExactJson(['message' => 'Servicio de prueba no disponible.']);
})->with([
    'solicitud web que espera JSON' => ['/__tests/institutional-error', 'application/json'],
    'ruta API incluso si solicita HTML' => ['/api/__tests/institutional-error', 'text/html'],
]);
