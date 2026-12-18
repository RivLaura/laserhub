<?php

use App\Actions\Experiences\GetAdminExperienceCurrentRevision;
use App\Actions\Experiences\ListAdminExperiences;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function createScrum148Revision(Experience $experience, int $version, string $title, bool $submitted): ExperienceRevision
{
    return $experience->revisions()->create([
        'version_number' => $version,
        'title' => $title,
        'description' => 'Contenido privado del resumen',
        'result' => 'Resultado',
        'material_id' => Material::firstOrCreate(['name' => 'MDF'])->id,
        'work_type_id' => WorkType::firstOrCreate(['name' => 'Grabado'])->id,
        'submitted_at' => $submitted ? now() : null,
    ]);
}

test('administrative experience reads preserve global status, current revision, and decision independently', function () {
    $administrator = User::factory()->create()->assignRole('administrador');
    $owner = User::factory()->create(['name' => 'Ana', 'last_name' => 'Paz']);
    $otherOwner = User::factory()->create(['name' => 'Bruno', 'last_name' => 'Díaz'])->assignRole('usuario');
    $pending = $owner->experiences()->create(['status' => 'pending']);
    $draft = $owner->experiences()->create(['status' => 'pending']);
    $approved = $otherOwner->experiences()->create(['status' => 'approved']);
    $rejected = $owner->experiences()->create(['status' => 'rejected']);
    $withoutRevision = $owner->experiences()->create(['status' => 'pending']);
    $deleted = $owner->experiences()->create(['status' => 'pending']);
    $deleted->delete();

    $pendingRevision = createScrum148Revision($pending, 1, 'Prueba enviada', true);
    $draftRevision = createScrum148Revision($draft, 1, 'Prueba borrador', false);
    $approvedRevision = createScrum148Revision($approved, 1, 'Aprobada', true);
    $correction = createScrum148Revision($rejected, 2, 'Corrección vigente', false);
    $historical = createScrum148Revision($rejected, 1, 'Prueba histórica', true);
    createScrum148Revision($deleted, 1, 'Eliminada', true);

    foreach ([[$approvedRevision, 'approved'], [$historical, 'rejected']] as [$revision, $decision]) {
        $revision->moderations()->create([
            'moderator_id' => $administrator->id,
            'decision' => $decision,
            'reviewed_at' => now(),
            'reason' => 'Motivo interno',
            'observation' => 'Observación interna',
        ]);
    }

    $tables = ['users', 'experiences', 'experience_revisions', 'moderations'];
    $before = array_map(fn (string $table) => DB::table($table)->orderBy('id')->get()->toArray(), $tables);

    $rows = collect($this->actingAs($administrator)
        ->getJson(route('admin.experiences.index'))
        ->assertOk()
        ->assertJsonPath('total', 5)
        ->assertJsonPath('current_page', 1)
        ->assertJsonPath('per_page', 15)
        ->json('data'))->keyBy('id');

    foreach ($rows as $row) {
        expect(array_keys($row))->toEqualCanonicalizing(['id', 'status', 'author', 'created_at', 'updated_at', 'latest_revision']);

        $expectedAuthor = $row['id'] === $approved->id ? $otherOwner : $owner;
        expect($row['author'])->toEqual([
            'id' => $expectedAuthor->id,
            'name' => $expectedAuthor->name,
            'last_name' => $expectedAuthor->last_name,
        ]);

        $revision = $row['latest_revision'];

        if ($revision !== null) {
            expect(array_keys($revision))->toEqualCanonicalizing(['id', 'version_number', 'title', 'submitted_at', 'moderation']);

            if ($revision['moderation'] !== null) {
                expect(array_keys($revision['moderation']))->toEqualCanonicalizing(['decision', 'reviewed_at']);
            }
        }
    }

    expect($rows->get($pending->id)['latest_revision']['submitted_at'])->toBe($pendingRevision->submitted_at->toISOString())
        ->and($rows->get($draft->id)['latest_revision']['id'])->toBe($draftRevision->id)
        ->and($rows->get($draft->id)['latest_revision']['submitted_at'])->toBeNull()
        ->and($rows->get($withoutRevision->id)['latest_revision'])->toBeNull()
        ->and($rows->has($deleted->id))->toBeFalse();

    expect($rows->get($approved->id)['status'])->toBe('approved')
        ->and($rows->get($approved->id)['latest_revision']['moderation'])->toBe([
            'decision' => 'approved',
            'reviewed_at' => $approvedRevision->moderations()->firstOrFail()->reviewed_at->toISOString(),
        ])
        ->and($rows->get($rejected->id)['status'])->toBe('rejected')
        ->and($rows->get($rejected->id)['latest_revision'])->toBe([
            'id' => $correction->id,
            'version_number' => 2,
            'title' => 'Corrección vigente',
            'submitted_at' => null,
            'moderation' => null,
        ]);

    $this->getJson(route('admin.experiences.current-revision.show', [
        'experience' => $rejected->id,
        'revision' => $approvedRevision->id,
    ]))->assertOk()->assertExactJson([
        'experience' => [
            'id' => $rejected->id,
            'status' => 'rejected',
            'author' => ['id' => $owner->id, 'name' => $owner->name, 'last_name' => $owner->last_name],
        ],
        'latest_revision' => $rows->get($rejected->id)['latest_revision'],
    ]);

    $this->getJson(route('admin.experiences.index', ['submitted' => '0']))
        ->assertOk()
        ->assertJsonPath('total', 2)
        ->assertJsonPath('data.0.id', $rejected->id)
        ->assertJsonPath('data.1.id', $draft->id);

    $this->getJson(route('admin.experiences.index', ['submitted' => '1', 'status' => 'pending', 'search' => 'Prueba']))
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.id', $pending->id);

    $this->getJson(route('admin.experiences.index', ['search' => 'histórica']))
        ->assertOk()
        ->assertJsonPath('data', []);

    $after = array_map(fn (string $table) => DB::table($table)->orderBy('id')->get()->toArray(), $tables);
    expect($after)->toEqual($before);
});

test('experience filters are carried across pages and the expected sort order is retained', function () {
    $administrator = User::factory()->create()->assignRole('administrador');
    $owner = User::factory()->create();
    $first = $owner->experiences()->create(['status' => 'pending']);
    $second = $owner->experiences()->create(['status' => 'pending']);
    createScrum148Revision($first, 1, 'Grabado fino', true);
    createScrum148Revision($second, 1, 'Grabado profundo', true);
    $approved = $owner->experiences()->create(['status' => 'approved']);
    $rejected = $owner->experiences()->create(['status' => 'rejected']);
    $draft = $owner->experiences()->create(['status' => 'pending']);
    $unrelated = $owner->experiences()->create(['status' => 'pending']);
    createScrum148Revision($approved, 1, 'Grabado fino', true);
    createScrum148Revision($rejected, 1, 'Grabado fino', true);
    createScrum148Revision($draft, 1, 'Grabado fino', false);
    createScrum148Revision($unrelated, 1, 'Corte fino', true);

    $filters = ['search' => 'Grabado', 'submitted' => '1', 'status' => 'pending', 'sort_by' => 'id', 'sort_direction' => 'asc', 'per_page' => 1];

    $response = $this->actingAs($administrator)->getJson(route('admin.experiences.index', $filters))
        ->assertOk()
        ->assertJsonPath('data.0.id', $first->id)
        ->assertJsonPath('total', 2);

    $nextPageUrl = $response->json('next_page_url');
    parse_str(parse_url($nextPageUrl, PHP_URL_QUERY), $nextPageParameters);
    expect($nextPageParameters)->toEqual([...$filters, 'per_page' => '1', 'page' => '2']);

    $secondPage = $this->getJson($nextPageUrl)
        ->assertOk()
        ->assertJsonPath('current_page', 2)
        ->assertJsonPath('total', 2)
        ->assertJsonPath('data.0.id', $second->id)
        ->assertJsonPath('next_page_url', null);

    parse_str(parse_url($secondPage->json('prev_page_url'), PHP_URL_QUERY), $previousPageParameters);
    expect($previousPageParameters)->toEqual([...$filters, 'per_page' => '1', 'page' => '1']);

    $seenIds = [...array_column($response->json('data'), 'id'), ...array_column($secondPage->json('data'), 'id')];
    expect($seenIds)->toBe([$first->id, $second->id]);

    $individualFilters = [
        [['status' => 'pending'], [$first->id, $second->id, $draft->id, $unrelated->id]],
        [['status' => 'approved'], [$approved->id]],
        [['status' => 'rejected'], [$rejected->id]],
        [['submitted' => '1'], [$first->id, $second->id, $approved->id, $rejected->id, $unrelated->id]],
        [['submitted' => '0'], [$draft->id]],
        [['search' => 'Grabado'], [$first->id, $second->id, $approved->id, $rejected->id, $draft->id]],
    ];

    foreach ($individualFilters as [$filter, $expectedIds]) {
        $filtered = $this->getJson(route('admin.experiences.index', [...$filter, 'sort_by' => 'id', 'sort_direction' => 'asc']))
            ->assertOk()
            ->assertJsonPath('total', count($expectedIds));

        expect(array_column($filtered->json('data'), 'id'))->toBe($expectedIds);
    }

    $this->getJson(route('admin.experiences.index', [...$filters, 'page' => 10000]))
        ->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('next_page_url', null);
});

test('administrative experience reads handle invalid query parameters and missing current revisions', function () {
    $administrator = User::factory()->create()->assignRole('administrador');
    $owner = User::factory()->create();
    $withoutRevision = $owner->experiences()->create(['status' => 'pending']);
    $deleted = $owner->experiences()->create(['status' => 'pending']);
    createScrum148Revision($deleted, 1, 'Eliminada', true);
    $deleted->delete();

    $this->actingAs($administrator)->getJson(route('admin.experiences.index', [
        'status' => 'draft',
        'submitted' => 2,
        'search' => str_repeat('x', 101),
        'sort_by' => 'title',
        'sort_direction' => 'invalid',
        'page' => 0,
        'per_page' => 0,
    ]))->assertUnprocessable()->assertJsonValidationErrors([
        'status', 'submitted', 'search', 'sort_by', 'sort_direction', 'page', 'per_page',
    ]);

    foreach (['invalid', '0', '99999999', '99999999999999999999999', $withoutRevision->id, $deleted->id] as $id) {
        $this->getJson(route('admin.experiences.current-revision.show', $id))->assertNotFound();
    }
});

test('both administrative experience reads require a session', function () {
    $this->getJson(route('admin.experiences.index'))->assertUnauthorized();
    $this->getJson(route('admin.experiences.current-revision.show', 'bad-id'))->assertUnauthorized();
});

test('both experience reads deny each unauthorized actor over HTTP and through their actions', function (string $profile) {
    $actor = match ($profile) {
        'unverified' => User::factory()->unverified()->create()->assignRole('administrador'),
        'regular', 'isolated' => User::factory()->create()->assignRole('usuario'),
        default => User::factory()->create()->assignRole('administrador'),
    };

    match ($profile) {
        'missing-area' => Role::findByName('administrador')->revokePermissionTo('admin.access'),
        'missing-specific' => Role::findByName('administrador')->revokePermissionTo('experiences.moderate'),
        'isolated' => $actor->givePermissionTo('experiences.moderate'),
        default => null,
    };

    $this->actingAs($actor)->getJson(route('admin.experiences.index', ['page' => 0]))->assertForbidden();
    $this->getJson(route('admin.experiences.current-revision.show', 'bad-id'))->assertForbidden();

    $authorizedSession = User::factory()->create()->assignRole('administrador');
    $authorizedSession->givePermissionTo('admin.access', 'experiences.moderate');
    $this->actingAs($authorizedSession);

    expect(fn () => app(ListAdminExperiences::class)->execute($actor))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(GetAdminExperienceCurrentRevision::class)->execute($actor, 1))
        ->toThrow(AuthorizationException::class);
})->with(['unverified', 'regular', 'missing-area', 'missing-specific', 'isolated']);

test('the new administrative contract registers only read operations', function () {
    $routes = Route::getRoutes();

    foreach (['admin.users.index', 'admin.experiences.index', 'admin.experiences.current-revision.show'] as $name) {
        expect($routes->getByName($name)->methods())->toBe(['GET', 'HEAD']);
    }
});

test('both administrative experience reads require the administrator role even with both permissions', function () {
    $actor = User::factory()->create()->assignRole('usuario');
    $actor->givePermissionTo('admin.access', 'experiences.moderate');
    $administrator = User::factory()->create()->assignRole('administrador');
    $experience = $actor->experiences()->create(['status' => 'pending']);
    createScrum148Revision($experience, 1, 'Experiencia existente', true);

    expect($actor->hasVerifiedEmail())->toBeTrue();
    expect($actor->hasRole('administrador'))->toBeFalse();
    expect($actor->hasAllPermissions(['admin.access', 'experiences.moderate']))->toBeTrue();

    $index = route('admin.experiences.index');
    $detail = route('admin.experiences.current-revision.show', $experience->id);

    $this->actingAs($actor)->getJson($index)->assertForbidden();
    $this->getJson($detail)->assertForbidden();

    $this->actingAs($administrator)->getJson($index)->assertOk();
    $this->getJson($detail)->assertOk();
    expect(fn () => app(ListAdminExperiences::class)->execute($actor))->toThrow(AuthorizationException::class);
    expect(fn () => app(GetAdminExperienceCurrentRevision::class)->execute($actor, $experience->id))
        ->toThrow(AuthorizationException::class);
});
