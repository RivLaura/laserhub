<?php

use App\Models\User;

test('returns a successful response', function () {
    $this->get(route('home'))->assertOk();
});

test('the public landing presents the platform and links guests to their account actions', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSeeInOrder([
            'Dejá de quemar material en pruebas.',
            'Todo lo que necesitás para repetir un trabajo',
            'Cómo funciona',
            'Conocimiento conectado a tus consultas.',
            'Lo que se hace con un láser',
            'Trece materiales base',
            'Quiénes somos',
            'Preguntas frecuentes',
            'Tu próxima prueba puede ahorrarle material a otro taller.',
        ])
        ->assertSeeHtml('href="'.route('register').'"')
        ->assertSeeHtml('href="'.route('login').'"')
        ->assertDontSeeHtml('href="'.route('dashboard').'"')
        ->assertSee('antes de verificar tu correo')
        ->assertSee('Verificá tu correo electrónico para publicar experiencias y acceder al asistente')
        ->assertSee('sujeto a la disponibilidad del servicio')
        ->assertDontSee('Próximamente')
        ->assertDontSeeHtml('<form')
        ->assertDontSeeHtml('wire:submit');
});

test('the landing links signed-in members to the dashboard regardless of email verification', function (bool $verified) {
    $factory = User::factory();
    $user = ($verified ? $factory : $factory->unverified())->create();

    $this->actingAs($user)
        ->get(route('home'))
        ->assertOk()
        ->assertSee('Ir al panel')
        ->assertSeeHtml('href="'.route('dashboard').'"')
        ->assertDontSeeHtml('href="'.route('register').'"')
        ->assertDontSeeHtml('href="'.route('login').'"')
        ->assertDontSee('Crear una cuenta')
        ->assertDontSeeHtml('<form');
})->with([
    'verified' => [true],
    'unverified' => [false],
]);

test('the landing publishes its illustrative galleries and credits as local resources', function () {
    $response = $this->get(route('home'))
        ->assertOk()
        ->assertSee('Créditos de imágenes')
        ->assertSeeHtml('href="'.route('creditos').'"')
        ->assertSeeHtml('src="'.asset('images/comunidad-laser-simbolo.png').'"')
        ->assertSeeHtml('src="'.asset('images/maquina-laser-comunidad.png').'"')
        ->assertSeeInOrder(['Grabado', 'Marcado', 'Corte', 'Corte y grabado'])
        ->assertSeeInOrder([
            'Madera', 'MDF', 'Cartón', 'Papel', 'Corcho', 'Acrílico', 'Goma',
            'Metal', 'Vidrio', 'Cerámica', 'Piedra', 'Cuero', 'Tela',
        ])
        ->assertSee('La inclusión de un material no implica compatibilidad universal con todas las tecnologías láser.');

    $galleries = [
        'trabajos' => ['grabado', 'marcado', 'corte', 'corte-y-grabado'],
        'materiales' => [
            'madera', 'mdf', 'carton', 'papel', 'corcho', 'acrilico', 'goma',
            'metal', 'vidrio', 'ceramica', 'piedra', 'cuero', 'tela',
        ],
    ];

    foreach ($galleries as $section => $images) {
        foreach ($images as $image) {
            $path = "images/landing/{$section}/{$image}.webp";

            expect(public_path($path))->toBeFile();
            $response->assertSeeHtml('src="'.asset($path).'"');
        }
    }

    expect(base_path('docs/CREDITOS.md'))->toBeFile();
});
