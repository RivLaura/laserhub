<?php

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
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

it('ofrece los cuatro accesos a experiencias comunitarias al usuario no verificado', function () {
    $user = User::factory()->unverified()->create();

    $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();

    expect(substr_count($html, 'href="'.route('community.experiences.index').'"'))
        ->toBe(4);

    expect($html)->toContain('Explorar experiencias', 'Ver todas');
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
        route('community.experiences.index'),
        route('profile.edit'),
    ];

    expect(array_values(array_diff(array_unique($matches[1]), $allowed)))->toBe([]);
});

// SCRUM-78: acceso a "Publicar experiencia" según la política de creación.
it('ofrece Publicar experiencia al verificado con permiso de creación', function () {
    $this->seed(RolePermissionSeeder::class);

    $user = User::factory()->create();
    $user->assignRole('usuario');

    $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();

    expect($html)
        ->toContain('href="'.route('my-experiences.create').'"')
        ->toContain('Disponible');
});

it('oculta el enlace administrativo cuando falta algún requisito del área', function (string $profile) {
    $this->seed(RolePermissionSeeder::class);

    if ($profile === 'administrador sin verificar') {
        $actor = User::factory()->unverified()->create()->assignRole('administrador');
    } else {
        $actor = User::factory()->create();

        if ($profile === 'administrador sin área') {
            $actor->assignRole('administrador');
            Role::findByName('administrador')->revokePermissionTo('admin.access');
        } else {
            $actor->givePermissionTo('admin.access');
        }
    }

    $this->actingAs($actor)->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('href="'.route('administration.index').'"', false)
        ->assertDontSeeText(__('administration.navigation'));
})->with(['administrador sin verificar', 'administrador sin área', 'permiso sin rol']);

it('muestra un acceso administrativo por menú con la ubicación activa correspondiente', function (string $routeName, ?string $current) {
    $this->seed(RolePermissionSeeder::class);
    $actor = User::factory()->create()->assignRole('administrador');
    $html = $this->actingAs($actor)->get(route($routeName))->assertOk()->getContent();
    $headerCount = preg_match_all('~<header\b[^>]*>.*?</header>~is', $html, $headers);
    expect($headerCount)->toBeGreaterThanOrEqual(2);

    $href = preg_quote(route('administration.index'), '~');

    foreach (array_slice($headers[0], 0, 2) as $header) {
        $linkCount = preg_match_all('~<a\b[^>]*\bhref="'.$href.'"[^>]*>~i', $header, $links);
        expect($linkCount)->toBe(1)
            ->and($header)->toContain('href="'.route('dashboard').'"')
            ->and($header)->toContain('href="'.route('community.experiences.index').'"')
            ->and($header)->toContain('href="'.route('my-experiences.create').'"');

        if ($current === null) {
            expect($links[0][0])->not->toContain('aria-current=');
        } else {
            expect($links[0][0])->toContain('aria-current="'.$current.'"');
        }
    }
})->with([
    'inicio comunitario' => ['dashboard', null],
    'panel administrativo' => ['administration.index', 'page'],
    'listado de usuarios' => ['administration.users.index', 'location'],
    'gestión de categorías' => ['administration.categories.index', 'location'],
    'listado de experiencias' => ['administration.experiences.index', 'location'],
]);

it('no ofrece Publicar experiencia al no verificado aunque tenga el rol', function () {
    $this->seed(RolePermissionSeeder::class);

    $user = User::factory()->unverified()->create();
    $user->assignRole('usuario');

    $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();

    expect($html)
        ->not->toContain('href="'.route('my-experiences.create').'"')
        ->toContain('Requiere verificación');
});

it('no ofrece Publicar experiencia al verificado sin permiso', function () {
    $user = User::factory()->create();

    $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();

    expect($html)->not->toContain('href="'.route('my-experiences.create').'"');
});

it('ofrece Publicar experiencia al administrador verificado', function () {
    $this->seed(RolePermissionSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('administrador');

    $html = $this->actingAs($admin)->get(route('dashboard'))->assertOk()->getContent();

    expect($html)
        ->toContain('href="'.route('my-experiences.create').'"')
        ->toContain('Disponible');
});
