<?php

use App\Actions\Users\ListAdminUsers;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('administrator can filter and paginate users with a stable order and a minimal projection', function () {
    $administrator = User::factory()->create()->assignRole('administrador');
    $attributes = ['name' => 'Ana', 'last_name' => 'Láser', 'created_at' => now()->subDay()];
    $first = User::factory()->create($attributes);
    $second = User::factory()->create($attributes)->assignRole('usuario', 'administrador');
    $unverified = User::factory()->unverified()->create($attributes);
    User::factory()->create(['name' => 'Otro', 'last_name' => 'Nombre']);
    $filters = ['search' => 'Láser', 'verified' => '1', 'sort_by' => 'name', 'sort_direction' => 'asc', 'per_page' => 1];

    $response = $this->actingAs($administrator)
        ->getJson(route('admin.users.index', $filters))
        ->assertOk()
        ->assertJsonPath('current_page', 1)
        ->assertJsonPath('per_page', 1)
        ->assertJsonPath('last_page', 2)
        ->assertJsonPath('total', 2)
        ->assertJsonPath('data', [[
            'id' => $second->id,
            'name' => $second->name,
            'last_name' => $second->last_name,
            'email' => $second->email,
            'roles' => ['administrador', 'usuario'],
            'is_verified' => true,
            'created_at' => $second->created_at->toISOString(),
            'avatar_url' => null,
        ]])
        ->assertJsonMissingPath('totals');

    $this->getJson($response->json('next_page_url'))
        ->assertOk()
        ->assertJsonPath('data', [[
            'id' => $first->id,
            'name' => $first->name,
            'last_name' => $first->last_name,
            'email' => $first->email,
            'roles' => [],
            'is_verified' => true,
            'created_at' => $first->created_at->toISOString(),
            'avatar_url' => null,
        ]])
        ->assertJsonPath('current_page', 2)
        ->assertJsonPath('total', 2)
        ->assertJsonPath('next_page_url', null);

    $this->getJson(route('admin.users.index', ['search' => 'Ana', 'verified' => '0']))
        ->assertOk()
        ->assertJsonPath('per_page', 15)
        ->assertJsonPath('data.0.is_verified', false)
        ->assertJsonPath('data.0.id', $unverified->id)
        ->assertJsonPath('total', 1);

    $this->getJson(route('admin.users.index', ['search' => '%']))
        ->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('total', 0);
});

test('user listing rejects invalid values in each supported parameter', function () {
    $administrator = User::factory()->create()->assignRole('administrador');

    $this->actingAs($administrator)->getJson(route('admin.users.index', [
        'search' => str_repeat('x', 101),
        'verified' => 'true',
        'sort_by' => 'password',
        'sort_direction' => 'invalid',
        'page' => 10001,
        'per_page' => 101,
    ]))->assertUnprocessable()->assertJsonValidationErrors([
        'search', 'verified', 'sort_by', 'sort_direction', 'page', 'per_page',
    ]);
});

test('user listing requires a session', function () {
    $this->getJson(route('admin.users.index'))->assertUnauthorized();
    $this->get(route('admin.users.index'))->assertRedirect(route('login'));
});

test('user listing denies each unauthorized actor over HTTP and through the action', function (string $profile) {
    $actor = match ($profile) {
        'unverified' => User::factory()->unverified()->create()->assignRole('administrador'),
        'regular', 'isolated' => User::factory()->create()->assignRole('usuario'),
        default => User::factory()->create()->assignRole('administrador'),
    };

    match ($profile) {
        'missing-area' => Role::findByName('administrador')->revokePermissionTo('admin.access'),
        'missing-specific' => Role::findByName('administrador')->revokePermissionTo('users.view'),
        'isolated' => $actor->givePermissionTo('users.view'),
        default => null,
    };

    $this->actingAs($actor)->getJson(route('admin.users.index', ['page' => 0]))->assertForbidden();

    $authorizedSession = User::factory()->create()->assignRole('administrador');
    $authorizedSession->givePermissionTo('admin.access', 'users.view');
    $this->actingAs($authorizedSession);

    expect(fn () => app(ListAdminUsers::class)->execute($actor))
        ->toThrow(AuthorizationException::class);
    expect(fn () => app(ListAdminUsers::class)->totals($actor))
        ->toThrow(AuthorizationException::class);
})->with(['unverified', 'regular', 'missing-area', 'missing-specific', 'isolated']);

test('user listing requires the administrator role even with both permissions', function () {
    $actor = User::factory()->create()->assignRole('usuario');
    $actor->givePermissionTo('admin.access', 'users.view');
    $administrator = User::factory()->create()->assignRole('administrador');

    expect($actor->hasVerifiedEmail())->toBeTrue();
    expect($actor->hasRole('administrador'))->toBeFalse();
    expect($actor->hasAllPermissions(['admin.access', 'users.view']))->toBeTrue();

    $this->actingAs($actor)->getJson(route('admin.users.index'))->assertForbidden();

    $this->actingAs($administrator)->getJson(route('admin.users.index'))->assertOk();
    expect(fn () => app(ListAdminUsers::class)->execute($actor))->toThrow(AuthorizationException::class);
});

test('sorting users by name changes the default order and breaks name ties by descending ID', function () {
    $administrator = User::factory()->create(['last_name' => 'Administrador'])->assignRole('administrador');
    $firstAna = User::factory()->create(['name' => 'Ana', 'last_name' => 'Orden148', 'created_at' => '2026-11-02 10:00:00']);
    $zoe = User::factory()->create(['name' => 'Zoe', 'last_name' => 'Orden148', 'created_at' => '2026-11-03 10:00:00']);
    $secondAna = User::factory()->create(['name' => 'Ana', 'last_name' => 'Orden148', 'created_at' => '2026-11-01 10:00:00']);
    $marta = User::factory()->create(['name' => 'Marta', 'last_name' => 'Orden148', 'created_at' => '2026-11-04 10:00:00']);

    $this->actingAs($administrator);
    $search = ['search' => 'Orden148'];
    $cases = [
        [$search, [$marta->id, $zoe->id, $firstAna->id, $secondAna->id]],
        [[...$search, 'sort_by' => 'name', 'sort_direction' => 'asc'], [$secondAna->id, $firstAna->id, $marta->id, $zoe->id]],
        [[...$search, 'sort_by' => 'name', 'sort_direction' => 'desc'], [$zoe->id, $marta->id, $secondAna->id, $firstAna->id]],
    ];

    foreach ($cases as [$filters, $expectedIds]) {
        $response = $this->getJson(route('admin.users.index', $filters))->assertOk();

        expect(array_column($response->json('data'), 'id'))->toBe($expectedIds);
    }
});
