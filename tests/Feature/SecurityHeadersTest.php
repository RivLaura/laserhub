<?php

use Illuminate\Support\Facades\Route;

test('las respuestas incluyen las cabeceras de seguridad', function () {
    $response = $this->get('/');

    $response->assertOk()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');

    expect($response->headers->get('Content-Security-Policy-Report-Only'))
        ->toContain("default-src 'self'", "object-src 'none'", "base-uri 'self'", "form-action 'self'")
        ->and($response->headers->has('Content-Security-Policy'))->toBeFalse();
});

test('las respuestas de error también incluyen las cabeceras de seguridad', function () {
    $this->get('/ruta-que-no-existe')
        ->assertNotFound()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});

test('el modo enforce envía la política que bloquea y agrega frame-ancestors', function () {
    config(['security.headers.csp_mode' => 'enforce']);

    $response = $this->get('/');

    expect($response->headers->get('Content-Security-Policy'))
        ->toContain("default-src 'self'", "frame-ancestors 'none'")
        ->and($response->headers->has('Content-Security-Policy-Report-Only'))->toBeFalse();
});

test('el modo off no envía política de contenido', function () {
    config(['security.headers.csp_mode' => 'off']);

    $response = $this->get('/');

    expect($response->headers->has('Content-Security-Policy'))->toBeFalse()
        ->and($response->headers->has('Content-Security-Policy-Report-Only'))->toBeFalse();
});

test('la dirección de informes se agrega a la política cuando está configurada', function () {
    config(['security.headers.csp_report_uri' => 'https://informes.example.test/csp']);

    expect($this->get('/')->headers->get('Content-Security-Policy-Report-Only'))
        ->toContain('report-uri https://informes.example.test/csp');
});

test('hsts solo se envía por https y cuando está habilitado', function () {
    config(['security.headers.hsts.enabled' => true]);

    $this->get('http://localhost/')->assertHeaderMissing('Strict-Transport-Security');
    $this->get('https://localhost/')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

    config(['security.headers.hsts.enabled' => false]);

    $this->get('https://localhost/')->assertHeaderMissing('Strict-Transport-Security');
});

test('las cabeceras se pueden apagar por configuración', function () {
    config(['security.headers.enabled' => false]);

    $this->get('/')->assertHeaderMissing('X-Frame-Options');
});

test('no se pisa una cabecera que la respuesta ya trae', function () {
    Route::get('/_sonda-seguridad', fn () => response('ok')->header('X-Frame-Options', 'SAMEORIGIN'));

    $this->get('/_sonda-seguridad')->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN');
});
