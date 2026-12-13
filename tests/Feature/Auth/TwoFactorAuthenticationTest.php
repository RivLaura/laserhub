<?php

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Fortify;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

const TWO_FACTOR_TEST_SECRET = 'JBSWY3DPEHPK3PXP';

function twoFactorAdministrator(): User
{
    return User::factory()->create()->assignRole('administrador');
}

/** Deja el 2FA confirmado con un secreto conocido y dos códigos de recuperación. */
function confirmTwoFactorFor(User $user): User
{
    $user->forceFill([
        'two_factor_secret' => Fortify::currentEncrypter()->encrypt(TWO_FACTOR_TEST_SECRET),
        'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode(['codigo-uno', 'codigo-dos'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    return $user;
}

function currentTwoFactorCode(User $user): string
{
    $secret = Fortify::currentEncrypter()->decrypt((string) $user->fresh()->two_factor_secret);

    return (new Google2FA)->getCurrentOtp($secret);
}

function requireTwoFactorForAdministrators(bool $required = true): void
{
    config(['security.two_factor.required_for_admins' => $required]);
}

function openSecurityPageAs(User $user): void
{
    test()->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
}

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

describe('configuración desde Seguridad', function () {
    test('la persona activa el 2FA en dos pasos: genera el secreto y luego confirma con un código', function () {
        $user = User::factory()->create();
        openSecurityPageAs($user);

        $component = Livewire::test('pages::settings.security')->call('enableTwoFactor');

        $user->refresh();
        expect($user->two_factor_secret)->not->toBeNull()
            ->and($user->two_factor_recovery_codes)->not->toBeNull()
            ->and($user->two_factor_confirmed_at)->toBeNull()
            ->and($user->hasEnabledTwoFactorAuthentication())->toBeFalse();

        $component->set('code', currentTwoFactorCode($user))
            ->call('confirmTwoFactor')
            ->assertHasNoErrors();

        expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
    });

    test('un código incorrecto no confirma el 2FA', function () {
        $user = User::factory()->create();
        openSecurityPageAs($user);

        Livewire::test('pages::settings.security')
            ->call('enableTwoFactor')
            ->set('code', '000000')
            ->call('confirmTwoFactor')
            ->assertHasErrors(['code']);

        expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
    });

    test('los intentos de confirmación se limitan, incluso con el código correcto', function () {
        $user = User::factory()->create();
        openSecurityPageAs($user);
        RateLimiter::clear('two-factor-confirm:'.$user->id);

        $component = Livewire::test('pages::settings.security')->call('enableTwoFactor');

        foreach (range(1, 5) as $attempt) {
            $component->set('code', '000000')->call('confirmTwoFactor');
        }

        $component->set('code', currentTwoFactorCode($user))
            ->call('confirmTwoFactor')
            ->assertHasErrors(['code']);

        expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
    });

    test('una persona común puede desactivar el 2FA', function () {
        $user = confirmTwoFactorFor(User::factory()->create());
        openSecurityPageAs($user);

        Livewire::test('pages::settings.security')->call('disableTwoFactor');

        $user->refresh();
        expect($user->two_factor_secret)->toBeNull()
            ->and($user->two_factor_confirmed_at)->toBeNull();
    });

    test('se pueden generar códigos de recuperación nuevos solo con el 2FA activo', function () {
        $user = confirmTwoFactorFor(User::factory()->create());
        openSecurityPageAs($user);
        $before = $user->two_factor_recovery_codes;

        Livewire::test('pages::settings.security')->call('regenerateRecoveryCodes');

        expect($user->fresh()->two_factor_recovery_codes)->not->toBe($before);

        $other = User::factory()->create();
        openSecurityPageAs($other);

        Livewire::test('pages::settings.security')
            ->call('regenerateRecoveryCodes')
            ->assertForbidden();
    });

    test('el botón de copiar toma los códigos de la pantalla y no los repite dentro de un atributo', function () {
        $user = confirmTwoFactorFor(User::factory()->create());
        openSecurityPageAs($user);

        $html = Livewire::test('pages::settings.security')
            ->assertSeeHtml('x-data="recoveryCodesCopy"')
            ->assertSeeHtml('x-ref="codes"')
            ->assertSeeHtml('x-on:click="copy()"')
            ->assertSeeHtml('data-test="copy-recovery-codes-failed"')
            ->html();

        expect(substr_count($html, 'codigo-uno'))->toBe(1)
            ->and(substr_count($html, 'codigo-dos'))->toBe(1);
    });

    test('sin la contraseña confirmada hace poco no se activa nada', function () {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test('pages::settings.security')
            ->call('enableTwoFactor')
            ->assertStatus(423);

        expect($user->fresh()->two_factor_secret)->toBeNull();
    });

    test('la sección se muestra con la función activa y se oculta con la función apagada', function () {
        $user = User::factory()->create();
        openSecurityPageAs($user);

        $this->get(route('security.edit'))
            ->assertOk()
            ->assertSee('Verificación en dos pasos');

        config(['fortify.features' => []]);

        $this->get(route('security.edit'))
            ->assertOk()
            ->assertDontSee('Verificación en dos pasos');

        Livewire::test('pages::settings.security')
            ->call('enableTwoFactor')
            ->assertNotFound();
    });

    test('con el 2FA pendiente se ven el QR y la clave manual, y con el 2FA activo los códigos de recuperación', function () {
        $user = User::factory()->create();
        openSecurityPageAs($user);

        Livewire::test('pages::settings.security')
            ->call('enableTwoFactor')
            ->assertSeeHtml('data-test="two-factor-qr"')
            ->assertSeeHtml('data-test="two-factor-setup-key"');

        $active = confirmTwoFactorFor(User::factory()->create());
        openSecurityPageAs($active);

        Livewire::test('pages::settings.security')
            ->assertSee('codigo-uno')
            ->assertSee('codigo-dos')
            ->assertSeeHtml('data-test="disable-two-factor-button"');
    });
});

describe('administradores', function () {
    beforeEach(function () {
        requireTwoFactorForAdministrators();
    });

    test('un administrador con 2FA confirmado no puede desactivarlo, ni desde la pantalla ni por la ruta', function () {
        $administrator = confirmTwoFactorFor(twoFactorAdministrator());
        openSecurityPageAs($administrator);

        Livewire::test('pages::settings.security')
            ->call('disableTwoFactor')
            ->assertForbidden();

        $this->deleteJson(route('two-factor.disable'))->assertForbidden();

        expect($administrator->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
    });

    test('un administrador puede cancelar una activación pendiente', function () {
        $administrator = twoFactorAdministrator();
        openSecurityPageAs($administrator);

        $component = Livewire::test('pages::settings.security')->call('enableTwoFactor');
        expect($administrator->fresh()->two_factor_secret)->not->toBeNull();

        $component->call('disableTwoFactor');

        expect($administrator->fresh()->two_factor_secret)->toBeNull();
    });

    test('la sección de un administrador con 2FA no ofrece desactivarlo', function () {
        $administrator = confirmTwoFactorFor(twoFactorAdministrator());
        openSecurityPageAs($administrator);

        Livewire::test('pages::settings.security')
            ->assertSeeHtml('data-test="two-factor-required-note"')
            ->assertDontSeeHtml('data-test="disable-two-factor-button"');
    });

    test('sin 2FA, la administración redirige a Seguridad y los endpoints JSON responden 403', function () {
        $administrator = twoFactorAdministrator();

        $this->actingAs($administrator)
            ->get(route('administration.index'))
            ->assertRedirect(route('security.edit'));

        $this->actingAs($administrator)
            ->getJson('/admin/users')
            ->assertForbidden();
    });

    test('sin 2FA, el administrador sigue pudiendo activarlo, confirmar su contraseña y salir', function () {
        $administrator = twoFactorAdministrator();

        $this->actingAs($administrator)
            ->get(route('password.confirm'))
            ->assertOk();

        openSecurityPageAs($administrator);
        $this->get(route('security.edit'))
            ->assertOk()
            ->assertSee('Activá la verificación en dos pasos para seguir usando tu cuenta de administrador.');

        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();
    });

    test('con el 2FA confirmado, el administrador accede a la administración', function () {
        $administrator = confirmTwoFactorFor(twoFactorAdministrator());

        $this->actingAs($administrator)
            ->get(route('administration.index'))
            ->assertOk();

        $this->actingAs($administrator)
            ->getJson('/admin/users')
            ->assertSuccessful();
    });

    test('con la activación a medias, el administrador sigue bloqueado', function () {
        $administrator = twoFactorAdministrator();
        $administrator->forceFill([
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt(TWO_FACTOR_TEST_SECRET),
        ])->save();

        $this->actingAs($administrator)
            ->get(route('administration.index'))
            ->assertRedirect(route('security.edit'));
    });

    test('una persona sin rol administrador no se ve afectada', function () {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk();
    });

    test('con la exigencia apagada o la función de Fortify apagada, el administrador no se bloquea', function () {
        $administrator = twoFactorAdministrator();

        requireTwoFactorForAdministrators(false);
        $this->actingAs($administrator)->get(route('administration.index'))->assertOk();

        requireTwoFactorForAdministrators(true);
        config(['fortify.features' => []]);
        $this->actingAs($administrator)->get(route('administration.index'))->assertOk();
    });
});

describe('inicio de sesión', function () {
    test('con 2FA, el login redirige a la pantalla del código sin iniciar sesión', function () {
        $user = confirmTwoFactorFor(User::factory()->create());

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));

        $this->assertGuest();

        $this->get(route('two-factor.login'))
            ->assertOk()
            ->assertSee('Ingresá tu código')
            ->assertSee('Usar un código de recuperación');
    });

    test('un código de la app válido inicia sesión', function () {
        $user = confirmTwoFactorFor(User::factory()->create());

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->post(route('two-factor.login.store'), ['code' => currentTwoFactorCode($user)])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
    });

    test('un código incorrecto no inicia sesión', function () {
        $user = confirmTwoFactorFor(User::factory()->create());

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->post(route('two-factor.login.store'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
    });

    test('un código de recuperación inicia sesión y solo sirve una vez', function () {
        $user = confirmTwoFactorFor(User::factory()->create());

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->post(route('two-factor.login.store'), ['recovery_code' => 'codigo-uno'])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);

        expect($user->fresh()->recoveryCodes())->not->toContain('codigo-uno')
            ->and($user->fresh()->recoveryCodes())->toContain('codigo-dos');
    });

    test('sin 2FA, el login sigue funcionando como siempre', function () {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
    });
});

describe('comando de restablecimiento', function () {
    test('restablece el 2FA aunque la cuenta sea administradora', function () {
        requireTwoFactorForAdministrators();
        $administrator = confirmTwoFactorFor(twoFactorAdministrator());

        $this->artisan('admin:reset-two-factor', ['email' => $administrator->email])
            ->assertExitCode(0);

        $administrator->refresh();
        expect($administrator->two_factor_secret)->toBeNull()
            ->and($administrator->two_factor_recovery_codes)->toBeNull()
            ->and($administrator->two_factor_confirmed_at)->toBeNull();
    });

    test('falla si la cuenta no existe', function () {
        $this->artisan('admin:reset-two-factor', ['email' => 'nadie@example.com'])
            ->assertExitCode(1);
    });
});
