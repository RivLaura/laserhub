<x-layouts::auth.comunidad :title="__('Reset password')">
    <div class="flex flex-col gap-6 [&_h1]:text-3xl [&_h1]:font-bold [&_h1]:text-ink [&_[data-flux-subheading]]:text-slate-600">
        <x-auth-header :title="__('Reset password')" :description="__('Please enter your new password below')" />

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-6 [&_input[data-flux-control]:focus]:outline-2 [&_input[data-flux-control]:focus]:outline-offset-2 [&_input[data-flux-control]:focus]:outline-brand [&_button[x-data=fluxInputViewable]:focus-visible]:outline-2 [&_button[x-data=fluxInputViewable]:focus-visible]:outline-offset-2 [&_button[x-data=fluxInputViewable]:focus-visible]:outline-brand">
            @csrf
            <!-- Token -->
            <input type="hidden" name="token" value="{{ request()->route('token') }}">

            <!-- Email Address -->
            <flux:input
                name="email"
                value="{{ request('email') }}"
                :label="__('Email')"
                type="email"
                required
                autocomplete="email"
            />

            <!-- Password -->
            <flux:input
                name="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <!-- Confirm Password -->
            <flux:input
                name="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Confirm password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <div class="flex items-center justify-end">
                <flux:button type="submit" variant="primary" data-test="reset-password-button"
                    class="h-auto! min-h-11 w-full whitespace-normal! rounded-[6px] bg-grafito! hover:bg-[#2C333A]! shadow-[0_3px_0_#000] px-7 py-3 text-base! font-semibold! text-white transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam">
                    {{ __('Reset password') }}
                </flux:button>
            </div>
        </form>
    </div>
</x-layouts::auth.comunidad>
