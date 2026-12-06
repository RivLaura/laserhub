<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main class="min-w-0 {{ request()->routeIs('dashboard', 'community.experiences.index') ? 'p-0!' : '' }}">
        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
