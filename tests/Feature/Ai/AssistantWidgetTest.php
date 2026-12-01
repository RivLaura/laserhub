<?php

/*
 * SCRUM-162 — Interfaz del asistente (<livewire:assistant>, resources/views/components/⚡assistant.blade.php).
 * Solo para usuarios autenticados con el correo verificado, administradores incluidos. El layout lo monta solo
 * para verificados y el componente lo vuelve a exigir en boot(), en cada pedido.
 * Ninguna prueba llama a un proveedor: en esta tarea ask() todavía no usa ChatbotService (lo conecta SCRUM-163).
 */

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    Http::preventStrayRequests();
});

function assistantWidgetUser(bool $verified = true): User
{
    $factory = User::factory();

    return ($verified ? $factory : $factory->unverified())->create();
}

it('muestra el widget al verificado en el dashboard y en otra pantalla de la app', function (string $route) {
    $html = $this->actingAs(assistantWidgetUser())
        ->get(route($route))
        ->assertOk()
        ->assertSeeLivewire('assistant')
        ->getContent();

    expect($html)
        ->toContain('id="assistant-widget"')
        ->toContain('id="assistant-toggle"')
        ->toContain('aria-controls="assistant-panel"')
        ->toContain('role="dialog"')
        ->toContain('maxlength="'.config('ai.assistant.max_question_length').'"')
        ->not->toContain('Asistente IA: próximamente');
})->with([
    'dashboard' => 'dashboard',
    'perfil' => 'profile.edit',
]);

it('no muestra el widget al usuario sin verificar', function () {
    $html = $this->actingAs(assistantWidgetUser(verified: false))
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSeeLivewire('assistant')
        ->getContent();

    expect($html)->not->toContain('id="assistant-widget"');
});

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

it('Limpiar vacía la lista de mensajes', function () {
    Livewire::actingAs(assistantWidgetUser())
        ->test('assistant')
        ->set('question', 'grabar madera de pino con diodo')
        ->call('ask')
        ->call('clearChat')
        ->assertSet('messages', [])
        ->assertSet('question', '');
});
