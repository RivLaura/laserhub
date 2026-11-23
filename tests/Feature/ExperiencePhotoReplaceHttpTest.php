<?php

use App\Actions\Experiences\StorePhoto;
use App\Models\Experience;
use App\Models\Material;
use App\Models\Photo;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    Storage::fake('experience_photos');
});

function createScrum215PhotoFixture(): array
{
    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $material = Material::firstOrCreate(
        ['name' => 'MDF reemplazo HTTP'],
        ['active' => true]
    );

    $workType = WorkType::firstOrCreate(
        ['name' => 'Grabado reemplazo HTTP'],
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
        'title' => 'Experiencia de prueba',
        'description' => 'Grabado láser sobre MDF',
        'result' => 'Resultado satisfactorio',
    ]);

    return [$owner, $experience, $revision];
}

test('owner can replace a photo through HTTP', function () {
    [$owner, $experience, $revision] =
        createScrum215PhotoFixture();

    // Primero cargamos una fotografía original.
    $uploadResponse = $this->actingAs($owner)
        ->post(
            route('experiences.own.revisions.photos.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ]),
            [
                'photo' => UploadedFile::fake()
                    ->image('original.jpg'),
            ]
        );

    $uploadResponse->assertCreated();

    $photo = Photo::findOrFail(
        $uploadResponse->json('photo.id')
    );

    $originalId = $photo->id;
    $originalPath = $photo->path;

    // Reemplazamos el archivo de la misma fotografía.
    $response = $this->post(
        route('experiences.own.revisions.photos.replace', [
            'experience' => $experience->id,
            'revision' => $revision->id,
            'photo' => $photo->id,
        ]),
        [
            'photo' => UploadedFile::fake()
                ->image('reemplazo.png'),
            'alt_text' => 'Resultado actualizado',
            'display_order' => 1,
        ],
        ['Accept' => 'application/json']
    );

    $response->assertOk()
        ->assertJsonPath('experience_id', $experience->id)
        ->assertJsonPath('revision_id', $revision->id)
        ->assertJsonPath('photo.id', $originalId)
        ->assertJsonPath('photo.file_name', 'reemplazo.png')
        ->assertJsonPath('photo.mime_type', 'image/png')
        ->assertJsonPath(
            'photo.alt_text',
            'Resultado actualizado'
        )
        ->assertJsonPath('photo.display_order', 1);

    $photo->refresh();

    // Debe conservarse el mismo registro.
    expect($photo->id)->toBe($originalId);

    // La ruta del nuevo archivo debe ser diferente.
    expect($photo->path)->not->toBe($originalPath);

    // El archivo anterior debe eliminarse tras el reemplazo.
    Storage::disk('experience_photos')
        ->assertMissing($originalPath);

    // Debe quedar únicamente el archivo actualizado.
    expect(
        Storage::disk('experience_photos')->allFiles()
    )->toHaveCount(1);

    // No deben generarse registros duplicados.
    expect($revision->photos()->count())->toBe(1);

    // La respuesta debe incluir la URL protegida.
    $response->assertJsonPath(
        'photo.url',
        route('experience-photos.show', $photo)
    );
});

test('another user cannot replace someone else photo', function () {
    [$owner, $experience, $revision] =
        createScrum215PhotoFixture();

    // El propietario carga la fotografía original.
    $uploadResponse = $this->actingAs($owner)
        ->post(
            route('experiences.own.revisions.photos.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ]),
            [
                'photo' => UploadedFile::fake()
                    ->image('original.jpg'),
            ]
        );

    $uploadResponse->assertCreated();

    $photo = Photo::findOrFail(
        $uploadResponse->json('photo.id')
    );

    $originalPath = $photo->path;

    // Otro usuario intenta reemplazarla.
    $other = User::factory()->create();
    $other->assignRole('usuario');

    $this->actingAs($other)
        ->post(
            route('experiences.own.revisions.photos.replace', [
                'experience' => $experience->id,
                'revision' => $revision->id,
                'photo' => $photo->id,
            ]),
            [
                'photo' => UploadedFile::fake()
                    ->image('ajena.png'),
            ],
            ['Accept' => 'application/json']
        )
        ->assertNotFound();

    // La fotografía original debe permanecer intacta.
    expect($photo->fresh()->path)->toBe($originalPath);

    Storage::disk('experience_photos')
        ->assertExists($originalPath);
});

test('unverified user cannot replace a photo', function () {
    [$owner, $experience, $revision] =
        createScrum215PhotoFixture();

    $uploadResponse = $this->actingAs($owner)
        ->post(
            route('experiences.own.revisions.photos.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ]),
            [
                'photo' => UploadedFile::fake()
                    ->image('original.jpg'),
            ]
        );

    $uploadResponse->assertCreated();

    $photo = Photo::findOrFail(
        $uploadResponse->json('photo.id')
    );

    $originalPath = $photo->path;

    // Se simula una cuenta sin correo verificado.
    $owner->forceFill([
        'email_verified_at' => null,
    ])->save();

    $this->actingAs($owner)
        ->post(
            route('experiences.own.revisions.photos.replace', [
                'experience' => $experience->id,
                'revision' => $revision->id,
                'photo' => $photo->id,
            ]),
            [
                'photo' => UploadedFile::fake()
                    ->image('reemplazo.png'),
            ],
            ['Accept' => 'application/json']
        )
        ->assertForbidden();

    // No debe haberse reemplazado la fotografía.
    expect($photo->fresh()->path)->toBe($originalPath);

    Storage::disk('experience_photos')
        ->assertExists($originalPath);
});

test('replacement rejects invalid photo files', function () {
    [$owner, $experience, $revision] =
        createScrum215PhotoFixture();

    $uploadResponse = $this->actingAs($owner)
        ->post(
            route('experiences.own.revisions.photos.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ]),
            [
                'photo' => UploadedFile::fake()
                    ->image('original.jpg'),
            ]
        );

    $uploadResponse->assertCreated();

    $photo = Photo::findOrFail(
        $uploadResponse->json('photo.id')
    );

    $originalPath = $photo->path;

    $url = route('experiences.own.revisions.photos.replace', [
        'experience' => $experience->id,
        'revision' => $revision->id,
        'photo' => $photo->id,
    ]);

    // Archivo con formato no permitido.
    $this->post(
        $url,
        [
            'photo' => UploadedFile::fake()->create(
                'documento.pdf',
                100,
                'application/pdf'
            ),
        ],
        ['Accept' => 'application/json']
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photo');

    // Archivo que supera el tamaño permitido.
    $this->post(
        $url,
        [
            'photo' => UploadedFile::fake()
                ->image('grande.jpg')
                ->size(5121),
        ],
        ['Accept' => 'application/json']
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photo');

    // La fotografía original permanece intacta.
    expect($photo->fresh()->path)->toBe($originalPath);

    Storage::disk('experience_photos')
        ->assertExists($originalPath);

    expect($revision->photos()->count())->toBe(1);
});

test('submitted revision photo cannot be replaced', function () {
    [$owner, $experience, $revision] =
        createScrum215PhotoFixture();

    $uploadResponse = $this->actingAs($owner)
        ->post(
            route('experiences.own.revisions.photos.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ]),
            [
                'photo' => UploadedFile::fake()
                    ->image('original.jpg'),
            ]
        );

    $uploadResponse->assertCreated();

    $photo = Photo::findOrFail(
        $uploadResponse->json('photo.id')
    );

    $originalPath = $photo->path;

    // Simular que la revisión fue enviada a moderación.
    $revision->update([
        'submitted_at' => now(),
    ]);

    // Intentar reemplazar una fotografía ya enviada.
    $this->post(
        route('experiences.own.revisions.photos.replace', [
            'experience' => $experience->id,
            'revision' => $revision->id,
            'photo' => $photo->id,
        ]),
        [
            'photo' => UploadedFile::fake()
                ->image('reemplazo.png'),
        ],
        ['Accept' => 'application/json']
    )
        ->assertForbidden();

    // La evidencia enviada debe permanecer intacta.
    expect($photo->fresh()->path)->toBe($originalPath);

    Storage::disk('experience_photos')
        ->assertExists($originalPath);

    expect($revision->photos()->count())->toBe(1);
});

test('historical revision photo cannot be replaced', function () {
    [$owner, $experience, $revision] =
        createScrum215PhotoFixture();

    $uploadResponse = $this->actingAs($owner)
        ->post(
            route('experiences.own.revisions.photos.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ]),
            [
                'photo' => UploadedFile::fake()
                    ->image('original.jpg'),
            ]
        );

    $uploadResponse->assertCreated();

    $photo = Photo::findOrFail(
        $uploadResponse->json('photo.id')
    );

    $originalPath = $photo->path;

    // Crear una segunda revisión.
    // La primera pasa a ser histórica.
    $newRevision = $revision->replicate();
    $newRevision->version_number = 2;
    $newRevision->save();

    // Intentar reemplazar la foto de la revisión anterior.
    $this->post(
        route('experiences.own.revisions.photos.replace', [
            'experience' => $experience->id,
            'revision' => $revision->id,
            'photo' => $photo->id,
        ]),
        [
            'photo' => UploadedFile::fake()
                ->image('reemplazo.png'),
        ],
        ['Accept' => 'application/json']
    )
        ->assertForbidden();

    // Verificar que la fotografía original sigue intacta.
    expect($photo->fresh()->path)->toBe($originalPath);

    Storage::disk('experience_photos')
        ->assertExists($originalPath);

    expect($revision->photos()->count())->toBe(1);
});

test('replacement rejects mismatched experience revision and photo ids', function () {
    [$owner, $experience, $revision] =
        createScrum215PhotoFixture();

    $uploadResponse = $this->actingAs($owner)
        ->post(
            route('experiences.own.revisions.photos.store', [
                'experience' => $experience->id,
                'revision' => $revision->id,
            ]),
            [
                'photo' => UploadedFile::fake()
                    ->image('original.jpg'),
            ]
        );

    $uploadResponse->assertCreated();

    $photo = Photo::findOrFail(
        $uploadResponse->json('photo.id')
    );

    $originalPath = $photo->path;

    // Crear otra experiencia del mismo propietario.
    $otherExperience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    // La revisión no pertenece a esta otra experiencia.
    $this->post(
        route('experiences.own.revisions.photos.replace', [
            'experience' => $otherExperience->id,
            'revision' => $revision->id,
            'photo' => $photo->id,
        ]),
        [
            'photo' => UploadedFile::fake()
                ->image('reemplazo.png'),
        ],
        ['Accept' => 'application/json']
    )
        ->assertNotFound();

    // Crear otra revisión de la experiencia original.
    $newRevision = $revision->replicate();
    $newRevision->version_number = 2;
    $newRevision->save();

    // La fotografía no pertenece a la nueva revisión.
    $this->post(
        route('experiences.own.revisions.photos.replace', [
            'experience' => $experience->id,
            'revision' => $newRevision->id,
            'photo' => $photo->id,
        ]),
        [
            'photo' => UploadedFile::fake()
                ->image('reemplazo.png'),
        ],
        ['Accept' => 'application/json']
    )
        ->assertNotFound();

    // Ninguno de los intentos debe alterar la fotografía.
    expect($photo->fresh()->path)->toBe($originalPath);

    Storage::disk('experience_photos')
        ->assertExists($originalPath);

    expect($revision->photos()->count())->toBe(1);
});

test('guest cannot replace an experience photo', function () {
    [$owner, $experience, $revision] =
        createScrum215PhotoFixture();

    // Crear la fotografía sin iniciar sesión en el cliente HTTP.
    $photo = app(StorePhoto::class)->execute(
        $owner,
        $revision,
        UploadedFile::fake()->image('original.jpg')
    );

    $originalPath = $photo->path;

    // Un visitante intenta reemplazarla.
    $this->post(
        route('experiences.own.revisions.photos.replace', [
            'experience' => $experience->id,
            'revision' => $revision->id,
            'photo' => $photo->id,
        ]),
        [
            'photo' => UploadedFile::fake()
                ->image('reemplazo.png'),
        ],
        ['Accept' => 'application/json']
    )
        ->assertUnauthorized();

    // La fotografía original debe permanecer intacta.
    expect($photo->fresh()->path)->toBe($originalPath);

    Storage::disk('experience_photos')
        ->assertExists($originalPath);
});

test('replacement requires a photo file', function () {
    [$owner, $experience, $revision] =
        createScrum215PhotoFixture();

    $photo = app(StorePhoto::class)->execute(
        $owner,
        $revision,
        UploadedFile::fake()->image('original.jpg')
    );

    $originalPath = $photo->path;

    // Intentar reemplazar sin enviar el archivo obligatorio.
    $this->actingAs($owner)
        ->post(
            route('experiences.own.revisions.photos.replace', [
                'experience' => $experience->id,
                'revision' => $revision->id,
                'photo' => $photo->id,
            ]),
            [],
            ['Accept' => 'application/json']
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photo');

    // La fotografía original debe permanecer intacta.
    expect($photo->fresh()->path)->toBe($originalPath);

    Storage::disk('experience_photos')
        ->assertExists($originalPath);

    expect($revision->photos()->count())->toBe(1);
});

test('replacement preserves metadata when optional fields are omitted', function () {
    [$owner, $experience, $revision] =
        createScrum215PhotoFixture();

    $photo = app(StorePhoto::class)->execute(
        $owner,
        $revision,
        UploadedFile::fake()->image('original.jpg'),
        'Descripción original',
        3
    );

    $originalPath = $photo->path;

    // Reemplazar únicamente el archivo.
    $response = $this->actingAs($owner)
        ->post(
            route('experiences.own.revisions.photos.replace', [
                'experience' => $experience->id,
                'revision' => $revision->id,
                'photo' => $photo->id,
            ]),
            [
                'photo' => UploadedFile::fake()
                    ->image('nueva.png'),
            ],
            ['Accept' => 'application/json']
        );

    $response->assertOk()
        ->assertJsonPath('photo.file_name', 'nueva.png')
        ->assertJsonPath('photo.alt_text', 'Descripción original')
        ->assertJsonPath('photo.display_order', 3);

    $photo->refresh();

    // Debe conservarse la información opcional anterior.
    expect($photo->alt_text)->toBe('Descripción original')
        ->and($photo->display_order)->toBe(3)
        ->and($photo->path)->not->toBe($originalPath);

    Storage::disk('experience_photos')
        ->assertExists($photo->path);

    Storage::disk('experience_photos')
        ->assertMissing($originalPath);

    expect($revision->photos()->count())->toBe(1);
});

test('deleted experience photo cannot be replaced', function () {
    [$owner, $experience, $revision] =
        createScrum215PhotoFixture();

    // Crear una fotografía original.
    $photo = app(StorePhoto::class)->execute(
        $owner,
        $revision,
        UploadedFile::fake()->image('original.jpg')
    );

    $originalPath = $photo->path;

    // Eliminar lógicamente la experiencia.
    $experience->delete();

    // Intentar reemplazar una fotografía de la experiencia eliminada.
    $this->actingAs($owner)
        ->post(
            route('experiences.own.revisions.photos.replace', [
                'experience' => $experience->id,
                'revision' => $revision->id,
                'photo' => $photo->id,
            ]),
            [
                'photo' => UploadedFile::fake()
                    ->image('reemplazo.png'),
            ],
            ['Accept' => 'application/json']
        )
        ->assertNotFound();

    // Confirmar que la experiencia sigue eliminada lógicamente.
    $this->assertSoftDeleted($experience);

    // La fotografía original no debe modificarse.
    expect($photo->fresh()->path)->toBe($originalPath);

    Storage::disk('experience_photos')
        ->assertExists($originalPath);

    // No se crean ni eliminan registros de fotografías.
    expect($revision->photos()->count())->toBe(1);
});
