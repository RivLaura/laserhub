<?php

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Vite;
use Illuminate\Support\HtmlString;
use Mockery\MockInterface;

test('product pages render one institutional title and the versioned icon references', function (
    string $routeName,
    string $expectedTitle,
    ?string $actor = null,
    array $parameters = [],
) {
    $this->partialMock(Vite::class, function (MockInterface $vite): void {
        $vite->shouldReceive('__invoke', 'fonts')->andReturn(new HtmlString(''));
    });

    if ($actor === 'administrator') {
        $this->seed(RolePermissionSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('administrador'));
    } elseif ($actor === 'unverified') {
        $this->actingAs(User::factory()->unverified()->create());
    } elseif ($actor === 'verified') {
        $this->actingAs(User::factory()->create());
    }

    if ($routeName === 'security.edit') {
        $this->withSession(['auth.password_confirmed_at' => now()->unix()]);
    }

    $response = $this->get(route($routeName, $parameters))->assertOk();

    $document = new DOMDocument;
    expect($document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING))->toBeTrue();

    $titles = $document->getElementsByTagName('title');
    expect($titles->length)->toBe(1)
        ->and(trim($titles->item(0)->textContent))->toBe($expectedTitle);

    $xpath = new DOMXPath($document);
    $icons = $xpath->query('/html/head/link[@rel="icon" or @rel="apple-touch-icon"]');
    expect($icons->length)->toBe(3)
        ->and($xpath->query('//link[contains(@href, "favicon.svg")]')->length)->toBe(0);

    $expectedIcons = [
        'favicon.ico' => ['icon', '16x16 32x32 48x48', ''],
        'favicon-32x32.png' => ['icon', '32x32', 'image/png'],
        'apple-touch-icon.png' => ['apple-touch-icon', '180x180', ''],
    ];

    $references = [];
    foreach ($icons as $icon) {
        $references[$icon->getAttribute('href')] = [
            $icon->getAttribute('rel'),
            $icon->getAttribute('sizes'),
            $icon->getAttribute('type'),
        ];
    }

    foreach ($expectedIcons as $filename => $attributes) {
        $checksum = hash_file('sha256', public_path($filename));
        expect($checksum)->not->toBeFalse();
        $url = asset($filename).'?v='.substr($checksum, 0, 12);

        expect($references)->toHaveKey($url)
            ->and($references[$url])->toBe($attributes);
    }
})->with([
    'landing' => ['home', 'Comunidad Láser'],
    'créditos' => ['creditos', 'Créditos de imágenes - Comunidad Láser'],
    'inicio de sesión' => ['login', 'Iniciar sesión - Comunidad Láser'],
    'registro' => ['register', 'Registro - Comunidad Láser'],
    'solicitud de restablecimiento' => ['password.request', '¿Olvidaste tu contraseña? - Comunidad Láser'],
    'restablecimiento' => ['password.reset', 'Restablecer contraseña - Comunidad Láser', null, [
        'token' => 'token-ficticio-de-prueba',
        'email' => 'prueba@example.test',
    ]],
    'confirmación de contraseña' => ['password.confirm', 'Confirmar contraseña - Comunidad Láser', 'verified'],
    'dashboard' => ['dashboard', 'Inicio de la comunidad - Comunidad Láser', 'unverified'],
    'perfil' => ['profile.edit', 'Configuración del perfil - Comunidad Láser', 'unverified'],
    'seguridad' => ['security.edit', 'Configuración de seguridad - Comunidad Láser', 'verified'],
    'apariencia' => ['appearance.edit', 'Configuración de apariencia - Comunidad Láser', 'verified'],
    'administración' => ['administration.index', 'Panel administrativo - Comunidad Láser', 'administrator'],
]);

test('the title partial escapes dynamic text and only adds the brand when needed', function (
    ?string $pageTitle,
    string $expectedHtml,
) {
    $view = $this->view('partials.title', ['pageTitle' => $pageTitle]);

    expect(trim((string) $view))->toBe($expectedHtml);
})->with([
    'ausente' => [null, '<title>Comunidad Láser</title>'],
    'vacío' => ['   ', '<title>Comunidad Láser</title>'],
    'solo marca' => ['Comunidad Láser', '<title>Comunidad Láser</title>'],
    'marca incluida' => ['Grabado - Comunidad Láser', '<title>Grabado - Comunidad Láser</title>'],
    'texto dinámico' => ['</title><b>Prueba & datos</b>', '<title>&lt;/title&gt;&lt;b&gt;Prueba &amp; datos&lt;/b&gt; - Comunidad Láser</title>'],
]);
