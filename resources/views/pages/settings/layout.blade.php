<div class="min-w-0 space-y-6">
    @php
        $verified = auth()->user()->hasVerifiedEmail();
    @endphp

    <flux:navlist
        aria-label="{{ __('Settings') }}"
        class="flex-row! flex-wrap gap-2 border-b border-slate-200 pb-4 dark:border-zinc-700
            [&_[data-flux-navlist-item]]:min-h-11 [&_[data-flux-navlist-item]]:w-auto
            [&_[data-flux-navlist-item]:focus-visible]:outline-2 [&_[data-flux-navlist-item]:focus-visible]:outline-offset-2 [&_[data-flux-navlist-item]:focus-visible]:outline-[#8050C7] dark:[&_[data-flux-navlist-item]:focus-visible]:outline-[#C4B5FD]
            [&_[data-flux-navlist-item][data-current]]:bg-[#E5EDFB] [&_[data-flux-navlist-item][data-current]]:text-[#172554] [&_[data-flux-navlist-item][data-current]_[data-content]]:font-semibold
            dark:[&_[data-flux-navlist-item][data-current]]:bg-zinc-800 dark:[&_[data-flux-navlist-item][data-current]]:text-zinc-100"
    >
        <flux:navlist.item :href="route('profile.edit')" wire:navigate>{{ __('Profile') }}</flux:navlist.item>

        @if ($verified)
            <flux:navlist.item :href="route('security.edit')" wire:navigate>{{ __('Security') }}</flux:navlist.item>
            <flux:navlist.item :href="route('appearance.edit')" wire:navigate>{{ __('Appearance') }}</flux:navlist.item>
        @endif
    </flux:navlist>

    <div class="min-w-0 max-w-lg space-y-5">
        <div>
            <flux:heading id="settings-section-heading" level="2" size="xl" class="text-[#172554] dark:text-zinc-100">{{ $heading }}</flux:heading>

            @isset($subheading)
                <flux:subheading class="text-slate-600 dark:text-zinc-300">{{ $subheading }}</flux:subheading>
            @endisset
        </div>

        {{ $slot }}
    </div>
</div>
