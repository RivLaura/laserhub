<?php

use App\Models\Experience;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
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

// SCRUM-244: acceso a "Mis experiencias" según la habilidad viewOwnList (SCRUM-242).
// El 403 de la ruta al verificado sin permiso ya está en MyExperiencesIndexPageTest ('responde 403 al verificado sin experiences.update-own').

/** @return list<string> Los dos encabezados del layout: escritorio y móvil. */
function scrum244Headers(string $html): array
{
    preg_match_all('~<header\b[^>]*>.*?</header>~is', $html, $headers);

    return array_slice($headers[0], 0, 2);
}

it('ofrece Mis experiencias en el dashboard y en los dos menús al verificado con permiso', function () {
    $this->seed(RolePermissionSeeder::class);
    $user = User::factory()->create()->assignRole('usuario');

    $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();
    $href = 'href="'.route('my-experiences.index').'"';

    expect(substr_count($html, $href))->toBe(3)
        ->and($html)->toMatch('~data-dashboard-card="my-experiences"[^>]*>.*?'.preg_quote($href, '~').'~s');

    $headers = scrum244Headers($html);
    expect($headers)->toHaveCount(2);

    foreach ($headers as $header) {
        expect(substr_count($header, $href))->toBe(1);
    }
});

it('no ofrece el enlace a Mis experiencias sin la habilidad viewOwnList', function (string $profile) {
    $this->seed(RolePermissionSeeder::class);
    $user = match ($profile) {
        'no verificado con rol' => User::factory()->unverified()->create()->assignRole('usuario'),
        'verificado sin permiso' => User::factory()->create(),
    };

    $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();

    expect($html)->not->toContain('href="'.route('my-experiences.index').'"')
        ->and($html)->not->toContain('data-dashboard-card="my-experiences"')
        ->and($html)->toMatch('~<span\s+aria-disabled="true"[^>]*>\s*'.preg_quote(__('Mis experiencias'), '~').'\s*</span>~');
})->with(['no verificado con rol', 'verificado sin permiso']);

it('marca Mis experiencias como activo en el listado, el detalle y la edición, pero no en Publicar', function (string $page, ?string $current) {
    $this->seed(RolePermissionSeeder::class);
    $user = User::factory()->create()->assignRole('usuario');
    $experience = Experience::create(['user_id' => $user->id, 'status' => Experience::STATUS_PENDING]);
    $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => Material::firstOrCreate(['name' => 'MDF SCRUM-244'], ['active' => true])->id,
        'work_type_id' => WorkType::firstOrCreate(['name' => 'Grabado SCRUM-244'], ['active' => true])->id,
        'title' => 'Experiencia SCRUM-244',
        'description' => 'Descripción',
        'result' => 'Resultado',
    ]);

    $url = match ($page) {
        'create' => route('my-experiences.create'),
        'index' => route('my-experiences.index'),
        default => route('my-experiences.'.$page, ['experience' => $experience->id]),
    };

    $html = $this->actingAs($user)->get($url)->assertOk()->getContent();
    $href = preg_quote(route('my-experiences.index'), '~');

    foreach (scrum244Headers($html) as $header) {
        expect(preg_match_all('~<a\b[^>]*\bhref="'.$href.'"[^>]*>~i', $header, $links))->toBe(1);

        if ($current === null) {
            expect($links[0][0])->not->toContain('aria-current=');
        } else {
            expect($links[0][0])->toContain('aria-current="'.$current.'"');
        }
    }
})->with([
    'listado' => ['index', 'page'],
    'detalle' => ['show', 'location'],
    'edición' => ['edit', 'location'],
    'publicar' => ['create', null],
]);
