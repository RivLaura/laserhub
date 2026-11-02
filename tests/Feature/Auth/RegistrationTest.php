<?php

use App\Models\User;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'John',
        'last_name' => 'Doe',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
});

test('users cannot register with a duplicated email', function () {
    User::factory()->create([
        'email' => 'test@example.com',
    ]);

    $response = $this->post(route('register.store'), [
        'name' => 'John',
        'last_name' => 'Doe',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('users cannot register with required fields missing', function () {
    $response = $this->post(route('register.store'), []);

    $response->assertSessionHasErrors([
        'name',
        'last_name',
        'email',
        'password',
    ]);

    $this->assertGuest();
});

test('users cannot register with invalid data', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'John',
        'last_name' => 'Doe',
        'email' => 'invalid-email',
        'password' => 'password',
        'password_confirmation' => 'different-password',
    ]);

    $response->assertSessionHasErrors([
        'email',
        'password',
    ]);

    $this->assertGuest();
});
