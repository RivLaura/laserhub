<?php

use App\Models\Experience;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

it('redirects unverified users to the verification notice on restricted web routes', function () {
    Role::findOrCreate('usuario', 'web');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $user = User::factory()->unverified()->create();
    $user->assignRole('usuario');

    $material = Material::create([
        'name' => 'MDF QA',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado QA',
        'active' => true,
    ]);

    $experience = Experience::create([
        'user_id' => $user->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Experiencia propia',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);

    $photo = $revision->photos()->create([
        'path' => 'qa/photo.jpg',
        'file_name' => 'photo.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 1024,
        'display_order' => 1,
    ]);

    $restrictedRoutes = [
        ['get', 'experiences.catalogs.index', []],
        ['get', 'experiences.own.index', []],
        ['post', 'experiences.own.store', []],
        ['get', 'experiences.own.show', [$experience->id]],
        ['delete', 'experiences.own.destroy', [$experience->id]],
        ['patch', 'experiences.own.revisions.update', [$experience->id, $revision->id]],
        ['post', 'experiences.own.revisions.corrections.store', [$experience->id, $revision->id]],
        ['post', 'experiences.own.revisions.submissions.store', [$experience->id, $revision->id]],
        ['post', 'experiences.own.revisions.versions.store', [$experience->id, $revision->id]],
        ['put', 'experiences.own.revisions.technical.update', [$experience->id, $revision->id]],
        ['put', 'experiences.own.revisions.parameters.update', [$experience->id, $revision->id]],
        ['put', 'experiences.own.revisions.hatch.update', [$experience->id, $revision->id]],
        ['post', 'experiences.own.revisions.photos.store', [$experience->id, $revision->id]],
        ['delete', 'experiences.own.revisions.photos.destroy', [$experience->id, $revision->id, $photo->id]],
        ['patch', 'experiences.own.revisions.photos.update', [$experience->id, $revision->id, $photo->id]],
        ['post', 'experiences.own.revisions.photos.replace', [$experience->id, $revision->id, $photo->id]],
        ['get', 'moderation.revisions.index', []],
        ['get', 'moderation.revisions.show', [$experience->id, $revision->id]],
        ['post', 'moderation.revisions.approve', [$experience->id, $revision->id]],
        ['post', 'moderation.revisions.reject', [$experience->id, $revision->id]],
    ];

    $this->actingAs($user);

    foreach ($restrictedRoutes as [$method, $routeName, $parameters]) {
        $this->{$method}(route($routeName, $parameters))
            ->assertRedirect(route('verification.notice'));
    }

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('does not change roles or account attributes when the email is verified', function () {
    Role::findOrCreate('usuario', 'web');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $user = User::factory()->unverified()->create([
        'name' => 'Nombre sin cambios',
        'last_name' => 'Apellido sin cambios',
    ]);
    $user->assignRole('usuario');

    $originalEmail = $user->email;
    $originalPassword = $user->password;
    $originalRoleNames = $user->getRoleNames()->all();
    $originalRoleIds = $user->roles()->pluck('id')->sort()->values()->all();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addHour(),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $this->actingAs($user)->get($verificationUrl)
        ->assertRedirect(route('dashboard', absolute: false).'?verified=1');

    $verified = $user->fresh();

    expect($verified->hasVerifiedEmail())->toBeTrue()
        ->and($verified->name)->toBe('Nombre sin cambios')
        ->and($verified->last_name)->toBe('Apellido sin cambios')
        ->and($verified->email)->toBe($originalEmail)
        ->and($verified->password)->toBe($originalPassword)
        ->and($verified->email_verified_at)->not->toBeNull()
        ->and($verified->getRoleNames()->all())->toBe($originalRoleNames)
        ->and($verified->roles()->pluck('id')->sort()->values()->all())
        ->toBe($originalRoleIds);
});

it('returns 403 in JSON to an unverified owner on own experience and catalog endpoints', function () {
    Role::findOrCreate('usuario', 'web');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $user = User::factory()->unverified()->create();
    $user->assignRole('usuario');

    $experience = Experience::create([
        'user_id' => $user->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $this->actingAs($user);

    $this->getJson(route('experiences.catalogs.index'))
        ->assertForbidden();

    $this->getJson(route('experiences.own.index'))
        ->assertForbidden();

    $this->getJson(route('experiences.own.show', $experience->id))
        ->assertForbidden();

    $this->postJson(route('experiences.own.store'), [])
        ->assertForbidden();

    expect($experience->fresh()->user_id)->toBe($user->id)
        ->and($user->fresh()->hasVerifiedEmail())->toBeFalse();
});
