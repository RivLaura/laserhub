<?php

use App\Models\Experience;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(User::AVATAR_DISK);
});

function userPhotoAuthor(bool $published = true): User
{
    $author = User::factory()->create();
    $author->forceFill(['avatar_path' => "users/{$author->id}/foto.jpg"])->save();
    Storage::disk(User::AVATAR_DISK)->put($author->avatar_path, 'imagen');

    $experience = $author->experiences()->create(['status' => $published ? Experience::STATUS_APPROVED : Experience::STATUS_PENDING]);
    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'title' => 'Corte de prueba',
        'description' => 'Descripción',
        'result' => 'Resultado',
        'material_id' => Material::firstOrCreate(['name' => 'MDF'], ['active' => true])->id,
        'work_type_id' => WorkType::firstOrCreate(['name' => 'Corte'], ['active' => true])->id,
    ]);

    if ($published) {
        $revision->moderations()->create([
            'moderator_id' => $author->id,
            'decision' => Experience::STATUS_APPROVED,
            'reviewed_at' => now(),
        ]);
    }

    return $author;
}

test('redirects a guest to login', function () {
    $author = userPhotoAuthor();

    $this->get(route('users.photo', $author))->assertRedirect(route('login'));
});

test('serves the profile photo of an author with published experiences', function () {
    $author = userPhotoAuthor();

    $this->actingAs(User::factory()->create())
        ->get(route('users.photo', $author))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});

test('hides the profile photo of someone without published experiences', function () {
    $author = userPhotoAuthor(published: false);

    $this->actingAs(User::factory()->create())->get(route('users.photo', $author))->assertNotFound();
    $this->actingAs($author)->get(route('users.photo', $author))->assertOk();
});

test('returns not found when the author has no photo or it lives outside their folder', function () {
    $author = userPhotoAuthor();
    $viewer = User::factory()->create();

    $author->forceFill(['avatar_path' => 'users/999999/ajena.jpg'])->save();
    $this->actingAs($viewer)->get(route('users.photo', $author))->assertNotFound();

    $author->forceFill(['avatar_path' => null])->save();
    $this->actingAs($viewer)->get(route('users.photo', $author))->assertNotFound();
});

test('lets an administrator see the profile photo of any user', function () {
    $this->seed(RolePermissionSeeder::class);
    $author = userPhotoAuthor(published: false);
    $administrator = User::factory()->create();
    $administrator->assignRole('administrador');

    $this->actingAs($administrator)->get(route('users.photo', $author))->assertOk();
});
