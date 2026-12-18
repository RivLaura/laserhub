<?php

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

test('crea los cuatro perfiles con contraseñas aleatorias si falta la configuración y sin enviar correos', function () {
    config(['demo.admin_password' => null, 'demo.user_password' => '']);
    $this->seed(RolePermissionSeeder::class);
    Mail::fake();
    Notification::fake();

    $exitCode = Artisan::call('db:seed', ['--class' => UserSeeder::class]);
    $output = Artisan::output();

    expect($exitCode)->toBe(0);
    $this->assertDatabaseCount('users', 4);

    $profiles = [
        'valeria.molina@comunidad-laser.test' => ['Valeria', 'Molina', 'administrador', true],
        'lucia.benitez@comunidad-laser.test' => ['Lucía', 'Benítez', 'usuario', true],
        'martin.aguirre@comunidad-laser.test' => ['Martín', 'Aguirre', 'usuario', true],
        'camila.rios@comunidad-laser.test' => ['Camila', 'Ríos', 'usuario', false],
    ];

    $passwords = [];

    foreach ($profiles as $email => [$name, $lastName, $role, $verified]) {
        $user = User::where('email', $email)->firstOrFail();
        $credentialPattern = '/Contraseña local de '.preg_quote($email, '/').': ([a-zA-Z0-9]{24})/';

        expect(preg_match($credentialPattern, $output, $matches))->toBe(1);
        $passwords[] = $matches[1];

        expect($user->name)->toBe($name)
            ->and($user->last_name)->toBe($lastName)
            ->and($user->getRoleNames()->all())->toBe([$role])
            ->and($user->hasVerifiedEmail())->toBe($verified)
            ->and(Hash::check($matches[1], $user->password))->toBeTrue();
    }

    expect(array_unique($passwords))->toHaveCount(4);
    Mail::assertNothingOutgoing();
    Notification::assertNothingSent();
});

test('usa las contraseñas configuradas por perfil con hashing y sin imprimirlas', function () {
    $adminPassword = Str::random(32);
    $userPassword = Str::random(32);
    config(['demo.admin_password' => $adminPassword, 'demo.user_password' => $userPassword]);
    $this->seed(RolePermissionSeeder::class);

    $exitCode = Artisan::call('db:seed', ['--class' => UserSeeder::class]);
    $output = Artisan::output();

    expect($exitCode)->toBe(0)
        ->and(str_contains($output, $adminPassword))->toBeFalse()
        ->and(str_contains($output, $userPassword))->toBeFalse()
        ->and(str_contains($output, 'Contraseña local de'))->toBeFalse();

    foreach ([
        UserSeeder::ADMIN_EMAIL => $adminPassword,
        UserSeeder::FIRST_AUTHOR_EMAIL => $userPassword,
        UserSeeder::SECOND_AUTHOR_EMAIL => $userPassword,
        UserSeeder::UNVERIFIED_EMAIL => $userPassword,
    ] as $email => $expectedPassword) {
        $user = User::where('email', $email)->firstOrFail();

        expect(Hash::check($expectedPassword, $user->password))->toBeTrue();
    }
});

test('conserva los perfiles y las contraseñas cuando se repite la carga', function () {
    config(['demo.admin_password' => Str::random(32), 'demo.user_password' => Str::random(32)]);
    $this->seed([RolePermissionSeeder::class, UserSeeder::class]);
    $author = User::where('email', UserSeeder::FIRST_AUTHOR_EMAIL)->firstOrFail();
    $author->update(['name' => 'Lucía Belén']);
    $accountsBefore = User::orderBy('id')->get()->map->getRawOriginal()->all();
    config(['demo.admin_password' => Str::random(32), 'demo.user_password' => Str::random(32)]);

    Artisan::call('db:seed', ['--class' => UserSeeder::class]);

    expect(User::orderBy('id')->get()->map->getRawOriginal()->all())->toBe($accountsBefore)
        ->and(Artisan::output())->not->toContain('Contraseña local de');
    $this->assertDatabaseCount('model_has_roles', 4);
});

test('conserva una cuenta preexistente con el correo del administrador sin elevar sus permisos', function () {
    $this->seed(RolePermissionSeeder::class);
    $existing = User::factory()->unverified()->create(['email' => UserSeeder::ADMIN_EMAIL]);
    $existing->assignRole('usuario');
    $original = $existing->refresh()->getRawOriginal();

    $this->seed(UserSeeder::class);

    expect($existing->refresh()->getRawOriginal())->toBe($original)
        ->and($existing->getRoleNames()->all())->toBe(['usuario']);
    $this->assertDatabaseCount('users', 4);
});

test('omite la carga fuera de local y testing incluso con la opción force', function (string $environment) {
    $this->app->detectEnvironment(fn (): string => $environment);

    $this->artisan('db:seed', ['--class' => UserSeeder::class, '--force' => true])
        ->expectsOutputToContain('UserSeeder solo se ejecuta en local o testing.')
        ->assertSuccessful();

    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('model_has_roles', 0);
})->with(['production', 'staging']);
