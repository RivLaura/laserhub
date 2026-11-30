<?php

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

it('redirige al visitante que abre el panel directamente', function () {
    $this->get(route('administration.index'))->assertRedirect(route('login'));
});

it('exige verificar el correo incluso si el usuario tiene el rol de administrador', function () {
    $actor = User::factory()->unverified()->create()->assignRole('administrador');

    $this->actingAs($actor)->get(route('administration.index'))
        ->assertRedirect(route('verification.notice'));
});

it('deniega el panel a perfiles sin autorización general', function (string $profile) {
    $actor = User::factory()->create();

    match ($profile) {
        'usuario común' => $actor->assignRole('usuario'),
        'permisos directos' => $actor->givePermissionTo('admin.access', 'users.view', 'categories.manage'),
        'administrador sin área' => $actor->assignRole('administrador'),
    };

    if ($profile === 'administrador sin área') {
        Role::findByName('administrador')->revokePermissionTo('admin.access');
    }

    $this->actingAs($actor)->get(route('administration.index'))->assertForbidden();
})->with(['usuario común', 'permisos directos', 'administrador sin área']);

it('habilita cada destino por separado sin impedir el acceso general al panel', function (bool $users, bool $categories, bool $experiences) {
    $role = Role::findByName('administrador');

    if (! $users) {
        $role->revokePermissionTo('users.view');
    }

    if (! $categories) {
        $role->revokePermissionTo('categories.manage');
    }

    if (! $experiences) {
        $role->revokePermissionTo('experiences.moderate');
    }

    $actor = User::factory()->create()->assignRole($role);
    $response = $this->actingAs($actor)->get(route('administration.index'))
        ->assertOk()
        ->assertSeeText(__('administration.panel_title'));

    foreach ([
        'administration.users.index' => $users,
        'administration.categories.index' => $categories,
        'administration.experiences.index' => $experiences,
    ] as $destination => $allowed) {
        $link = 'href="'.route($destination).'"';

        if ($allowed) {
            $response->assertSee($link, false);
        } else {
            $response->assertDontSee($link, false);
        }

        $this->get(route($destination))->assertStatus($allowed ? 200 : 403);
    }

    if ($users || $categories || $experiences) {
        $response->assertDontSeeText(__('administration.panel_empty'));
    } else {
        $response->assertSeeText(__('administration.panel_empty'));
    }
})->with([
    'solo área' => [false, false, false],
    'solo experiencias' => [false, false, true],
    'solo categorías' => [false, true, false],
    'categorías y experiencias' => [false, true, true],
    'solo usuarios' => [true, false, false],
    'usuarios y experiencias' => [true, false, true],
    'usuarios y categorías' => [true, true, false],
    'todos los destinos' => [true, true, true],
]);
