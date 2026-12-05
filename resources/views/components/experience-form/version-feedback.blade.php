@props(['section', 'experienceId', 'equivalent' => false])

@if ($errors->hasAny([$section, $section.'.*']))
    <div data-version-alert role="alert" tabindex="-1" class="break-words rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 focus-visible:outline-2 dark:border-red-800/60 dark:bg-red-950/40 dark:text-red-200">
        @if ($errors->has($section.'.conflict'))
            <p>{{ $errors->first($section.'.conflict') }}</p>
            <a href="{{ route('my-experiences.show', ['experience' => $experienceId]) }}" wire:navigate class="inline-flex min-h-11 items-center font-semibold underline focus-visible:outline-2">
                {{ __('Consultar la revisión vigente') }}
            </a>
        @else
            <p>{{ $errors->first($section.'.persistence') ?: $errors->first($section) ?: __('Revisá los campos marcados.') }}</p>
        @endif
    </div>
@endif

@if ($equivalent)
    <p data-version-equivalent role="status" {{ $attributes->class('rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-700/60 dark:bg-emerald-950/40 dark:text-emerald-100') }}>
        {{ __('No se detectaron cambios efectivos. La experiencia continúa aprobada.') }}
    </p>
@endif
