<?php

use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Users\RevokeOtherSessions;
use App\Models\User;
use Illuminate\Support\Facades\DB;

function insertSecuritySession(string $id, ?int $userId): void
{
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $userId,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'pruebas',
        'payload' => 'datos',
        'last_activity' => time(),
    ]);
}

beforeEach(function () {
    config(['session.driver' => 'database']);
});

test('se cierran todas las sesiones de la persona y se conservan las de otras', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    insertSecuritySession('sesion-a', $user->id);
    insertSecuritySession('sesion-b', $user->id);
    insertSecuritySession('sesion-otra', $other->id);

    $deleted = app(RevokeOtherSessions::class)->execute($user);

    expect($deleted)->toBe(2)
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $other->id)->count())->toBe(1);
});

test('se conserva la sesion actual cuando se indica', function () {
    $user = User::factory()->create();

    insertSecuritySession('sesion-actual', $user->id);
    insertSecuritySession('sesion-robada', $user->id);

    $deleted = app(RevokeOtherSessions::class)->execute($user, 'sesion-actual');

    expect($deleted)->toBe(1)
        ->and(DB::table('sessions')->where('id', 'sesion-actual')->exists())->toBeTrue()
        ->and(DB::table('sessions')->where('id', 'sesion-robada')->exists())->toBeFalse();
});

test('no hace nada si las sesiones no estan en la base de datos', function () {
    config(['session.driver' => 'array']);

    $user = User::factory()->create();
    insertSecuritySession('sesion-a', $user->id);

    expect(app(RevokeOtherSessions::class)->execute($user))->toBe(0)
        ->and(DB::table('sessions')->where('id', 'sesion-a')->exists())->toBeTrue();
});

test('restablecer la contraseña cierra las sesiones abiertas de la persona', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    insertSecuritySession('sesion-vieja', $user->id);
    insertSecuritySession('sesion-otra', $other->id);

    app(ResetUserPassword::class)->reset($user, [
        'password' => 'nueva-clave-segura-123',
        'password_confirmation' => 'nueva-clave-segura-123',
    ]);

    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $other->id)->count())->toBe(1);
});
