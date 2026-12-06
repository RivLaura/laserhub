<?php

use App\Models\User;

test('confirm password screen can be rendered', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('password.confirm'));

    $response->assertOk();
});

test('an incorrect password does not confirm the session', function () {
    $this->actingAs(User::factory()->create())
        ->from(route('password.confirm'))
        ->post(route('password.confirm.store'), ['password' => 'incorrect-password'])
        ->assertRedirect(route('password.confirm'))
        ->assertSessionHasErrors('password')
        ->assertSessionMissing('auth.password_confirmed_at');
});

test('a correct password confirms the session and redirects to the intended destination', function () {
    $this->freezeTime();

    $this->actingAs(User::factory()->create())
        ->withSession(['url.intended' => route('security.edit')])
        ->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertRedirect(route('security.edit'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('auth.password_confirmed_at', now()->unix());
});
