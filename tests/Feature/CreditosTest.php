<?php

use App\Models\User;

test('credits are public and link back to the landing', function () {
    $this->get(route('creditos'))
        ->assertOk()
        ->assertSee('Créditos de imágenes')
        ->assertSee('Volver al inicio')
        ->assertSeeHtml('href="'.route('home').'"');
});

test('signed-in users can read the credits regardless of email verification', function (bool $verified) {
    $factory = User::factory();
    $user = ($verified ? $factory : $factory->unverified())->create();

    $this->actingAs($user)
        ->get(route('creditos'))
        ->assertOk()
        ->assertSee('Créditos de imágenes');
})->with([
    'verified' => [true],
    'unverified' => [false],
]);

test('the public attributions match the project credits register', function () {
    $response = $this->get(route('creditos'))
        ->assertOk()
        ->assertSeeInOrder([
            'Corte, grabado y marcado',
            'Grabado', 'Marcado', 'Corte', 'Corte y grabado',
            'Trece materiales base',
            'Madera', 'MDF', 'Cartón', 'Papel', 'Corcho', 'Acrílico', 'Goma',
            'Metal', 'Vidrio', 'Cerámica', 'Piedra', 'Cuero', 'Tela',
        ]);

    $registerPath = base_path('docs/CREDITOS.md');
    $register = file_get_contents($registerPath);
    expect($register)->toBeString();

    $rows = preg_grep('/^\| (Trabajos|Materiales) · /', explode("\n", $register));
    expect($rows)->toHaveCount(17);

    foreach ($rows as $row) {
        [$category, $published, $sourceCell, $author, $rightsCell, , , , , $changes] = array_map('trim', explode('|', trim($row, '|')));
        [, $label] = explode(' · ', $category, 2);

        expect(preg_match('/^\[([^\]]+)\]\(([^)]+)\)$/', $published, $file))->toBe(1);
        expect(preg_match('/^\[(.+)\]\((https?:\/\/.+)\)$/', $sourceCell, $source))->toBe(1);
        expect(preg_match('/^\[(.+)\]\((https?:\/\/.+)\)$/', $rightsCell, $rights))->toBe(1);

        $publicFile = public_path('images/landing/'.$file[1]);
        expect($publicFile)->toBeFile();
        expect(realpath(dirname($registerPath).'/'.$file[2]))->toBe(realpath($publicFile));

        $response->assertSeeInOrder([
            'src="'.e(asset('images/landing/'.$file[1])).'"',
            e($label).'</h3>',
            'href="'.e($source[2]).'"',
            e($source[1]).'</a>',
            '<dd>'.e($author).'</dd>',
            'href="'.e($rights[2]).'"',
            e($rights[1]).'</a>',
            '<dd>'.e($changes).'</dd>',
        ], false);
    }
});

test('the register stays in project documentation and its old public URL returns 404', function () {
    expect(base_path('docs/CREDITOS.md'))->toBeFile();
    expect(public_path('images/landing/CREDITOS.md'))->not->toBeFile();

    $this->get('/images/landing/CREDITOS.md')->assertNotFound();
});
