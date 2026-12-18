<x-layouts::auth.comunidad :title="__('Forgot password')">
    <div class="flex flex-col gap-6 [&_h1]:text-3xl [&_h1]:font-bold [&_h1]:text-ink [&_[data-flux-subheading]]:text-slate-600">
        <x-auth-header :title="__('Forgot password')" :description="__('Enter your email to receive a password reset link')" />

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-6 [&_input[data-flux-control]:focus]:outline-2 [&_input[data-flux-control]:focus]:outline-offset-2 [&_input[data-flux-control]:focus]:outline-brand">
            @csrf

            <!-- Email Address -->
            <flux:input
                name="email"
                :label="__('Email address')"
                type="email"
                required
                autofocus
                placeholder="email@example.com"
            />

            <flux:button variant="primary" type="submit" data-test="email-password-reset-link-button"
                class="h-auto! min-h-11 w-full whitespace-normal! rounded-[6px] bg-grafito! hover:bg-[#2C333A]! shadow-[0_3px_0_#000] px-7 py-3 text-base! font-semibold! text-white transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam">
                {{ __('Email password reset link') }}
            </flux:button>
        </form>

        <div class="space-x-1 rtl:space-x-reverse text-center text-sm text-slate-600">
            <span>{{ __('Or, return to') }}</span>
            <flux:link :href="route('login')" wire:navigate variant="ghost"
                class="inline-flex min-h-11 items-center rounded-sm text-brand! transition hover:text-beam! focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam">
                {{ __('log in') }}
            </flux:link>
        </div>
    </div>
</x-layouts::auth.comunidad>
