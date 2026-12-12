<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake(User::AVATAR_DISK);
});

test('a user can upload a profile photo', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test('pages::settings.profile')
        ->set('photo', UploadedFile::fake()->image('foto.jpg', 400, 400))
        ->call('updatePhoto')
        ->assertHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->avatar_path)->toStartWith("users/{$user->id}/");
    Storage::disk(User::AVATAR_DISK)->assertExists($user->avatar_path);
});

test('replacing the profile photo deletes the previous file', function () {
    $user = User::factory()->create();

    $component = Livewire::actingAs($user)->test('pages::settings.profile');
    $component->set('photo', UploadedFile::fake()->image('primera.png'))->call('updatePhoto');
    $first = $user->refresh()->avatar_path;

    Livewire::actingAs($user)
        ->test('pages::settings.profile')
        ->set('photo', UploadedFile::fake()->image('segunda.webp'))
        ->call('updatePhoto')
        ->assertHasNoErrors();

    $second = $user->refresh()->avatar_path;

    expect($second)->not->toBe($first);
    Storage::disk(User::AVATAR_DISK)->assertMissing($first);
    Storage::disk(User::AVATAR_DISK)->assertExists($second);
});

test('a user can remove the profile photo', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test('pages::settings.profile')
        ->set('photo', UploadedFile::fake()->image('foto.jpg'))
        ->call('updatePhoto');
    $path = $user->refresh()->avatar_path;

    Livewire::actingAs($user)
        ->test('pages::settings.profile')
        ->call('removePhoto')
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->avatar_path)->toBeNull();
    Storage::disk(User::AVATAR_DISK)->assertMissing($path);
});

test('invalid profile photos are rejected', function (UploadedFile $file) {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test('pages::settings.profile')
        ->set('photo', $file)
        ->call('updatePhoto')
        ->assertHasErrors('photo');

    expect($user->refresh()->avatar_path)->toBeNull();
})->with([
    'not an image' => fn () => UploadedFile::fake()->create('documento.pdf', 100, 'application/pdf'),
    'too large' => fn () => UploadedFile::fake()->image('grande.jpg')->size(3000),
    'gif' => fn () => UploadedFile::fake()->image('animada.gif'),
]);

test('the profile photo is served only to its owner', function () {
    $user = User::factory()->create();
    Livewire::actingAs($user)
        ->test('pages::settings.profile')
        ->set('photo', UploadedFile::fake()->image('foto.jpg'))
        ->call('updatePhoto');
    $user->refresh();

    $this->actingAs($user)->get($user->avatarUrl())->assertOk();

    $this->actingAs(User::factory()->create())->get(route('profile.photo'))->assertNotFound();
});

test('guests cannot request a profile photo', function () {
    $this->get(route('profile.photo'))->assertRedirect(route('login'));
});

test('the sidebar shows the profile photo instead of the initials', function () {
    $user = User::factory()->create();
    Livewire::actingAs($user)
        ->test('pages::settings.profile')
        ->set('photo', UploadedFile::fake()->image('foto.jpg'))
        ->call('updatePhoto');
    $user->refresh();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('src="'.e($user->avatarUrl()).'"', false);
});

test('deleting the account deletes its profile photo', function () {
    $user = User::factory()->create();
    Livewire::actingAs($user)
        ->test('pages::settings.profile')
        ->set('photo', UploadedFile::fake()->image('foto.jpg'))
        ->call('updatePhoto');
    $path = $user->refresh()->avatar_path;

    $user->delete();

    Storage::disk(User::AVATAR_DISK)->assertMissing($path);
});
