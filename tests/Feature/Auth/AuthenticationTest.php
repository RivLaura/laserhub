<?php

use App\Models\User;

test('login screen can be rendered', function () {
    $response = $this->get(route('login'));

    expect(app()->getLocale())->toBe('es')
        ->and(config('app.fallback_locale'))->toBe('es');

    $response->assertOk()
        ->assertSee('lang="es"', escape: false)
        ->assertSee('aria-label="Mostrar u ocultar la contraseña"', escape: false)
        ->assertSee('x-data="fluxInputViewable"', escape: false);
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertSessionHasErrors(['email' => 'Las credenciales ingresadas no son correctas.']);

    $this->assertGuest();
});

test('unregistered users cannot authenticate', function () {
    $response = $this->post(route('login.store'), [
        'email' => 'not-registered@example.com',
        'password' => 'password',
    ]);

    $response->assertSessionHasErrors(['email' => 'Las credenciales ingresadas no son correctas.']);

    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('home'));

    $this->assertGuest();

    $this->get(route('dashboard'))
        ->assertRedirect(route('login'));
});
