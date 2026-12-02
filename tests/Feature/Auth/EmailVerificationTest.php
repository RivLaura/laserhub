<?php

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Laravel\Fortify\Features;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\TransportInterface;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::emailVerification());
});

test('email verification screen can be rendered', function () {
    $user = User::factory()->unverified()->create();

    $response = $this->actingAs($user)->get(route('verification.notice'));

    $response->assertOk()
        ->assertSee('action="'.route('verification.send').'"', escape: false);
});

test('unverified users are redirected to the email verification prompt', function () {
    $user = User::factory()->unverified()->create();

    $response = $this->actingAs($user)->get(route('appearance.edit'));

    $response->assertRedirect(route('verification.notice'));
});

test('email can be verified', function () {
    $user = User::factory()->unverified()->create();

    Event::fake([Verified::class]);

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $response = $this->actingAs($user)->get($verificationUrl);

    $this->get($verificationUrl)
        ->assertRedirect(route('dashboard', absolute: false).'?verified=1');

    Event::assertDispatchedTimes(Verified::class, 1);

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
});

test('email is not verified with invalid hash', function () {
    $user = User::factory()->unverified()->create();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1('wrong-email')],
    );

    $this->actingAs($user)->get($verificationUrl)->assertForbidden();

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('already verified user visiting verification link is redirected without firing event again', function () {
    $user = User::factory()->create([
        'email_verified_at' => now(),
    ]);

    Event::fake([Verified::class]);

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $this->actingAs($user)->get($verificationUrl)
        ->assertRedirect(route('dashboard', absolute: false).'?verified=1');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    Event::assertNotDispatched(Verified::class);
});

test('verified users can access verified routes', function () {
    $user = User::factory()->create([
        'email_verified_at' => now(),
    ]);

    $response = $this->actingAs($user)->get(route('appearance.edit'));

    $response->assertOk();
});

test('verification email can be resent', function () {
    config([
        'mail.default' => 'array',
        'app.url' => 'http://localhost',
        'auth.verification.expire' => 23,
    ]);
    $this->freezeTime();
    $user = User::factory()->unverified()->create(['name' => 'Mica <Luz>']);

    $this->actingAs($user)->post(route('verification.send'))
        ->assertSessionHas('status', 'verification-link-sent');

    $message = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    $html = $message->getHtmlBody();
    $text = $message->getTextBody();
    expect($message->getAttachments())->toHaveCount(1);
    $logo = $message->getAttachments()[0];
    $mime = $message->getBody();

    expect($mime->getMediaSubtype())->toBe('related')
        ->and($mime->getParts()[0]->getMediaSubtype())->toBe('alternative')
        ->and($logo->getDisposition())->toBe('inline')
        ->and($logo->getContentType())->toBe('image/png')
        ->and($logo->getBody())->toBe(file_get_contents(public_path('images/comunidad-laser-simbolo.png')))
        ->and($html)->toContain('src="cid:'.$logo->getContentId().'"');

    $actionUrl = URL::temporarySignedRoute('verification.verify', now()->addMinutes(23), [
        'id' => $user->id,
        'hash' => sha1($user->email),
    ]);

    expect($message->getSubject())->toBe('Comunidad Láser | Verificá tu correo electrónico')
        ->and($html)->toContain('¡Hola, Mica &lt;Luz&gt;!', '#3156A3', '#8050C7')
        ->not->toContain('data:image/', '¡Hola, Mica <Luz>!')
        ->and(substr_count($html, 'href="'.e($actionUrl).'"'))->toBe(2)
        ->and($text)->toContain('¡Hola, Mica <Luz>!', $actionUrl);

    foreach ([$html, $text] as $body) {
        expect($body)->toContain(
            'Verificá tu correo electrónico',
            'Un paso más para participar en nuestra comunidad.',
            'Tu seguridad es importante',
            'Experiencias que se comparten. Conocimiento que evoluciona.',
            'Verificar mi correo',
            'una validez de 23 minutos.',
            'Si no solicitaste la creación de esta cuenta, podés ignorar el mensaje.',
            'Equipo de Comunidad Láser.',
            'Este mensaje fue generado automáticamente por Comunidad Láser.',
        );
    }

    $this->get($actionUrl)->assertRedirect();
    expect($user->refresh()->hasVerifiedEmail())->toBeTrue();
});

test('verification email is not resent to verified users', function () {
    $user = User::factory()->create([
        'email_verified_at' => now(),
    ]);

    Notification::fake();

    $this->actingAs($user)->post(route('verification.send'));

    Notification::assertNothingSent();
});

test('unverified users can access the dashboard', function () {
    $user = User::factory()->unverified()->create();

    // RF04: el dashboard exige auth, no verified.
    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertOk();
});

test('unverified users cannot access security settings', function () {
    $user = User::factory()->unverified()->create();

    $response = $this->actingAs($user)->get(route('security.edit'));

    $response->assertRedirect(route('verification.notice'));
});

test('unverified users can access profile settings', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->get(route('profile.edit'))
        ->assertOk();
});

test('altered or expired verification links are rejected', function (string $scenario) {
    $this->freezeTime();
    $user = User::factory()->unverified()->create();
    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinute(),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    if ($scenario === 'altered') {
        $verificationUrl .= '&altered=1';
    } else {
        $this->travel(2)->minutes();
    }

    $this->actingAs($user)->get($verificationUrl)->assertForbidden();

    expect($user->refresh()->hasVerifiedEmail())->toBeFalse();
})->with(['altered', 'expired']);

test('verification notice and profile share the resend limit without blocking link verification', function () {
    $this->freezeTime();
    $user = User::factory()->unverified()->create();
    Notification::fake();
    $this->actingAs($user);

    $profile = Livewire::test('pages::settings.profile');

    for ($attempt = 0; $attempt < 3; $attempt++) {
        $this->from(route('verification.notice'))->post(route('verification.send'))
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('status', 'verification-link-sent');

        $profile->call('resendVerificationNotification')
            ->assertNotDispatched('toast-show');
    }

    $profile->call('resendVerificationNotification')
        ->assertDispatched('toast-show', slots: ['text' => 'Alcanzaste el límite de reenvíos. Volvé a intentarlo en un minuto.']);

    $this->from(route('verification.notice'))->post(route('verification.send'))->assertTooManyRequests();

    Notification::assertSentToTimes($user, VerifyEmail::class, 6);

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addHour(),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $this->get($verificationUrl)
        ->assertRedirect(route('dashboard', absolute: false).'?verified=1');

    expect($user->refresh()->hasVerifiedEmail())->toBeTrue();
});

test('guests cannot request a verification email', function () {
    Notification::fake();

    $this->post(route('verification.send'))->assertRedirect(route('login'));

    Notification::assertNothingSent();
});

test('SMTP failures in Fortify resend show a retry message', function () {
    $origin = 'verification.notice';
    $user = User::factory()->unverified()->create();
    $transport = Mockery::mock(TransportInterface::class);
    $transport->shouldReceive('send')->once()->andThrow(new TransportException('sensitive SMTP diagnostic'));
    Mail::mailer()->setSymfonyTransport($transport);

    $this->actingAs($user)->from(route($origin))->post(route('verification.send'))
        ->assertRedirect(route($origin))
        ->assertSessionHas('status', User::VERIFICATION_MAIL_FAILED);

    $this->get(route($origin))
        ->assertSee('No pudimos enviar el correo de verificación.')
        ->assertDontSee('sensitive SMTP diagnostic');

    expect($user->refresh()->hasVerifiedEmail())->toBeFalse();
});

test('unverified users can resend the verification email from Livewire', function () {
    $user = User::factory()->unverified()->create();
    Notification::fake();

    Livewire::actingAs($user)->test('pages::settings.profile')
        ->call('resendVerificationNotification')
        ->assertSee('Te enviamos un nuevo enlace de verificación a tu correo electrónico.');

    $notification = Notification::sent($user, VerifyEmail::class)->sole();
    $message = $notification->toMail($user);

    expect($message->subject)->toBe('Comunidad Láser | Verificá tu correo electrónico')
        ->and((string) $message->render())->toContain('Verificá tu correo electrónico')
        ->and($message->actionText)->toBe('Verificar mi correo');
});

test('verified users cannot resend a verification email from Livewire', function () {
    $user = User::factory()->create();
    Notification::fake();

    Livewire::actingAs($user)->test('pages::settings.profile')
        ->call('resendVerificationNotification')
        ->assertRedirect(route('dashboard', absolute: false));

    Notification::assertNothingSent();
});

test('SMTP failures in Livewire resend show a safe retry notice and preserve unverified status', function () {
    $user = User::factory()->unverified()->create();
    $transport = Mockery::mock(TransportInterface::class);
    $transport->shouldReceive('send')->once()->andThrow(new TransportException('sensitive SMTP diagnostic'));
    Mail::mailer()->setSymfonyTransport($transport);

    Livewire::actingAs($user)->test('pages::settings.profile')
        ->call('resendVerificationNotification')
        ->assertDispatched('toast-show', slots: ['text' => 'No pudimos enviar el correo de verificación. Volvé a solicitarlo en unos minutos.'])
        ->assertDontSee('Te enviamos un nuevo enlace de verificación a tu correo electrónico.');

    expect($user->refresh()->hasVerifiedEmail())->toBeFalse();
});
