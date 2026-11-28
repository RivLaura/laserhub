<?php

use App\Models\Experience;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    Storage::fake('experience_photos');
    Storage::fake('public');
});

function createScrum211PhotoHttpFixture(): array
{
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $material = Material::firstOrCreate(
        ['name' => 'MDF fotografía HTTP'],
        ['active' => true]
    );

    $workType = WorkType::firstOrCreate(
        ['name' => 'Grabado fotografía HTTP'],
        ['active' => true]
    );

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Experiencia con fotografía',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado satisfactorio',
    ]);

    return [$owner, $experience, $revision];
}

function scrum211PhotoUploadUrl(
    Experience $experience,
    int $revisionId
): string {
    return route('experiences.own.revisions.photos.store', [
        'experience' => $experience->id,
        'revision' => $revisionId,
    ]);
}

test('owner uploads a private photo and receives its protected URL', function () {
    [$owner, $experience, $revision] =
        createScrum211PhotoHttpFixture();

    $response = $this->actingAs($owner)
        ->withHeaders(['Accept' => 'application/json'])
        ->post(
            scrum211PhotoUploadUrl($experience, $revision->id),
            [
                'photo' => UploadedFile::fake()
                    ->image('resultado.jpg'),
                'alt_text' => 'Resultado del grabado',
                'display_order' => 1,
            ]
        );

    $response->assertCreated()
        ->assertJsonPath('experience_id', $experience->id)
        ->assertJsonPath('revision_id', $revision->id)
        ->assertJsonPath('photo.file_name', 'resultado.jpg')
        ->assertJsonPath('photo.mime_type', 'image/jpeg')
        ->assertJsonPath('photo.alt_text', 'Resultado del grabado')
        ->assertJsonPath('photo.display_order', 1);

    $photoId = $response->json('photo.id');

    $photo = $revision->photos()
        ->findOrFail($photoId);

    $photoUrl = route('experience-photos.show', $photo);

    $response->assertJsonPath('photo.url', $photoUrl)
        ->assertHeader('Location', $photoUrl);

    $this->assertDatabaseHas('photos', [
        'id' => $photoId,
        'experience_revision_id' => $revision->id,
        'file_name' => 'resultado.jpg',
    ]);

    Storage::disk('experience_photos')
        ->assertExists($photo->path);

    Storage::disk('public')
        ->assertMissing($photo->path);

    // El propietario puede consultar la imagen.
    $this->get($photoUrl)
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg');

    // El detalle también devuelve la URL privada.
    $this->getJson(
        route('experiences.own.show', $experience->id)
    )
        ->assertOk()
        ->assertJsonPath('revision.photos.0.id', $photoId)
        ->assertJsonPath('revision.photos.0.url', $photoUrl);
});

test('upload rejects unsupported and oversized files', function () {
    [$owner, $experience, $revision] =
        createScrum211PhotoHttpFixture();

    $url = scrum211PhotoUploadUrl(
        $experience,
        $revision->id
    );

    $this->actingAs($owner)
        ->withHeaders(['Accept' => 'application/json'])
        ->post($url, [
            'photo' => UploadedFile::fake()->create(
                'documento.pdf',
                100,
                'application/pdf'
            ),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photo');

    $this->post($url, [
        'photo' => UploadedFile::fake()
            ->image('grande.jpg')
            ->size(5121),
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photo');

    expect($revision->photos()->count())
        ->toBe(0)
        ->and(Storage::disk('experience_photos')->allFiles())
        ->toBeEmpty();
});

test('photo and valid metadata are required', function () {
    [$owner, $experience, $revision] =
        createScrum211PhotoHttpFixture();

    $url = scrum211PhotoUploadUrl(
        $experience,
        $revision->id
    );

    $this->actingAs($owner)
        ->withHeaders(['Accept' => 'application/json'])
        ->post($url, [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photo');

    $this->post($url, [
        'photo' => UploadedFile::fake()
            ->image('resultado.png'),
        'display_order' => -1,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('display_order');

    expect($revision->photos()->count())
        ->toBe(0);
});

test('foreign users and mismatched revisions cannot upload photos', function () {
    [$owner, $experience, $revision] =
        createScrum211PhotoHttpFixture();

    $other = User::factory()->create();
    $other->assignRole('usuario');

    $this->actingAs($other)
        ->withHeaders(['Accept' => 'application/json'])
        ->post(
            scrum211PhotoUploadUrl($experience, $revision->id),
            [
                'photo' => UploadedFile::fake()
                    ->image('ajena.jpg'),
            ]
        )
        ->assertNotFound();

    $secondExperience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $this->actingAs($owner)
        ->post(
            scrum211PhotoUploadUrl(
                $secondExperience,
                $revision->id
            ),
            [
                'photo' => UploadedFile::fake()
                    ->image('revision-incorrecta.jpg'),
            ]
        )
        ->assertNotFound();

    expect($revision->photos()->count())
        ->toBe(0)
        ->and(Storage::disk('experience_photos')->allFiles())
        ->toBeEmpty();
});

test('historical and submitted revisions cannot receive photos', function () {
    [$owner, $experience, $original] =
        createScrum211PhotoHttpFixture();

    $current = $original->replicate();
    $current->version_number = 2;
    $current->save();

    $this->actingAs($owner)
        ->withHeaders(['Accept' => 'application/json'])
        ->post(
            scrum211PhotoUploadUrl($experience, $original->id),
            [
                'photo' => UploadedFile::fake()
                    ->image('historica.jpg'),
            ]
        )
        ->assertForbidden();

    $current->update([
        'submitted_at' => now(),
    ]);

    $this->post(
        scrum211PhotoUploadUrl($experience, $current->id),
        [
            'photo' => UploadedFile::fake()
                ->image('enviada.jpg'),
        ]
    )
        ->assertForbidden();

    expect($original->photos()->count())
        ->toBe(0)
        ->and($current->photos()->count())
        ->toBe(0);
});

test('upload requires authentication and verified email', function () {
    [$owner, $experience, $revision] =
        createScrum211PhotoHttpFixture();

    $url = scrum211PhotoUploadUrl(
        $experience,
        $revision->id
    );

    $this->withHeaders(['Accept' => 'application/json'])
        ->post($url, [
            'photo' => UploadedFile::fake()
                ->image('invitado.jpg'),
        ])
        ->assertUnauthorized();

    $owner->forceFill([
        'email_verified_at' => null,
    ])->save();

    $this->actingAs($owner)
        ->post($url, [
            'photo' => UploadedFile::fake()
                ->image('no-verificado.jpg'),
        ])
        ->assertForbidden();

    expect($revision->photos()->count())
        ->toBe(0);
});

test('deleted experiences cannot receive new photos', function () {
    [$owner, $experience, $revision] =
        createScrum211PhotoHttpFixture();

    $experience->delete();

    $this->actingAs($owner)
        ->withHeaders(['Accept' => 'application/json'])
        ->post(
            scrum211PhotoUploadUrl($experience, $revision->id),
            [
                'photo' => UploadedFile::fake()
                    ->image('eliminada.jpg'),
            ]
        )
        ->assertNotFound();

    expect($revision->photos()->count())
        ->toBe(0);
});

test('private photo cannot be viewed by another user', function () {
    [$owner, $experience, $revision] =
        createScrum211PhotoHttpFixture();

    $response = $this->actingAs($owner)
        ->withHeaders(['Accept' => 'application/json'])
        ->post(
            scrum211PhotoUploadUrl($experience, $revision->id),
            [
                'photo' => UploadedFile::fake()
                    ->image('privada.jpg'),
            ]
        );

    $response->assertCreated();

    $photoId = $response->json('photo.id');

    $other = User::factory()->create();
    $other->assignRole('usuario');

    $this->actingAs($other)
        ->get(route('experience-photos.show', $photoId))
        ->assertForbidden();

    expect($revision->photos()->count())
        ->toBe(1);
});

test('automatic uploads return the position assigned by the server', function (array $orderInput) {
    [$owner, $experience, $revision] = createScrum211PhotoHttpFixture();

    $this->actingAs($owner)->withHeaders(['Accept' => 'application/json'])
        ->post(scrum211PhotoUploadUrl($experience, $revision->id), [
            'photo' => UploadedFile::fake()->image('automatic.jpg'),
            ...$orderInput,
        ])
        ->assertCreated()
        ->assertJsonPath('photo.display_order', 1);

    expect($revision->photos()->sole()->display_order)->toBe(1);
})->with([
    'omitted' => [[]],
    'explicit null' => [['display_order' => null]],
]);
