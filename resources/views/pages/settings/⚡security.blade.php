<?php

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Flux\Flux;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Configuración de seguridad')] class extends Component {
    use PasswordValidationRules;

    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';



    /**
     * Mount the component.
     */
    public function mount(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {

    }

    /**
     * Update the password for the currently authenticated user.
     */
    public function updatePassword(RequirePassword $requirePassword): void
    {
        try {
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


}; ?>

<section class="w-full min-w-0">
    @include('partials.settings-heading')

    <x-pages::settings.layout :heading="__('Security')">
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
                class="min-h-11 w-full sm:w-auto [--color-accent:#3156A3] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:focus-visible:outline-[#C4B5FD]"
            >
                {{ __('Save') }}
            </flux:button>
        </form>
    </x-pages::settings.layout>
</section>
