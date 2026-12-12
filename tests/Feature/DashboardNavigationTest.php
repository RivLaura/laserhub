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
        ->assertSee('method="POST" action="'.route('verification.send').'"', false)
        ->assertSee('name="_token"', false)
        ->assertSeeText('Reenviar correo de verificación');
});

it('muestra el resultado del reenvío de verificación en el dashboard', function (string $status, string $message) {
    $this->actingAs(User::factory()->unverified()->create())
        ->withSession(['status' => $status])
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSeeText($message);
})->with([
    'enviado' => ['verification-link-sent', 'Enviamos un nuevo enlace de verificación a tu correo electrónico.'],
    'fallido' => [User::VERIFICATION_MAIL_FAILED, 'No pudimos enviar el correo de verificación.'],
]);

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
        ->not->toContain('id="assistant-widget"');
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

it('monta un solo explorador y muestra el estado vacío si no hay experiencias publicadas', function () {
    $html = $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSeeLivewire('pages::experiences.index')
        ->assertSeeText('Todavía no hay experiencias publicadas por la comunidad.')
        ->getContent();

    expect(substr_count($html, 'id="community-experiences-heading"'))->toBe(1)
        ->and($html)->not->toContain('Próximamente');
});

it('muestra experiencias publicadas reales y conserva el contexto al abrir el detalle', function () {
    $author = User::factory()->create();
    $material = Material::firstOrCreate(['name' => 'MDF'], ['active' => true]);
    $workType = WorkType::firstOrCreate(['name' => 'Grabado'], ['active' => true]);
    $experience = $author->experiences()->create(['status' => Experience::STATUS_APPROVED]);
    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Grabado comunitario del dashboard',
        'description' => 'Descripción',
        'result' => 'Resultado',
    ]);
    $revision->moderations()->create([
        'moderator_id' => $author->id,
        'decision' => Experience::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);

    $context = ['search' => 'Grabado comunitario', 'material_id' => $material->id, 'work_type_id' => $workType->id];
    $detail = route('community.experiences.show', ['experience' => $experience, 'page' => 1] + $context + ['from' => 'dashboard']);

    $this->actingAs(User::factory()->unverified()->create())
        ->get(route('dashboard', $context))
        ->assertOk()
        ->assertSeeLivewire('pages::experiences.index')
        ->assertSeeText($revision->title)
        ->assertSee('href="'.e($detail).'" wire:navigate', false);
});

it('marca el explorador como la ubicación actual desde el dashboard de un usuario no verificado', function () {
    $html = $this->actingAs(User::factory()->unverified()->create())
        ->get(route('dashboard'))->assertOk()->getContent();

    expect(dashboardMenuLinkCount($html, 'community.experiences.index', 'location'))->toBe(2);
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

it('explica las limitaciones de participación sin enlazar acciones restringidas al no verificado', function () {
    $this->seed(RolePermissionSeeder::class);
    $user = User::factory()->unverified()->create()->assignRole('usuario');

    $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()
        ->assertSeeText('Requiere verificación para publicar y gestionar tus experiencias.')
        ->getContent();

    expect(dashboardMenuLinkCount($html, 'my-experiences.index'))->toBe(0)
        ->and(dashboardMenuLinkCount($html, 'my-experiences.create'))->toBe(0);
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
        route('home'),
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
        ->toContain('href="'.route('my-experiences.create').'"');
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

    $html = $this->actingAs($actor)->get(route('dashboard'))
        ->assertOk()
        ->assertDontSeeText(__('Administración'))
        ->getContent();

    foreach (['administration.index', 'administration.users.index', 'administration.experiences.pending', 'administration.categories.index'] as $destination) {
        expect(dashboardMenuLinkCount($html, $destination))->toBe(0);
    }
})->with(['administrador sin verificar', 'administrador sin área', 'permiso sin rol']);

it('marca el destino administrativo activo en ambas variantes de navegación', function (string $page, string $destination, string $current) {
    $this->seed(RolePermissionSeeder::class);
    $actor = User::factory()->create()->assignRole('administrador');
    $html = $this->actingAs($actor)->get(route($page))->assertOk()->getContent();

    expect(dashboardMenuLinkCount($html, $destination, $current))->toBe(2)
        ->and(dashboardMenuLinkCount($html, 'administration.index'))->toBe(0);
})->with([
    'listado de usuarios' => ['administration.users.index', 'administration.users.index', 'page'],
    'gestión de categorías' => ['administration.categories.index', 'administration.categories.index', 'page'],
    'bandeja de revisión' => ['administration.experiences.pending', 'administration.experiences.pending', 'page'],
    'listado de experiencias' => ['administration.experiences.index', 'administration.experiences.pending', 'location'],
]);

it('permite el acceso directo al panel general y solo ofrece los módulos administrativos autorizados', function (?string $permission) {
    $this->seed(RolePermissionSeeder::class);
    $modules = [
        'users.view' => 'administration.users.index',
        'experiences.moderate' => 'administration.experiences.pending',
        'categories.manage' => 'administration.categories.index',
    ];
    $role = Role::findByName('administrador');
    if ($permission !== null) {
        $role->syncPermissions(['admin.access', $permission]);
    }

    $actor = User::factory()->create()->assignRole($role);
    $html = $this->actingAs($actor)->get(route('dashboard'))->assertOk()->getContent();

    expect(dashboardMenuLinkCount($html, 'administration.index'))->toBe(0);
    $this->get(route('administration.index'))->assertOk();

    foreach ($modules as $requiredPermission => $destination) {
        $allowed = $permission === null || $requiredPermission === $permission;
        expect(dashboardMenuLinkCount($html, $destination))->toBe($allowed ? 2 : 0);
        $this->get(route($destination))->assertStatus($allowed ? 200 : 403);
    }
})->with([
    'completo' => [null],
    'solo usuarios' => ['users.view'],
    'solo revisión' => ['experiences.moderate'],
    'solo categorías' => ['categories.manage'],
]);

it('oculta el grupo Administración al administrador con acceso al panel pero sin permisos de módulo', function () {
    $this->seed(RolePermissionSeeder::class);

    $role = Role::findByName('administrador');
    $role->syncPermissions(['admin.access']);
    $actor = User::factory()->create()->assignRole($role);

    $html = $this->actingAs($actor)->get(route('dashboard'))->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);
    $navigation = '//nav[@aria-label="Navegación principal"]';

    expect($xpath->query($navigation)->length)->toBe(2)
        ->and($xpath->query($navigation.'//p[normalize-space(.)="Administración"]')->length)->toBe(0)
        ->and(dashboardMenuLinkCount($html, 'administration.index'))->toBe(0);

    $this->get(route('administration.index'))->assertOk();

    foreach (['administration.users.index', 'administration.experiences.pending', 'administration.categories.index'] as $destination) {
        expect(dashboardMenuLinkCount($html, $destination))->toBe(0);
        $this->get(route($destination))->assertForbidden();
    }
});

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
        ->toContain('href="'.route('my-experiences.create').'"');
});

function dashboardMenuLinkCount(string $html, string $destination, ?string $current = null): int
{
    $dom = new DOMDocument;
    @$dom->loadHTML($html);

    $xpath = new DOMXPath($dom);
    $query = '//nav[@aria-label="Navegación principal"]//a[@href="'.route($destination).'"]';
    if ($current !== null) {
        $query .= '[@aria-current="'.$current.'"]';
    }

    return $xpath->query($query)->length;
}

it('ofrece Mis experiencias en las dos variantes de navegación al verificado con permiso', function () {
    $this->seed(RolePermissionSeeder::class);
    $user = User::factory()->create()->assignRole('usuario');

    $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();

    expect(dashboardMenuLinkCount($html, 'my-experiences.index'))->toBe(2)
        ->and(dashboardMenuLinkCount($html, 'my-experiences.create'))->toBe(2);
});

it('no ofrece el enlace a Mis experiencias sin la habilidad viewOwnList', function (string $profile) {
    $this->seed(RolePermissionSeeder::class);
    $user = match ($profile) {
        'no verificado con rol' => User::factory()->unverified()->create()->assignRole('usuario'),
        'verificado sin permiso' => User::factory()->create(),
    };

    $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();

    expect(dashboardMenuLinkCount($html, 'my-experiences.index'))->toBe(0);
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
    expect(dashboardMenuLinkCount($html, 'my-experiences.index'))->toBe(2);
    if ($current === null) {
        expect(dashboardMenuLinkCount($html, 'my-experiences.index', 'page'))->toBe(0)
            ->and(dashboardMenuLinkCount($html, 'my-experiences.index', 'location'))->toBe(0)
            ->and(dashboardMenuLinkCount($html, 'my-experiences.create', 'page'))->toBe(2);
    } else {
        expect(dashboardMenuLinkCount($html, 'my-experiences.index', $current))->toBe(2)
            ->and(dashboardMenuLinkCount($html, 'my-experiences.create', 'page'))->toBe(0);
    }
})->with([
    'listado' => ['index', 'page'],
    'detalle' => ['show', 'location'],
    'edición' => ['edit', 'location'],
    'publicar' => ['create', null],
]);

it('ofrece Inicio hacia la portada en las dos variantes de navegación, sin wire:navigate', function () {
    $html = $this->actingAs(User::factory()->unverified()->create())
        ->get(route('dashboard'))->assertOk()->getContent();

    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $links = (new DOMXPath($dom))->query('//nav[@aria-label="Navegación principal"]//a[@href="'.route('home').'"]');

    expect($links->length)->toBe(2);

    foreach ($links as $link) {
        expect(trim($link->textContent))->toBe('Inicio')
            ->and($link->hasAttribute('wire:navigate'))->toBeFalse()
            ->and($link->hasAttribute('aria-current'))->toBeFalse();
    }
});

it('muestra el usuario al pie de la barra lateral y en el menú móvil, con acceso a Configuración y Cerrar sesión', function () {
    $this->seed(RolePermissionSeeder::class);
    $user = User::factory()->create(['name' => 'Laura', 'last_name' => 'Riveros'])->assignRole('usuario');

    $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()
        ->assertSeeText('Laura Riveros')
        ->assertSeeText('Usuario')
        ->getContent();

    expect(substr_count($html, 'data-test="sidebar-menu-button"'))->toBe(2)
        ->and(substr_count($html, 'data-test="logout-button"'))->toBe(2)
        ->and(substr_count($html, 'href="'.route('profile.edit').'"'))->toBe(2)
        ->and(substr_count($html, 'action="'.route('logout').'"'))->toBe(2);
});
