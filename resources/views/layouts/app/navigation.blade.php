@php
    $community = [
        [
            'label' => __('Experiencias'),
            'icon' => 'square-3-stack-3d',
            'route' => 'community.experiences.index',
            'current' => match (true) {
                request()->routeIs('community.experiences.index') => 'page',
                request()->routeIs('dashboard', 'community.experiences.show') => 'location',
                default => null,
            },
        ],
    ];

    if ($user->can('viewOwnList', \App\Models\Experience::class)) {
        $community[] = [
            'label' => __('Mis experiencias'),
            'icon' => 'document-text',
            'route' => 'my-experiences.index',
            'current' => match (true) {
                request()->routeIs('my-experiences.index') => 'page',
                request()->routeIs('my-experiences.show', 'my-experiences.edit') => 'location',
                default => null,
            },
        ];
    }

    if ($user->can('create', \App\Models\Experience::class)) {
        $community[] = [
            'label' => __('Publicar experiencia'),
            'icon' => 'plus',
            'route' => 'my-experiences.create',
            'current' => request()->routeIs('my-experiences.create') ? 'page' : null,
        ];
    }

    $administration = [];

    if ($user->can('accessAdministration')) {
        if ($user->can('viewAdminList', \App\Models\User::class)) {
            $administration[] = [
                'label' => __('administration.users'),
                'icon' => 'users',
                'route' => 'administration.users.index',
                'current' => request()->routeIs('administration.users.index') ? 'page' : null,
            ];
        }

        if ($user->can('viewModerationQueue', \App\Models\Experience::class)) {
            $administration[] = [
                'label' => __('Moderación'),
                'icon' => 'clipboard-document-check',
                'route' => 'administration.experiences.pending',
                'current' => match (true) {
                    request()->routeIs('administration.experiences.pending') => 'page',
                    request()->routeIs('administration.experiences.*') => 'location',
                    default => null,
                },
            ];
        }

        if ($user->can('viewAny', \App\Models\Category::class)) {
            $administration[] = [
                'label' => __('administration.categories'),
                'icon' => 'tag',
                'route' => 'administration.categories.index',
                'current' => match (true) {
                    request()->routeIs('administration.categories.index') => 'page',
                    request()->routeIs('administration.categories.*') => 'location',
                    default => null,
                },
            ];
        }
    }
@endphp

<nav aria-label="{{ __('Navegación principal') }}" class="space-y-5">
    {{-- Vuelve a la portada pública. Sin wire:navigate: la portada usa su propio layout completo. --}}
    <ul class="space-y-1">
        <li>
            <a
                href="{{ route('home') }}"
                class="flex min-h-11 items-center gap-2.5 rounded-[var(--radius-control)] border-s-2 border-transparent px-2.5 py-2 text-sm font-medium text-muted hover:bg-white hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:text-zinc-300 dark:hover:bg-zinc-800 dark:focus-visible:outline-beam-200"
            >
                <flux:icon name="home" class="size-5 shrink-0" aria-hidden="true" />
                <span>{{ __('Inicio') }}</span>
            </a>
        </li>
    </ul>

    @foreach ([__('Comunidad') => $community, __('Administración') => $administration] as $label => $links)
        @continue($links === [])

        <div @class(['space-y-2', 'border-t border-rule pt-4 dark:border-zinc-700' => ! $loop->first])>
            <p class="px-3 text-xs font-semibold text-slate-500 dark:text-zinc-400">{{ $label }}</p>

            <ul class="space-y-1">
                @foreach ($links as $link)
                    <li>
                        <a
                            href="{{ route($link['route']) }}"
                            wire:navigate
                            @if ($link['current'] !== null) aria-current="{{ $link['current'] }}" @endif
                            @class([
                                'flex min-h-11 items-center gap-2.5 rounded-[var(--radius-control)] border-s-2 px-2.5 py-2 text-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:focus-visible:outline-beam-200',
                                'border-beam bg-white font-semibold text-ink shadow-[0_1px_2px_rgb(19_31_74/0.06)] ring-1 ring-rule dark:bg-zinc-800 dark:text-zinc-100 dark:ring-zinc-700' => $link['current'] !== null,
                                'border-transparent font-medium text-muted hover:bg-white hover:text-ink dark:text-zinc-300 dark:hover:bg-zinc-800' => $link['current'] === null,
                            ])
                        >
                            <flux:icon :name="$link['icon']" class="size-5 shrink-0" aria-hidden="true" />
                            <span>{{ $link['label'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>

            @if ($loop->first && ! $verified)
                <p class="px-3 text-xs text-[#334155] dark:text-zinc-300">{{ __('Requiere verificación para publicar y gestionar tus experiencias.') }}</p>
            @endif
        </div>
    @endforeach
</nav>
