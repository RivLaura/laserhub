<?php

use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;

test('el registro limita los intentos por hora desde la misma ip', function () {
    $this->skipUnlessFortifyHas(Features::registration());

    config(['security.throttle.register_per_hour' => 3]);

    foreach (range(1, 3) as $attempt) {
        $this->post(route('register.store'), [])->assertStatus(302);
    }

    $this->post(route('register.store'), [])
        ->assertStatus(429)
        ->assertHeader('Retry-After');
});

test('el limite de registro no afecta a otras rutas', function () {
    config(['security.throttle.register_per_hour' => 1]);

    $this->post(route('register.store'), [])->assertStatus(302);

    $this->get(route('register'))->assertOk();
    $this->get('/')->assertOk();
});

test('la recuperacion de contraseña limita los intentos por ip', function () {
    $this->skipUnlessFortifyHas(Features::resetPasswords());
    Notification::fake();

    config([
        'security.throttle.password_email_per_hour' => 2,
        'security.throttle.password_email_per_address_per_hour' => 50,
    ]);

    foreach (['uno@example.test', 'dos@example.test'] as $email) {
        $this->post(route('password.email'), ['email' => $email])->assertStatus(302);
    }

    $this->post(route('password.email'), ['email' => 'tres@example.test'])->assertStatus(429);
});

test('la recuperacion de contraseña limita los intentos por direccion de correo', function () {
    $this->skipUnlessFortifyHas(Features::resetPasswords());
    Notification::fake();

    config([
        'security.throttle.password_email_per_hour' => 50,
        'security.throttle.password_email_per_address_per_hour' => 2,
    ]);

    $user = User::factory()->create();

    foreach (range(1, 2) as $attempt) {
        $this->post(route('password.email'), ['email' => $user->email])->assertStatus(302);
    }

    $this->post(route('password.email'), ['email' => strtoupper($user->email)])->assertStatus(429);

    // Otra dirección sigue disponible.
    $this->post(route('password.email'), ['email' => 'otra@example.test'])->assertStatus(302);
});
