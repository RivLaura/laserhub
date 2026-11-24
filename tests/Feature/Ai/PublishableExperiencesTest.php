<?php

use App\Models\Experience;
use App\Models\User;
use App\Services\Ai\Knowledge\PublishableExperiences;
use App\Services\Ai\Knowledge\RevisionTechnicalText;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);
});

function publishable(): PublishableExperiences
{
    return app(PublishableExperiences::class);
}

function experienceTitled(string $titleStart): Experience
{
    return Experience::withTrashed()
        ->whereHas('revisions', fn ($query) => $query->where('title', 'like', $titleStart.'%'))
        ->firstOrFail();
}

/** @return list<string> */
function notPublishableTitles(): array
{
    return [
        'Corte de papel kraft',            // pendiente enviada
        'Grabado en madera de bambú',      // pendiente enviada
        'Corte de acrílico 5 mm',          // borrador
        'Grabado en goma EVA',             // rechazada
        'Marcado en aluminio anodizado',   // rechazada
        'Grabado en madera de haya',       // aprobada y modificada: revisión 2 pendiente
        'Corte de acrílico espejado',      // aprobada y eliminada
    ];
}

test('query() devuelve exactamente las 10 aprobadas', function () {
    $ids = publishable()->query()->pluck('id')->sort()->values()->all();

    $expected = Experience::where('status', Experience::STATUS_APPROVED)->pluck('id')->sort()->values()->all();

    expect($ids)->toHaveCount(10)
        ->and($ids)->toBe($expected);
});

test('query() nunca devuelve pendientes, rechazadas, borradores, eliminadas ni la aprobada y modificada', function () {
    $ids = publishable()->query()->pluck('id')->all();

    foreach (notPublishableTitles() as $title) {
        expect($ids)->not->toContain(experienceTitled($title)->id);
    }

    expect(publishable()->query()->whereIn('status', [Experience::STATUS_PENDING, Experience::STATUS_REJECTED])->exists())->toBeFalse();
});

test('para la cerámica corregida devuelve la versión 2', function () {
    $experience = experienceTitled('Grabado en cerámica');
    $fromQuery = publishable()->query()->whereKey($experience->id)->firstOrFail();

    expect(publishable()->revisionFor($experience)?->version_number)->toBe(2)
        ->and($fromQuery->latestRevision?->version_number)->toBe(2)
        ->and(publishable()->revisionFor($fromQuery)?->id)->toBe($fromQuery->latestRevision?->id);
});

test('cada revisión publicable cumple la policy de Laura para un usuario común', function () {
    $reader = User::factory()->create();
    $reader->assignRole('usuario');

    foreach (publishable()->query()->get() as $experience) {
        $revision = publishable()->revisionFor($experience);

        expect($revision)->not->toBeNull()
            ->and($experience->user_id)->not->toBe($reader->id)
            ->and($experience->status)->toBe(Experience::STATUS_APPROVED)
            ->and($revision?->version_number)->toBe($experience->revisions()->max('version_number'))
            ->and($revision?->moderations()->where('decision', Experience::STATUS_APPROVED)->exists())->toBeTrue()
            ->and(Gate::forUser($reader)->allows('view', $experience))->toBeTrue()
            ->and(Gate::forUser($reader)->allows('view', $revision))->toBeTrue();
    }
});

test('las no publicables no tienen revisión y la policy tampoco deja verlas', function (string $title) {
    $reader = User::factory()->create();
    $reader->assignRole('usuario');
    $experience = experienceTitled($title);

    expect(publishable()->revisionFor($experience))->toBeNull()
        ->and(publishable()->isPublishable($experience))->toBeFalse();

    // ExperienceRevisionPolicy::view() lee $revision->experience, que es null si la experiencia
    // está eliminada (la relación excluye las eliminadas): para esa se comprueba ExperiencePolicy.
    if ($experience->trashed()) {
        expect(Gate::forUser($reader)->allows('view', $experience))->toBeFalse();
    } else {
        expect(Gate::forUser($reader)->allows('view', $experience->latestRevision))->toBeFalse();
    }
})->with(notPublishableTitles());

test('las publicables son publicables', function () {
    foreach (publishable()->query()->get() as $experience) {
        expect(publishable()->isPublishable($experience))->toBeTrue();
    }
});

test('con la precarga de query() technical() no hace consultas adicionales', function () {
    $experiences = publishable()->query()->get();
    $text = app(RevisionTechnicalText::class);

    DB::flushQueryLog();
    DB::enableQueryLog();

    foreach ($experiences as $experience) {
        expect($text->technical($experience->latestRevision))->not->toBe('');
    }

    expect(DB::getQueryLog())->toBe([]);
    DB::disableQueryLog();
});
