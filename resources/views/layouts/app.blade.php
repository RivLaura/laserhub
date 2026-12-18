{{-- v1.1: el catálogo es público. Sin sesión se usa el layout público (sin barra lateral ni asistente). --}}
@auth
    <x-layouts::app.sidebar :title="$title ?? null" :seo="$seo ?? null">
        <flux:main class="min-w-0 {{ request()->routeIs('dashboard', 'community.experiences.index') ? 'p-0!' : '' }}">
            {{ $slot }}
        </flux:main>
    </x-layouts::app.sidebar>
@else
    <x-layouts::public :title="$title ?? null" :seo="$seo ?? null">
        {{ $slot }}
    </x-layouts::public>
@endauth
