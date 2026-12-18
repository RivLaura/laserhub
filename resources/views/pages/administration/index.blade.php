<x-layouts::app :title="__('administration.panel_title')">
    @php
        $canViewUsers = auth()->user()->can('viewAdminList', \App\Models\User::class);
        $canViewCategories = auth()->user()->can('viewAny', \App\Models\Category::class);
        $canViewExperiences = auth()->user()->can('viewAdminList', \App\Models\Experience::class);
    @endphp

    <div class="mx-auto w-full max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <header class="space-y-2">
            <h1 class="font-display text-4xl leading-none font-extrabold tracking-[-0.03em] text-night [font-stretch:75%]! sm:text-5xl dark:text-zinc-100">{{ __('administration.panel_title') }}</h1>
            <p class="text-sm text-[#334155] dark:text-zinc-300">{{ __('administration.panel_description') }}</p>
        </header>

        @if ($canViewUsers || $canViewCategories || $canViewExperiences)
            <nav aria-label="{{ __('administration.navigation') }}" class="grid gap-4 sm:grid-cols-2">
                @if ($canViewUsers)
                    <flux:card class="space-y-3">
                        <h2 class="text-lg font-semibold">{{ __('administration.users') }}</h2>
                        <p class="text-sm text-[#334155] dark:text-zinc-300">{{ __('administration.users_description') }}</p>
                        <flux:button :href="route('administration.users.index')" icon="users" wire:navigate class="min-h-11">{{ __('administration.open_users') }}</flux:button>
                    </flux:card>
                @endif

                @if ($canViewCategories)
                    <flux:card class="space-y-3">
                        <h2 class="text-lg font-semibold">{{ __('administration.categories') }}</h2>
                        <p class="text-sm text-[#334155] dark:text-zinc-300">{{ __('administration.categories_description') }}</p>
                        <flux:button :href="route('administration.categories.index')" icon="tag" wire:navigate class="min-h-11">{{ __('administration.open_categories') }}</flux:button>
                    </flux:card>
                @endif
                @if ($canViewExperiences)
                    <flux:card class="space-y-3">
                        <h2 class="text-lg font-semibold">{{ __('administration.experiences.title') }}</h2>
                        <p class="text-sm text-[#334155] dark:text-zinc-300">{{ __('administration.experiences.description') }}</p>
                        <flux:button :href="route('administration.experiences.index')" wire:navigate class="min-h-11">{{ __('administration.experiences.open') }}</flux:button>
                    </flux:card>
                @endif
            </nav>
        @else
            <p role="status" class="text-sm text-[#334155] dark:text-zinc-300">{{ __('administration.panel_empty') }}</p>
        @endif
    </div>
</x-layouts::app>
