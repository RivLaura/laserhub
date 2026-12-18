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

test('the forced light theme of the confirm screen is released when leaving it', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('password.confirm'))
        ->assertOk()
        ->assertSee("document.addEventListener('livewire:navigating'", false)
        ->assertSee('observer.disconnect();', false)
        ->assertSee("window.localStorage.getItem('flux.appearance')", false);
});

test('the authenticated layout does not inherit the forced light theme', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('const forceLight', false);
});
