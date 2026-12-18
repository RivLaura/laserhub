<?php

use Livewire\Component;
use Livewire\Attributes\Title;

new #[Title('Configuración de apariencia')] class extends Component {
    //
}; ?>

<section class="w-full min-w-0">
    @include('partials.settings-heading')

    <x-pages::settings.layout :heading="__('Appearance')" :subheading="__('Update the appearance settings for your account')">
        <flux:radio.group
            x-data
            variant="segmented"
            x-model="$flux.appearance"
            aria-labelledby="settings-section-heading"
            class="h-auto! flex-wrap gap-1 bg-slate-200/70! dark:bg-zinc-800!
                [&_[data-flux-radio-segmented]]:min-h-11
                [&_[data-flux-radio-segmented][data-checked]]:text-[#172554] dark:[&_[data-flux-radio-segmented][data-checked]]:text-zinc-100
                [&_[data-flux-radio-segmented]:focus-visible]:outline-2 [&_[data-flux-radio-segmented]:focus-visible]:outline-offset-2 [&_[data-flux-radio-segmented]:focus-visible]:outline-[#8050C7] dark:[&_[data-flux-radio-segmented]:focus-visible]:outline-[#C4B5FD]"
        >
            <flux:radio value="light" icon="sun">{{ __('Light') }}</flux:radio>
            <flux:radio value="dark" icon="moon">{{ __('Dark') }}</flux:radio>
            <flux:radio value="system" icon="computer-desktop">{{ __('System') }}</flux:radio>
        </flux:radio.group>
    </x-pages::settings.layout>
</section>
