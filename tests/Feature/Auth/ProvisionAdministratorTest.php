<?php

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->app->instance('env', 'staging');

    config([
        'app.debug' => false,
        'app.url' => 'https://comunidad-laser.test',
        'auth.admin_provisioning_enabled' => true,
        'mail.default' => 'smtp',
        'mail.mailers.smtp.host' => 'smtp.example.test',
        'mail.mailers.smtp.scheme' => 'smtp',
        'mail.mailers.smtp.require_tls' => true,
        'mail.mailers.smtp.url' => null,
    ]);

    Notification::fake();
});

test('provisions an unverified administrator who can reset their password and verify their email', function () {
    $this->seed(RolePermissionSeeder::class);
    $email = 'admin@example.test';

    expect(Artisan::call('admin:provision', ['email' => ' ADMIN@EXAMPLE.TEST ']))->toBe(0);
    $output = trim(Artisan::output());
    $user = User::where('email', $email)->sole();
    $reset = Notification::sent($user, ResetPasswordNotification::class)->sole();
    $storedToken = DB::table('password_reset_tokens')->where('email', $email)->value('token');

    expect($output)->toBe('Cuenta administradora creada. Se solicitó el envío del correo para configurar su contraseña.');
    expect($user->getRoleNames()->all())->toBe(['administrador']);
    expect($user->hasVerifiedEmail())->toBeFalse();
    expect(Hash::needsRehash($user->getRawOriginal('password')))->toBeFalse();
    expect(Hash::check($reset->token, $storedToken))->toBeTrue();
    Notification::assertCount(1);
    $message = $reset->toMail($user);
    expect((string) $message->render())->toContain('para establecer o restablecer la contraseña');
    $this->get($message->actionUrl)->assertOk();

    $this->app->instance('env', 'testing');
    $password = 'A different password for the fixture 7!';
    $this->post(route('password.update'), [
        'email' => $email,
        'token' => $reset->token,
        'password' => $password,
        'password_confirmation' => $password,
    ])->assertSessionHasNoErrors()->assertRedirect(route('login', absolute: false));

    $this->post(route('login.store'), [
        'email' => $email,
        'password' => $password,
    ])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($user);

    $this->postJson(route('admin.categories.store'), [])->assertForbidden();

    $this->get(URL::temporarySignedRoute('verification.verify', now()->addMinutes(5), [
        'id' => $user->id,
        'hash' => sha1($email),
    ]))->assertRedirect();

    expect($user->refresh()->hasVerifiedEmail())->toBeTrue();
    $this->postJson(route('admin.categories.store'), [])->assertUnprocessable();
});

test('leaves an existing administrator unchanged on repeated execution', function () {
    $this->seed(RolePermissionSeeder::class);
    $user = User::factory()->create()->assignRole('administrador');
    $attributes = $user->refresh()->getAttributes();

    $this->artisan('admin:provision', ['email' => $user->email])
        ->expectsOutput('La cuenta ya es administradora.')
        ->assertSuccessful();

    $this->assertDatabaseCount('users', 1);
    expect($user->refresh()->getAttributes())->toEqual($attributes);
    expect($user->getRoleNames()->all())->toBe(['administrador']);
    Notification::assertNothingSent();
});

test('rejects an existing ordinary account without elevating privileges', function (?string $role) {
    $this->seed(RolePermissionSeeder::class);
    $user = User::factory()->unverified()->create(['email' => 'Existing@example.test']);
    if ($role !== null) {
        $user->assignRole($role);
    }
    $attributes = $user->refresh()->getAttributes();

    $this->artisan('admin:provision', ['email' => 'existing@example.test'])
        ->expectsOutput('El correo corresponde a una cuenta existente o ambigua.')
        ->assertFailed();

    $this->assertDatabaseCount('users', 1);
    expect($user->refresh()->getAttributes())->toEqual($attributes);
    expect($user->getRoleNames()->all())->toBe($role === null ? [] : [$role]);
    Notification::assertNothingSent();
})->with(['ordinary' => ['usuario'], 'without role' => [null]]);

test('rejects an administrator with an additional role without changing the account', function () {
    $this->seed(RolePermissionSeeder::class);
    $additionalRole = Role::findOrCreate('auditor', 'web');
    $user = User::factory()->create()->assignRole('administrador', $additionalRole);
    $attributes = $user->refresh()->getAttributes();
    $roleIds = $user->roles->modelKeys();

    $this->artisan('admin:provision', ['email' => $user->email])
        ->expectsOutput('El correo corresponde a una cuenta existente o ambigua.')
        ->assertFailed();

    $this->assertDatabaseCount('users', 1);
    expect($user->refresh()->getAttributes())->toEqual($attributes);
    $this->assertEqualsCanonicalizing($roleIds, $user->roles->modelKeys());
    Notification::assertNothingSent();
});

test('handles a competing registration that wins the unique email constraint', function () {
    $this->seed(RolePermissionSeeder::class);
    $email = 'race@example.test';
    $database = DB::getFacadeRoot();

    $databaseWithCompetingRegistration = Mockery::mock($database);
    $databaseWithCompetingRegistration->shouldReceive('transaction')->once()->andReturnUsing(function (Closure $operation) use ($database, $email) {
        User::factory()->unverified()->create(['email' => $email])->assignRole('usuario');

        return $database->transaction($operation);
    });

    DB::swap($databaseWithCompetingRegistration);
    try {
        $status = Artisan::call('admin:provision', ['email' => $email]);
    } finally {
        DB::swap($database);
    }

    expect($status)->toBe(1);
    expect(trim(Artisan::output()))->toBe('El correo corresponde a una cuenta existente o ambigua.');
    $this->assertDatabaseCount('users', 1);
    expect(User::sole()->getRoleNames()->all())->toBe(['usuario']);
    Notification::assertNothingSent();
});

test('requires the administrator role for the web guard', function () {
    Role::create(['name' => 'administrador', 'guard_name' => 'api']);

    $this->artisan('admin:provision', ['email' => 'admin@example.test'])
        ->expectsOutput('Falta el rol administrador del guard web.')
        ->assertFailed();

    $this->assertDatabaseEmpty('users');
    $this->assertDatabaseCount('roles', 1);
    Notification::assertNothingSent();
});

test('rolls back the account and the role when provisioning fails inside the transaction', function () {
    $this->seed(RolePermissionSeeder::class);
    config(['permission.events_enabled' => true]);
    Event::listen(RoleAttachedEvent::class, function (): never {
        throw new RuntimeException('Internal diagnostic');
    });

    expect(Artisan::call('admin:provision', ['email' => 'admin@example.test']))->toBe(1);
    expect(trim(Artisan::output()))->toBe('No se pudo provisionar la cuenta. Revisá la disponibilidad de la base de datos y del rol.');

    $this->assertDatabaseEmpty('users');
    $this->assertDatabaseEmpty('model_has_roles');
    Notification::assertNothingSent();
});

test('rejects provisioning outside the enabled operations environment', function (string $environment, bool $enabled, bool $debug) {
    $this->app->instance('env', $environment);
    config(['auth.admin_provisioning_enabled' => $enabled, 'app.debug' => $debug]);

    $this->artisan('admin:provision', ['email' => 'admin@example.test'])
        ->expectsOutput('La provisión administrativa no está habilitada en este entorno.')
        ->assertFailed();

    $this->assertDatabaseEmpty('users');
    Notification::assertNothingSent();
})->with([
    'disabled' => ['production', false, false],
    'local' => ['local', true, false],
    'debug' => ['production', true, true],
]);

test('rejects an invalid email without echoing the input', function () {
    expect(Artisan::call('admin:provision', ['email' => 'invalid-email']))->toBe(1);
    expect(trim(Artisan::output()))->toBe('Ingresá un correo electrónico válido.');
    $this->assertDatabaseEmpty('users');
    Notification::assertNothingSent();
});

test('rejects insecure delivery before writing a user or a reset token', function (array $configuration) {
    config($configuration);

    $this->artisan('admin:provision', ['email' => 'admin@example.test'])
        ->expectsOutput('La provisión requiere recuperación de contraseña por HTTPS y un transporte SMTP directo con TLS.')
        ->assertFailed();

    $this->assertDatabaseEmpty('users');
    $this->assertDatabaseEmpty('password_reset_tokens');
    Notification::assertNothingSent();
})->with([
    'log' => [['mail.default' => 'log']],
    'array' => [['mail.default' => 'array']],
    'failover' => [['mail.default' => 'failover']],
    'smtp without TLS' => [['mail.mailers.smtp.require_tls' => false, 'mail.mailers.smtp.port' => 587]],
    'smtp without certificate verification' => [['mail.mailers.smtp.verify_peer' => false]],
    'smtp without host' => [['mail.mailers.smtp.host' => '']],
    'SMTP URL override' => [['mail.mailers.smtp.url' => 'smtp://smtp.example.test:587']],
    'HTTP app URL' => [['app.url' => 'http://comunidad-laser.test']],
]);

test('keeps a consistent account on mail failure and allows recovery through Fortify', function () {
    $this->seed(RolePermissionSeeder::class);
    Notification::swap(new ChannelManager($this->app));
    Event::listen(NotificationSending::class, function (NotificationSending $event): never {
        throw new RuntimeException('Transport diagnostic with token '.$event->notification->token);
    });
    $email = 'admin@example.test';

    expect(Artisan::call('admin:provision', ['email' => $email]))->toBe(1);
    expect(trim(Artisan::output()))->toBe('La cuenta administradora quedó creada. No se pudo confirmar el envío. Usá la recuperación de contraseña después de revisar el correo.');

    $user = User::where('email', $email)->sole();
    expect($user->getRoleNames()->all())->toBe(['administrador']);
    expect($user->hasVerifiedEmail())->toBeFalse();

    $this->app->instance('env', 'testing');
    Notification::fake();
    $this->travel(config('auth.passwords.users.throttle') + 1)->seconds();
    $this->post(route('password.request'), ['email' => $email])->assertSessionHas('status');
    Notification::assertSentToTimes($user, ResetPasswordNotification::class, 1);
});
