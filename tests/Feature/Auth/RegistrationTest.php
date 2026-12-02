<?php

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\TransportInterface;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());

    $this->seed(RolePermissionSeeder::class);
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk()
        ->assertSee('lang="es"', escape: false)
        ->assertSee('aria-label="Mostrar u ocultar la contraseña"', escape: false)
        ->assertSee('x-data="fluxInputViewable"', escape: false);
});

test('new users can register', function () {
    Notification::fake();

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

    $notification = Notification::sent($user, VerifyEmail::class)->sole();
    $message = $notification->toMail($user);

    expect($message->subject)->toBe('Comunidad Láser | Verificá tu correo electrónico')
        ->and((string) $message->render())->toContain('Verificá tu correo electrónico', '¡Hola, John!')
        ->and($message->actionText)->toBe('Verificar mi correo');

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

    $response->assertSessionHasErrors(['email' => 'El valor del campo correo electrónico ya está en uso.']);

    $this->assertGuest();
});

test('users cannot register with required fields missing', function () {
    $response = $this->post(route('register.store'), []);

    $response->assertSessionHasErrors([
        'name' => 'El campo nombre es obligatorio.',
        'last_name' => 'El campo apellido es obligatorio.',
        'email' => 'El campo correo electrónico es obligatorio.',
        'password' => 'El campo contraseña es obligatorio.',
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
        'email' => 'El campo correo electrónico debe ser una dirección de correo electrónico válida.',
        'password' => 'La confirmación del campo contraseña no coincide.',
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

test('registration survives an SMTP failure and the same account can request another email', function () {
    $transport = Mockery::mock(TransportInterface::class);
    $transport->shouldReceive('send')->once()->andThrow(new TransportException('sensitive SMTP diagnostic'));
    Mail::mailer()->setSymfonyTransport($transport);

    $this->post(route('register.store'), [
        'name' => 'John',
        'last_name' => 'Doe',
        'email' => 'smtp-failure@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect(route('verification.notice'))
        ->assertSessionHas('status', User::VERIFICATION_MAIL_FAILED);

    $user = User::where('email', 'smtp-failure@example.com')->sole();

    $this->assertAuthenticatedAs($user);
    expect($user->hasVerifiedEmail())->toBeFalse();

    $this->get(route('verification.notice'))
        ->assertSee('No pudimos enviar el correo de verificación.')
        ->assertDontSee('sensitive SMTP diagnostic');

    Notification::fake();

    $this->from(route('verification.notice'))->post(route('verification.send'))
        ->assertSessionHas('status', 'verification-link-sent');

    Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    $this->assertDatabaseCount('users', 1);
    expect($user->refresh()->hasVerifiedEmail())->toBeFalse();
});
