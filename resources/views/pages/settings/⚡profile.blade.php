<?php

use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Configuración del perfil')] class extends Component
{
    use ProfileValidationRules;

    public string $name = '';

    public string $email = '';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate($this->profileRules($user->id));

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        Flux::toast(variant: 'success', text: __('Profile updated.'));
    }

    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(ThrottleRequests $throttle): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        try {
            $throttle->handle(request(), fn () => response()->noContent(), config('fortify.limiters.verification'));
        } catch (ThrottleRequestsException) {
            Flux::toast(variant: 'danger', text: __('Alcanzaste el límite de reenvíos. Volvé a intentarlo en un minuto.'));

            return;
        }

        $user->sendEmailVerificationNotification();

        if (request()->attributes->get(User::VERIFICATION_MAIL_FAILED)) {
            Flux::toast(variant: 'danger', text: __('No pudimos enviar el correo de verificación. Volvé a solicitarlo en unos minutos.'));

            return;
        }

        Session::flash('status', 'verification-link-sent');
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && ! Auth::user()->hasVerifiedEmail();
    }

    #[Computed]
    public function showDeleteUser(): bool
    {
        return ! Auth::user() instanceof MustVerifyEmail
            || (Auth::user() instanceof MustVerifyEmail && Auth::user()->hasVerifiedEmail());
    }
}; ?>

<section class="w-full min-w-0">
    @include('partials.settings-heading')

    <x-pages::settings.layout :heading="__('Profile')" :subheading="__('Update your name and email address')">
        <form wire:submit="updateProfileInformation" class="space-y-5">
            <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="name" />

            <div>
                <flux:input wire:model="email" :label="__('Email')" type="email" required autocomplete="email" />

                @if ($this->hasUnverifiedEmail)
                    <div class="mt-3 space-y-2 rounded-lg bg-[#E5EDFB] p-3 text-[#172554] dark:bg-zinc-800 dark:text-zinc-100">
                        <flux:text class="text-inherit!">
                            {{ __('Your email address is unverified.') }}
                        </flux:text>

                        <flux:link
                            as="button"
                            class="cursor-pointer rounded-sm text-start text-sm text-[#3156A3]! focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-[#C4B5FD]! dark:focus-visible:outline-[#C4B5FD]"
                            wire:click.prevent="resendVerificationNotification"
                        >
                            {{ __('Click here to re-send the verification email.') }}
                        </flux:link>

                        @if (session('status') === 'verification-link-sent')
                            <flux:text role="status" class="font-medium text-green-800! dark:text-green-400!">
                                {{ __('A new verification link has been sent to your email address.') }}
                            </flux:text>
                        @endif
                    </div>
                @endif
            </div>

            <flux:button variant="primary" type="submit" data-test="update-profile-button"
                class="min-h-11 w-full sm:w-auto [--color-accent:#3156A3] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:focus-visible:outline-[#C4B5FD]"
            >
                {{ __('Save') }}
            </flux:button>
        </form>

        @if ($this->showDeleteUser)
            <div class="border-t border-slate-200 pt-6 dark:border-zinc-700">
                <livewire:pages::settings.delete-user-form />
            </div>
        @endif
    </x-pages::settings.layout>
</section>
