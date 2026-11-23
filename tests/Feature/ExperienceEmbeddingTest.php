<?php

use App\Models\Experience;
use App\Models\ExperienceEmbedding;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

/**
 * Crea una revisión válida para realizar pruebas
 * de almacenamiento de embeddings.
 */
function createRevisionForEmbeddingTest(): ExperienceRevision
{
    $user = User::factory()->create();

    $material = Material::query()->create([
        'name' => 'Material de prueba',
        'active' => true,
    ]);

    $workType = WorkType::query()->create([
        'name' => 'Grabado de prueba',
        'active' => true,
    ]);

    $experience = Experience::query()->create([
        'user_id' => $user->id,
        'status' => Experience::STATUS_APPROVED,
    ]);

    return ExperienceRevision::query()->create([
        'experience_id' => $experience->id,
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Grabado láser de prueba',
        'description' => 'Experiencia técnica de prueba',
        'result' => 'Resultado satisfactorio',
    ]);
}

test('la tabla de embeddings contiene los campos necesarios', function () {
    expect(Schema::hasTable('experience_embeddings'))->toBeTrue();

    expect(Schema::hasColumns('experience_embeddings', [
        'id',
        'experience_revision_id',
        'provider',
        'model',
        'dimensions',
        'vector',
        'content_hash',
        'metadata',
        'created_at',
        'updated_at',
    ]))->toBeTrue();
});

test('permite guardar un embedding y recuperar sus datos', function () {
    $revision = createRevisionForEmbeddingTest();

    $embedding = ExperienceEmbedding::query()->create([
        'experience_revision_id' => $revision->id,
        'provider' => 'ollama',
        'model' => 'modelo-embeddings-prueba',
        'dimensions' => 3,
        'vector' => [0.1, 0.2, 0.3],
        'content_hash' => hash('sha256', 'contenido técnico'),
        'metadata' => [
            'format_version' => 1,
        ],
    ]);

    $stored = ExperienceEmbedding::query()
        ->findOrFail($embedding->id);

    expect($stored->provider)->toBe('ollama')
        ->and($stored->dimensions)->toBe(3)
        ->and($stored->vector)->toBe([0.1, 0.2, 0.3])
        ->and($stored->metadata)->toBe(['format_version' => 1]);
});

test('el embedding pertenece a la revisión correcta', function () {
    $revision = createRevisionForEmbeddingTest();

    $embedding = ExperienceEmbedding::query()->create([
        'experience_revision_id' => $revision->id,
        'provider' => 'ollama',
        'model' => 'modelo-embeddings-prueba',
        'dimensions' => 2,
        'vector' => [0.1, 0.2],
        'content_hash' => hash('sha256', 'contenido técnico'),
    ]);

    expect($embedding->experienceRevision->id)->toBe($revision->id);

    expect(
        $revision->embeddings()
            ->whereKey($embedding->id)
            ->exists()
    )->toBeTrue();
});

test('impide duplicar embeddings de la misma revisión proveedor y modelo', function () {
    $revision = createRevisionForEmbeddingTest();

    $data = [
        'experience_revision_id' => $revision->id,
        'provider' => 'ollama',
        'model' => 'modelo-embeddings-prueba',
        'dimensions' => 2,
        'vector' => [0.1, 0.2],
        'content_hash' => hash('sha256', 'contenido técnico'),
    ];

    ExperienceEmbedding::query()->create($data);

    expect(fn () => ExperienceEmbedding::query()->create($data))
        ->toThrow(QueryException::class);
});

test('permite embeddings de distintos modelos para una misma revisión', function () {
    $revision = createRevisionForEmbeddingTest();

    foreach (['modelo-local', 'modelo-externo'] as $model) {
        ExperienceEmbedding::query()->create([
            'experience_revision_id' => $revision->id,
            'provider' => 'prueba',
            'model' => $model,
            'dimensions' => 2,
            'vector' => [0.1, 0.2],
            'content_hash' => hash('sha256', 'contenido técnico'),
        ]);
    }

    expect($revision->embeddings()->count())->toBe(2);
});

test('impide guardar embeddings de revisiones inexistentes', function () {
    expect(fn () => ExperienceEmbedding::query()->create([
        'experience_revision_id' => 999999,
        'provider' => 'ollama',
        'model' => 'modelo-embeddings-prueba',
        'dimensions' => 2,
        'vector' => [0.1, 0.2],
        'content_hash' => hash('sha256', 'contenido técnico'),
    ]))->toThrow(QueryException::class);
});
