<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

beforeEach(function () {});

test('security settings page can be rendered', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'));

    $response->assertOk();
});

test('security settings page requires password confirmation when enabled', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->get(route('security.edit'));

    $response->assertRedirect(route('password.confirm'));
});

test('security settings page renders without two factor when feature is disabled', function () {
    config(['fortify.features' => []]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertOk()
        ->assertSee('Actualizar contraseña')
        ->assertDontSee('Manage your passkeys for passwordless sign-in')
        ->assertDontSee('Add a passkey to sign in without a password')
        ->assertDontSee('Two-factor authentication');
});

test('password can be updated', function () {
    $user = User::factory()->create([
        'password' => Hash::make('password'),
    ]);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => now()->timestamp]);

    $response = Livewire::test('pages::settings.security')
        ->set('current_password', 'password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('updatePassword');

    $response->assertHasNoErrors();

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
});

test('correct password must be provided to update password', function () {
    $user = User::factory()->create([
        'password' => Hash::make('password'),
    ]);

    $originalPassword = $user->getAuthPassword();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => now()->timestamp]);

    $response = Livewire::test('pages::settings.security')
        ->set('current_password', 'wrong-password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('updatePassword');

    $response->assertHasErrors(['current_password'])->assertSee('La contraseña es incorrecta.');

    expect($user->refresh()->getAuthPassword())->toBe($originalPassword);
});

test('password cannot be updated after the account loses email verification', function () {
    $user = User::factory()->create();
    $originalPassword = $user->getAuthPassword();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => now()->timestamp]);

    $component = Livewire::test('pages::settings.security');

    $user->forceFill(['email_verified_at' => null])->save();

    $component
        ->set('current_password', 'password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('updatePassword')
        ->assertForbidden();

    expect($user->refresh()->getAuthPassword())->toBe($originalPassword);
});

test('password cannot be updated without recent password confirmation', function (?int $confirmationAge) {
    config(['auth.password_timeout' => 60]);

    $user = User::factory()->create();
    $originalPassword = $user->getAuthPassword();

    $this->actingAs($user);

    if ($confirmationAge !== null) {
        $this->withSession(['auth.password_confirmed_at' => now()->subSeconds($confirmationAge)->timestamp]);
    }

    Livewire::test('pages::settings.security')
        ->set('current_password', 'password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('updatePassword')
        ->assertStatus(423);

    expect($user->refresh()->getAuthPassword())->toBe($originalPassword);
})->with([
    'missing confirmation' => [null],
    'expired confirmation' => [61],
]);
