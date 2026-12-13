<?php

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Flux\Flux;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Configuración de seguridad')] class extends Component {
    use PasswordValidationRules;

    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';

    /** Código de 6 dígitos con el que se confirma la activación del 2FA. */
    public string $code = '';

    /**
     * Update the password for the currently authenticated user.
     */
    public function updatePassword(RequirePassword $requirePassword): void
    {
        try {
            $user = $this->authorizedUser($requirePassword);

            $validated = $this->validate([
                'current_password' => $this->currentPasswordRules(),
                'password' => $this->passwordRules(),
            ]);
            $user->update([
                'password' => $validated['password'],
            ]);

            // Las demás sesiones de la persona se cierran; la actual sigue abierta.
            app(\App\Actions\Users\RevokeOtherSessions::class)->execute($user, session()->getId());
        } finally {
            $this->reset('current_password', 'password', 'password_confirmation');
        }

        Flux::toast(variant: 'success', text: __('Password updated.'));
    }

    /**
     * Genera el secreto y los códigos de recuperación. Queda pendiente hasta confirmar el código.
     */
    public function enableTwoFactor(RequirePassword $requirePassword, EnableTwoFactorAuthentication $enable): void
    {
        $user = $this->authorizedTwoFactorUser($requirePassword);

        $this->reset('code');
        $this->resetErrorBag();

        $enable($user);
    }

    /**
     * Confirma la activación con un código de la app autenticadora.
     */
    public function confirmTwoFactor(RequirePassword $requirePassword, ConfirmTwoFactorAuthentication $confirm): void
    {
        $user = $this->authorizedTwoFactorUser($requirePassword);
        $key = 'two-factor-confirm:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('code', __('Too many attempts. Try again in :seconds seconds.', [
                'seconds' => RateLimiter::availableIn($key),
            ]));

            return;
        }

        try {
            $confirm($user, trim($this->code));
        } catch (ValidationException) {
            RateLimiter::hit($key, 60);
            $this->addError('code', __('The provided two factor authentication code was invalid.'));

            return;
        }

        RateLimiter::clear($key);
        $this->reset('code');
        $this->resetErrorBag();

        Flux::toast(variant: 'success', text: __('Two-factor authentication is now on.'));
    }

    /**
     * Cancela una activación pendiente o, si la cuenta no lo exige, desactiva el 2FA.
     * Las cuentas administradoras con 2FA confirmado reciben un 403 de la acción.
     */
    public function disableTwoFactor(RequirePassword $requirePassword, DisableTwoFactorAuthentication $disable): void
    {
        $user = $this->authorizedTwoFactorUser($requirePassword);

        $this->reset('code');
        $this->resetErrorBag();

        $disable($user);

        Flux::toast(variant: 'success', text: __('Two-factor authentication is now off.'));
    }

    public function regenerateRecoveryCodes(RequirePassword $requirePassword, GenerateNewRecoveryCodes $generate): void
    {
        $user = $this->authorizedTwoFactorUser($requirePassword);

        abort_unless($user->hasEnabledTwoFactorAuthentication(), 403);

        $generate($user);

        Flux::toast(variant: 'success', text: __('New recovery codes generated.'));
    }

    /**
     * Igual que authorizedUser(), pero responde 404 si la función de 2FA está apagada.
     */
    private function authorizedTwoFactorUser(RequirePassword $requirePassword): User
    {
        abort_unless(Features::enabled(Features::twoFactorAuthentication()), 404);

        return $this->authorizedUser($requirePassword);
    }

    /**
     * La persona autenticada, con correo verificado y la contraseña confirmada hace poco.
     */
    private function authorizedUser(RequirePassword $requirePassword): User
    {
        $user = Auth::guard('web')->user();

        abort_unless($user instanceof User, 401);
        abort_unless($user->hasVerifiedEmail(), 403);

        $request = clone request();
        $request->headers->set('Accept', 'application/json');

        if (! $request->hasSession()) {
            $request->setLaravelSession(app('session.store'));
        }

        abort_if(
            $requirePassword->handle($request, static fn (): null => null) !== null,
            423,
            __('Password confirmation required.'),
        );

        return $user;
    }
}; ?>

<section class="w-full min-w-0">
    @include('partials.settings-heading')

    @php
        $twoFactorFeature = Features::enabled(Features::twoFactorAuthentication());
        $twoFactorUser = auth()->user();
        $twoFactorActive = $twoFactorUser->hasEnabledTwoFactorAuthentication();
        $twoFactorPending = ! $twoFactorActive && $twoFactorUser->two_factor_secret !== null;
        $twoFactorRequired = $twoFactorUser->requiresTwoFactor();
        $primaryButtonClass = 'min-h-11 w-full sm:w-auto [--color-accent:#3156A3] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:focus-visible:outline-[#C4B5FD]';
    @endphp

    <x-pages::settings.layout :heading="__('Security')">
        @if ($twoFactorFeature && $twoFactorRequired && ! $twoFactorActive)
            <div role="alert" class="flex gap-3 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
                <flux:icon.shield-exclamation class="mt-0.5 size-5 shrink-0" />
                <p>{{ __('Turn on two-factor authentication to keep using your administrator account.') }}</p>
            </div>
        @endif

        <div>
            <flux:heading id="settings-update-password-heading" level="3" size="lg" class="text-[#172554] dark:text-zinc-100">{{ __('Update password') }}</flux:heading>
            <flux:subheading class="text-slate-600 dark:text-zinc-300">{{ __('Ensure your account is using a long, random password to stay secure') }}</flux:subheading>
        </div>

        <form method="POST" wire:submit="updatePassword" aria-labelledby="settings-update-password-heading" class="space-y-5">
            <flux:input
                wire:model="current_password"
                :label="__('Current password')"
                type="password"
                required
                autocomplete="current-password"
                viewable
            />
            <flux:input
                wire:model="password"
                :label="__('New password')"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />
            <flux:input
                wire:model="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <flux:button variant="primary" type="submit" data-test="update-password-button"
                class="{{ $primaryButtonClass }}"
            >
                {{ __('Save') }}
            </flux:button>
        </form>

        @if ($twoFactorFeature)
        <flux:separator />

        <section aria-labelledby="settings-two-factor-heading" class="space-y-5" data-test="two-factor-section">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <flux:heading id="settings-two-factor-heading" level="3" size="lg" class="text-[#172554] dark:text-zinc-100">{{ __('Two-factor authentication') }}</flux:heading>
                    <flux:subheading class="text-slate-600 dark:text-zinc-300">
                        @if ($twoFactorActive)
                            {{ __('Your account asks for a code from your authenticator app when you sign in.') }}
                        @elseif ($twoFactorPending)
                            {{ __('Finish setting it up to turn it on.') }}
                        @else
                            {{ __('Besides your password, we ask for a 6-digit code from your authenticator app when you sign in.') }}
                        @endif
                    </flux:subheading>
                </div>

                @if ($twoFactorActive)
                    <flux:badge color="green" data-test="two-factor-status">{{ __('Active') }}</flux:badge>
                @elseif ($twoFactorRequired)
                    <flux:badge color="amber" data-test="two-factor-status">{{ __('Required') }}</flux:badge>
                @else
                    <flux:badge data-test="two-factor-status">{{ __('Not active') }}</flux:badge>
                @endif
            </div>

            @if ($twoFactorActive)
                @php($recoveryCodes = $twoFactorUser->recoveryCodes())

                <div class="space-y-3" x-data="recoveryCodesCopy">
                    <div>
                        <p class="text-sm font-medium text-[#172554] dark:text-zinc-100">{{ __('Recovery codes') }}</p>
                        <p class="text-sm text-slate-600 dark:text-zinc-300">{{ __('Keep them somewhere safe. Each one works once if you lose access to your app.') }}</p>
                    </div>

                    <ul class="grid grid-cols-2 gap-2 rounded-lg bg-slate-100 p-3 font-mono text-sm text-slate-900 dark:bg-zinc-800 dark:text-zinc-100" x-ref="codes" data-test="recovery-codes">
                        @foreach ($recoveryCodes as $recoveryCode)
                            <li>{{ $recoveryCode }}</li>
                        @endforeach
                    </ul>

                    <div class="flex flex-wrap gap-2">
                        <flux:button type="button" icon="clipboard" class="min-h-11" x-on:click="copy()" data-test="copy-recovery-codes-button">
                            <span x-show="! copied">{{ __('Copy') }}</span>
                            <span x-show="copied" x-cloak>{{ __('Copied') }}</span>
                        </flux:button>

                        <flux:button type="button" icon="arrow-path" wire:click="regenerateRecoveryCodes" wire:confirm="{{ __('The current recovery codes will stop working. Continue?') }}" class="min-h-11" data-test="regenerate-recovery-codes-button">
                            {{ __('Generate new codes') }}
                        </flux:button>
                    </div>

                    <p x-show="failed" x-cloak role="alert" class="text-sm text-red-700 dark:text-red-400" data-test="copy-recovery-codes-failed">
                        {{ __('Could not copy. Select the codes and copy them with Ctrl+C.') }}
                    </p>
                </div>

                <flux:separator />

                @if ($twoFactorRequired)
                    <p class="text-sm text-slate-600 dark:text-zinc-300" data-test="two-factor-required-note">
                        {{ __('Administrators cannot turn off two-factor authentication. If you lose your phone and your codes, ask whoever manages the server to reset it.') }}
                    </p>
                @else
                    <flux:button type="button" variant="danger" wire:click="disableTwoFactor" wire:confirm="{{ __('Your account will no longer ask for a code when you sign in. Continue?') }}" class="min-h-11" data-test="disable-two-factor-button">
                        {{ __('Turn off two-factor authentication') }}
                    </flux:button>
                @endif
            @elseif ($twoFactorPending)
                <div class="grid gap-6 sm:grid-cols-2">
                    <div class="space-y-3">
                        <p class="text-sm font-medium text-[#172554] dark:text-zinc-100">{{ __('1. Scan the QR code') }}</p>
                        <p class="text-sm text-slate-600 dark:text-zinc-300">{{ __('With Google Authenticator, Microsoft Authenticator, Authy or another app.') }}</p>

                        <div class="inline-block rounded-lg border border-slate-200 bg-white p-2" data-test="two-factor-qr">
                            {!! $twoFactorUser->twoFactorQrCodeSvg() !!}
                        </div>

                        <div x-data="{ open: false }" class="text-sm">
                            <button type="button" class="font-medium text-[#3156A3] hover:text-[#8050C7] dark:text-sky-300" x-on:click="open = ! open" x-bind:aria-expanded="open">
                                {{ __('Can\'t scan it? Use the setup key') }}
                            </button>
                            <p x-show="open" x-cloak class="mt-2 break-all rounded-lg bg-slate-100 p-2 font-mono text-slate-900 dark:bg-zinc-800 dark:text-zinc-100" data-test="two-factor-setup-key">{{ Fortify::currentEncrypter()->decrypt($twoFactorUser->two_factor_secret) }}</p>
                        </div>
                    </div>

                    <form wire:submit="confirmTwoFactor" class="space-y-3">
                        <p class="text-sm font-medium text-[#172554] dark:text-zinc-100">{{ __('2. Enter the code') }}</p>
                        <p class="text-sm text-slate-600 dark:text-zinc-300">{{ __('The 6 digits shown in the app.') }}</p>

                        <flux:input
                            wire:model="code"
                            :label="__('Authentication code')"
                            type="text"
                            inputmode="numeric"
                            maxlength="6"
                            autocomplete="one-time-code"
                            placeholder="123456"
                            required
                        />

                        <div class="flex flex-wrap gap-2">
                            <flux:button variant="primary" type="submit" data-test="confirm-two-factor-button" class="{{ $primaryButtonClass }}">
                                {{ __('Confirm') }}
                            </flux:button>
                            <flux:button type="button" wire:click="disableTwoFactor" class="min-h-11" data-test="cancel-two-factor-button">
                                {{ __('Cancel') }}
                            </flux:button>
                        </div>
                    </form>
                </div>
            @else
                <flux:button variant="primary" type="button" wire:click="enableTwoFactor" data-test="enable-two-factor-button" class="{{ $primaryButtonClass }}">
                    {{ __('Turn on two-factor authentication') }}
                </flux:button>
            @endif
        </section>
        @endif
    </x-pages::settings.layout>
</section>
