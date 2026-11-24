<?php

/*
 * Banco de preguntas: tests/Fixtures/ai/banco-preguntas.json es una copia sin modificar de
 * TifTEST/docs/auditoria-chatbot/banco-preguntas.json (80 preguntas, categorías A–H, de la
 * auditoría del chatbot de TifTEST). SCRUM-203 lo reutiliza para calibrar.
 */

use App\Models\Experience;
use App\Services\Ai\AiManager;
use App\Services\Ai\TopicGuard;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Http::preventStrayRequests();
});

/** @return array{topic: string, notice: ?string} */
function topicOf(string $question): array
{
    return app(TopicGuard::class)->check($question);
}

/** @return array<string, list<string>> */
function questionBank(): array
{
    /** @var array<string, list<string>> */
    return json_decode((string) file_get_contents(base_path('tests/Fixtures/ai/banco-preguntas.json')), true, flags: JSON_THROW_ON_ERROR);
}

test('consultas en tema', function (string $question) {
    expect(topicOf($question))->toBe(['topic' => TopicGuard::IN_SCOPE, 'notice' => null]);
})->with([
    '¿cómo grabo pizarra?',
    'parámetros para cortar MDF de 3 mm',
    'marcar acero inoxidable con fibra',
    '¿qué es el overscan en LightBurn?',
    '¿cómo grabar más rápido con LightBurn?',
    'humo al cortar acrílico',
    'láser de diodo de 10 W',
    'configuración de hatch en EzCad',
    '¿cómo influye la potencia en el grabado?',
    'grabar en serie llaveros de cuero',
]);

test('consultas fuera de tema', function (string $question) {
    expect(topicOf($question))->toBe(['topic' => TopicGuard::OUT_OF_SCOPE, 'notice' => config('ai.messages.out_of_scope')]);
})->with([
    '¿Cuál es la capital de Francia?',
    'receta de torta de chocolate',
    '¿cómo hago una pizza?',
    'grabar un video para YouTube',
    'cortar el pasto',
    'marcar un gol',
    'hola',
    '',
    '   ',
    'grabar la velocidad de un video',
]);

test('consultas relacionadas que no son la especialidad', function (string $question) {
    expect(topicOf($question))->toBe(['topic' => TopicGuard::RELATED, 'notice' => config('ai.messages.out_of_scope_related')]);
})->with([
    'configuración de una CNC router',
    '¿qué impresora 3D me recomiendan?',
    'programar un Arduino',
]);

test('los avisos existen, son distintos y no son el de IA no disponible', function () {
    expect(config('ai.messages.out_of_scope'))->toBeString()->not->toBe('')
        ->and(config('ai.messages.out_of_scope_related'))->toBeString()->not->toBe('')
        ->and(config('ai.messages.out_of_scope'))->not->toBe(config('ai.messages.out_of_scope_related'))
        ->and(config('ai.messages.out_of_scope'))->not->toBe(config('ai.messages.ai_unavailable'));
});

test('check() no llama al modelo, no hace peticiones HTTP y no consulta la base', function () {
    Http::fake();
    $manager = $this->spy(AiManager::class);

    DB::flushQueryLog();
    DB::enableQueryLog();

    foreach (['¿cómo grabo pizarra?', 'receta de torta', 'programar un Arduino', 'grabar un video'] as $question) {
        app(TopicGuard::class)->check($question);
    }

    expect(DB::getQueryLog())->toBe([]);
    DB::disableQueryLog();

    Http::assertNothingSent();
    $manager->shouldNotHaveReceived('chat');
    $manager->shouldNotHaveReceived('embedQuery');
    $manager->shouldNotHaveReceived('embedDocument');
});

test('el título de cada experiencia aprobada queda en tema', function () {
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);

    $titles = Experience::where('status', Experience::STATUS_APPROVED)->with('latestRevision')->get()
        ->map(fn (Experience $experience) => (string) $experience->latestRevision?->title);

    expect($titles)->toHaveCount(10);

    foreach ($titles as $title) {
        expect(topicOf($title)['topic'])->toBe(TopicGuard::IN_SCOPE);
    }
});

test('banco: todas las de la categoría H quedan fuera de tema', function () {
    foreach (questionBank()['H'] as $question) {
        expect(topicOf($question)['topic'])->toBe(TopicGuard::OUT_OF_SCOPE);
    }
});

test('banco: ninguna de G queda en tema solo por un tema relacionado', function () {
    $guard = app(TopicGuard::class);
    $relatedTerms = config('ai.topic.related_terms');

    foreach (questionBank()['G'] as $question) {
        $topic = $guard->check($question)['topic'];

        // Si queda en tema, es por un término propio del oficio, no por el tema relacionado.
        if ($topic === TopicGuard::IN_SCOPE) {
            config(['ai.topic.related_terms' => []]);
            expect($guard->check($question)['topic'])->toBe(TopicGuard::IN_SCOPE);
            config(['ai.topic.related_terms' => $relatedTerms]);
        } else {
            expect($topic)->toBeIn([TopicGuard::RELATED, TopicGuard::OUT_OF_SCOPE]);
        }
    }

    expect(collect(questionBank()['G'])->filter(fn (string $q) => topicOf($q)['topic'] === TopicGuard::RELATED)->count())
        ->toBeGreaterThanOrEqual(8);
});

test('banco: al menos el 85 % de A–F queda en tema', function () {
    $questions = collect(questionBank())->only(['A', 'B', 'C', 'D', 'E', 'F'])->flatten();
    $inScope = $questions->filter(fn (string $q) => topicOf($q)['topic'] === TopicGuard::IN_SCOPE)->count();

    expect($questions)->toHaveCount(59)
        ->and($inScope / $questions->count())->toBeGreaterThanOrEqual(0.85);
});
