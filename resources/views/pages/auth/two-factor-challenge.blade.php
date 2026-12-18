<x-layouts::auth.comunidad :title="__('Enter your code')">
    <div class="flex flex-col gap-6" x-data="{ recovery: {{ $errors->has('recovery_code') ? 'true' : 'false' }} }">

        <div class="flex w-full flex-col text-center">
            <h1 class="text-3xl font-bold text-[#172554]">
                {{ __('Enter your code') }}
            </h1>
            <p class="mt-2 text-slate-600" x-show="! recovery">
                {{ __('Open your authenticator app and enter the 6-digit code.') }}
            </p>
            <p class="mt-2 text-slate-600" x-show="recovery" x-cloak>
                {{ __('Enter one of your recovery codes.') }}
            </p>
        </div>

        <form method="POST" action="{{ route('two-factor.login.store') }}" class="auth-fields flex flex-col gap-6">
            @csrf

            <div x-show="! recovery">
                <flux:input
                    name="code"
                    :label="__('Authentication code')"
                    type="text"
                    inputmode="numeric"
                    maxlength="6"
                    autocomplete="one-time-code"
                    placeholder="123456"
                    x-bind:disabled="recovery"
                    x-init="$el.querySelector('input')?.focus()"
                />
            </div>

            <div x-show="recovery" x-cloak>
                <flux:input
                    name="recovery_code"
                    :label="__('Recovery code')"
                    type="text"
                    autocomplete="one-time-code"
                    x-bind:disabled="! recovery"
                />
            </div>

            <button
                type="submit"
                data-test="two-factor-login-button"
                class="w-full rounded-lg bg-[linear-gradient(100deg,#3156A3_0%,#8050C7_100%)] px-7 py-3 font-semibold text-white shadow-sm transition hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]">
                {{ __('Continue') }}
            </button>
        </form>

        <div class="text-center text-sm text-slate-600">
            <button type="button" x-on:click="recovery = ! recovery"
                class="inline-flex min-h-11 items-center font-medium text-[#3156A3] transition hover:text-[#8050C7]">
                <span x-show="! recovery">{{ __('Use a recovery code') }}</span>
                <span x-show="recovery" x-cloak>{{ __('Use an authentication code') }}</span>
            </button>
        </div>

    </div>

    <style>
        .auth-fields input:focus[data-flux-control] {
            outline: 2px solid #3156A3;
            outline-offset: 2px;
        }
    </style>
</x-layouts::auth.comunidad>
