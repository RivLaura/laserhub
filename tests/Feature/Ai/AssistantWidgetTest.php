<?php

/*
 * SCRUM-162 — Interfaz del asistente (<livewire:assistant>, resources/views/components/⚡assistant.blade.php).
 * Solo para usuarios autenticados con el correo verificado, administradores incluidos. El layout lo monta solo
 * en las rutas comunitarias habilitadas para verificados. El componente lo vuelve a exigir en boot().
 *
 * SCRUM-163 — Conexión con ChatbotService: ask() muestra la pregunta y generateAnswer() trae la respuesta (en el
 * navegador la dispara $this->js; en Livewire::test se llama a mano). Ninguna prueba llama a un proveedor real:
 * las que consultan usan FakeAiProvider con el armado de AssistantEndpointTest (assistantWidgetFake()).
 *
 * SCRUM-195 — Bienvenida y preguntas sugeridas (config('ai.assistant'), vía ChatbotService).
 *
 * SCRUM-167 — Banda de estado de cada respuesta (título por status + notice) y aviso de disponibilidad
 * (ChatbotService::health()) al abrir el panel.
 *
 * SCRUM-197 — Experiencias de respaldo: tarjetas con enlace a la experiencia aprobada y citas [En] del answer
 * como enlaces a su tarjeta.
 */

use App\Models\Category;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use App\Services\Ai\AiManager;
use App\Services\Ai\ChatbotService;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\RagService;
use Database\Seeders\AiExperienceSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SampleDataSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery\MockInterface;
use Tests\Support\FakeAiProvider;

beforeEach(function () {
    Http::preventStrayRequests();
});

function assistantWidgetUser(bool $verified = true): User
{
    $factory = User::factory();

    return ($verified ? $factory : $factory->unverified())->create();
}

function assistantWidgetRevision(User $user, bool $approved = false): ExperienceRevision
{
    $experience = $user->experiences()->create([
        'status' => $approved ? Experience::STATUS_APPROVED : Experience::STATUS_PENDING,
    ]);
    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'title' => 'Grabado de prueba',
        'description' => 'Descripción',
        'result' => 'Resultado',
        'material_id' => Material::firstOrCreate(['name' => 'MDF'], ['active' => true])->id,
        'work_type_id' => WorkType::firstOrCreate(['name' => 'Grabado'], ['active' => true])->id,
        'submitted_at' => $approved ? now() : null,
    ]);

    if ($approved) {
        $revision->moderations()->create([
            'moderator_id' => $user->id,
            'decision' => Experience::STATUS_APPROVED,
            'reviewed_at' => now(),
        ]);
    }

    return $revision;
}

/**
 * Armado de AssistantEndpointTest: seeder, fotos falsas y un único proveedor falso, sin alternativo ni pausa.
 * $seeder permite usar la demo local (SampleDataSeeder) en lugar de los datos de prueba: no se combinan.
 *
 * @param  class-string<Seeder>  $seeder
 */
function assistantWidgetFake(string|Throwable|null $chatResponse = null, string $seeder = AiExperienceSeeder::class): FakeAiProvider
{
    Storage::fake('experience_photos');
    test()->seed($seeder);
    config(['ai.fallback_provider' => null, 'ai.provider_cooldown_seconds' => 0]);

    $fake = $chatResponse !== null
        ? new FakeAiProvider(name: 'falso', chatResponse: $chatResponse)
        : new class(name: 'falso') extends FakeAiProvider
        {
            public function chat(string $system, array $messages): string
            {
                parent::chat($system, $messages);
                $firstBlock = explode("\n\n", $messages[0]['content'], 2)[0];

                if (preg_match('/^Resultado: ([^\r\n]+)/m', $firstBlock, $result) === 1) {
                    return json_encode([['community', 'E1', 'result', null, 'text', $result[1], null]], JSON_THROW_ON_ERROR);
                }

                return '[]';
            }
        };
    app(AiManager::class)->extend('falso', fn (array $config) => $fake);
    config(['ai.provider' => 'falso']);

    return $fake;
}

/** Los dos pasos del navegador: ask() y después generateAnswer(). */
function assistantWidgetConsult(Testable $component, string $question): Testable
{
    return $component->set('question', $question)
        ->call('ask')
        ->assertHasNoErrors()
        ->call('generateAnswer');
}

it('monta un único widget al cargar cada pantalla comunitaria para un usuario verificado', function (string $route) {
    $this->seed(RolePermissionSeeder::class);
    $user = assistantWidgetUser()->assignRole('usuario');
    $parameters = match ($route) {
        'community.experiences.show' => ['experience' => assistantWidgetRevision($user, approved: true)->experience_id],
        'my-experiences.show', 'my-experiences.edit' => ['experience' => assistantWidgetRevision($user)->experience_id],
        default => [],
    };

    $html = $this->actingAs($user)
        ->get(route($route, $parameters))
        ->assertOk()
        ->assertSeeLivewire('assistant')
        ->getContent();

    expect(substr_count($html, 'id="assistant-widget"'))->toBe(1)
        ->and($html)
        ->toContain('id="assistant-toggle"')
        ->toContain('aria-controls="assistant-panel"')
        ->toContain('role="dialog"')
        ->toContain('maxlength="'.config('ai.assistant.max_question_length').'"')
        ->not->toContain('Asistente IA: próximamente');
})->with([
    'dashboard',
    'community.experiences.index',
    'community.experiences.show',
    'my-experiences.index',
    'my-experiences.show',
    'my-experiences.create',
    'my-experiences.edit',
]);

it('no monta el widget al cargar páginas comunitarias accesibles a un usuario sin verificar', function (string $route) {
    $parameters = $route === 'community.experiences.show'
        ? ['experience' => assistantWidgetRevision(assistantWidgetUser(), approved: true)->experience_id]
        : [];

    $this->actingAs(assistantWidgetUser(verified: false))
        ->get(route($route, $parameters))
        ->assertOk()
        ->assertDontSeeLivewire('assistant')
        ->assertDontSeeHtml('id="assistant-widget"');
})->with(['dashboard', 'community.experiences.index', 'community.experiences.show']);

it('no monta el widget al cargar páginas administrativas para un administrador autorizado', function (string $route) {
    $this->seed(RolePermissionSeeder::class);
    $admin = assistantWidgetUser()->assignRole('administrador');
    $parameters = match ($route) {
        'administration.categories.show' => [
            'category' => Category::create(['name' => 'Categoría de prueba', 'type' => 'material', 'active' => true])->id,
        ],
        'administration.experiences.history' => ['experience' => assistantWidgetRevision($admin)->experience_id],
        default => [],
    };

    if ($route === 'administration.experiences.review') {
        $revision = assistantWidgetRevision($admin);
        $revision->update(['submitted_at' => now()]);
        $revision->photos()->create([
            'path' => "experiences/{$revision->experience_id}/revisions/{$revision->id}/resultado.jpg",
            'file_name' => 'resultado.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 100,
            'display_order' => 1,
        ]);
        $parameters = ['experience' => $revision->experience_id, 'revision' => $revision->id];
    }

    $this->actingAs($admin)
        ->get(route($route, $parameters))
        ->assertOk()
        ->assertDontSeeLivewire('assistant')
        ->assertDontSeeHtml('id="assistant-widget"');
})->with([
    'administration.index',
    'administration.users.index',
    'administration.experiences.index',
    'administration.experiences.pending',
    'administration.experiences.history',
    'administration.experiences.review',
    'administration.categories.index',
    'administration.categories.show',
]);

it('no monta el widget al cargar el perfil ni otras pantallas de configuración', function (string $route) {
    $this->actingAs(assistantWidgetUser())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route($route))
        ->assertOk()
        ->assertDontSeeLivewire('assistant')
        ->assertDontSeeHtml('id="assistant-widget"');
})->with(['profile.edit', 'appearance.edit', 'security.edit']);

it('no muestra el widget al administrador sin verificar', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = assistantWidgetUser(verified: false)->assignRole('administrador');

    $html = $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSeeLivewire('assistant')
        ->getContent();

    expect($html)->not->toContain('id="assistant-widget"');
});

it('muestra el widget al administrador verificado', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = assistantWidgetUser()->assignRole('administrador');

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSeeLivewire('assistant');
});

it('rechaza con 403 el componente montado a mano por un invitado', function () {
    Livewire::test('assistant')->assertForbidden();
});

it('rechaza con 403 el componente montado a mano por un no verificado', function (string $profile) {
    $this->seed(RolePermissionSeeder::class);
    $user = assistantWidgetUser(verified: false);

    if ($profile === 'administrador') {
        $user->assignRole('administrador');
    }

    Livewire::actingAs($user)->test('assistant')->assertForbidden();
})->with(['usuario', 'administrador']);

it('rechaza con 403 la consulta si el usuario dejó de estar verificado', function () {
    $user = assistantWidgetUser();
    $component = Livewire::actingAs($user)->test('assistant')
        ->assertOk()
        ->set('question', 'grabar madera de pino con diodo');

    $user->forceFill(['email_verified_at' => null])->save();

    $component->call('ask')->assertForbidden();
});

it('valida la consulta: vacía, solo espacios o más larga que el máximo', function (string $question, string $rule) {
    config(['ai.assistant.max_question_length' => 20]);

    Livewire::actingAs(assistantWidgetUser())
        ->test('assistant')
        ->set('question', $question)
        ->call('ask')
        ->assertHasErrors(['question' => $rule])
        ->assertSet('messages', []);
})->with([
    'vacía' => ['', 'required'],
    'solo espacios' => ['     ', 'required'],
    'más larga que el máximo' => [str_repeat('a', 21), 'max'],
]);

it('muestra el error de validación en el panel', function () {
    Livewire::actingAs(assistantWidgetUser())
        ->test('assistant')
        ->set('question', '   ')
        ->call('ask')
        ->assertSee('id="assistant-question-error"', false)
        ->assertSee('aria-invalid="true"', false);
});

it('acepta una consulta del largo máximo, recortada', function () {
    config(['ai.assistant.max_question_length' => 20]);
    $question = str_repeat('a', 20);

    Livewire::actingAs(assistantWidgetUser())
        ->test('assistant')
        ->set('question', '  '.$question.'  ')
        ->call('ask')
        ->assertHasNoErrors()
        ->assertSet('messages', [['role' => 'user', 'content' => $question]]);
});

it('agrega una consulta válida a la lista de mensajes y vacía el campo', function () {
    Livewire::actingAs(assistantWidgetUser())
        ->test('assistant')
        ->set('question', '  grabar madera de pino con diodo ')
        ->call('ask')
        ->assertHasNoErrors()
        ->assertSet('question', '')
        ->assertSet('messages', [['role' => 'user', 'content' => 'grabar madera de pino con diodo']])
        ->assertSee('grabar madera de pino con diodo')
        ->assertDispatched('chat-updated');
});

it('escapa la consulta al mostrarla', function () {
    Livewire::actingAs(assistantWidgetUser())
        ->test('assistant')
        ->set('question', '<script>alert(1)</script>')
        ->call('ask')
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});

// --- SCRUM-163: respuesta del servicio ---------------------------------------------------------------

it('una consulta con evidencia muestra notice, answer y disclaimer, en ese orden', function () {
    $fake = assistantWidgetFake();

    $component = Livewire::actingAs(assistantWidgetUser())->test('assistant')
        ->set('question', 'grabar madera de pino con diodo')
        ->call('ask')
        ->assertSet('pendingQuestion', 'grabar madera de pino con diodo')
        ->assertSee('Buscando en las experiencias de la comunidad…')
        ->assertSee('data-assistant-pending', false)
        ->assertDispatched('assistant-state', state: 'thinking');

    // Sin generateAnswer() todavía no se consultó al modelo.
    expect($fake->chatCalls)->toBe([]);

    $component->call('generateAnswer')
        ->assertSet('pendingQuestion', null)
        ->assertDontSee('Buscando en las experiencias de la comunidad…')
        ->assertDispatched('assistant-state', state: 'answered')
        ->assertDispatched('chat-updated');

    // El Testable de Livewire no tiene assertSeeInOrder: el orden se verifica sobre su HTML.
    $html = $component->html();
    $positions = array_map(fn (string $text): int|false => strpos($html, $text), [
        'data-assistant-block="notice"',
        config('ai.messages.community'),
        'data-assistant-block="answer"',
        // SCRUM-197: la cita [E1] ahora es un enlace a su fuente, así que el texto ya no sigue de corrido.
        'Resultado: Excelente detalle en tonos medios.',
        'data-assistant-block="disclaimer"',
        config('ai.messages.disclaimer'),
    ]);

    expect($positions)->not->toContain(false);
    $sorted = $positions;
    sort($sorted);
    expect($positions)->toBe($sorted);

    $messages = $component->get('messages');
    expect($messages)->toHaveCount(2)
        ->and($messages[1]['role'])->toBe('assistant')
        ->and($messages[1]['result']['status'])->toBe('community')
        ->and($messages[1]['result']['answer'])->toBe('Resultado: Excelente detalle en tonos medios. Las zonas oscuras se carbonizan ligeramente y dan contraste. Los blancos puros quedan sin marcar. [E1]');

    // Una consulta por vez: el modelo recibe un solo mensaje, aunque el panel tenga varios.
    expect($fake->chatCalls)->toHaveCount(1)
        ->and($fake->chatCalls[0]['messages'])->toHaveCount(1);
});

it('una segunda consulta tampoco le manda al modelo los mensajes anteriores', function () {
    $fake = assistantWidgetFake();
    $component = Livewire::actingAs(assistantWidgetUser())->test('assistant');

    assistantWidgetConsult($component, 'grabar madera de pino con diodo');
    assistantWidgetConsult($component, 'grabado de pino con láser de diodo');

    expect($component->get('messages'))->toHaveCount(4)
        ->and($fake->chatCalls)->toHaveCount(2)
        ->and($fake->chatCalls[1]['messages'])->toHaveCount(1)
        ->and($fake->chatCalls[1]['messages'][0]['role'])->toBe('user');
});

it('con la IA caída muestra el aviso de no disponible y el resto de la página funciona', function () {
    $fake = assistantWidgetFake(AiProviderException::connection('Falso'));
    $user = assistantWidgetUser();

    $component = assistantWidgetConsult(Livewire::actingAs($user)->test('assistant'), 'grabar madera de pino con diodo')
        ->assertOk()
        ->assertSee(config('ai.messages.community_without_ai'))
        ->assertSee(config('ai.messages.disclaimer'))
        ->assertDontSee('data-assistant-block="answer"', false)
        ->assertSee('data-degraded', false);

    expect($fake->chatCalls)->toHaveCount(1)
        ->and($component->get('messages')[1]['result']['origin'])->toBe('sources_only');

    // El widget sigue aceptando consultas y la aplicación responde con normalidad.
    $component->set('question', '¿cómo grabar corcho?')->call('ask')->assertHasNoErrors();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertSeeLivewire('assistant');
});

function assistantWidgetWithStoredAnswer(string $answer): Testable
{
    assistantWidgetFake();
    $user = assistantWidgetUser();
    $result = app(ChatbotService::class)->ask('grabar madera de pino con diodo');
    expect($result['origin'])->toBe('community_context');

    session()->put('assistant.messages.'.$user->id, [
        ['role' => 'user', 'content' => $result['question']],
        ['role' => 'assistant', 'result' => [...$result, 'answer' => $answer]],
    ]);

    return Livewire::actingAs($user)->test('assistant');
}

it('muestra escapado un answer con HTML', function () {
    assistantWidgetWithStoredAnswer('<script>alert("xss")</script> Respuesta <b>sin</b> cifras [E1]')
        ->assertDontSee('<script>alert("xss")</script>', false)
        ->assertDontSee('<b>sin</b>', false)
        // SCRUM-171: el answer pasa por Markdown con html_input escape, que escapa < y > (las comillas dentro del
        // texto quedan tal cual, sin riesgo: no abren ninguna etiqueta).
        ->assertSee('&lt;script&gt;alert("xss")&lt;/script&gt;', false)
        ->assertSee('&lt;b&gt;sin&lt;/b&gt;', false);
});

// --- SCRUM-163: límite de consultas compartido con POST /assistant/ask --------------------------------

it('tras agotar el límite por HTTP, el widget ya no consulta', function () {
    $fake = assistantWidgetFake();
    config(['ai.assistant.rate_limit_per_minute' => 2]);
    $user = assistantWidgetUser();

    $this->actingAs($user)->postJson(route('assistant.ask'), ['question' => 'grabar madera de pino con diodo'])->assertOk();
    $this->actingAs($user)->postJson(route('assistant.ask'), ['question' => 'grabado de pino con láser de diodo'])->assertOk();

    $component = Livewire::actingAs($user)->test('assistant')
        ->set('question', 'grabar madera de pino con diodo')
        ->call('ask')
        ->assertHasErrors('question')
        ->assertSee(config('ai.messages.rate_limited'))
        ->assertSee('Podés volver a consultar en', false)
        ->assertSet('pendingQuestion', null)
        ->assertSet('messages', [])
        ->assertSet('question', 'grabar madera de pino con diodo');

    $component->call('generateAnswer');

    expect($fake->chatCalls)->toHaveCount(2);
});

it('tras agotar el límite en el widget, POST /assistant/ask responde 429', function () {
    $fake = assistantWidgetFake();
    config(['ai.assistant.rate_limit_per_minute' => 2]);
    $user = assistantWidgetUser();
    $component = Livewire::actingAs($user)->test('assistant');

    assistantWidgetConsult($component, 'grabar madera de pino con diodo');
    assistantWidgetConsult($component, 'grabado de pino con láser de diodo');

    $this->actingAs($user)->postJson(route('assistant.ask'), ['question' => 'grabar madera de pino con diodo'])
        ->assertTooManyRequests()
        ->assertJsonPath('message', config('ai.messages.rate_limited'));

    expect($fake->chatCalls)->toHaveCount(2);
});

it('el límite es por usuario también en el widget', function () {
    assistantWidgetFake();
    config(['ai.assistant.rate_limit_per_minute' => 1]);

    assistantWidgetConsult(Livewire::actingAs(assistantWidgetUser())->test('assistant'), 'grabar madera de pino con diodo');

    Livewire::actingAs(assistantWidgetUser())->test('assistant')
        ->set('question', 'grabar madera de pino con diodo')
        ->call('ask')
        ->assertHasNoErrors();
});

it('una consulta inválida en el widget no consume el límite', function () {
    assistantWidgetFake();
    config(['ai.assistant.rate_limit_per_minute' => 1]);

    Livewire::actingAs(assistantWidgetUser())->test('assistant')
        ->set('question', '   ')
        ->call('ask')
        ->assertHasErrors(['question' => 'required'])
        ->set('question', 'grabar madera de pino con diodo')
        ->call('ask')
        ->assertHasNoErrors();
});

// --- SCRUM-163: sesión y Limpiar ----------------------------------------------------------------------

it('no acepta otra consulta mientras hay una pendiente, pero Limpiar la descarta', function () {
    $fake = assistantWidgetFake();

    $component = Livewire::actingAs(assistantWidgetUser())->test('assistant')
        ->set('question', 'grabar madera de pino con diodo')
        ->call('ask')
        ->set('question', 'cortar acrílico con CO2')
        ->call('ask')
        ->assertSet('pendingQuestion', 'grabar madera de pino con diodo');

    expect($component->get('messages'))->toHaveCount(1)
        ->and($component->html())->toContain('disabled');

    // Limpiar funciona aunque la respuesta no haya llegado: el panel nunca queda bloqueado.
    $component->call('clearChat')
        ->assertSet('pendingQuestion', null)
        ->assertSet('messages', []);

    $component->call('generateAnswer');
    expect($fake->chatCalls)->toBe([]);
});

it('generateAnswer sin una consulta pendiente no hace nada', function () {
    $fake = assistantWidgetFake();

    Livewire::actingAs(assistantWidgetUser())->test('assistant')
        ->call('generateAnswer')
        ->assertSet('messages', []);

    expect($fake->chatCalls)->toBe([]);
});

it('conserva los mensajes en la sesión al volver a montar el widget', function () {
    assistantWidgetFake();
    $user = assistantWidgetUser();

    assistantWidgetConsult(Livewire::actingAs($user)->test('assistant'), 'grabar madera de pino con diodo');

    Livewire::actingAs($user)->test('assistant')
        ->assertSee('grabar madera de pino con diodo')
        // SCRUM-197: la cita [E1] es un enlace a su fuente.
        ->assertSee('Resultado: Excelente detalle en tonos medios.')
        ->assertSeeHtml('data-assistant-citation="E1">[E1]</a>')
        ->assertSet('pendingQuestion', null);
});

it('guarda en la sesión solo los últimos 20 mensajes', function () {
    assistantWidgetFake();
    config(['ai.assistant.rate_limit_per_minute' => 100]);
    $user = assistantWidgetUser();
    $component = Livewire::actingAs($user)->test('assistant');

    foreach (range(1, 11) as $number) {
        assistantWidgetConsult($component, 'grabar madera de pino con diodo '.$number);
    }

    $stored = session('assistant.messages.'.$user->id);
    expect($stored)->toHaveCount(20)
        ->and($stored[0]['content'])->toBe('grabar madera de pino con diodo 2');
});

it('Limpiar vacía la lista de mensajes y la sesión', function () {
    assistantWidgetFake();
    $user = assistantWidgetUser();

    assistantWidgetConsult(Livewire::actingAs($user)->test('assistant'), 'grabar madera de pino con diodo')
        ->call('clearChat')
        ->assertSet('messages', [])
        ->assertSet('question', '')
        // SCRUM-197: sin la cita, que ahora es un enlace (con el texto completo la aserción no probaría nada).
        ->assertDontSee('Resultado: Excelente detalle en tonos medios.');

    expect(session()->has('assistant.messages.'.$user->id))->toBeFalse();

    Livewire::actingAs($user)->test('assistant')->assertSet('messages', []);
});

// SCRUM-195 — Bienvenida y preguntas sugeridas.

it('al montar muestra la bienvenida y las cuatro sugerencias', function () {
    $suggestions = app(ChatbotService::class)->suggestions();

    expect($suggestions)->toHaveCount(4)
        ->and(app(ChatbotService::class)->welcome())->toBe(config('ai.assistant.welcome'))->not->toBe('');

    $html = Livewire::actingAs(assistantWidgetUser())->test('assistant')
        ->assertSee(config('ai.assistant.welcome'))
        ->assertSee('Preguntas sugeridas')
        ->assertSeeHtml('data-assistant-suggestions')
        ->assertSeeHtml('wire:click="useSuggestion(3)"')
        ->html();

    foreach ($suggestions as $suggestion) {
        expect($html)->toContain(e($suggestion));
    }
});

it('tocar una sugerencia la consulta como si se hubiera escrito y las sugerencias desaparecen', function () {
    $fake = assistantWidgetFake();
    $suggestion = app(ChatbotService::class)->suggestions()[1];

    $component = Livewire::actingAs(assistantWidgetUser())->test('assistant')
        ->call('useSuggestion', 1)
        ->assertHasNoErrors()
        ->assertSet('pendingQuestion', $suggestion)
        ->assertSet('question', '')
        ->assertSet('messages', [['role' => 'user', 'content' => $suggestion]])
        ->assertDontSeeHtml('data-assistant-suggestions')
        ->assertSee(config('ai.assistant.welcome'))
        ->call('generateAnswer')
        ->assertDontSeeHtml('data-assistant-suggestions');

    expect($component->get('messages')[1]['result']['question'])->toBe($suggestion)
        ->and($fake->chatCalls)->toHaveCount(1);
});

it('una sugerencia consume el mismo límite que una consulta escrita', function () {
    $fake = assistantWidgetFake();
    config(['ai.assistant.rate_limit_per_minute' => 1]);
    $user = assistantWidgetUser();

    $this->actingAs($user)->postJson(route('assistant.ask'), ['question' => 'grabar madera de pino con diodo'])->assertOk();

    Livewire::actingAs($user)->test('assistant')
        ->call('useSuggestion', 0)
        ->assertHasErrors('question')
        ->assertSee(config('ai.messages.rate_limited'))
        ->assertSet('pendingQuestion', null)
        ->assertSet('messages', [])
        ->assertSeeHtml('data-assistant-suggestions');

    expect($fake->chatCalls)->toHaveCount(1);
});

it('una sugerencia pasa por la misma validación que una consulta escrita', function () {
    config(['ai.assistant.suggestions' => [str_repeat('a', 11)], 'ai.assistant.max_question_length' => 10]);

    Livewire::actingAs(assistantWidgetUser())->test('assistant')
        ->call('useSuggestion', 0)
        ->assertHasErrors(['question' => 'max'])
        ->assertSet('pendingQuestion', null)
        ->assertSet('messages', []);
});

it('ignora una sugerencia inexistente o tocada después de consultar', function () {
    $fake = assistantWidgetFake();

    $component = Livewire::actingAs(assistantWidgetUser())->test('assistant')
        ->call('useSuggestion', 99)
        ->assertSet('messages', [])
        ->assertSet('pendingQuestion', null);

    assistantWidgetConsult($component, 'grabar madera de pino con diodo')
        ->call('useSuggestion', 0)
        ->assertSet('pendingQuestion', null)
        ->assertCount('messages', 2);

    expect($fake->chatCalls)->toHaveCount(1);
});

it('después de Limpiar vuelven a aparecer las sugerencias', function () {
    assistantWidgetFake();

    Livewire::actingAs(assistantWidgetUser())->test('assistant')
        ->call('useSuggestion', 2)
        ->call('generateAnswer')
        ->assertDontSeeHtml('data-assistant-suggestions')
        ->call('clearChat')
        ->assertSeeHtml('data-assistant-suggestions')
        ->assertSee(config('ai.assistant.welcome'));
});

it('el servicio descarta sugerencias vacías o que no son texto', function () {
    config(['ai.assistant.suggestions' => ['  grabar pino con diodo  ', '', '   ', 42, null, 'marcar acero con fibra']]);

    expect(app(ChatbotService::class)->suggestions())->toBe(['grabar pino con diodo', 'marcar acero con fibra']);

    config(['ai.assistant.suggestions' => null, 'ai.assistant.welcome' => null]);

    expect(app(ChatbotService::class)->suggestions())->toBe([])
        ->and(app(ChatbotService::class)->welcome())->toBe('');
});

// Las sugerencias tienen que tener respaldo de la comunidad en los dos conjuntos de datos: si cambia
// cualquiera de los dos (o las sugerencias), estos tests avisan. Los seeders no se combinan: se rechazan.
it('cada sugerencia devuelve status community', function (string $seeder) {
    assistantWidgetFake(seeder: $seeder);
    $user = assistantWidgetUser();

    foreach (app(ChatbotService::class)->suggestions() as $index => $suggestion) {
        $component = Livewire::actingAs($user)->test('assistant')
            ->call('useSuggestion', $index)
            ->assertHasNoErrors()
            ->call('generateAnswer');

        $result = $component->get('messages')[1]['result'];

        expect($result['question'])->toBe($suggestion)
            ->and($result['status'])->toBe('community', "Sin respaldo de la comunidad con {$seeder}: {$suggestion}")
            ->and($result['backed_by_community'])->toBeTrue()
            ->and($result['sources'])->not->toBeEmpty();

        $component->call('clearChat');
    }
})->with([
    'datos de prueba (AiExperienceSeeder)' => AiExperienceSeeder::class,
    'demo local (SampleDataSeeder)' => SampleDataSeeder::class,
]);

// SCRUM-167 — Banda de estado por status y aviso de disponibilidad.

/**
 * assertSeeInOrder sobre el HTML del componente. El Testable de Livewire reenvía assertSeeInOrder a la respuesta
 * JSON del pedido (con los acentos escapados), así que se arma una respuesta con el HTML renderizado.
 *
 * @param  list<string>  $values
 */
function assistantWidgetSeeInOrder(Testable $component, array $values): void
{
    TestResponse::fromBaseResponse(response($component->html()))->assertSeeInOrder($values);
}

/** Etiqueta <input> de la consulta, para revisar si quedó deshabilitada. */
function assistantWidgetQuestionInput(Testable $component): string
{
    preg_match('/<input[^>]*x-ref="question"[^>]*>/', $component->html(), $matches);

    return $matches[0] ?? '';
}

it('muestra la banda de estado con su título y el notice del backend', function (string $question, string $status, string $title) {
    assistantWidgetFake();

    $component = assistantWidgetConsult(Livewire::actingAs(assistantWidgetUser())->test('assistant'), $question);
    $result = $component->get('messages')[1]['result'];

    expect($result['status'])->toBe($status);

    $component->assertSeeHtml('data-status="'.$status.'"');
    assistantWidgetSeeInOrder($component, [$title, $result['notice'], $result['disclaimer']]);
})->with([
    'community' => ['grabar madera de pino con diodo', 'community', 'Respaldada por la comunidad'],
    'partial' => ['grabar pino con CO2', 'partial', 'Respaldo parcial'],
    'insufficient' => ['grabar corcho', 'insufficient', 'Sin evidencia suficiente'],
    'out_of_scope' => ['receta de torta de chocolate', 'out_of_scope', 'Fuera de tema'],
]);

it('con insufficient el aviso va antes que todo, sin answer cuando la orientación está apagada', function () {
    $fake = assistantWidgetFake();

    $component = assistantWidgetConsult(Livewire::actingAs(assistantWidgetUser())->test('assistant'), 'grabar corcho');
    $result = $component->get('messages')[1]['result'];

    expect(config('ai.orientation.enabled'))->toBeFalse()
        ->and($result['status'])->toBe('insufficient')
        ->and($result['answer'])->toBeNull()
        ->and($fake->chatCalls)->toBeEmpty();

    $component->assertDontSeeHtml('data-assistant-block="answer"');
    assistantWidgetSeeInOrder($component, ['grabar corcho', 'Sin evidencia suficiente', $result['notice'], $result['disclaimer']]);
});

it('con insufficient y la orientación habilitada, el aviso va antes del answer', function () {
    assistantWidgetFake('Orientación general de prueba');
    config(['ai.orientation.enabled' => true, 'ai.orientation.providers' => ['falso']]);

    $component = assistantWidgetConsult(Livewire::actingAs(assistantWidgetUser())->test('assistant'), 'grabar corcho');
    $result = $component->get('messages')[1]['result'];

    expect($result['status'])->toBe('insufficient')
        ->and($result['origin'])->toBe('ai_orientation')
        ->and($result['answer'])->toBe('Orientación general de prueba');

    $component->assertSeeHtml('data-origin="ai_orientation"');
    assistantWidgetSeeInOrder($component, ['Sin evidencia suficiente', $result['notice'], 'Orientación general de prueba', $result['disclaimer']]);
});

it('con unavailable muestra el encabezado como alerta', function () {
    assistantWidgetFake();
    $this->mock(RagService::class)->shouldReceive('query')->andThrow(new RuntimeException('falla de prueba'));

    $component = assistantWidgetConsult(Livewire::actingAs(assistantWidgetUser())->test('assistant'), 'grabar madera de pino con diodo');
    $result = $component->get('messages')[1]['result'];

    expect($result['status'])->toBe('unavailable');

    $component->assertSeeHtml('data-status="unavailable"')
        ->assertSeeHtml('role="alert"')
        ->assertDontSee('falla de prueba');
    assistantWidgetSeeInOrder($component, ['Asistente no disponible', $result['notice'], $result['disclaimer']]);
});

it('unverified_warning se ve como aviso antes del lugar de las fuentes y del disclaimer', function () {
    // El modelo y su corrección inventan valores: se descarta el texto y quedan las fuentes.
    assistantWidgetFake('Usá 55 % [E1].');

    $component = assistantWidgetConsult(Livewire::actingAs(assistantWidgetUser())->test('assistant'), 'grabar madera de pino con diodo');
    $result = $component->get('messages')[1]['result'];

    expect($result['unverified_warning'])->toBe(config('ai.messages.answer_discarded'))
        ->and($result['sources'])->not->toBeEmpty();

    $component->assertSeeHtml('data-assistant-block="unverified-warning"')
        ->assertDontSee('Usá 55 %');

    // Las fuentes las muestra la SCRUM-197, justo antes del disclaimer: el aviso tiene que quedar antes.
    assistantWidgetSeeInOrder($component, [$result['notice'], $result['unverified_warning'], $result['disclaimer']]);
});

it('con health unavailable muestra el aviso arriba del panel y el envío sigue habilitado', function () {
    assistantWidgetFake();
    config(['ai.simulate_unavailable' => ['falso']]);

    $component = Livewire::actingAs(assistantWidgetUser())->test('assistant')
        ->assertDontSeeHtml('data-assistant-health')
        ->call('checkHealth')
        ->assertSet('health.status', 'unavailable')
        ->assertSee(config('ai.messages.health.unavailable'))
        ->assertSeeHtml('data-assistant-health="unavailable"');

    expect(assistantWidgetQuestionInput($component))->not->toBe('')->not->toContain('disabled');

    // Sin IA, la consulta igual devuelve las experiencias.
    $component = assistantWidgetConsult($component, 'grabar madera de pino con diodo');

    expect($component->get('messages')[1]['result']['origin'])->toBe('sources_only');
});

it('verifica la disponibilidad una sola vez por sesión y con ok no muestra aviso', function () {
    $this->partialMock(ChatbotService::class, function (MockInterface $mock) {
        $mock->shouldReceive('health')->once()->andReturn([
            'status' => ChatbotService::HEALTH_OK, 'notice' => 'Todo en orden', 'sources_available' => true,
            'providers' => [], 'checked_at' => now()->toIso8601String(),
        ]);
    });
    $user = assistantWidgetUser();

    Livewire::actingAs($user)->test('assistant')
        ->call('checkHealth')
        ->call('checkHealth')
        ->assertSet('health.status', 'ok')
        ->assertDontSeeHtml('data-assistant-health');

    // Al volver a montar (otra página o recarga) ya está en la sesión: no se vuelve a consultar.
    Livewire::actingAs($user)->test('assistant')
        ->assertSet('health.status', 'ok')
        ->call('checkHealth');
});

it('con health degraded muestra el aviso como estado, no como alerta', function () {
    $this->partialMock(ChatbotService::class, function (MockInterface $mock) {
        $mock->shouldReceive('health')->once()->andReturn([
            'status' => ChatbotService::HEALTH_DEGRADED, 'notice' => config('ai.messages.health.degraded'), 'sources_available' => true,
            'providers' => [], 'checked_at' => now()->toIso8601String(),
        ]);
    });

    $component = Livewire::actingAs(assistantWidgetUser())->test('assistant')
        ->call('checkHealth')
        ->assertSee(config('ai.messages.health.degraded'))
        ->assertSeeHtml('data-assistant-health="degraded"');

    expect($component->html())->toMatch('/role="status"\s+data-assistant-health="degraded"/')
        ->and(assistantWidgetQuestionInput($component))->not->toContain('disabled');
});

// SCRUM-171 — Diferencia visual por origin, en el bloque del answer y su rótulo.

/** Resultado de la última respuesta del componente. */
function assistantWidgetLastResult(Testable $component): array
{
    $messages = $component->get('messages');

    return $messages[array_key_last($messages)]['result'];
}

it('community_context: respaldada, con el orientation_label y el ícono de comunidad arriba del answer', function () {
    assistantWidgetFake();

    $component = assistantWidgetConsult(Livewire::actingAs(assistantWidgetUser())->test('assistant'), 'grabar madera de pino con diodo');
    $result = assistantWidgetLastResult($component);

    expect($result['origin'])->toBe('community_context')
        ->and($result['orientation_label'])->toBe(config('ai.messages.labels.community_answer'));

    $component->assertSeeHtml('data-origin="community_context"')
        ->assertSeeHtml('data-answer-origin="community_context"')
        ->assertSeeHtml('data-assistant-icon="community"')
        ->assertDontSeeHtml('data-assistant-icon="ai"')
        ->assertSeeHtml('data-assistant-block="sources"');

    assistantWidgetSeeInOrder($component, [
        // SCRUM-197: sin la cita [E1], que ahora es un enlace a su fuente.
        $result['notice'], $result['orientation_label'], 'Resultado: Excelente detalle en tonos medios.', $result['sources_label'], $result['disclaimer'],
    ]);
});

it('ai_orientation: rótulo destacado con el ícono de IA y sin fuentes', function () {
    assistantWidgetFake('Orientación general de prueba');
    config(['ai.orientation.enabled' => true, 'ai.orientation.providers' => ['falso']]);

    $component = assistantWidgetConsult(Livewire::actingAs(assistantWidgetUser())->test('assistant'), 'grabar corcho');
    $result = assistantWidgetLastResult($component);

    expect($result['origin'])->toBe('ai_orientation')
        ->and($result['orientation_label'])->toBe(config('ai.messages.labels.orientation_answer'));

    $component->assertSeeHtml('data-origin="ai_orientation"')
        ->assertSeeHtml('data-answer-origin="ai_orientation"')
        ->assertSeeHtml('data-assistant-icon="ai"')
        ->assertDontSeeHtml('data-assistant-icon="community"')
        ->assertSeeHtml('border-dashed')
        ->assertDontSeeHtml('data-assistant-block="sources"');

    assistantWidgetSeeInOrder($component, [
        'Sin evidencia suficiente', $result['notice'], $result['orientation_label'], 'Orientación general de prueba', $result['disclaimer'],
    ]);
});

it('ai_orientation nunca muestra fuentes, aunque vinieran', function () {
    assistantWidgetFake('Orientación general de prueba');
    config(['ai.orientation.enabled' => true, 'ai.orientation.providers' => ['falso']]);
    $user = assistantWidgetUser();

    $community = assistantWidgetLastResult(assistantWidgetConsult(Livewire::actingAs($user)->test('assistant'), 'grabar madera de pino con diodo'));
    $orientation = assistantWidgetLastResult(assistantWidgetConsult(Livewire::actingAs($user)->test('assistant')->call('clearChat'), 'grabar corcho'));

    expect($orientation['origin'])->toBe('ai_orientation')
        ->and($community['sources'])->not->toBeEmpty();

    // Respuesta fuera de contrato, armada a mano en la sesión: ai_orientation con fuentes.
    session()->put('assistant.messages.'.$user->id, [
        ['role' => 'user', 'content' => 'grabar corcho'],
        ['role' => 'assistant', 'result' => [...$orientation, 'sources' => $community['sources'], 'sources_label' => $community['sources_label']]],
    ]);

    Livewire::actingAs($user)->test('assistant')
        ->assertSeeHtml('data-origin="ai_orientation"')
        ->assertDontSeeHtml('data-assistant-block="sources"')
        ->assertDontSee($community['sources'][0]['title']);
});

it('sources_only: sin answer ni rótulo, solo el notice y las fuentes', function () {
    assistantWidgetFake(AiProviderException::connection('Falso'));

    $component = assistantWidgetConsult(Livewire::actingAs(assistantWidgetUser())->test('assistant'), 'grabar madera de pino con diodo');
    $result = assistantWidgetLastResult($component);

    expect($result['origin'])->toBe('sources_only')
        ->and($result['answer'])->toBeNull()
        ->and($result['orientation_label'])->toBeNull()
        ->and($result['sources'])->not->toBeEmpty();

    $component->assertSeeHtml('data-origin="sources_only"')
        ->assertDontSeeHtml('data-assistant-block="answer"')
        ->assertDontSeeHtml('data-assistant-block="orientation-label"')
        ->assertSeeHtml('data-assistant-block="sources"');

    assistantWidgetSeeInOrder($component, [$result['notice'], $result['sources_label'], '['.$result['sources'][0]['ref'].'] '.$result['sources'][0]['title'], $result['disclaimer']]);
});

it('none: solo el notice, sin answer, rótulo ni fuentes', function () {
    $fake = assistantWidgetFake();

    $component = assistantWidgetConsult(Livewire::actingAs(assistantWidgetUser())->test('assistant'), 'grabar corcho');
    $result = assistantWidgetLastResult($component);

    expect($result['origin'])->toBe('none')
        ->and($fake->chatCalls)->toBeEmpty();

    $component->assertSeeHtml('data-origin="none"')
        ->assertSee($result['notice'])
        ->assertDontSeeHtml('data-assistant-block="answer"')
        ->assertDontSeeHtml('data-assistant-block="orientation-label"')
        ->assertDontSeeHtml('data-assistant-block="sources"');
});

it('si el orientation_label viene null no muestra nada en su lugar', function () {
    assistantWidgetFake();
    $user = assistantWidgetUser();

    $result = assistantWidgetLastResult(assistantWidgetConsult(Livewire::actingAs($user)->test('assistant'), 'grabar madera de pino con diodo'));
    session()->put('assistant.messages.'.$user->id, [
        ['role' => 'user', 'content' => 'grabar madera de pino con diodo'],
        ['role' => 'assistant', 'result' => [...$result, 'orientation_label' => null]],
    ]);

    Livewire::actingAs($user)->test('assistant')
        // SCRUM-197: sin la cita [E1], que ahora es un enlace a su fuente.
        ->assertSee('Resultado: Excelente detalle en tonos medios.')
        ->assertDontSeeHtml('data-assistant-block="orientation-label"')
        ->assertDontSee((string) config('ai.messages.labels.community_answer'));
});

it('formatea las listas del answer y sigue escapando el HTML', function () {
    $component = assistantWidgetWithStoredAnswer("Pasos sin cifras [E1]:\n\n- limpiar la madera\n- probar en descarte\n\n<b>sin HTML</b>");

    expect(assistantWidgetLastResult($component)['origin'])->toBe('community_context');

    $component->assertSeeHtml('<li>limpiar la madera</li>')
        ->assertSeeHtml('&lt;b&gt;sin HTML&lt;/b&gt;')
        ->assertDontSeeHtml('<b>sin HTML</b>');
});

/** HTML del texto del answer de la primera respuesta (sin el rótulo ni los contenedores; adentro no hay div). */
function assistantWidgetAnswerHtml(Testable $component): string
{
    preg_match('/data-assistant-answer-text>(.*?)<\/div>/s', $component->html(), $matches);

    return $matches[1] ?? '';
}

it('un enlace Markdown del answer queda como su texto, sin <a ni href', function () {
    $component = assistantWidgetWithStoredAnswer('Mirá la guía [acá](https://evil.example/guia) y <https://evil.example/auto> [E1]');
    $answer = assistantWidgetAnswerHtml($component);

    // SCRUM-197: el único enlace que puede quedar es la cita [E1], hacia su fuente dentro del panel. La URL suelta
    // queda como texto, igual que en la SCRUM-171.
    expect($answer)->toContain('Mirá la guía acá y')
        ->not->toContain('href="https')
        ->not->toMatch('/<a (?!href="#assistant-source-1-E1")/');
    $component->assertDontSeeHtml('href="https://evil.example');
});

it('una imagen Markdown del answer no genera <img', function () {
    $component = assistantWidgetWithStoredAnswer('Antes ![x](https://evil.example/t.png) después [E1]');
    $answer = assistantWidgetAnswerHtml($component);

    // SCRUM-197: sin la cita [E1], que ahora es un enlace a su fuente.
    expect($answer)->toContain('Antes')->toContain('después')
        ->not->toContain('<img')
        ->not->toContain('evil.example');
    $component->assertDontSeeHtml('<img');
});

it('conserva los saltos de línea simples del answer', function () {
    $component = assistantWidgetWithStoredAnswer("Primera línea sin cifras [E1]\nSegunda línea sin cifras");

    // SCRUM-197: la cita [E1] es un enlace a su fuente.
    expect(assistantWidgetAnswerHtml($component))->toMatch('/Primera línea sin cifras <a [^>]*>\[E1\]<\/a><br>\s*Segunda línea sin cifras/');
});

it('el answer solo conserva las etiquetas permitidas', function () {
    $component = assistantWidgetWithStoredAnswer("# Título sin cifras [E1]\n\n**negrita** y *cursiva* y `código` y ~~tachado~~\n\n> cita\n\n```\nbloque\n```\n\n1. uno\n2. dos");
    $answer = assistantWidgetAnswerHtml($component);

    expect($answer)->toContain('<strong>negrita</strong>')
        ->toContain('<em>cursiva</em>')
        ->toContain('<code>código</code>')
        ->toContain('<pre><code>bloque')
        ->toContain('<ol>')
        ->toContain('Título sin cifras')
        ->toContain('tachado')
        ->toContain('cita')
        // SCRUM-197: además, la cita [E1] como enlace a su fuente (ningún otro <a).
        ->not->toMatch('/<(?!\/?(?:p|ul|ol|li|strong|em|code|pre|br|a)\b)[a-z]/i')
        ->not->toMatch('/<a (?!href="#assistant-source-1-E1")/');
});

it('muestra el proveedor solo en gris junto al tiempo de respuesta, después del disclaimer', function () {
    assistantWidgetFake();

    $component = assistantWidgetConsult(Livewire::actingAs(assistantWidgetUser())->test('assistant'), 'grabar madera de pino con diodo');
    $result = assistantWidgetLastResult($component);

    expect($result['provider'])->toBe('falso');

    assistantWidgetSeeInOrder($component, [$result['disclaimer'], 'Generado con falso · '.$result['response_time_ms'].' ms']);
    expect($component->html())->toMatch('/class="[^"]*text-zinc-400[^"]*" data-assistant-block="meta">Generado con falso/');
});

it('la banda de out_of_scope tiene borde izquierdo y un gris más marcado', function () {
    assistantWidgetFake();

    $component = assistantWidgetConsult(Livewire::actingAs(assistantWidgetUser())->test('assistant'), 'receta de torta de chocolate');

    expect($component->html())->toMatch('/class="[^"]*border-l-4 border-l-zinc-500 bg-zinc-200 [^"]*"\s+role="status"\s+data-assistant-block="notice"/');
});

// SCRUM-197 — Experiencias de respaldo.

it('con el seeder, cada fuente muestra título, material, tipo de trabajo y el enlace a su experiencia', function () {
    assistantWidgetFake();

    $component = assistantWidgetConsult(Livewire::actingAs(assistantWidgetUser())->test('assistant'), 'grabar madera de pino con diodo');
    $result = assistantWidgetLastResult($component);

    expect($result['origin'])->toBe('community_context')
        ->and($result['sources'])->not->toBeEmpty();

    foreach ($result['sources'] as $source) {
        $href = route('community.experiences.show', $source['experience_id']);

        expect($href)->toEndWith('/experiencias/'.$source['experience_id'])
            ->and($source['work_type'])->not->toBeNull();

        $component->assertSee('['.$source['ref'].'] '.$source['title'])
            ->assertSee($source['material'].' · '.$source['work_type'])
            ->assertSeeHtml('href="'.$href.'" wire:navigate');
    }

    // Nunca al detalle JSON (sources[].url).
    $component->assertDontSeeHtml('href="'.$result['sources'][0]['url'].'"');
});

it('el enlace de una fuente lleva a la experiencia aprobada', function () {
    assistantWidgetFake();
    $user = assistantWidgetUser();

    $source = assistantWidgetLastResult(assistantWidgetConsult(Livewire::actingAs($user)->test('assistant'), 'grabar madera de pino con diodo'))['sources'][0];

    $this->actingAs($user)
        ->get(route('community.experiences.show', $source['experience_id']))
        ->assertOk()
        ->assertSee($source['title']);
});

/**
 * Respuesta de "pino con diodo" (community_context, E1 citada) con una segunda fuente no citada: E2, la fuente de otra
 * consulta. Con AiExperienceSeeder cada consulta trae una sola fuente, y un answer que cita una ref inexistente se
 * descarta, así que se arma a partir de respuestas reales del servicio.
 *
 * @return array<string, mixed>
 */
function assistantWidgetResultWithTwoSources(string $answer = 'Respuesta sin cifras [E1]'): array
{
    $chatbot = app(ChatbotService::class);
    $result = $chatbot->ask('grabar madera de pino con diodo');
    $other = $chatbot->ask('cortar acrílico con CO2')['sources'][0];

    return [...$result, 'answer' => $answer, 'sources' => [...$result['sources'], [...$other, 'ref' => 'E2', 'cited' => false]]];
}

it('muestra primero las fuentes citadas y aparte las demás, bajo También consultadas', function () {
    assistantWidgetFake();
    $user = assistantWidgetUser();
    $result = assistantWidgetResultWithTwoSources();
    [$cited, $other] = $result['sources'];

    expect($result['origin'])->toBe('community_context')
        ->and($cited['cited'])->toBeTrue()
        ->and($other['cited'])->toBeFalse();

    session()->put('assistant.messages.'.$user->id, [
        ['role' => 'user', 'content' => 'grabar madera de pino con diodo'],
        ['role' => 'assistant', 'result' => $result],
    ]);

    $component = Livewire::actingAs($user)->test('assistant')
        ->assertSeeHtml('data-assistant-sources="cited"')
        ->assertSeeHtml('data-assistant-sources="other"');

    assistantWidgetSeeInOrder($component, [
        $result['sources_label'],
        '[E1] '.$cited['title'],
        'También consultadas',
        '[E2] '.$other['title'],
        $result['disclaimer'],
    ]);
});

it('ninguna fuente muestra datos del autor', function () {
    assistantWidgetFake();

    $component = assistantWidgetConsult(Livewire::actingAs(assistantWidgetUser())->test('assistant'), 'grabar madera de pino con diodo');

    expect(assistantWidgetLastResult($component)['sources'])->not->toBeEmpty();

    foreach ([AiExperienceSeeder::AUTHOR_EMAIL, AiExperienceSeeder::SECOND_AUTHOR_EMAIL] as $email) {
        $author = User::where('email', $email)->firstOrFail();

        $component->assertDontSee($author->email)
            ->assertDontSee($author->name.' '.$author->last_name)
            ->assertDontSee($author->last_name);
    }

    $component->assertDontSee('por Autor');
});

it('sources_only con la IA caída muestra las fuentes con su enlace', function () {
    assistantWidgetFake(AiProviderException::connection('Falso'));

    $component = assistantWidgetConsult(Livewire::actingAs(assistantWidgetUser())->test('assistant'), 'grabar madera de pino con diodo');
    $result = assistantWidgetLastResult($component);

    expect($result['origin'])->toBe('sources_only')
        ->and($result['degraded'])->toBeTrue()
        ->and($result['sources'])->not->toBeEmpty();

    foreach ($result['sources'] as $source) {
        $component->assertSee('['.$source['ref'].'] '.$source['title'])
            ->assertSee($source['material'])
            ->assertSeeHtml('href="'.route('community.experiences.show', $source['experience_id']).'" wire:navigate');
    }

    // Sin answer no hay citadas: van todas juntas, sin el subtítulo, y no hay citas.
    $component->assertDontSee('También consultadas')
        ->assertDontSeeHtml('data-assistant-citation');
});

it('las citas del answer enlazan a su fuente, con ids únicos por respuesta', function () {
    assistantWidgetFake();
    $user = assistantWidgetUser();
    // Dos respuestas con [E1] en el mismo panel. [E9] no tiene fuente (el servicio descartaría ese answer: se arma a mano).
    $result = assistantWidgetResultWithTwoSources('Respuesta sin cifras [E1], [E2] y [E9]');

    session()->put('assistant.messages.'.$user->id, [
        ['role' => 'user', 'content' => 'grabar madera de pino con diodo'],
        ['role' => 'assistant', 'result' => $result],
        ['role' => 'user', 'content' => 'grabar madera de pino con diodo'],
        ['role' => 'assistant', 'result' => $result],
    ]);

    $component = Livewire::actingAs($user)->test('assistant');
    $html = $component->html();

    // Cada respuesta enlaza sus citas a sus propias tarjetas (índice del mensaje en el id).
    foreach ([1, 3] as $index) {
        foreach (['E1', 'E2'] as $ref) {
            expect(substr_count($html, 'href="#assistant-source-'.$index.'-'.$ref.'"'))->toBe(1)
                ->and(substr_count($html, 'id="assistant-source-'.$index.'-'.$ref.'"'))->toBe(1);
        }
    }

    // [E9] queda como texto: no hay fuente a la cual enlazarla.
    expect($html)->not->toContain('-E9')
        ->toContain('[E9]')
        ->and(substr_count($html, 'data-assistant-citation='))->toBe(4)
        ->and(assistantWidgetAnswerHtml($component))->toMatch('/<a href="#assistant-source-1-E1" [^>]*data-assistant-citation="E1">\[E1\]<\/a>/');
});

it('con ai_orientation las citas del answer no son enlaces', function () {
    assistantWidgetFake('Orientación general de prueba');
    config(['ai.orientation.enabled' => true, 'ai.orientation.providers' => ['falso']]);
    $user = assistantWidgetUser();

    $community = assistantWidgetLastResult(assistantWidgetConsult(Livewire::actingAs($user)->test('assistant'), 'grabar madera de pino con diodo'));
    $orientation = assistantWidgetLastResult(assistantWidgetConsult(Livewire::actingAs($user)->test('assistant')->call('clearChat'), 'grabar corcho'));

    // Respuesta fuera de contrato, armada a mano en la sesión: ai_orientation con fuentes y una cita.
    session()->put('assistant.messages.'.$user->id, [
        ['role' => 'user', 'content' => 'grabar corcho'],
        ['role' => 'assistant', 'result' => [...$orientation, 'answer' => 'Orientación general [E1]', 'sources' => $community['sources'], 'sources_label' => $community['sources_label']]],
    ]);

    Livewire::actingAs($user)->test('assistant')
        ->assertSee('Orientación general [E1]')
        ->assertDontSeeHtml('data-assistant-citation')
        ->assertDontSeeHtml('data-assistant-block="sources"');
});
