<?php

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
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
    config([
        'mail.default' => 'array',
        'app.url' => 'http://localhost',
        'auth.passwords.users.expire' => 37,
    ]);
    $user = User::factory()->create(['name' => 'Ana & Luz']);

    $this->post(route('password.request'), ['email' => $user->email])
        ->assertSessionHas('status', 'Te enviamos por correo electrónico un enlace para restablecer tu contraseña.');

    $message = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    $html = $message->getHtmlBody();
    $text = $message->getTextBody();
    expect($message->getAttachments())->toHaveCount(1);
    $logo = $message->getAttachments()[0];

    expect($logo->getDisposition())->toBe('inline')
        ->and($html)->toContain('src="cid:'.$logo->getContentId().'"')
        ->not->toContain('data:image/');

    preg_match_all('/href="([^"]+)"/', $html, $links);
    $actionUrl = html_entity_decode($links[1][0]);

    expect($message->getSubject())->toBe('Comunidad Láser | Restablecé tu contraseña')
        ->and($html)->toContain(
            'Establecé una nueva contraseña',
            '¡Hola, Ana &amp; Luz!',
            '#8050C7',
            'tu cuenta en Comunidad Láser.',
        )
        ->and($links[1])->toBe([e($actionUrl), e($actionUrl)]);

    foreach ([$html, $text] as $body) {
        expect($body)->toContain(
            'Recuperá el acceso a tu cuenta de forma segura.',
            'Tu seguridad es importante',
            'Experiencias que se comparten. Conocimiento que evoluciona.',
            'Restablecer contraseña',
            'una validez de 37 minutos.',
            'Tu contraseña permanecerá sin cambios.',
            'Equipo de Comunidad Láser.',
            'Este mensaje fue generado automáticamente por Comunidad Láser.',
        );
    }

    expect($text)->toContain('¡Hola, Ana & Luz!', $actionUrl);
    $this->get($actionUrl)->assertOk();
});

test('reset password screen can be rendered', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.request'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($user) {
        $url = $notification->toMail($user)->actionUrl;

        expect($url)->toBe(route('password.reset', ['token' => $notification->token, 'email' => $user->email]));
        $this->get($url)->assertOk();

        return true;
    });
});

test('password can be reset with valid token', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.request'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($user) {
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

test('password cannot be reset with an invalid, expired or already used token', function (string $scenario) {
    config(['auth.passwords.users.expire' => 9]);
    Notification::fake();
    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('status');

    $notification = Notification::sent($user, ResetPasswordNotification::class)->sole();
    $credentials = [
        'token' => $notification->token,
        'email' => $user->email,
        'password' => 'A new password 123!',
        'password_confirmation' => 'A new password 123!',
    ];

    if ($scenario === 'used') {
        $this->post(route('password.update'), $credentials)->assertSessionHasNoErrors();
        expect(Hash::check($credentials['password'], $user->refresh()->password))->toBeTrue();
    }

    if ($scenario === 'expired') {
        $this->travel(10)->minutes();
    }

    $currentHash = $user->refresh()->password;
    $this->post(route('password.update'), [
        ...$credentials,
        'token' => $scenario === 'invalid' ? 'invalid-token' : $credentials['token'],
        'password' => 'Another password 456!',
        'password_confirmation' => 'Another password 456!',
    ])->assertSessionHasErrors('email');

    expect($user->refresh()->password)->toBe($currentHash);
})->with(['invalid', 'expired', 'used']);
