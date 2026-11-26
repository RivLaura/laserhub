<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::resetPasswords());
});

test('reset password link screen can be rendered', function () {
    $response = $this->get(route('password.request'));

    $response->assertOk()->assertSee('¿Olvidaste tu contraseña?');
});

test('reset password link can be requested', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.request'), ['email' => $user->email])
        ->assertSessionHas('status', 'Te enviamos por correo electrónico un enlace para restablecer tu contraseña.');

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
        $message = $notification->toMail($user);
        $expiration = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        expect($message->subject)->toBe('Restablecé tu contraseña')
            ->and($message->actionText)->toBe('Restablecer contraseña')
            ->and((string) $message->render())->toContain(
                'se solicitó restablecer la contraseña de tu cuenta.',
                "Este enlace para restablecer la contraseña vence en {$expiration} minutos.",
                'Saludos,',
                'copiá y pegá el siguiente enlace en tu navegador:',
            );

        return true;
    });
});

test('reset password screen can be rendered', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.request'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
        $response = $this->get(route('password.reset', $notification->token));

        $response->assertOk();

        return true;
    });
});

test('password can be reset with valid token', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.request'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
        $response = $this->post(route('password.update'), [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Tu contraseña se restableció correctamente.')
            ->assertRedirect(route('login', absolute: false));

        return true;
    });
});
