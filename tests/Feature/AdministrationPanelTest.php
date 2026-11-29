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

it('habilita cada destino por separado sin impedir el acceso general al panel', function (bool $users, bool $categories) {
    $role = Role::findByName('administrador');

    if (! $users) {
        $role->revokePermissionTo('users.view');
    }

    if (! $categories) {
        $role->revokePermissionTo('categories.manage');
    }

    $actor = User::factory()->create()->assignRole($role);
    $response = $this->actingAs($actor)->get(route('administration.index'))
        ->assertOk()
        ->assertSeeText(__('administration.panel_title'));

    foreach (['administration.users.index' => $users, 'administration.categories.index' => $categories] as $destination => $allowed) {
        $link = 'href="'.route($destination).'"';

        if ($allowed) {
            $response->assertSee($link, false);
        } else {
            $response->assertDontSee($link, false);
        }
    }

    if ($users || $categories) {
        $response->assertDontSeeText(__('administration.panel_empty'));
    } else {
        $response->assertSeeText(__('administration.panel_empty'));
    }

    $this->get(route('administration.users.index'))->assertStatus($users ? 200 : 403);
    $this->get(route('administration.categories.index'))->assertStatus($categories ? 200 : 403);
})->with([
    'solo área' => [false, false],
    'solo usuarios' => [true, false],
    'solo categorías' => [false, true],
    'ambos destinos' => [true, true],
]);
