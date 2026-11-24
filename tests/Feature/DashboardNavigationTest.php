<?php

use App\Models\User;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

it('redirige al visitante al login al entrar al dashboard', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

it('permite al usuario no verificado entrar al dashboard', function () {
    $user = User::factory()->unverified()->create();
    $this->actingAs($user)->get(route('dashboard'))->assertOk();
});

it('muestra el aviso de verificación y el formulario de reenvío al no verificado', function () {
    $user = User::factory()->unverified()->create();
    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('verification.send'), false)
        ->assertSee('verificar', false);
});

it('presenta como no disponibles las opciones restringidas al no verificado', function () {
    $user = User::factory()->unverified()->create();
    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Requiere verificación');
});

it('no ofrece al no verificado enlaces a rutas de experiencias propias ni asistente IA', function () {
    $user = User::factory()->unverified()->create();
    $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();
    expect($html)
        ->not->toContain('href="'.route('experiences.own.index').'"')
        ->not->toContain('href="'.route('experiences.own.store').'"')
        ->not->toContain('aria-label="Asistente IA: próximamente"');
});

it('permite al usuario verificado entrar al dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('dashboard'))->assertOk();
});

it('no muestra el aviso ni el formulario de reenvío al verificado', function () {
    $user = User::factory()->create();
    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee(route('verification.send'), false);
});

it('conserva las tres tarjetas placeholder y el estado vacío', function () {
    $user = User::factory()->create();
    $html = $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->getContent();

    expect(substr_count($html, 'border-dashed'))
        ->toBe(3)
        ->and($html)
        ->toContain('Próximamente')
        ->and($html)
        ->toContain('Todavía no hay experiencias para mostrar.');
});

it('cambia el dashboard cuando el usuario pasa de no verificado a verificado', function () {
    $user = User::factory()->unverified()->create();
    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSee(route('verification.send'), false);

    $user->markEmailAsVerified();

    $this->actingAs($user->fresh())
        ->get(route('dashboard'))
        ->assertDontSee(route('verification.send'), false);
});

it('no trata a un usuario común como administrador', function () {
    $user = User::factory()->create();
    $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();
    expect(strtolower($html))->not->toContain('administración');
});

it('muestra Mis experiencias y Publicar experiencia como no disponibles al no verificado', function () {
    $user = User::factory()->unverified()->create();
    $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();

    expect($html)
        ->toContain('Mis experiencias')
        ->toContain('Publicar experiencia')
        ->toContain('aria-disabled="true"')
        ->toContain('title="Requiere verificación"')
        ->not->toContain('href="'.route('experiences.own.index').'"');
});

it('no muestra Requiere verificación al usuario verificado', function () {
    $user = User::factory()->create();
    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Requiere verificación');
});

it('no ofrece al administrador enlaces a rutas inexistentes', function () {
    Role::findOrCreate('administrador', 'web');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $admin = User::factory()->create();
    $admin->assignRole('administrador');

    $html = $this->actingAs($admin)->get(route('dashboard'))->assertOk()->getContent();

    preg_match_all('/<a\b[^>]*href="([^"]+)"/', $html, $matches);
    $allowed = [
        route('dashboard'),
        route('profile.edit'),
    ];

    expect(array_values(array_diff(array_unique($matches[1]), $allowed)))->toBe([]);
});
