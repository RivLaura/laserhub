<?php

use App\Models\Experience;
use App\Models\Machine;
use App\Models\Software;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('experience_photos');
    $this->seed(RolePermissionSeeder::class);
    $this->administrator = User::factory()->create(['email' => 'admin@example.com'])->assignRole('administrador');
});

test('no carga nada si la demostración no está habilitada', function () {
    config(['demo.content_enabled' => false]);

    $this->artisan('demo:cargar-experiencias', ['moderador' => 'admin@example.com'])->assertFailed();

    expect(Experience::withTrashed()->count())->toBe(0);
});

test('rechaza un moderador que no es administrador', function () {
    config(['demo.content_enabled' => true]);
    User::factory()->create(['email' => 'comun@example.com'])->assignRole('usuario');

    $this->artisan('demo:cargar-experiencias', ['moderador' => 'comun@example.com'])->assertFailed();
    $this->artisan('demo:cargar-experiencias', ['moderador' => 'noexiste@example.com'])->assertFailed();

    expect(Experience::withTrashed()->count())->toBe(0)
        ->and(Machine::count())->toBe(0);
});

test('carga solo las 13 experiencias aprobadas con sus catálogos y cuentas autoras', function () {
    config(['demo.content_enabled' => true]);

    $this->artisan('demo:cargar-experiencias', ['moderador' => 'admin@example.com'])->assertSuccessful();

    expect(Experience::withTrashed()->count())->toBe(13)
        ->and(Experience::where('status', Experience::STATUS_APPROVED)->count())->toBe(13)
        ->and(Machine::count())->toBe(4)
        ->and(Software::count())->toBe(3);

    foreach (['lucia.benitez@comunidad-laser.test', 'martin.aguirre@comunidad-laser.test'] as $email) {
        $author = User::where('email', $email)->firstOrFail();

        expect($author->hasVerifiedEmail())->toBeTrue()
            ->and($author->hasRole('usuario', 'web'))->toBeTrue()
            ->and($author->hasRole('administrador', 'web'))->toBeFalse()
            ->and(Hash::check('password', $author->password))->toBeFalse();
    }

    expect(User::where('email', 'valeria.molina@comunidad-laser.test')->exists())->toBeFalse();
});

test('volver a ejecutarlo no duplica nada', function () {
    config(['demo.content_enabled' => true]);

    $this->artisan('demo:cargar-experiencias', ['moderador' => 'admin@example.com'])->assertSuccessful();
    $this->artisan('demo:cargar-experiencias', ['moderador' => 'admin@example.com'])->assertSuccessful();

    expect(Experience::withTrashed()->count())->toBe(13)
        ->and(User::count())->toBe(3);
});
