<?php

use App\Actions\Experiences\StorePhoto;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\Photo;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * v1.1: catálogo público. Un visitante sin sesión puede explorar y abrir experiencias aprobadas,
 * pero nunca ve contenido sin aprobar ni datos privados, y sigue necesitando una cuenta para
 * publicar, editar, moderar y usar el asistente.
 */

function publicExperience(string $status = Experience::STATUS_APPROVED, ?User $owner = null): Experience
{
    return ($owner ?? User::factory()->create(['name' => 'Ana Grabadora']))
        ->experiences()
        ->create(['status' => $status]);
}

function publicRevision(Experience $experience, string $title, int $version = 1, bool $approved = true, array $attributes = []): ExperienceRevision
{
    $revision = $experience->revisions()->create($attributes + [
        'version_number' => $version,
        'title' => $title,
        'description' => 'Corte limpio en una sola pasada con aire asistido.',
        'result' => 'Bordes sin quemaduras',
        'material_id' => Material::firstOrCreate(['name' => 'MDF'], ['active' => true])->id,
        'work_type_id' => WorkType::firstOrCreate(['name' => 'Corte'], ['active' => true])->id,
        'submitted_at' => now(),
    ]);

    if ($approved) {
        $revision->moderations()->create([
            'moderator_id' => $experience->user_id,
            'decision' => Experience::STATUS_APPROVED,
            'reviewed_at' => now(),
        ]);
    }

    return $revision;
}

function publicPhotoRecord(ExperienceRevision $revision, ?string $alt = null): Photo
{
    return $revision->photos()->create([
        'path' => 'experiences/'.$revision->experience_id.'/revisions/'.$revision->id.'/portada.jpg',
        'file_name' => 'portada.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 100,
        'display_order' => 1,
        'alt_text' => $alt,
    ]);
}

test('a guest sees only publishable experiences in the catalog', function () {
    publicRevision(publicExperience(), 'Corte publicado');
    publicRevision(publicExperience(Experience::STATUS_PENDING), 'Corte pendiente', approved: false);
    publicRevision(publicExperience(Experience::STATUS_REJECTED), 'Corte rechazado', approved: false);

    $deleted = publicExperience();
    publicRevision($deleted, 'Corte eliminado');
    $deleted->delete();

    // Aprobada, pero con una versión nueva todavía sin aprobar: no se muestra ninguna de las dos.
    $edited = publicExperience();
    publicRevision($edited, 'Versión aprobada anterior');
    publicRevision($edited, 'Versión nueva sin aprobar', version: 2, approved: false);

    $this->get(route('community.experiences.index'))
        ->assertOk()
        ->assertSee('Corte publicado')
        ->assertDontSee('Corte pendiente')
        ->assertDontSee('Corte rechazado')
        ->assertDontSee('Corte eliminado')
        ->assertDontSee('Versión aprobada anterior')
        ->assertDontSee('Versión nueva sin aprobar');
});

test('a guest gets the public layout without account data or the assistant', function () {
    $this->get(route('community.experiences.index'))
        ->assertOk()
        ->assertSee(route('login'), false)
        ->assertSee('Crear una cuenta')
        ->assertDontSee(route('dashboard'), false);
});

test('a guest can search and filter the catalog', function () {
    publicRevision(publicExperience(), 'Corte de acrílico');
    $other = WorkType::firstOrCreate(['name' => 'Grabado'], ['active' => true]);
    publicRevision(publicExperience(), 'Grabado de cuero', attributes: ['work_type_id' => $other->id]);

    Livewire::test('pages::experiences.index')
        ->set('search', 'acrílico')
        ->assertSee('Corte de acrílico')
        ->assertDontSee('Grabado de cuero')
        ->set('search', '')
        ->set('workTypeId', (string) $other->id)
        ->assertSee('Grabado de cuero')
        ->assertDontSee('Corte de acrílico');
});

test('the catalog declares a canonical url and description for search engines', function () {
    $this->get(route('community.experiences.index', ['search' => 'mdf', 'page' => 1]))
        ->assertOk()
        ->assertSee('<link rel="canonical" href="'.route('community.experiences.index').'" />', false)
        ->assertSee('<meta name="description" content="Parámetros y resultados de trabajos láser', false)
        ->assertSee('<meta property="og:title" content="Explorador de experiencias" />', false);
});

test('a guest can open a publishable experience with social preview tags', function () {
    $experience = publicExperience();
    $revision = publicRevision($experience, 'Corte de MDF 3 mm');
    $photo = publicPhotoRecord($revision, 'Pieza cortada');

    $canonical = route('community.experiences.show', $experience->id);

    $this->get(route('community.experiences.show', ['experience' => $experience->id, 'page' => 2, 'search' => 'mdf']))
        ->assertOk()
        ->assertSee('Corte de MDF 3 mm')
        ->assertSee('Ana Grabadora')
        ->assertSee('<link rel="canonical" href="'.$canonical.'" />', false)
        ->assertSee('<meta property="og:type" content="article" />', false)
        ->assertSee('<meta property="og:title" content="Corte de MDF 3 mm" />', false)
        ->assertSee('<meta property="og:url" content="'.$canonical.'" />', false)
        ->assertSee('<meta property="og:image" content="'.route('experience-photos.show', $photo).'" />', false)
        ->assertSee('<meta property="og:image:alt" content="Pieza cortada" />', false)
        ->assertSee('<meta name="twitter:card" content="summary_large_image" />', false)
        ->assertSee('Corte en MDF. Corte limpio en una sola pasada', false)
        ->assertSee('application/ld+json', false)
        ->assertSee('Compartir experiencia');
});

test('a guest does not get the author profile photo', function () {
    $author = User::factory()->create(['name' => 'Ana Grabadora', 'avatar_path' => 'avatars/ana.jpg']);
    $experience = publicExperience(owner: $author);
    publicRevision($experience, 'Corte con autor');

    $this->get(route('community.experiences.show', $experience->id))
        ->assertOk()
        ->assertSee('Ana Grabadora')
        ->assertDontSee(route('users.photo', $author), false)
        ->assertDontSee($author->email);

    // Un miembro con sesión la sigue viendo.
    $this->actingAs(User::factory()->create())
        ->get(route('community.experiences.show', $experience->id))
        ->assertOk()
        ->assertSee(route('users.photo', $author), false);
});

test('a guest gets not found for experiences that are not public', function (string $status, bool $approved, bool $deleted) {
    $experience = publicExperience($status);
    publicRevision($experience, 'Experiencia oculta', approved: $approved);
    if ($deleted) {
        $experience->delete();
    }

    $this->get(route('community.experiences.show', $experience->id))
        ->assertNotFound()
        ->assertDontSee('Experiencia oculta');
})->with([
    'pendiente' => [Experience::STATUS_PENDING, false, false],
    'rechazada' => [Experience::STATUS_REJECTED, false, false],
    'eliminada' => [Experience::STATUS_APPROVED, true, true],
]);

test('a guest only gets photos of the current approved version', function () {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake((string) config('photos.disk'));

    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $experience = publicExperience(Experience::STATUS_PENDING, $owner);
    $revision = publicRevision($experience, 'Con foto', approved: false, attributes: ['submitted_at' => null]);
    $photo = app(StorePhoto::class)->execute($owner, $revision, UploadedFile::fake()->image('pieza.jpg'));

    // Pendiente: la foto no es pública.
    $this->get(route('experience-photos.show', $photo))->assertForbidden();

    // Aprobada: la foto se puede ver sin sesión (catálogo y vista previa en redes).
    $experience->update(['status' => Experience::STATUS_APPROVED]);
    $revision->moderations()->create([
        'moderator_id' => $owner->id,
        'decision' => Experience::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);
    $this->get(route('experience-photos.show', $photo))->assertOk();

    // Con una versión nueva sin aprobar, la foto de la versión anterior deja de ser pública.
    publicRevision($experience, 'Con foto v2', version: 2, approved: false);
    $this->get(route('experience-photos.show', $photo))->assertForbidden();
});

test('publishing, editing, moderating and the assistant still require an account', function () {
    $this->get(route('my-experiences.create'))->assertRedirect(route('login'));
    $this->get(route('my-experiences.index'))->assertRedirect(route('login'));
    $this->get(route('my-experiences.edit', 1))->assertRedirect(route('login'));
    $this->get(route('administration.experiences.pending'))->assertRedirect(route('login'));
    $this->postJson(route('assistant.ask'), ['question' => 'hola'])->assertUnauthorized();
    $this->postJson(route('experiences.own.store'))->assertUnauthorized();
    $this->postJson(route('moderation.revisions.approve', [1, 1]))->assertUnauthorized();
    $this->getJson(route('experiences.index'))->assertUnauthorized();
    $this->get(route('users.photo', 1))->assertRedirect(route('login'));
});

test('the sitemap lists the catalog and only publishable experiences', function () {
    $published = publicExperience();
    publicRevision($published, 'Publicada');
    $pending = publicExperience(Experience::STATUS_PENDING);
    publicRevision($pending, 'Pendiente', approved: false);

    $response = $this->get(route('sitemap'))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee('<loc>'.route('community.experiences.index').'</loc>', false)
        ->assertSee('<loc>'.route('community.experiences.show', $published->id).'</loc>', false)
        ->assertDontSee('<loc>'.route('community.experiences.show', $pending->id).'</loc>', false);

    expect(simplexml_load_string($response->getContent()))->not->toBeFalse();
});

test('the landing page links to the public catalog', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee(route('community.experiences.index'), false);
});

test('the landing links material samples and work types to the filtered catalog and lists the latest experiences', function () {
    $revision = publicRevision(publicExperience(), 'Corte publicado en MDF');
    $pending = publicRevision(publicExperience(Experience::STATUS_PENDING), 'Corte sin aprobar', approved: false);

    $this->get(route('home'))
        ->assertOk()
        ->assertSeeHtml('href="'.e(route('community.experiences.index', ['material_id' => $revision->material_id])).'"')
        ->assertSeeHtml('href="'.e(route('community.experiences.index', ['work_type_id' => $revision->work_type_id])).'"')
        ->assertSeeHtml('href="'.route('community.experiences.show', $revision->experience_id).'"')
        ->assertSee('Corte publicado en MDF')
        ->assertSee('1 experiencia')
        ->assertDontSee($pending->title);
});
