<x-layouts::auth.comunidad :title="__('Confirm password')">
    <div class="flex flex-col gap-6 [&_h1]:text-3xl [&_h1]:font-bold [&_h1]:text-[#172554] [&_[data-flux-subheading]]:text-slate-600">
        <x-auth-header
            :title="__('Confirm password')"
            :description="__('This is a secure area of the application. Please confirm your password before continuing.')"
        />

        <x-auth-session-status class="text-center" :status="session('status')" />


        <form method="POST" action="{{ route('password.confirm.store') }}" class="flex flex-col gap-6 [&_input[data-flux-control]:focus]:outline-2 [&_input[data-flux-control]:focus]:outline-offset-2 [&_input[data-flux-control]:focus]:outline-[#3156A3] [&_button[x-data=fluxInputViewable]:focus-visible]:outline-2 [&_button[x-data=fluxInputViewable]:focus-visible]:outline-offset-2 [&_button[x-data=fluxInputViewable]:focus-visible]:outline-[#3156A3]">
            @csrf

            <flux:input
                name="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="current-password"
                :placeholder="__('Password')"
                viewable
            />

            <flux:button variant="primary" type="submit" data-test="confirm-password-button"
                class="h-auto! min-h-11 w-full whitespace-normal! rounded-lg bg-[linear-gradient(100deg,#3156A3_0%,#8050C7_100%)] px-7 py-3 text-base! font-semibold! text-white shadow-sm transition hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]">
                {{ __('Confirm') }}
            </flux:button>
        </form>
    </div>
</x-layouts::auth.comunidad>
