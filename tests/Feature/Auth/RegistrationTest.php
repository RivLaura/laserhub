<?php

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());

    $this->seed(RolePermissionSeeder::class);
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

    $user = User::where('email', 'test@example.com')->firstOrFail();

    expect($user->hasRole('usuario'))->toBeTrue()
        ->and($user->hasRole('administrador'))->toBeFalse()
        ->and($user->hasVerifiedEmail())->toBeFalse()
        ->and($user->can('admin.access'))->toBeFalse()
        ->and($user->can('experiences.moderate'))->toBeFalse();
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

test('users cannot assign themselves administrative roles during registration', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'John',
        'last_name' => 'Doe',
        'email' => 'admin-attempt@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'role' => 'administrador',
        'roles' => ['administrador'],
        'permissions' => ['admin.access'],
        'email_verified_at' => now()->toDateTimeString(),
    ]);

    $response->assertSessionHasNoErrors();

    $user = User::where('email', 'admin-attempt@example.com')
        ->firstOrFail();

    expect($user->hasRole('usuario'))->toBeTrue()
        ->and($user->hasRole('administrador'))->toBeFalse()
        ->and($user->can('admin.access'))->toBeFalse()
        ->and($user->hasVerifiedEmail())->toBeFalse();
});

test('newly registered users can access the dashboard but not verified routes', function () {
    $this->post(route('register.store'), [
        'name' => 'John',
        'last_name' => 'Doe',
        'email' => 'unverified@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasNoErrors();

    $this->assertAuthenticated();

    // RF04: el dashboard exige auth, no verified.
    $this->get(route('dashboard'))
        ->assertOk();

    $this->get(route('security.edit'))
        ->assertRedirect(route('verification.notice'));
});
